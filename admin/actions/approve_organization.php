<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

$admin_id  = (int)$_SESSION['user_id'];
$action    = trim($_POST['action']        ?? '');
$org_id    = (int)($_POST['org_id']      ?? 0);
$reason    = trim($_POST['reject_reason'] ?? '');

if (!$org_id || !in_array($action, ['approve', 'reject'])) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid request.'];
    header('Location: ../all_requests.php'); exit;
}

try {
    $orgStmt = $pdo->prepare("SELECT * FROM organizations WHERE id = ? AND status = 'pending'");
    $orgStmt->execute([$org_id]);
    $org = $orgStmt->fetch(PDO::FETCH_ASSOC);
    if (!$org) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Organization not found or already reviewed.'];
        header('Location: ../all_requests.php'); exit;
    }
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error.'];
    header('Location: ../all_requests.php'); exit;
}

if ($action === 'approve') {
    try {
        $upd = $pdo->prepare("
            UPDATE organizations
            SET status = 'approved', approved_by = ?, approved_at = NOW(), reject_reason = NULL
            WHERE id = ?
        ");
        $upd->execute([$admin_id, $org_id]);

        audit_log($pdo, $admin_id, 'org.approve', 'organization', $org_id, $org['name'],
            "Approved organization request from user #{$org['requested_by']}");

        $_SESSION['flash'] = ['type' => 'success', 'msg' => "Organization \"{$org['name']}\" has been approved."];

    } catch (PDOException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to approve organization.'];
    }

} elseif ($action === 'reject') {
    if (!$reason) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'A rejection reason is required.'];
        header('Location: ../all_requests.php'); exit;
    }
    try {
        $upd = $pdo->prepare("
            UPDATE organizations
            SET status = 'rejected', approved_by = ?, approved_at = NOW(), reject_reason = ?
            WHERE id = ?
        ");
        $upd->execute([$admin_id, $reason, $org_id]);

        audit_log($pdo, $admin_id, 'org.reject', 'organization', $org_id, $org['name'],
            "Rejected. Reason: $reason");

        $_SESSION['flash'] = ['type' => 'success', 'msg' => "Organization \"{$org['name']}\" has been rejected."];

    } catch (PDOException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to reject organization.'];
    }
}

header('Location: ../all_requests.php'); exit;
