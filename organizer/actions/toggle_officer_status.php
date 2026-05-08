<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];
$officer_id = (int)($_GET['id'] ?? 0);
$action = $_GET['action'] ?? '';

if (!$officer_id || !in_array($action, ['suspend', 'activate'])) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid request.'];
    header('Location: ../manage_officers.php'); exit;
}

$status = $action === 'activate' ? 'active' : 'suspended';

try {
    $stmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND department_id = (SELECT department_id FROM (SELECT department_id FROM users WHERE id = ?) AS tmp)");
    $stmt->execute([$status, $officer_id, $organizer_id]);
    
    audit_log($pdo, $organizer_id, 'officer.status', 'user', $officer_id, '', "Status set to $status");
    $_SESSION['flash'] = ['type' => 'success', 'msg' => "Officer account $status successfully."];
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to update status.'];
}
header('Location: ../manage_officers.php'); exit;
