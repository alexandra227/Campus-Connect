<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

$user_id  = $_SESSION['user_id'];
$event_id = (int)($_GET['id'] ?? 0);

if (!$event_id) {
    header('Location: ../my_events.php'); exit;
}

// Verify ownership AND event is not already deleted
$stmt = $pdo->prepare("SELECT id, title, status FROM events WHERE id = ? AND organizer_id = ?");
$stmt->execute([$event_id, $user_id]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Event not found or access denied.'];
    header('Location: ../my_events.php'); exit;
}

if ($event['status'] === 'deleted') {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Event is already deleted.'];
    header('Location: ../my_events.php'); exit;
}

// Check if students are registered — if yes, require a reason via delete_event_with_reason.php
$reg_count = (int)$pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ?")
    ->execute([$event_id]) ? $pdo->query("SELECT COUNT(*) FROM registrations WHERE event_id = $event_id")->fetchColumn() : 0;

if ($reg_count > 0) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'This event has registered students. Use the deletion request form to provide a reason.'];
    header('Location: ../my_events.php'); exit;
}

// No registrations — soft-delete immediately
$pdo->prepare("UPDATE events SET status='deleted', delete_reason=NULL, updated_at=NOW() WHERE id=?")->execute([$event_id]);

audit_log($pdo, (int)$user_id, 'event.delete', 'event', $event_id, $event['title'], 'No registrations — direct delete by organizer');

$_SESSION['flash'] = ['type'=>'success','msg'=>'Event deleted successfully.'];
header('Location: ../my_events.php'); exit;
