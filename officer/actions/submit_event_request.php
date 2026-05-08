<?php
/**
 * staff/actions/submit_event_request.php
 *
 * Handles two eligibility modes:
 *
 *   open       → any student university-wide
 *   department → all students in a chosen dept  (+ optional multi-select courses)
 *
 * DB mapping:
 *   eligibility_type      = 'open' | 'department' | 'dept_course'
 *   allowed_department_id = dept id (null for open)
 *   allowed_course_id     = first (or only) course id (null when all courses)
 *   allowed_year_level    = JSON array of all course ids when multiple selected
 *                           (repurposed field — null otherwise)
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('officer');

$officer_id = (int)$_SESSION['user_id'];

// ── Fetch staff's org + department ───────────────────────────
try {
    $s = $pdo->prepare("SELECT org_id, department_id FROM users WHERE id = ?");
    $s->execute([$officer_id]);
    $staff = $s->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
    header('Location: ../my_events.php'); exit;
}

if (!$staff || !$staff['org_id'] || !$staff['department_id']) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Your account is not properly linked to an organization.'];
    header('Location: ../my_events.php'); exit;
}

// ── Collect & validate basic inputs ─────────────────────────
$title          = trim($_POST['title']        ?? '');
$description    = trim($_POST['description']  ?? '');
$event_date_raw = trim($_POST['event_date']   ?? '');
$event_time_raw = trim($_POST['event_time']   ?? '');
$end_date_raw   = trim($_POST['end_date']     ?? '');
$end_time_raw   = trim($_POST['end_time']     ?? '23:59');
$location       = trim($_POST['location']     ?? '');
$max_attendees  = max(1, (int)($_POST['max_attendees'] ?? 100));

if (!$title || !$event_date_raw || !$event_time_raw || !$location) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Title, date, time, and location are required.'];
    header('Location: ../my_events.php'); exit;
}

$event_datetime = $event_date_raw . ' ' . $event_time_raw . ':00';
$end_datetime   = ($end_date_raw !== '') ? ($end_date_raw . ' ' . $end_time_raw . ':00') : null;

if ($end_datetime && $end_datetime <= $event_datetime) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'End date/time must be after the event start date/time.'];
    header('Location: ../my_events.php'); exit;
}

// ── Eligibility inputs ───────────────────────────────────────
$raw_elig = $_POST['eligibility_type'] ?? 'open';
if (!in_array($raw_elig, ['open', 'department'])) {
    $raw_elig = 'open';
}

// Fields to store in DB
$db_eligibility_type      = 'open';
$allowed_department_id    = null;
$allowed_course_id        = null;
$allowed_course_ids_json  = null;

// ── Mode: open ───────────────────────────────────────────────
if ($raw_elig === 'open') {
    $db_eligibility_type = 'open';

// ── Mode: department (pick a dept, optional multi-course) ────
} elseif ($raw_elig === 'department') {

    $chosen_dept_id = (int)($_POST['allowed_department_id'] ?? 0);
    if (!$chosen_dept_id) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Please select a department.'];
        header('Location: ../my_events.php'); exit;
    }

    // Verify dept exists
    try {
        $dchk = $pdo->prepare("SELECT id FROM departments WHERE id = ?");
        $dchk->execute([$chosen_dept_id]);
        if (!$dchk->fetch()) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid department selected.'];
            header('Location: ../my_events.php'); exit;
        }
    } catch (PDOException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
        header('Location: ../my_events.php'); exit;
    }

    $allowed_department_id = $chosen_dept_id;

    // Optional: multi-course selection
    // Support both checkbox array and JSON-encoded (from modal)
    $raw_ids    = $_POST['allowed_course_ids'] ?? [];
    $raw_json   = trim($_POST['allowed_course_ids_json'] ?? '');
    if (empty($raw_ids) && $raw_json) {
        $decoded = json_decode($raw_json, true);
        if (is_array($decoded)) $raw_ids = $decoded;
    }
    $course_ids = array_values(array_filter(array_map('intval', (array)$raw_ids)));

    // Year level (optional)
    $raw_year_level = trim($_POST['allowed_year_level'] ?? '');
    $valid_years = ['1st Year','2nd Year','3rd Year','4th Year','5th Year','Graduate',''];
    if (!in_array($raw_year_level, $valid_years)) $raw_year_level = '';

    if (!empty($course_ids)) {
        // Verify ALL selected courses belong to the chosen department
        try {
            $placeholders = implode(',', array_fill(0, count($course_ids), '?'));
            $cchk = $pdo->prepare(
                "SELECT id FROM courses WHERE id IN ($placeholders) AND department_id = ?"
            );
            $cchk->execute(array_merge($course_ids, [$chosen_dept_id]));
            $valid = $cchk->fetchAll(PDO::FETCH_COLUMN);
            if (count($valid) !== count($course_ids)) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'One or more selected courses do not belong to the chosen department.'];
                header('Location: ../my_events.php'); exit;
            }
        } catch (PDOException $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
            header('Location: ../my_events.php'); exit;
        }

        $db_eligibility_type     = 'dept_course';
        $allowed_course_id       = $course_ids[0];
        $allowed_course_ids_json = count($course_ids) > 1 ? json_encode($course_ids) : null;
    } else {
        // No courses selected — open to all courses in the dept
        $db_eligibility_type     = 'department';
        $allowed_course_ids_json = null;
    }
    // Year level is always stored in its own column (separate from course IDs)
    // $raw_year_level already validated above
}

// ── Pre-determine if admin review will be required ───────────
// Cross-department or university-wide events always need admin approval,
// even if the organizer approves. Flag it now so the organizer can see
// the context before reviewing.
$will_need_admin  = 0;
$pre_flag_reason  = null;

if ($db_eligibility_type === 'open') {
    $will_need_admin = 1;
    $pre_flag_reason = 'Event is open to all students university-wide — admin approval will be required after organizer review.';
} elseif (in_array($db_eligibility_type, ['department', 'dept_course']) && $allowed_department_id) {
    if ((int)$allowed_department_id !== (int)$staff['department_id']) {
        $will_need_admin = 1;
        $pre_flag_reason = 'Event targets a department outside the organizer\'s own department — admin approval will be required after organizer review.';
    }
}

// ── Handle banner upload (stored temporarily; path saved to event_requests) ──
require_once '../../media_helper.php';
$banner_path = null;
// We upload to a temp slot (request_id not yet known), will rename after insert
// Store the tmp file info to move after insert
$bannerTmp  = $_FILES['banner'] ?? null;

// ── Insert into event_requests ───────────────────────────────
try {
    $stmt = $pdo->prepare("
        INSERT INTO event_requests
          (officer_id, org_id, department_id, title, description, event_date, end_date, location,
           max_attendees, eligibility_type, allowed_department_id, allowed_course_id,
           allowed_year_level, banner_path, organizer_status, admin_status,
           requires_admin_review, flag_reason)
        VALUES
          (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', ?, ?)
    ");
    $stmt->execute([
        $officer_id,
        $staff['org_id'],
        $staff['department_id'],
        $title,
        $description ?: null,
        $event_datetime,
        $end_datetime,
        $location,
        $max_attendees,
        $db_eligibility_type,
        $allowed_department_id,
        $allowed_course_id,
        $raw_year_level ?: null,
        null, // banner_path placeholder — updated below after upload
        $will_need_admin,
        $pre_flag_reason,
    ]);

    $request_id = (int)$pdo->lastInsertId();

    // ── Upload banner now that we have request_id ────────────
    if ($bannerTmp && isset($bannerTmp['error']) && $bannerTmp['error'] !== UPLOAD_ERR_NO_FILE) {
        // Reuse the event banner uploader with a negative ID to namespace requests
        $bannerResult = upload_event_banner($bannerTmp, -$request_id);
        if ($bannerResult['success'] && $bannerResult['path']) {
            $banner_path = $bannerResult['path'];
            $pdo->prepare("UPDATE event_requests SET banner_path = ? WHERE id = ?")
                ->execute([$banner_path, $request_id]);
        }
    }

    // Insert multi-course junction rows (event_request_course_eligibility)
    if (!empty($course_ids) && $request_id) {
        $insJunction = $pdo->prepare(
            "INSERT IGNORE INTO event_request_course_eligibility (request_id, course_id) VALUES (?, ?)"
        );
        foreach ($course_ids as $cid) {
            $insJunction->execute([$request_id, $cid]);
        }
    }

    $eligDetail = "Eligibility: {$raw_elig} → DB type: {$db_eligibility_type}";
    if ($allowed_department_id)   $eligDetail .= " | Dept: $allowed_department_id";
    if ($allowed_course_ids_json) $eligDetail .= " | Courses: $allowed_course_ids_json";
    elseif ($allowed_course_id)   $eligDetail .= " | Course: $allowed_course_id";

    audit_log(
        $pdo, $officer_id,
        'event_request.submitted',
        'event_request', $request_id, $title,
        "Org: {$staff['org_id']} | {$eligDetail}"
    );

} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to submit event request. Please try again.'];
    header('Location: ../my_events.php'); exit;
}

$flash_msg = $will_need_admin
    ? 'Your event request has been submitted. Because it involves students outside your department, the organizer will review it first, then it will be forwarded to admin for final approval.'
    : 'Your event request has been submitted and is waiting for organizer review.';

$_SESSION['flash'] = [
    'type' => 'success',
    'msg'  => $flash_msg,
];
header('Location: ../my_events.php'); exit;
