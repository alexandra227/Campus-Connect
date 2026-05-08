<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('officer');

header('Content-Type: application/json');

$officer_id = (int)$_SESSION['user_id'];
$event_id   = (int)($_GET['event_id'] ?? 0);

if (!$event_id) {
    echo json_encode(['success'=>false,'msg'=>'Missing event_id.']); exit;
}

// Verify event belongs to officer's org
try {
    $s = $pdo->prepare("SELECT u.org_id FROM users u WHERE u.id = ?");
    $s->execute([$officer_id]);
    $org_id = (int)($s->fetchColumn() ?? 0);

    $chk = $pdo->prepare("SELECT id FROM events WHERE id = ? AND org_id = ?");
    $chk->execute([$event_id, $org_id]);
    if (!$chk->fetch()) {
        echo json_encode(['success'=>false,'msg'=>'Unauthorized.']); exit;
    }
} catch (PDOException $e) {
    echo json_encode(['success'=>false,'msg'=>'Database error.']); exit;
}

// Fetch event start for late threshold
try {
    $ev = $pdo->prepare("SELECT event_date FROM events WHERE id = ?");
    $ev->execute([$event_id]);
    $event_row = $ev->fetch(PDO::FETCH_ASSOC);
    $event_start_ts = $event_row ? strtotime($event_row['event_date']) : 0;
    $late_threshold = $event_start_ts + 15 * 60;
} catch (PDOException $e) {
    $late_threshold = 0;
}

// Fetch attendance rows
try {
    $stmt = $pdo->prepare("
        SELECT a.user_id, a.time_in, a.time_out
        FROM attendance a
        WHERE a.event_id = ?
    ");
    $stmt->execute([$event_id]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo json_encode(['success'=>false,'msg'=>'Database error.']); exit;
}

// Count total registered
try {
    $tot = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ?");
    $tot->execute([$event_id]);
    $total = (int)$tot->fetchColumn();
} catch (PDOException $e) { $total = 0; }

$timed_in = 0;
$ontime   = 0;
$late     = 0;
$formatted_rows = [];

foreach ($rows as $row) {
    $hasTin = !empty($row['time_in']);
    if ($hasTin) {
        $timed_in++;
        $ts = strtotime($row['time_in']);
        if ($late_threshold > 0 && $ts <= $late_threshold) $ontime++;
        else $late++;
    }
    $formatted_rows[] = [
        'user_id'  => $row['user_id'],
        'time_in'  => $hasTin ? (new DateTime($row['time_in']))->format('g:i A') : null,
        'time_out' => !empty($row['time_out']) ? (new DateTime($row['time_out']))->format('g:i A') : null,
        'arrival'  => $hasTin ? (($late_threshold > 0 && strtotime($row['time_in']) <= $late_threshold) ? 'ontime' : 'late') : null,
    ];
}

echo json_encode([
    'success'  => true,
    'timed_in' => $timed_in,
    'absent'   => $total - $timed_in,
    'ontime'   => $ontime,
    'late'     => $late,
    'rows'     => $formatted_rows,
]);
