<?php
/**
 * student/actions/toggle_join.php
 *
 * Registers or un-registers the logged-in student for an event.
 * Enforces eligibility rules (open / department / course / specific).
 *
 * POST params:  event_id (int)
 * JSON response: { success: bool, joined: bool|null, msg: string }
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';

header('Content-Type: application/json');

// ── Auth ────────────────────────────────────────────────────
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    echo json_encode(['success' => false, 'joined' => null, 'msg' => 'Not logged in or not a student.']);
    exit;
}

$user_id  = (int)$_SESSION['user_id'];
$event_id = (int)($_POST['event_id'] ?? 0);

if (!$event_id) {
    echo json_encode(['success' => false, 'joined' => null, 'msg' => 'Invalid event.']);
    exit;
}

try {
    // ── Fetch event with eligibility fields ─────────────────
    $stmt = $pdo->prepare("
        SELECT e.*,
               d.name AS allowed_dept_name, d.code AS allowed_dept_code,
               c.name AS allowed_course_name, c.code AS allowed_course_code
        FROM events e
        LEFT JOIN departments d ON e.allowed_department_id = d.id
        LEFT JOIN courses     c ON e.allowed_course_id     = c.id
        WHERE e.id = ? AND e.status = 'approved'
    ");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        echo json_encode(['success' => false, 'joined' => null, 'msg' => 'Event not found or not approved.']);
        exit;
    }

    // ── Fetch student profile ───────────────────────────────
    $uStmt = $pdo->prepare("SELECT department_id, course_id, year_level FROM users WHERE id = ?");
    $uStmt->execute([$user_id]);
    $student = $uStmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        echo json_encode(['success' => false, 'joined' => null, 'msg' => 'Student profile not found.']);
        exit;
    }

    // ── Eligibility check ───────────────────────────────────
    $eligType = $event['eligibility_type'] ?? 'open';

    if ($eligType === 'department') {
        if ((int)$student['department_id'] !== (int)$event['allowed_department_id']) {
            $deptName = htmlspecialchars($event['allowed_dept_name'] ?? 'a specific department');
            $deptCode = htmlspecialchars($event['allowed_dept_code'] ?? '');
            echo json_encode([
                'success' => false,
                'joined'  => null,
                'msg'     => "This event is for {$deptCode} ({$deptName}) students only.",
            ]);
            exit;
        }
        // Year level restriction within department
        if (!empty($event['allowed_year_level'])) {
            if ($student['year_level'] !== $event['allowed_year_level']) {
                $yr = htmlspecialchars($event['allowed_year_level']);
                $dc = htmlspecialchars($event['allowed_dept_code'] ?? '');
                echo json_encode([
                    'success' => false,
                    'joined'  => null,
                    'msg'     => "This event is for {$dc} {$yr} students only.",
                ]);
                exit;
            }
        }

    } elseif ($eligType === 'dept_course') {
        // Must be in the right department first
        if ((int)$student['department_id'] !== (int)$event['allowed_department_id']) {
            $deptCode = htmlspecialchars($event['allowed_dept_code'] ?? 'a specific department');
            echo json_encode([
                'success' => false,
                'joined'  => null,
                'msg'     => "This event is restricted to {$deptCode} students only.",
            ]);
            exit;
        }
        // Then check course — query junction table for multi-course support
        $jStmt = $pdo->prepare("SELECT COUNT(*) FROM event_course_eligibility WHERE event_id = ?");
        $jStmt->execute([$event_id]);
        $hasCourseRows = (int)$jStmt->fetchColumn() > 0;

        if ($hasCourseRows) {
            // Multi-course: check if student's course is in the list
            $inCourse = $pdo->prepare(
                "SELECT COUNT(*) FROM event_course_eligibility WHERE event_id = ? AND course_id = ?"
            );
            $inCourse->execute([$event_id, $student['course_id']]);
            if ((int)$inCourse->fetchColumn() === 0) {
                // Build course list for message
                $cListStmt = $pdo->prepare(
                    "SELECT c.code FROM event_course_eligibility ece
                     JOIN courses c ON ece.course_id = c.id WHERE ece.event_id = ?"
                );
                $cListStmt->execute([$event_id]);
                $codes = implode(', ', $cListStmt->fetchAll(PDO::FETCH_COLUMN));
                echo json_encode([
                    'success' => false,
                    'joined'  => null,
                    'msg'     => "This event is restricted to students enrolled in: {$codes}.",
                ]);
                exit;
            }
        } elseif (!empty($event['allowed_course_id'])) {
            // Fallback: single course check via allowed_course_id column
            if ((int)$student['course_id'] !== (int)$event['allowed_course_id']) {
                $courseCode = htmlspecialchars($event['allowed_course_code'] ?? 'a specific course');
                echo json_encode([
                    'success' => false,
                    'joined'  => null,
                    'msg'     => "This event is restricted to {$courseCode} students only.",
                ]);
                exit;
            }
        }
        // Year level restriction within dept_course
        if (!empty($event['allowed_year_level'])) {
            if ($student['year_level'] !== $event['allowed_year_level']) {
                $yr = htmlspecialchars($event['allowed_year_level']);
                echo json_encode([
                    'success' => false,
                    'joined'  => null,
                    'msg'     => "This event is for {$yr} students only.",
                ]);
                exit;
            }
        }

    } elseif ($eligType === 'course') {
        if ((int)$student['course_id'] !== (int)$event['allowed_course_id']) {
            $courseName = htmlspecialchars($event['allowed_course_name'] ?? 'a specific course');
            $courseCode = htmlspecialchars($event['allowed_course_code'] ?? '');
            echo json_encode([
                'success' => false,
                'joined'  => null,
                'msg'     => "This event is for {$courseCode} ({$courseName}) students only.",
            ]);
            exit;
        }

    } elseif ($eligType === 'specific') {
        $courseOk = ((int)$student['course_id'] === (int)$event['allowed_course_id']);
        $yearOk   = ($student['year_level']     === $event['allowed_year_level']);

        if (!$courseOk || !$yearOk) {
            $courseCode = htmlspecialchars($event['allowed_course_code'] ?? '?');
            $yearLevel  = htmlspecialchars($event['allowed_year_level']  ?? '?');
            $deptCode   = htmlspecialchars($event['allowed_dept_code']   ?? '');
            $suffix     = $deptCode ? " from {$deptCode}" : '';
            echo json_encode([
                'success' => false,
                'joined'  => null,
                'msg'     => "This event is for {$courseCode} {$yearLevel} students{$suffix} only.",
            ]);
            exit;
        }
    }
    // 'open' → no restriction, fall through

    // ── Registration deadline check ─────────────────────────
    if (!empty($event['registration_deadline'])) {
        if (time() > strtotime($event['registration_deadline'] . ' 23:59:59')) {
            echo json_encode(['success' => false, 'joined' => null, 'msg' => 'Registration deadline has passed.']);
            exit;
        }
    }

    // ── Already registered? → un-register ──────────────────
    $check = $pdo->prepare("SELECT id FROM registrations WHERE user_id = ? AND event_id = ?");
    $check->execute([$user_id, $event_id]);
    if ($check->fetch()) {
        $pdo->prepare("DELETE FROM registrations WHERE user_id = ? AND event_id = ?")
            ->execute([$user_id, $event_id]);
        echo json_encode(['success' => true, 'joined' => false, 'msg' => 'Registration cancelled.']);
        exit;
    }

    // ── Capacity check ──────────────────────────────────────
    $maxSlots = max(1, (int)($event['max_attendees'] ?? $event['capacity'] ?? 100));
    $cntStmt  = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ?");
    $cntStmt->execute([$event_id]);
    if ((int)$cntStmt->fetchColumn() >= $maxSlots) {
        echo json_encode(['success' => false, 'joined' => null, 'msg' => 'This event is already full.']);
        exit;
    }

    // ── Register ────────────────────────────────────────────
    $pdo->prepare("INSERT IGNORE INTO registrations (user_id, event_id) VALUES (?, ?)")
        ->execute([$user_id, $event_id]);

    echo json_encode(['success' => true, 'joined' => true, 'msg' => 'Successfully registered for this event!']);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'joined' => null, 'msg' => 'Database error. Please try again.']);
}
