<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../media_helper.php';
require_login('organizer');

$user_id = (int)$_SESSION['user_id'];
$org_id  = (int)($_POST['org_id'] ?? 0);

if (!$org_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid organization.'];
    header('Location: ../org_profile.php'); exit;
}

// Verify the organizer owns or is linked to this org
$chk = $pdo->prepare("
    SELECT o.id FROM organizations o
    WHERE o.id = ?
      AND (o.requested_by = ? OR EXISTS (
          SELECT 1 FROM users u WHERE u.id = ? AND u.org_id = o.id
      ))
    LIMIT 1
");
$chk->execute([$org_id, $user_id, $user_id]);
if (!$chk->fetch()) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Access denied.'];
    header('Location: ../org_profile.php'); exit;
}

if (empty($_FILES['org_banner']['name'])) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'No banner file selected.'];
    header('Location: ../org_profile.php'); exit;
}

$result = upload_org_banner($_FILES['org_banner'], $org_id);

if (!$result['success']) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => $result['msg']];
    header('Location: ../org_profile.php'); exit;
}

$pdo->prepare("UPDATE organizations SET banner_path = ? WHERE id = ?")
    ->execute([$result['path'], $org_id]);

$_SESSION['flash'] = ['type' => 'success', 'msg' => 'Organization banner updated successfully.'];
header('Location: ../org_profile.php'); exit;
