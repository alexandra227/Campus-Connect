<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_once '../../media_helper.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];

$name        = trim($_POST['name']        ?? '');
$acronym     = trim($_POST['acronym']     ?? '');
$description = trim($_POST['description'] ?? '');
$type        = trim($_POST['type']        ?? 'academic');

$allowed_types = ['academic','religious','cultural','sports','civic','student_gov'];
if (!in_array($type, $allowed_types)) $type = 'academic';

if (!$name) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Organization name is required.'];
    header('Location: ../manage_organizations.php'); exit;
}

// Fetch organizer's department
try {
    $os = $pdo->prepare("SELECT department_id, full_name FROM users WHERE id = ?");
    $os->execute([$organizer_id]);
    $orgRow  = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id = (int)($orgRow['department_id'] ?? 0);
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
    header('Location: ../manage_organizations.php'); exit;
}

if (!$dept_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Your account is not assigned to any department. Contact admin.'];
    header('Location: ../manage_organizations.php'); exit;
}

// Check name uniqueness
try {
    $chk = $pdo->prepare("SELECT id FROM organizations WHERE name = ?");
    $chk->execute([$name]);
    if ($chk->fetch()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'An organization with that name already exists.'];
        header('Location: ../manage_organizations.php'); exit;
    }
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
    header('Location: ../manage_organizations.php'); exit;
}

// Insert as PENDING — admin must approve
try {
    $stmt = $pdo->prepare("
        INSERT INTO organizations (name, acronym, description, department_id, type, status, requested_by)
        VALUES (?, ?, ?, ?, ?, 'pending', ?)
    ");
    $stmt->execute([
        $name,
        $acronym ?: null,
        $description ?: null,
        $dept_id,
        $type,
        $organizer_id
    ]);
    $new_id = (int)$pdo->lastInsertId();

    // Handle org banner upload
    if (!empty($_FILES['org_banner']['name'])) {
        $banner = upload_org_banner($_FILES['org_banner'], $new_id);
        if ($banner['success'] && $banner['path']) {
            $pdo->prepare("UPDATE organizations SET banner_path = ? WHERE id = ?")
                ->execute([$banner['path'], $new_id]);
        }
    }

    audit_log($pdo, $organizer_id, 'org.request_create', 'organization', $new_id, $name,
        "Dept: $dept_id | Type: $type | Status: pending admin approval");

} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to submit organization request. Please try again.'];
    header('Location: ../manage_organizations.php'); exit;
}

$_SESSION['flash'] = ['type' => 'success', 'msg' => "Organization request for \"{$name}\" submitted. Waiting for admin approval."];
header('Location: ../manage_organizations.php'); exit;
