<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../my_events.php'); exit;
}

$user_id  = (int)$_SESSION['user_id'];
$event_id = (int)($_POST['event_id'] ?? 0);
$reason   = trim($_POST['reason'] ?? '');

if (!$event_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid event.'];
    header('Location: ../my_events.php'); exit;
}

// Check ownership, exclude already-deleted events
$stmt = $pdo->prepare("
    SELECT e.title,
           (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS reg_count
    FROM events e
    WHERE e.id = ? AND e.organizer_id = ? AND e.status != 'deleted'
");
$stmt->execute([$event_id, $user_id]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Event not found, already deleted, or access denied.'];
    header('Location: ../my_events.php'); exit;
}

$reg_count = (int)$event['reg_count'];

if ($reg_count > 0 && !$reason) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'A reason is required when students are registered.'];
    header('Location: ../my_events.php'); exit;
}

// Check if there is already a pending deletion request (prevent duplicates)
$existing = $pdo->prepare("SELECT id FROM deletion_requests WHERE event_id = ? AND status = 'pending'");
$existing->execute([$event_id]);
if ($existing->fetch()) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'A deletion request for this event is already pending admin review.'];
    header('Location: ../my_events.php'); exit;
}

if ($reg_count > 0) {
    // Requires admin approval — create deletion request
    $pdo->prepare("
        INSERT INTO deletion_requests (event_id, organizer_id, reason, status)
        VALUES (?, ?, ?, 'pending')
    ")->execute([$event_id, $user_id, $reason]);

    audit_log($pdo, $user_id, 'event.delete_requested', 'event', $event_id, $event['title'],
              "Requested deletion. Registered students: $reg_count. Reason: $reason");

    $_SESSION['flash'] = ['type'=>'success','msg'=>'Deletion request submitted. Awaiting admin approval.'];
} else {
    // No registrations — soft-delete immediately (reason stored anyway)
    $pdo->prepare("UPDATE events SET status='deleted', delete_reason=?, updated_at=NOW() WHERE id=? AND organizer_id=?")
        ->execute([$reason ?: null, $event_id, $user_id]);

    audit_log($pdo, $user_id, 'event.delete', 'event', $event_id, $event['title'],
              'No registrations — direct delete by organizer. Reason: ' . ($reason ?: 'none'));

    $_SESSION['flash'] = ['type'=>'success','msg'=>'Event deleted successfully.'];
}

header('Location: ../my_events.php'); exit;
?>
