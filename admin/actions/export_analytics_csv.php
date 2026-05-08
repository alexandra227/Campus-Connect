<?php

session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('admin');


$total_students    = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='student' AND status='active'")->fetchColumn();
$total_organizers  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='organizer' AND status='active'")->fetchColumn();
$total_officers    = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='officer' AND status='active'")->fetchColumn();
$total_admins      = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND status='active'")->fetchColumn();
$total_suspended   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status='suspended'")->fetchColumn();
$total_users_all   = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_users_active = $total_students + $total_organizers + $total_officers + $total_admins;

$total_events     = (int)$pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
$events_pending   = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='pending'")->fetchColumn();
$events_approved  = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='approved'")->fetchColumn();
$events_ongoing   = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='ongoing'")->fetchColumn();
$events_completed = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='completed'")->fetchColumn();
$events_draft     = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='draft'")->fetchColumn();
$events_rejected  = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='rejected'")->fetchColumn();
$events_deleted   = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='deleted'")->fetchColumn();

$total_reg   = (int)$pdo->query("SELECT COUNT(*) FROM registrations WHERE approval_status='approved'")->fetchColumn();
$total_att   = (int)$pdo->query("SELECT COUNT(*) FROM attendance WHERE time_in IS NOT NULL")->fetchColumn();
$total_comp  = (int)$pdo->query("SELECT COUNT(*) FROM attendance WHERE time_in IS NOT NULL AND time_out IS NOT NULL")->fetchColumn();
$total_pend_reg = (int)$pdo->query("SELECT COUNT(*) FROM registrations WHERE approval_status='pending'")->fetchColumn();

$att_rate  = $total_reg  > 0 ? round($total_att  / $total_reg  * 100, 1) : 0;
$comp_rate = $total_att  > 0 ? round($total_comp / $total_att  * 100, 1) : 0;

$active_users   = (int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM registrations WHERE approval_status='approved'")->fetchColumn();
$inactive_users = $total_users_active - $active_users;

//   Monthly breakdown (last 12 months)  
$monthly = $pdo->query("
    SELECT
        DATE_FORMAT(e.created_at, '%Y-%m') AS ym,
        DATE_FORMAT(e.created_at, '%b %Y') AS label,
        COUNT(DISTINCT e.id) AS events_created,
        COUNT(DISTINCT CASE WHEN r.approval_status='approved' THEN r.id END) AS registrations,
        COUNT(DISTINCT CASE WHEN a.time_in IS NOT NULL THEN a.id END) AS attended
    FROM events e
    LEFT JOIN registrations r ON r.event_id = e.id AND DATE_FORMAT(r.registered_at,'%Y-%m') = DATE_FORMAT(e.created_at,'%Y-%m')
    LEFT JOIN attendance a    ON a.event_id = e.id  AND DATE_FORMAT(a.time_in,'%Y-%m') = DATE_FORMAT(e.created_at,'%Y-%m')
    WHERE e.created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY ym, label
    ORDER BY ym ASC
")->fetchAll(PDO::FETCH_ASSOC);

//   Events per department  
$byDept = $pdo->query("
    SELECT COALESCE(d.name,'University-wide') AS dept,
           COALESCE(d.code,'UW') AS code,
           COUNT(e.id) AS total_events,
           COUNT(DISTINCT CASE WHEN e.status='completed' THEN e.id END) AS completed,
           SUM(COALESCE((SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id AND r.approval_status='approved'),0)) AS total_participants
    FROM events e
    LEFT JOIN departments d ON e.department_id = d.id
    GROUP BY d.id, dept, code
    ORDER BY total_events DESC
")->fetchAll(PDO::FETCH_ASSOC);

//   Events per category  
$byCat = $pdo->query("
    SELECT COALESCE(NULLIF(category,''),'General') AS category,
           COUNT(*) AS total,
           COUNT(DISTINCT CASE WHEN status='completed' THEN id END) AS completed
    FROM events
    GROUP BY category
    ORDER BY total DESC
")->fetchAll(PDO::FETCH_ASSOC);

//   Top events by registrations  
$topEvents = $pdo->query("
    SELECT e.title, e.status, e.event_date,
           COALESCE(d.code,'UW') AS dept,
           COUNT(DISTINCT CASE WHEN r.approval_status='approved' THEN r.id END) AS participants,
           COUNT(DISTINCT CASE WHEN a.time_in IS NOT NULL THEN a.id END) AS attended,
           COUNT(DISTINCT CASE WHEN a.time_in IS NOT NULL AND a.time_out IS NOT NULL THEN a.id END) AS completed_att,
           e.max_attendees
    FROM events e
    LEFT JOIN registrations r ON r.event_id = e.id
    LEFT JOIN attendance a    ON a.event_id = e.id
    LEFT JOIN departments d   ON e.department_id = d.id
    WHERE e.status NOT IN ('deleted','rejected')
    GROUP BY e.id
    ORDER BY participants DESC
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

//   User roles breakdown  
$roleRows = $pdo->query("SELECT role, COUNT(*) AS total FROM users WHERE status='active' GROUP BY role ORDER BY total DESC")->fetchAll(PDO::FETCH_ASSOC);

//   Output  
$filename = 'CampusConnect_Admin_Analytics_' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');

$out = fopen('php://output', 'w');
fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

// Title
fputcsv($out, ['CampusConnect  Admin Analytics Report']);
fputcsv($out, ['Generated At', date('F j, Y g:i A')]);
fputcsv($out, []);

// Platform summary
fputcsv($out, ['=== PLATFORM SUMMARY ===']);
fputcsv($out, ['Metric', 'Value']);
fputcsv($out, ['Total Active Users',          $total_users_active]);
fputcsv($out, ['Suspended Users',             $total_suspended]);
fputcsv($out, ['Active Students',             $total_students]);
fputcsv($out, ['Active Organizers',           $total_organizers]);
fputcsv($out, ['Active Officers',             $total_officers]);
fputcsv($out, ['Active Admins',               $total_admins]);
fputcsv($out, ['Users with  Registration',  $active_users]);
fputcsv($out, ['Users with 0 Registrations',  max(0,$inactive_users)]);
fputcsv($out, []);
fputcsv($out, ['Total Events',                $total_events]);
fputcsv($out, ['Draft',                       $events_draft]);
fputcsv($out, ['Pending Approval',            $events_pending]);
fputcsv($out, ['Approved',                    $events_approved]);
fputcsv($out, ['Ongoing',                     $events_ongoing]);
fputcsv($out, ['Completed',                   $events_completed]);
fputcsv($out, ['Rejected',                    $events_rejected]);
fputcsv($out, ['Deleted',                     $events_deleted]);
fputcsv($out, []);
fputcsv($out, ['Total Approved Registrations', $total_reg]);
fputcsv($out, ['Pending Registrations',        $total_pend_reg]);
fputcsv($out, ['Total Attended (Timed In)',     $total_att]);
fputcsv($out, ['Total Completed (Timed Out)',   $total_comp]);
fputcsv($out, ['Overall Attendance Rate (%)',   $att_rate]);
fputcsv($out, ['Overall Completion Rate (%)',   $comp_rate]);
fputcsv($out, []);

// User roles
fputcsv($out, ['=== USERS BY ROLE ===']);
fputcsv($out, ['Role', 'Active Count']);
foreach ($roleRows as $r) {
    fputcsv($out, [ucfirst($r['role']), $r['total']]);
}
fputcsv($out, []);

// Monthly
if (!empty($monthly)) {
    fputcsv($out, ['=== MONTHLY BREAKDOWN (Last 12 Months) ===']);
    fputcsv($out, ['Month', 'Events Created', 'Registrations', 'Attended']);
    foreach ($monthly as $m) {
        fputcsv($out, [$m['label'], $m['events_created'], $m['registrations'], $m['attended']]);
    }
    fputcsv($out, []);
}

// By department
if (!empty($byDept)) {
    fputcsv($out, ['=== EVENTS BY DEPARTMENT ===']);
    fputcsv($out, ['Department', 'Code', 'Total Events', 'Completed Events', 'Total Participants']);
    foreach ($byDept as $d) {
        fputcsv($out, [$d['dept'], $d['code'], $d['total_events'], $d['completed'], $d['total_participants']]);
    }
    fputcsv($out, []);
}

// By category
if (!empty($byCat)) {
    fputcsv($out, ['=== EVENTS BY CATEGORY ===']);
    fputcsv($out, ['Category', 'Total Events', 'Completed']);
    foreach ($byCat as $c) {
        fputcsv($out, [$c['category'], $c['total'], $c['completed']]);
    }
    fputcsv($out, []);
}

// Top events
if (!empty($topEvents)) {
    fputcsv($out, ['=== TOP 20 EVENTS BY REGISTRATIONS ===']);
    fputcsv($out, ['Event Title', 'Status', 'Date', 'Department', 'Capacity',
                   'Participants', 'Attended', 'Completed', 'Attendance Rate (%)', 'Completion Rate (%)']);
    foreach ($topEvents as $e) {
        $aRate = $e['participants'] > 0 ? round($e['attended']     / $e['participants'] * 100, 1) : 0;
        $cRate = $e['attended']     > 0 ? round($e['completed_att'] / $e['attended']     * 100, 1) : 0;
        fputcsv($out, [
            $e['title'],
            ucfirst($e['status']),
            $e['event_date'] ? date('M j, Y', strtotime($e['event_date'])) : '',
            $e['dept'],
            $e['max_attendees'] ?? '',
            $e['participants'],
            $e['attended'],
            $e['completed_att'],
            $aRate,
            $cRate,
        ]);
    }
}

fclose($out);
exit;

