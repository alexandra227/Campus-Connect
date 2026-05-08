<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];

$full_name = trim($_POST['full_name'] ?? '');
$email     = trim($_POST['email']     ?? '');
$username  = trim($_POST['username']  ?? '');
$org_id    = (int)($_POST['org_id']   ?? 0);

if (!$full_name || !$email || !$username || !$org_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'All fields including organization are required.'];
    header('Location: ../manage_officers.php'); exit;
}

// Fetch organizer's department
try {
    $os = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $os->execute([$organizer_id]);
    $orgRow  = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id = (int)($orgRow['department_id'] ?? 0);
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
    header('Location: ../manage_officers.php'); exit;
}

// Verify selected org belongs to organizer's department AND is approved
try {
    $checkOrg = $pdo->prepare("SELECT id FROM organizations WHERE id = ? AND department_id = ? AND (status = 'approved' OR status IS NULL)");
    $checkOrg->execute([$org_id, $dept_id]);
    if (!$checkOrg->fetch()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Selected organization does not belong to your department or has not been approved yet.'];
        header('Location: ../manage_officers.php'); exit;
    }
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
    header('Location: ../manage_officers.php'); exit;
}

$raw_password = substr(str_shuffle('abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789@#!'), 0, 10);
$hashed       = password_hash($raw_password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("
        INSERT INTO users (username, email, password, role, full_name, department_id, org_id)
        VALUES (?, ?, ?, 'officer', ?, ?, ?)
    ");
    $stmt->execute([$username, $email, $hashed, $full_name, $dept_id, $org_id]);
    $new_id = (int)$pdo->lastInsertId();

    audit_log($pdo, $organizer_id, 'user.create', 'user', $new_id, $full_name,
        "Role: officer | Dept: $dept_id | Org: $org_id | Email: $email");

} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Username or email already exists. Please choose different ones.'];
    header('Location: ../manage_officers.php'); exit;
}

// Email credentials
$subject = "Your CampusConnect Officer Account";
$message = "Dear {$full_name},\r\n\r\n" .
  "An officer account has been created for you on CampusConnect WMSU.\r\n\r\n" .
  "  Login URL : http://yourdomain.com/CAMPUS_CONNECT/login.php\r\n" .
  "  Email     : {$email}\r\n" .
  "  Password  : {$raw_password}\r\n\r\n" .
  "Please log in and change your password after your first login.\r\n\r\n" .
  "— CampusConnect\r\n   Western Mindanao State University";

$headers = "From: no-reply@wmsu.edu.ph\r\nContent-Type: text/plain; charset=utf-8";
@mail($email, $subject, $message, $headers);

$_SESSION['flash'] = ['type' => 'success', 'msg' => "Officer account created for {$full_name}. Login credentials sent to {$email}."];
header('Location: ../manage_officers.php'); exit;
