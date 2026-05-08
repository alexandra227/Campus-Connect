<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];
$officer_id = (int)($_POST['officer_id'] ?? 0);
$full_name = trim($_POST['full_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$username = trim($_POST['username'] ?? '');
$org_id = (int)($_POST['org_id'] ?? 0);

if (!$officer_id || !$full_name || !$email || !$username || !$org_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'All fields are required.'];
    header('Location: ../manage_officers.php'); exit;
}

try {
    $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, username = ?, org_id = ? WHERE id = ? AND department_id = (SELECT department_id FROM (SELECT department_id FROM users WHERE id = ?) AS tmp)");
    $stmt->execute([$full_name, $email, $username, $org_id, $officer_id, $organizer_id]);
    
    audit_log($pdo, $organizer_id, 'officer.edit', 'user', $officer_id, $full_name, "Updated details");
    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Officer account updated successfully.'];
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to update account. Username or email may already be in use.'];
}
header('Location: ../manage_officers.php'); exit;
