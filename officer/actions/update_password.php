<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('officer');

$user_id = (int)$_SESSION['user_id'];
$current_password = $_POST['current_password'] ?? '';
$new_password = $_POST['new_password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';

if (!$current_password || !$new_password || !$confirm_password) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'All fields are required.'];
    header('Location: ../profile.php'); exit;
}

if ($new_password !== $confirm_password) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'New passwords do not match.'];
    header('Location: ../profile.php'); exit;
}

$stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!password_verify($current_password, $user['password'])) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Incorrect current password.'];
    header('Location: ../profile.php'); exit;
}

$hashed = password_hash($new_password, PASSWORD_DEFAULT);
$update = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");

if ($update->execute([$hashed, $user_id])) {
    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Password updated successfully.'];
} else {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to update password.'];
}
header('Location: ../profile.php'); exit;
