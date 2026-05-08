<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];
$officer_id = (int)($_GET['id'] ?? 0);

if (!$officer_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid request.'];
    header('Location: ../manage_officers.php'); exit;
}

$hashed = password_hash('officer123', PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ? AND department_id = (SELECT department_id FROM (SELECT department_id FROM users WHERE id = ?) AS tmp)");
    $stmt->execute([$hashed, $officer_id, $organizer_id]);
    
    audit_log($pdo, $organizer_id, 'officer.reset_pw', 'user', $officer_id, '', "Password reset to default");
    $_SESSION['flash'] = ['type' => 'success', 'msg' => "Password reset to 'officer123'."];
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to reset password.'];
}
header('Location: ../manage_officers.php'); exit;
