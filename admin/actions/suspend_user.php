<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../all_requests.php'); exit;
}

$admin_id  = (int)$_SESSION['user_id'];
$user_id   = (int)($_POST['user_id'] ?? 0);
$new_status = $_POST['new_status'] ?? ''; // 'suspended' or 'active'
$reason    = trim($_POST['reason'] ?? '');

if (!$user_id || !in_array($new_status, ['active','suspended'])) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid request.'];
    header('Location: ../all_requests.php'); exit;
}
if ($user_id === $admin_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'You cannot suspend your own account.'];
    header('Location: ../all_requests.php'); exit;
}

// Fetch target user label
$s = $pdo->prepare("SELECT full_name, email FROM users WHERE id = ?");
$s->execute([$user_id]);
$target = $s->fetch(PDO::FETCH_ASSOC);
if (!$target) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'User not found.'];
    header('Location: ../all_requests.php'); exit;
}

if ($new_status === 'suspended') {
    $pdo->prepare("UPDATE users SET status='suspended', suspended_reason=?, suspended_at=NOW() WHERE id=?")
        ->execute([$reason ?: null, $user_id]);
    audit_log($pdo, $admin_id, 'user.suspend', 'user', $user_id,
              $target['full_name'], 'Reason: ' . ($reason ?: 'none'));
    $_SESSION['flash'] = ['type'=>'success','msg'=>'User suspended: ' . htmlspecialchars($target['full_name'])];
} else {
    $pdo->prepare("UPDATE users SET status='active', suspended_reason=NULL, suspended_at=NULL WHERE id=?")
        ->execute([$user_id]);
    audit_log($pdo, $admin_id, 'user.unsuspend', 'user', $user_id, $target['full_name']);
    $_SESSION['flash'] = ['type'=>'success','msg'=>'User reactivated: ' . htmlspecialchars($target['full_name'])];
}

header('Location: ../all_requests.php'); exit;
?>
