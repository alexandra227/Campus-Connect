<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../all_requests.php'); exit;
}

$admin_id   = (int)$_SESSION['user_id'];
$request_id = (int)($_POST['request_id'] ?? 0);

if (!$request_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid request.'];
    header('Location: ../all_requests.php'); exit;
}

// Fetch request details for audit and officer notification
$stmt = $pdo->prepare("
    SELECT dr.organizer_id, dr.officer_id, dr.reason, e.id AS event_id, e.title AS event_title
    FROM deletion_requests dr
    JOIN events e ON dr.event_id = e.id
    WHERE dr.id = ? AND dr.status = 'pending'
");
$stmt->execute([$request_id]);
$req = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$req) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Request not found or already processed.'];
    header('Location: ../all_requests.php'); exit;
}

// Mark rejected — record which admin rejected it
$pdo->prepare("UPDATE deletion_requests SET status='rejected', resolved_at=NOW(), approved_by=? WHERE id=?")
    ->execute([$admin_id, $request_id]);

// Notify organizer via in-app notification
$notif = "Your deletion request for \"{$req['event_title']}\" was rejected by admin. The event remains active.";
$pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
    ->execute([$req['organizer_id'], $notif]);

// Also notify officer if this was an officer-initiated request
if (!empty($req['officer_id'])) {
    $officerNotif = "Your deletion request for \"{$req['event_title']}\" was rejected by admin. The event remains active.";
    $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
        ->execute([$req['officer_id'], $officerNotif]);
}

// Audit log
audit_log($pdo, $admin_id, 'event.delete_rejected', 'event', $req['event_id'],
          $req['event_title'], "Deletion request #$request_id rejected. Organizer notified.");

$_SESSION['flash'] = ['type'=>'success','msg'=>"Deletion request for \"{$req['event_title']}\" rejected. Organizer has been notified."];
header('Location: ../all_requests.php'); exit;
?>
