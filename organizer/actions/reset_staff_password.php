<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];
$staff_id     = (int)($_GET['id'] ?? 0);

if (!$staff_id) {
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
    $check = $pdo->prepare("SELECT email, full_name FROM users WHERE id = ? AND department_id = ? AND role = 'staff'");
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

// Generate new random password
$raw_password = substr(str_shuffle('abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789@#!'), 0, 10);
$hashed       = password_hash($raw_password, PASSWORD_DEFAULT);

try {
    $update = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
    $update->execute([$hashed, $staff_id]);
    
    audit_log($pdo, $organizer_id, 'user.password_reset', 'user', $staff_id, $staff['full_name'],
        'Password reset by organizer');
    
    // Email new password
    $subject = "Your CampusConnect Password Has Been Reset";
    $message = "Dear {$staff['full_name']},\r\n\r\n" .
      "Your password on CampusConnect has been reset.\r\n\r\n" .
      "  New Password: {$raw_password}\r\n\r\n" .
      "Please log in with this temporary password and change it to something secure.\r\n\r\n" .
      "— CampusConnect\r\n   Western Mindanao State University";
    
    $headers = "From: no-reply@wmsu.edu.ph\r\nContent-Type: text/plain; charset=utf-8";
    @mail($staff['email'], $subject, $message, $headers);
    
    $_SESSION['flash'] = ['type' => 'success', 'msg' => "Password reset successfully. New password sent to {$staff['email']}."];
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Error resetting password.'];
}

header('Location: ../manage_officers.php'); exit;
