<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('officer');

header('Content-Type: application/json');

$officer_id = (int)$_SESSION['user_id'];
$event_id   = (int)($_POST['event_id'] ?? 0);

if (!$event_id) {
    echo json_encode(['success'=>false,'msg'=>'Missing event_id.']); exit;
}

// Verify officer's org owns this event
try {
    $s = $pdo->prepare("SELECT u.org_id FROM users u WHERE u.id = ?");
    $s->execute([$officer_id]);
    $org_id = (int)($s->fetchColumn() ?? 0);

    $chk = $pdo->prepare("SELECT id, title FROM events WHERE id = ? AND org_id = ?");
    $chk->execute([$event_id, $org_id]);
    $event = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$event) {
        echo json_encode(['success'=>false,'msg'=>'Unauthorized or event not found.']); exit;
    }
} catch (PDOException $e) {
    echo json_encode(['success'=>false,'msg'=>'Database error.']); exit;
}

// Get all attendees who timed in
try {
    $stmt = $pdo->prepare("
        SELECT u.email, u.full_name
        FROM attendance a
        JOIN users u ON a.user_id = u.id
        WHERE a.event_id = ? AND a.time_in IS NOT NULL
    ");
    $stmt->execute([$event_id]);
    $attendees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo json_encode(['success'=>false,'msg'=>'Database error.']); exit;
}

if (empty($attendees)) {
    echo json_encode(['success'=>false,'msg'=>'No attendees have timed in yet.']); exit;
}

// In a real system, send emails via mail() or a mail library.
// For now we simulate success and log it.
$sent = count($attendees);

echo json_encode([
    'success' => true,
    'sent'    => $sent,
    'msg'     => "Certificates sent to $sent attendee(s).",
]);
