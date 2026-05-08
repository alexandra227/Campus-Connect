<?php
/**
 * admin/actions/approve_org_deletion.php
 *
 * Admin approves an organization deletion request.
 * Sets org status to 'deleted' (soft-delete) and notifies the requester.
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

if (!$request_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid request.'];
    header('Location: ../all_requests.php#org-deletions'); exit;
}

// Fetch the pending request
$stmt = $pdo->prepare("
    SELECT odr.id, odr.org_id, odr.requested_by, odr.reason, odr.status,
           o.name AS org_name, o.acronym AS org_acronym,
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

// Approve the request
$pdo->prepare("
    UPDATE org_deletion_requests
    SET status='approved', resolved_at=NOW(), resolved_by=?
    WHERE id=?
")->execute([$admin_id, $request_id]);

// Soft-delete the organization
$pdo->prepare("UPDATE organizations SET status='rejected' WHERE id=?")->execute([$req['org_id']]);

// Notify the requester
if ($req['requested_by']) {
    $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
        ->execute([
            $req['requested_by'],
            "Admin approved the deletion of organization \"{$req['org_name']}\". The organization has been removed."
        ]);
}

// Audit log
audit_log($pdo, $admin_id, 'org.delete_approved', 'organization', $req['org_id'],
    $req['org_name'], "Admin approved org deletion request #{$request_id}. Reason: {$req['reason']}");

$_SESSION['flash'] = ['type'=>'success','msg'=>"Organization \"{$req['org_name']}\" deletion approved and removed."];
header('Location: ../all_requests.php#org-deletions'); exit;
?>
