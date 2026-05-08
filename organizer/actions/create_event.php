<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../media_helper.php';
require_login('organizer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: ../my_events.php'); exit;
}

$user_id               = $_SESSION['user_id'];
$title                 = trim($_POST['title']       ?? '');
$description           = trim($_POST['description'] ?? '');
$event_date            = trim($_POST['event_date']  ?? '');
$event_time            = trim($_POST['event_time']  ?? '00:00:00');
$full_datetime         = $event_date . ' ' . $event_time;
$end_date_raw          = trim($_POST['end_date']    ?? '');
$end_time_raw          = trim($_POST['end_time']    ?? '23:59:00');
$full_end_datetime     = ($end_date_raw !== '') ? ($end_date_raw . ' ' . $end_time_raw) : null;
$location              = trim($_POST['location']    ?? '');
$max_attendees         = max(1, (int)($_POST['max_attendees'] ?? 100));
$registration_deadline = trim($_POST['registration_deadline'] ?? '') ?: null;
$category              = trim($_POST['category']    ?? 'general');

// ── Eligibility ───────────────────────────────────────────────
// Two modes: open | department
// When department: optionally narrow by multiple courses (+ optional year level)
$raw_elig = $_POST['eligibility_type'] ?? 'open';
if (!in_array($raw_elig, ['open', 'department'])) {
  $raw_elig = 'open';
}

$db_eligibility_type   = 'open';
$allowed_department_id = null;
$allowed_course_id     = null;   // first course (backward compat)
$allowed_year_level    = null;
$multi_course_ids      = [];     // all selected course ids

if ($raw_elig === 'open') {
  $db_eligibility_type = 'open';

} elseif ($raw_elig === 'department') {
  $chosen_dept_id = (int)($_POST['allowed_department_id'] ?? 0);
  if (!$chosen_dept_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Please select a department for the eligibility restriction.'];
    header('Location: ../my_events.php'); exit;
  }

  // Verify dept exists
  $dchk = $pdo->prepare("SELECT id FROM departments WHERE id = ?");
  $dchk->execute([$chosen_dept_id]);
  if (!$dchk->fetch()) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid department selected.'];
    header('Location: ../my_events.php'); exit;
  }

  $allowed_department_id = $chosen_dept_id;

  // Parse course IDs from JSON hidden field
  $raw_course_ids = trim($_POST['allowed_course_ids_json'] ?? '');
  if ($raw_course_ids !== '') {
    // Support both JSON array "[1,2,3]" and comma-separated "1,2,3"
    $decoded = json_decode($raw_course_ids, true);
    if (is_array($decoded)) {
      $course_ids = array_values(array_filter(array_map('intval', $decoded)));
    } else {
      $course_ids = array_values(array_filter(array_map('intval', explode(',', $raw_course_ids))));
    }
    if (!empty($course_ids)) {
      // Verify ALL courses belong to the chosen department
      $placeholders = implode(',', array_fill(0, count($course_ids), '?'));
      $cchk = $pdo->prepare(
        "SELECT id FROM courses WHERE id IN ($placeholders) AND department_id = ?"
      );
      $cchk->execute(array_merge($course_ids, [$chosen_dept_id]));
      $valid = $cchk->fetchAll(PDO::FETCH_COLUMN);
      if (count($valid) !== count($course_ids)) {
        $_SESSION['flash'] = ['type'=>'error','msg'=>'One or more selected courses do not belong to the chosen department.'];
        header('Location: ../my_events.php'); exit;
      }
      $multi_course_ids    = $course_ids;
      $db_eligibility_type = 'dept_course';
      $allowed_course_id   = $course_ids[0]; // first for backward compat

      // Optional year level (only meaningful when courses are narrowed)
      $year_raw = trim($_POST['allowed_year_level'] ?? '');
      $valid_years = ['1st Year','2nd Year','3rd Year','4th Year','5th Year','Graduate'];
      if (in_array($year_raw, $valid_years)) {
        $allowed_year_level = $year_raw;
      }
    } else {
      // No courses — open to all courses in dept
      $db_eligibility_type = 'department';
    }
  } else {
    $db_eligibility_type = 'department';
  }
}

if (!$title || !$event_date) {
  $_SESSION['flash'] = ['type'=>'error','msg'=>'Title and date are required.'];
  header('Location: ../my_events.php'); exit;
}

if ($full_end_datetime && $full_end_datetime <= $full_datetime) {
  $_SESSION['flash'] = ['type'=>'error','msg'=>'End date/time must be after the event start date/time.'];
  header('Location: ../my_events.php'); exit;
}

if ($registration_deadline && $registration_deadline >= $event_date) {
  $_SESSION['flash'] = ['type'=>'error','msg'=>'Registration deadline must be before the event date.'];
  header('Location: ../my_events.php'); exit;
}

// ── Insert event ──────────────────────────────────────────────
$stmt = $pdo->prepare("
  INSERT INTO events
    (organizer_id, title, description, event_date, end_date, location, max_attendees,
     registration_deadline, category,
     eligibility_type, allowed_department_id, allowed_course_id, allowed_year_level,
     status, created_at)
  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())
");
$stmt->execute([
  $user_id, $title, $description, $full_datetime, $full_end_datetime, $location,
  $max_attendees, $registration_deadline, $category,
  $db_eligibility_type, $allowed_department_id, $allowed_course_id, $allowed_year_level,
  'draft'
]);
$event_id = (int)$pdo->lastInsertId();

// ── Multi-course junction rows ────────────────────────────────
// Insert into event_course_eligibility for multi-course support
if (!empty($multi_course_ids) && $event_id) {
  // Check if table exists (graceful degradation)
  $tableCheck = $pdo->query("SHOW TABLES LIKE 'event_course_eligibility'")->fetch();
  if ($tableCheck) {
    $insJunction = $pdo->prepare(
      "INSERT IGNORE INTO event_course_eligibility (event_id, course_id) VALUES (?, ?)"
    );
    foreach ($multi_course_ids as $cid) {
      $insJunction->execute([$event_id, $cid]);
    }
  }
}

// ── Banner ────────────────────────────────────────────────────
if (!empty($_FILES['banner']['name'])) {
  $banner = upload_event_banner($_FILES['banner'], $event_id);
  if ($banner['success'] && $banner['path']) {
    $pdo->prepare("UPDATE events SET banner_path = ? WHERE id = ?")
        ->execute([$banner['path'], $event_id]);
  }
}

// ── Gallery ───────────────────────────────────────────────────
if (!empty($_FILES['gallery']['name'][0])) {
  $gallery_results = upload_event_gallery($_FILES['gallery'], $event_id);
  $sort = 0;
  foreach ($gallery_results as $g) {
    if ($g['success'] && $g['path']) {
      $pdo->prepare("INSERT INTO event_gallery (event_id, file_path, sort_order) VALUES (?,?,?)")
          ->execute([$event_id, $g['path'], $sort++]);
    }
  }
}

// ── Attachments ───────────────────────────────────────────────
if (!empty($_FILES['attachments']['name'][0])) {
  $att_results = upload_event_attachments($_FILES['attachments'], $event_id);
  foreach ($att_results as $a) {
    if ($a['success'] && $a['path']) {
      $pdo->prepare("
        INSERT INTO event_attachments (event_id, file_path, original_name, file_size, mime_type)
        VALUES (?,?,?,?,?)
      ")->execute([$event_id, $a['path'], $a['original_name'], $a['size'], $a['mime']]);
    }
  }
}

$_SESSION['flash'] = ['type'=>'success','msg'=>'Event saved as Draft. Submit it for admin approval when ready.'];
header('Location: ../my_events.php'); exit;
