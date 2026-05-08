<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('officer');

$officer_id = (int)$_SESSION['user_id'];

// Verify staff belongs to this org
try {
    $s = $pdo->prepare("SELECT org_id FROM users WHERE id = ?");
    $s->execute([$officer_id]);
    $row    = $s->fetch(PDO::FETCH_ASSOC);
    $org_id = (int)($row['org_id'] ?? 0);
} catch (PDOException $e) { $org_id = 0; }

$req_org  = (int)($_GET['org_id']   ?? 0);
$event_id = (int)($_GET['event_id'] ?? 0);

if (!$org_id || $req_org !== $org_id) {
    http_response_code(403); die('Unauthorized');
}

$where  = "WHERE e.org_id = ?";
$params = [$org_id];
if ($event_id) { $where .= " AND e.id = ?"; $params[] = $event_id; }

try {
    $stmt = $pdo->prepare("
        SELECT u.full_name, u.email, u.student_id, u.year_level,
               d.code AS dept_code, d.name AS dept_name,
               e.title AS event_title, e.event_date,
               r.registered_at, r.approval_status,
               a.time_in, a.time_out
        FROM registrations r
        JOIN users  u ON r.user_id  = u.id
        JOIN events e ON r.event_id = e.id
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN attendance  a ON a.event_id = r.event_id AND a.user_id = r.user_id
        $where
        ORDER BY e.event_date DESC, u.full_name ASC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $rows = []; }

$fname = 'registrations_' . ($event_id ?: 'all') . '_' . date('Ymd') . '.csv';

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $fname . '"');

$out = fopen('php://output', 'w');
fputcsv($out, ['Full Name','Email','Student ID','Year Level','Department','Event','Event Date','Registered At','Time In','Time Out','Attended']);

foreach ($rows as $r) {
    fputcsv($out, [
        $r['full_name'],
        $r['email'],
        $r['student_id'] ?? '',
        $r['year_level'] ?? '',
        $r['dept_code'] ?? '',
        $r['event_title'],
        (new DateTime($r['event_date']))->format('Y-m-d H:i'),
        (new DateTime($r['registered_at']))->format('Y-m-d H:i'),
        $r['time_in']  ? (new DateTime($r['time_in']))->format('H:i') : '',
        $r['time_out'] ? (new DateTime($r['time_out']))->format('H:i') : '',
        $r['time_in']  ? 'Yes' : 'No',
    ]);
}
fclose($out);
