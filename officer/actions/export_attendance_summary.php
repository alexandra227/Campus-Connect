<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('officer');

$officer_id = (int)$_SESSION['user_id'];

// Verify officer belongs to an org
try {
    $s = $pdo->prepare("SELECT u.org_id, o.name AS org_name FROM users u LEFT JOIN organizations o ON u.org_id = o.id WHERE u.id = ?");
    $s->execute([$officer_id]);
    $staffInfo = $s->fetch(PDO::FETCH_ASSOC);
    $org_id    = (int)($staffInfo['org_id'] ?? 0);
    $org_name  = $staffInfo['org_name'] ?? 'Organization';
} catch (PDOException $e) { $org_id = 0; $org_name = ''; }

$event_id = (int)($_GET['event_id'] ?? 0);
$format   = strtolower(trim($_GET['format'] ?? 'csv')); // 'csv' or 'summary'

if (!$org_id || !$event_id) {
    http_response_code(400); die('Invalid request.');
}

// Verify event belongs to officer's org
try {
    $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND org_id = ?");
    $stmt->execute([$event_id, $org_id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $event = null; }

if (!$event) { http_response_code(403); die('Unauthorized.'); }

// Grace period for on-time calculation
$GRACE_MINUTES  = 15;
$event_start_ts = strtotime($event['event_date']);
$late_threshold = $event_start_ts + ($GRACE_MINUTES * 60);

// Fetch all registrations with attendance data
try {
    $stmt = $pdo->prepare("
        SELECT
            u.full_name,
            u.email,
            u.student_id,
            u.year_level,
            d.code  AS dept_code,
            d.name  AS dept_name,
            a.time_in,
            a.time_out
        FROM registrations r
        JOIN users u ON r.user_id = u.id
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN attendance  a ON a.event_id = r.event_id AND a.user_id = r.user_id
        WHERE r.event_id = ?
        ORDER BY u.full_name ASC
    ");
    $stmt->execute([$event_id]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $rows = []; }

// Calculate summary stats
$total        = count($rows);
$timed_in     = 0;
$ontime_count = 0;
$late_count   = 0;
$absent_count = 0;

foreach ($rows as $r) {
    if (!empty($r['time_in'])) {
        $timed_in++;
        if (strtotime($r['time_in']) <= $late_threshold) $ontime_count++;
        else $late_count++;
    } else {
        $absent_count++;
    }
}

$attendance_rate = $total > 0 ? round($timed_in / $total * 100, 1) : 0;
$event_title_safe = preg_replace('/[^A-Za-z0-9_\-]/', '_', $event['title']);
$date_str         = date('Ymd');

// ── CSV DETAIL EXPORT ──────────────────────────────────────────────
$fname = 'attendance_summary_' . $event_title_safe . '_' . $date_str . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $fname . '"');

// Add BOM for Excel UTF-8 compatibility
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');

// ── Header block ──────────────────────────────────────────────────
fputcsv($out, ['ATTENDANCE SUMMARY REPORT']);
fputcsv($out, ['Organization', $org_name]);
fputcsv($out, ['Event',        $event['title']]);
fputcsv($out, ['Event Date',   (new DateTime($event['event_date']))->format('F d, Y \a\t g:i A')]);
fputcsv($out, ['Location',     $event['location'] ?? '—']);
fputcsv($out, ['Generated',    date('F d, Y \a\t g:i A')]);
fputcsv($out, []); // blank row

// ── Summary stats block ───────────────────────────────────────────
fputcsv($out, ['── SUMMARY ──']);
fputcsv($out, ['Total Registered',  $total]);
fputcsv($out, ['Total Attended',    $timed_in]);
fputcsv($out, ['Attendance Rate',   $attendance_rate . '%']);
fputcsv($out, ['On-Time',           $ontime_count]);
fputcsv($out, ['Late',              $late_count]);
fputcsv($out, ['Absent',            $absent_count]);
fputcsv($out, []); // blank row

// ── Detail table ──────────────────────────────────────────────────
fputcsv($out, ['── ATTENDANCE DETAIL ──']);
fputcsv($out, [
    '#',
    'Full Name',
    'Student ID',
    'Year Level',
    'Department Code',
    'Department Name',
    'Time In',
    'Time Out',
    'Arrival Status',
    'Attendance Status',
]);

$i = 1;
foreach ($rows as $r) {
    $has_in  = !empty($r['time_in']);
    $has_out = !empty($r['time_out']);

    if ($has_in) {
        $arrival = (strtotime($r['time_in']) <= $late_threshold) ? 'On-Time' : 'Late';
        $status  = $has_out ? 'Present (Timed Out)' : 'Present';
    } else {
        $arrival = '—';
        $status  = 'Absent';
    }

    fputcsv($out, [
        $i++,
        $r['full_name'],
        $r['student_id']  ?? '',
        $r['year_level']  ?? '',
        $r['dept_code']   ?? '',
        $r['dept_name']   ?? '',
        $has_in  ? (new DateTime($r['time_in']))->format('g:i A')  : '—',
        $has_out ? (new DateTime($r['time_out']))->format('g:i A') : '—',
        $arrival,
        $status,
    ]);
}

fclose($out);
