<?php
/**
 * admin/actions/reject_org_deletion.php
 *
 * Admin rejects an organization deletion request.
 * Organization remains active; requester is notified.
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../all_requests.php#org-deletions'); exit;
}

$admin_id   = (int)$_SESSION['user_id'];
$request_id = (int)($_POST['request_id'] ?? 0);
$reason     = trim($_POST['reject_reason'] ?? '');

if (!$request_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid request.'];
    header('Location: ../all_requests.php#org-deletions'); exit;
}

// Fetch the pending request
$stmt = $pdo->prepare("
    SELECT odr.id, odr.org_id, odr.requested_by, odr.reason,
           o.name AS org_name,
           u.full_name AS requester_name
    FROM org_deletion_requests odr
    JOIN organizations o ON odr.org_id = o.id
    LEFT JOIN users u ON odr.requested_by = u.id
    WHERE odr.id = ? AND odr.status = 'pending'
");
$stmt->execute([$request_id]);
$req = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$req) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Request not found or already processed.'];
    header('Location: ../all_requests.php#org-deletions'); exit;
}

// Mark rejected
$pdo->prepare("
    UPDATE org_deletion_requests
    SET status='rejected', reject_reason=?, resolved_at=NOW(), resolved_by=?
    WHERE id=?
")->execute([$reason ?: null, $admin_id, $request_id]);

// Notify the requester
if ($req['requested_by']) {
    $notif = "Your deletion request for organization \"{$req['org_name']}\" was rejected by admin. The organization remains active.";
    if ($reason) $notif .= " Reason: $reason";
    $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
        ->execute([$req['requested_by'], $notif]);
}

// Audit log
audit_log($pdo, $admin_id, 'org.delete_rejected', 'organization', $req['org_id'],
    $req['org_name'], "Admin rejected org deletion request #{$request_id}." . ($reason ? " Reason: $reason" : ''));

$_SESSION['flash'] = ['type'=>'success','msg'=>"Deletion request for \"{$req['org_name']}\" rejected. Requester notified."];
header('Location: ../all_requests.php#org-deletions'); exit;
?>
