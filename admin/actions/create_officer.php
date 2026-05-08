<?php
/**
 * admin/actions/create_officer.php
 * AJAX — Creates a new officer account and assigns to an organization.
 * Validates that the org's department has an active organizer.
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
$username  = trim($_POST['username']  ?? '');
$password  = $_POST['password']       ?? '';
$org_id    = (int)($_POST['org_id']   ?? 0);

// Validate required fields
if (!$full_name || !$email || !$username || !$password || !$org_id) {
    echo json_encode(['success' => false, 'message' => 'All fields are required.']);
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

// Fetch organization and its department
try {
    $orgStmt = $pdo->prepare("SELECT id, name, department_id FROM organizations WHERE id = ? AND status = 'approved'");
    $orgStmt->execute([$org_id]);
    $org = $orgStmt->fetch(PDO::FETCH_ASSOC);
    if (!$org) {
        echo json_encode(['success' => false, 'message' => 'Organization not found.']);
        exit;
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error fetching organization.']);
    exit;
}

// Check that the department has an active organizer
if ($org['department_id']) {
    try {
        $orgCheck = $pdo->prepare("
            SELECT dom.id FROM dept_organizer_map dom
            WHERE dom.department_id = ? AND dom.is_active = 1
        ");
        $orgCheck->execute([$org['department_id']]);
        if (!$orgCheck->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Cannot assign officer — this department has no active organizer assigned. Please assign an organizer first.']);
            exit;
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error checking organizer.']);
        exit;
    }
}

// Check email/username uniqueness
try {
    $check = $pdo->prepare("SELECT id FROM users WHERE email = ? OR username = ?");
    $check->execute([$email, $username]);
    if ($check->fetch()) {
        echo json_encode(['success' => false, 'message' => 'An account with this email or username already exists.']);
        exit;
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}

// Create the officer account
try {
    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $pdo->prepare("
        INSERT INTO users (full_name, username, email, password, role, org_id, department_id, status, must_change_password, created_at)
        VALUES (?, ?, ?, ?, 'officer', ?, ?, 'active', 1, NOW())
    ")->execute([$full_name, $username, $email, $hashed, $org_id, $org['department_id']]);

    $new_id = (int)$pdo->lastInsertId();
    audit_log($pdo, $admin_id, 'user.create', 'user', $new_id, $full_name,
              "Officer created and assigned to org: {$org['name']} (ID: $org_id). Email: $email");

    echo json_encode([
        'success'   => true,
        'message'   => 'Officer created and assigned successfully.',
        'officer'   => [
            'id'        => $new_id,
            'full_name' => $full_name,
            'email'     => $email,
            'username'  => $username,
            'status'    => 'active',
            'org_id'    => $org_id,
        ]
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Could not create officer. Username or email may already exist.']);
}
