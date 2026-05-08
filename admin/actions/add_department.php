<?php
/**
 * admin/actions/add_department.php
 * Handle adding a new department via admin
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';

// Verify admin role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Unauthorized'];
    header('Location: ../departments.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../departments.php');
    exit;
}

$code = trim($_POST['dept_code'] ?? '');
$name = trim($_POST['dept_name'] ?? '');
$description = trim($_POST['dept_description'] ?? '');

// Validation
$errors = [];
if (empty($code)) $errors[] = 'Department code is required';
if (empty($name)) $errors[] = 'Department name is required';
if (strlen($code) > 10) $errors[] = 'Department code must not exceed 10 characters';
if (strlen($name) > 200) $errors[] = 'Department name must not exceed 200 characters';

if (!empty($errors)) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => implode(' | ', $errors)];
    header('Location: ../departments.php');
    exit;
}

try {
    // Check if code already exists
    $check = $pdo->prepare("SELECT id FROM departments WHERE code = ?");
    $check->execute([$code]);
    if ($check->rowCount() > 0) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Department code already exists'];
        header('Location: ../departments.php');
        exit;
    }

    // Check if name already exists
    $check = $pdo->prepare("SELECT id FROM departments WHERE name = ?");
    $check->execute([$name]);
    if ($check->rowCount() > 0) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Department name already exists'];
        header('Location: ../departments.php');
        exit;
    }

    // Insert new department
    $stmt = $pdo->prepare("
        INSERT INTO departments (code, name, description, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->execute([$code, $name, $description ?: null]);
    $deptId = $pdo->lastInsertId();

    // Audit log
    log_admin_action($pdo, $_SESSION['user_id'], 'create', 'department', $deptId, "Created department: {$code} — {$name}");

    $_SESSION['flash'] = ['type' => 'success', 'msg' => "✓ Department '{$name}' created successfully"];
} catch (PDOException $e) {
    error_log("Add department error: " . $e->getMessage());
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to create department'];
}

header('Location: ../departments.php');
exit;
?>
