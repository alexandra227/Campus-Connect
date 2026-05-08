<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('officer');

header('Content-Type: application/json');

$officer_id = (int)$_SESSION['user_id'];
$event_id   = (int)($_POST['event_id'] ?? 0);
$user_id    = (int)($_POST['user_id']  ?? 0);

if (!$event_id || !$user_id) {
    echo json_encode(['success'=>false,'msg'=>'Missing parameters.']); exit;
}

// Verify event belongs to officer's org
try {
    $s = $pdo->prepare("SELECT u.org_id FROM users u WHERE u.id = ?");
    $s->execute([$officer_id]);
    $r = $s->fetch(PDO::FETCH_ASSOC);
    $org_id = (int)($r['org_id'] ?? 0);

    $chk = $pdo->prepare("SELECT id FROM events WHERE id = ? AND org_id = ?");
    $chk->execute([$event_id, $org_id]);
    if (!$chk->fetch()) {
        echo json_encode(['success'=>false,'msg'=>'Unauthorized.']); exit;
    }
} catch (PDOException $e) {
    echo json_encode(['success'=>false,'msg'=>'Database error.']); exit;
}

// Check student is registered
try {
    $reg = $pdo->prepare("SELECT id FROM registrations WHERE event_id = ? AND user_id = ?");
    $reg->execute([$event_id, $user_id]);
    if (!$reg->fetch()) {
        echo json_encode(['success'=>false,'msg'=>'Student is not registered for this event.']); exit;
    }
} catch (PDOException $e) {
    echo json_encode(['success'=>false,'msg'=>'Database error.']); exit;
}

// Check if already timed in
try {
    $a = $pdo->prepare("SELECT id, time_in FROM attendance WHERE event_id = ? AND user_id = ?");
    $a->execute([$event_id, $user_id]);
    $att = $a->fetch(PDO::FETCH_ASSOC);
    if ($att && $att['time_in']) {
        echo json_encode(['success'=>false,'msg'=>'Student has already timed in.']); exit;
    }
} catch (PDOException $e) {
    echo json_encode(['success'=>false,'msg'=>'Database error.']); exit;
}

$now = date('Y-m-d H:i:s');

try {
    if ($att) {
        $pdo->prepare("UPDATE attendance SET time_in = ? WHERE event_id = ? AND user_id = ?")
            ->execute([$now, $event_id, $user_id]);
    } else {
        $pdo->prepare("INSERT INTO attendance (event_id, user_id, time_in) VALUES (?, ?, ?)")
            ->execute([$event_id, $user_id, $now]);
    }
    $formatted = (new DateTime($now))->format('g:i A');
    echo json_encode(['success'=>true,'msg'=>'Time-in recorded.','time_in'=>$formatted]);
} catch (PDOException $e) {
    echo json_encode(['success'=>false,'msg'=>'Failed to record time-in.']);
}
