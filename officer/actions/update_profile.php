<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('officer');

$user_id = (int)$_SESSION['user_id'];
$full_name = trim($_POST['full_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$username = trim($_POST['username'] ?? '');

if (!$full_name || !$email || !$username) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'All fields are required.'];
    header('Location: ../profile.php'); exit;
}

try {
    $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, username = ? WHERE id = ?");
    $stmt->execute([$full_name, $email, $username, $user_id]);
    
    $_SESSION['full_name'] = $full_name;
    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Profile updated successfully.'];
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Update failed. Email or username might already be in use.'];
}
header('Location: ../profile.php'); exit;
