<?php
/**
 * admin/actions/create_organizer_quick.php
 * AJAX — Creates a new organizer account (no department assigned yet).
 * Called from the Assign Organizer modal in departments.php.
 * Returns JSON.
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

header('Content-Type: application/json');

$admin_id  = (int)$_SESSION['user_id'];
$full_name = trim($_POST['full_name'] ?? '');
$email     = trim($_POST['email']     ?? '');
$password  = $_POST['password']       ?? '';
$username  = trim($_POST['username']  ?? '') ?: null;

// Validate
if (!$full_name || !$email || !$password) {
    echo json_encode(['success' => false, 'message' => 'Full name, email, and password are required.']);
    exit;
}
if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters.']);
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
    exit;
}

// Check email uniqueness
try {
    $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $check->execute([$email]);
    if ($check->fetch()) {
        echo json_encode(['success' => false, 'message' => 'An account with this email already exists.']);
        exit;
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}

// Insert organizer — no department yet (will be set by assign_dept_organizer)
try {
    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $pdo->prepare("
        INSERT INTO users (full_name, username, email, password, role, status, created_at)
        VALUES (?, ?, ?, ?, 'organizer', 'active', NOW())
    ")->execute([$full_name, $username, $email, $hashed]);

    $new_id = (int)$pdo->lastInsertId();
    audit_log($pdo, $admin_id, 'user.create', 'user', $new_id, $full_name,
              "Quick-create from Assign Organizer modal. Role: organizer | Email: $email");

    echo json_encode([
        'success'   => true,
        'id'        => $new_id,
        'full_name' => $full_name,
        'email'     => $email,
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Could not create account. Username or email may already exist.']);
}
