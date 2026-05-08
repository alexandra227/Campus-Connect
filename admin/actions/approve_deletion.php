<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../all_requests.php'); exit;
}

$admin_id = (int)$_SESSION['user_id'];
$event_id = (int)($_POST['event_id'] ?? 0);

if (!$event_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid request.'];
    header('Location: ../all_requests.php'); exit;
}

// Get pending request details
$stmt = $pdo->prepare("
    SELECT r.id AS req_id, r.reason, r.requested_by_role, r.officer_id, r.organizer_id,
           e.title, e.status AS event_status
    FROM deletion_requests r
    JOIN events e ON r.event_id = e.id
    WHERE r.event_id = ? AND r.status = 'pending'
");
$stmt->execute([$event_id]);
$request = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$request) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'No pending deletion request found for this event.'];
    header('Location: ../all_requests.php'); exit;
}

if ($request['event_status'] === 'deleted') {
    $pdo->prepare("UPDATE deletion_requests SET status='approved', resolved_at=NOW() WHERE id=?")
        ->execute([$request['req_id']]);
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Event was already deleted. Request closed.'];
    header('Location: ../all_requests.php'); exit;
}

// Mark request approved — record which admin approved it
$pdo->prepare("UPDATE deletion_requests SET status='approved', resolved_at=NOW(), approved_by=? WHERE id=?")
    ->execute([$admin_id, $request['req_id']]);

// Soft-delete the event
$pdo->prepare("UPDATE events SET status='deleted', updated_at=NOW() WHERE id=?")
    ->execute([$event_id]);

// Notify registered students
$students_stmt = $pdo->prepare("
    SELECT DISTINCT u.email, u.email AS email_addr, u.full_name, u.id AS user_id
    FROM registrations r
    JOIN users u ON r.user_id = u.id
    WHERE r.event_id = ?
");
$students_stmt->execute([$event_id]);
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($students as $s) {
    $subject = 'Event Cancelled: ' . $request['title'];
    $body    = "Hi {$s['full_name']},\n\nThe event \"{$request['title']}\" you registered for has been cancelled.\n\nReason: {$request['reason']}\n\nThank you for your understanding.\nCampusConnect Admin";
    // mail($s['email_addr'], $subject, $body); // Uncomment when mail is configured
    // In-app notification for students
    $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
        ->execute([$s['user_id'], "\u26a0\ufe0f The event \"{$request['title']}\" you registered for has been cancelled." . ($request['reason'] ? " Reason: {$request['reason']}" : "")]);
}

// Notify the officer who requested (if officer request)
if ($request['requested_by_role'] === 'officer' && $request['officer_id']) {
    $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
        ->execute([$request['officer_id'], "Your deletion request for \"{$request['title']}\" has been approved by admin. The event has been deleted."]);
}

// Notify organizer
if ($request['organizer_id']) {
    $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
        ->execute([$request['organizer_id'], "Admin approved the deletion of \"{$request['title']}\". " . count($students) . " student(s) notified."]);
}

// Audit entry
audit_log($pdo, $admin_id, 'event.delete_approved', 'event', $event_id, $request['title'],
          "Admin approved deletion request. Role: {$request['requested_by_role']}. Notified " . count($students) . " student(s). Reason: " . $request['reason']);

$_SESSION['flash'] = ['type'=>'success','msg'=>'Deletion approved. Event soft-deleted. ' . count($students) . ' student(s) notified.'];
header('Location: ../all_requests.php'); exit;
?>
