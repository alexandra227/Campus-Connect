<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../user_management.php'); exit;
}

$admin_id     = (int)$_SESSION['user_id'];
$user_id      = (int)($_POST['user_id'] ?? 0);
$new_password = trim($_POST['new_password'] ?? '');

if (!$user_id || strlen($new_password) < 6) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Password must be at least 6 characters.'];
    header('Location: ../user_management.php'); exit;
}

$s = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
$s->execute([$user_id]);
$name = $s->fetchColumn();

if (!$name) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'User not found.'];
    header('Location: ../user_management.php'); exit;
}

$hashed = password_hash($new_password, PASSWORD_DEFAULT);
$pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hashed, $user_id]);

audit_log($pdo, $admin_id, 'user.password_reset', 'user', $user_id, $name, 'Password reset by admin');

$_SESSION['flash'] = ['type'=>'success','msg'=>'Password reset for: ' . htmlspecialchars($name)];
header('Location: ../user_management.php'); exit;
?>
