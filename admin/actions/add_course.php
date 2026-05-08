<?php
/**
 * admin/actions/add_course.php
 * Handle adding a new course via admin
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

$code = trim($_POST['course_code'] ?? '');
$name = trim($_POST['course_name'] ?? '');
$level = trim($_POST['course_level'] ?? 'undergraduate');
$deptId = (int)($_POST['course_dept_id'] ?? 0);

// Validation
$errors = [];
if (empty($code)) $errors[] = 'Course code is required';
if (empty($name)) $errors[] = 'Course name is required';
if ($deptId <= 0) $errors[] = 'Department is required';
if (strlen($code) > 30) $errors[] = 'Course code must not exceed 30 characters';
if (strlen($name) > 200) $errors[] = 'Course name must not exceed 200 characters';

$validLevels = ['undergraduate', 'associate', 'diploma', 'graduate'];
if (!in_array($level, $validLevels)) {
    $errors[] = 'Invalid course level';
}

if (!empty($errors)) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => implode(' | ', $errors)];
    header('Location: ../departments.php');
    exit;
}

try {
    // Verify department exists
    $deptCheck = $pdo->prepare("SELECT id FROM departments WHERE id = ?");
    $deptCheck->execute([$deptId]);
    if ($deptCheck->rowCount() === 0) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Department does not exist'];
        header('Location: ../departments.php');
        exit;
    }

    // Check if course code already exists
    $check = $pdo->prepare("SELECT id FROM courses WHERE code = ?");
    $check->execute([$code]);
    if ($check->rowCount() > 0) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Course code already exists'];
        header('Location: ../departments.php');
        exit;
    }

    // Insert new course
    $stmt = $pdo->prepare("
        INSERT INTO courses (code, name, level, department_id)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$code, $name, $level, $deptId]);
    $courseId = $pdo->lastInsertId();

    // Audit log
    log_admin_action($pdo, $_SESSION['user_id'], 'create', 'course', $courseId, "Created course: {$code} — {$name} ({$level}) in department ID {$deptId}");

    $_SESSION['flash'] = ['type' => 'success', 'msg' => "✓ Course '{$name}' ({$level}) created successfully"];
} catch (PDOException $e) {
    error_log("Add course error: " . $e->getMessage());
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to create course'];
}

header('Location: ../departments.php');
exit;
?>
