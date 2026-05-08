<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'msg' => 'Not logged in']);
    exit;
}

$user_id = $_SESSION['user_id'];
$cat     = $_GET['cat']   ?? 'all';
$limit   = (int)($_GET['limit'] ?? 20);

// Load student profile for eligibility checks
$student         = get_user($pdo, $user_id);
$studentDeptId   = (int)($student['department_id'] ?? 0);
$studentCourseId = (int)($student['course_id']     ?? 0);
$studentYearLevel= $student['year_level'] ?? '';

try {
    $where  = "e.status = 'approved' AND e.event_date > NOW()";
    $params = [];

    if ($cat !== 'all') {
        $catConditions = [
            'academic' => "e.category LIKE '%academic%' OR e.category LIKE '%seminar%' OR e.category LIKE '%research%' OR e.category LIKE '%forum%' OR e.category LIKE '%workshop%' OR e.category LIKE '%review%'",
            'social'   => "e.category LIKE '%social%' OR e.category LIKE '%cultural%' OR e.category LIKE '%music%' OR e.category LIKE '%night%'",
            'sports'   => "e.category LIKE '%sport%' OR e.category LIKE '%athletic%' OR e.category LIKE '%intramural%' OR e.category LIKE '%game%'",
            'org'      => "e.category LIKE '%org%' OR e.category LIKE '%organization%'"
        ];
        if (isset($catConditions[$cat])) {
            $where .= " AND (" . $catConditions[$cat] . ")";
        }
    }

    $stmt = $pdo->prepare("
        SELECT e.*,
               u.full_name   AS organizer_name,
               o.name        AS org_name,
               o.acronym     AS org_acronym,
               ad.code       AS allowed_dept_code,
               ad.name       AS allowed_dept_name,
               ac.code       AS allowed_course_code,
               ac.name       AS allowed_course_name,
               (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS attendee_count,
               EXISTS(SELECT 1 FROM registrations r WHERE r.event_id=e.id AND r.user_id=?) AS is_joined,
               EXISTS(SELECT 1 FROM saved_events  s WHERE s.event_id=e.id AND s.user_id=?) AS is_saved
        FROM events e
        LEFT JOIN users         u  ON e.organizer_id          = u.id
        LEFT JOIN organizations o  ON e.org_id                = o.id
        LEFT JOIN departments   ad ON e.allowed_department_id = ad.id
        LEFT JOIN courses       ac ON e.allowed_course_id     = ac.id
        WHERE $where
        ORDER BY e.event_date ASC
        LIMIT ?
    ");
    $stmt->execute(array_merge([$user_id, $user_id], [$limit]));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Compute eligibility for each event
    foreach ($rows as &$ev) {
        $eligType      = $ev['eligibility_type'] ?? 'open';
        $eligible      = true;
        $restrictLabel = '';

        if ($eligType === 'department') {
            $eligible      = ((int)$ev['allowed_department_id'] === $studentDeptId);
            $restrictLabel = $ev['allowed_dept_code'] ?? $ev['allowed_dept_name'] ?? 'specific dept';
        } elseif ($eligType === 'course') {
            $eligible      = ((int)$ev['allowed_course_id'] === $studentCourseId);
            $restrictLabel = $ev['allowed_course_code'] ?? 'specific course';
        } elseif ($eligType === 'dept_course') {
            $dOk           = ((int)$ev['allowed_department_id'] === $studentDeptId);
            $cOk           = ((int)$ev['allowed_course_id']     === $studentCourseId);
            $eligible      = $dOk && $cOk;
            $restrictLabel = ($ev['allowed_dept_code'] ?? '?') . ' – ' . ($ev['allowed_course_code'] ?? '?');
        } elseif ($eligType === 'specific') {
            $cOk           = ((int)$ev['allowed_course_id'] === $studentCourseId);
            $yOk           = ($ev['allowed_year_level']     === $studentYearLevel);
            $eligible      = $cOk && $yOk;
            $restrictLabel = ($ev['allowed_course_code'] ?? '?') . ' ' . ($ev['allowed_year_level'] ?? '');
        }

        $deadlinePassed = !empty($ev['registration_deadline'])
            && strtotime($ev['registration_deadline'] . ' 23:59:59') < time();
        $isFull = (int)$ev['attendee_count'] >= max(1, (int)($ev['max_attendees'] ?? 100));

        $ev['eligibility_ok']  = $eligible;
        $ev['can_register']    = $eligible && !$deadlinePassed && !$isFull;
        $ev['is_restricted']   = !$eligible;
        $ev['restrict_label']  = $restrictLabel;
        $ev['deadline_passed'] = $deadlinePassed;
        $ev['is_full']         = $isFull;
    }
    unset($ev);

    // Resolve banner_path to an absolute URL for the browser
    foreach ($rows as &$evRow) {
        if (!empty($evRow['banner_path'])) {
            $p = $evRow['banner_path'];
            if ($p[0] !== '/') {
                $docRoot  = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
                $appDir   = rtrim(dirname(dirname(__DIR__)), '/\\');
                $relative = str_replace('\\', '/', str_replace($docRoot, '', $appDir));
                $evRow['banner_path'] = $relative . '/' . ltrim($p, '/');
            }
        }
    }
    unset($evRow);

    echo json_encode([
        'success'  => true,
        'events'   => $rows,
        'category' => $cat,
        'count'    => count($rows)
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'msg' => 'Database error']);
}
?>
