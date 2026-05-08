<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];
$staff_id     = (int)($_GET['id'] ?? 0);
$action       = $_GET['action'] ?? '';

if (!$staff_id || !in_array($action, ['suspend', 'activate'])) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid request.'];
    header('Location: ../manage_officers.php'); exit;
}

// Fetch organizer's department
try {
    $os = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $os->execute([$organizer_id]);
    $orgRow  = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id = (int)($orgRow['department_id'] ?? 0);
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error.'];
    header('Location: ../manage_officers.php'); exit;
}

// Verify staff member belongs to same department
try {
    $check = $pdo->prepare("SELECT full_name, status FROM users WHERE id = ? AND department_id = ? AND role = 'staff'");
    $check->execute([$staff_id, $dept_id]);
    $staff = $check->fetch(PDO::FETCH_ASSOC);
    
    if (!$staff) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Staff member not found or does not belong to your department.'];
        header('Location: ../manage_officers.php'); exit;
    }
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error.'];
    header('Location: ../manage_officers.php'); exit;
}

$new_status = ($action === 'suspend') ? 'suspended' : 'active';

try {
    $update = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
    $update->execute([$new_status, $staff_id]);
    
    audit_log($pdo, $organizer_id, 'user.update', 'user', $staff_id, $staff['full_name'],
        "Action: {$action} (status -> {$new_status})");
    
    $_SESSION['flash'] = ['type' => 'success', 'msg' => "Staff member {$action}ed successfully."];
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Error updating staff status.'];
}

header('Location: ../manage_officers.php'); exit;
