<?php
/**
 * admin/actions/assign_dept_organizer.php (v5)
 *
 * Admin assigns an organizer user to a specific department.
 * One organizer per department — previous assignment is archived.
 * The target user's role is updated to 'organizer' automatically.
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

$admin_id     = (int)$_SESSION['user_id'];
$dept_id      = (int)($_POST['department_id']  ?? 0);
$organizer_id = (int)($_POST['organizer_id']   ?? 0);

if (!$dept_id || !$organizer_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Department and organizer are required.'];
    header('Location: ../departments.php'); exit;
}

// Use the helper from db_functions
$result = assign_dept_organizer($pdo, $dept_id, $organizer_id, $admin_id);

if ($result['success']) {
    // Fetch names for audit log
    try {
        $dStmt = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
        $dStmt->execute([$dept_id]);
        $deptName = $dStmt->fetchColumn() ?: "Dept #{$dept_id}";

        $uStmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
        $uStmt->execute([$organizer_id]);
        $orgName = $uStmt->fetchColumn() ?: "User #{$organizer_id}";
    } catch (PDOException $e) {
        $deptName = "Dept #{$dept_id}";
        $orgName  = "User #{$organizer_id}";
    }

    audit_log($pdo, $admin_id, 'dept.organizer_assigned',
        'department', $dept_id, $deptName,
        "Assigned organizer: {$orgName} (ID: {$organizer_id})");

    $_SESSION['flash'] = ['type' => 'success', 'msg' => $result['msg']];
} else {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => $result['msg']];
}

header('Location: ../departments.php'); exit;
