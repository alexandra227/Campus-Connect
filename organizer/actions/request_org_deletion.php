<?php
/**
 * organizer/actions/request_org_deletion.php
 *
 * Organizer submits a deletion request for an approved organization.
 * Goes directly to Admin for final approval (no officer middleman).
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../manage_organizations.php'); exit;
}

$organizer_id = (int)$_SESSION['user_id'];
$org_id       = (int)($_POST['org_id'] ?? 0);
$reason       = trim($_POST['reason'] ?? '');
$note         = trim($_POST['note']   ?? '');

if (!$org_id || !$reason) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Organization and reason are required.'];
    header('Location: ../manage_organizations.php'); exit;
}

// Get organizer info
try {
    $os = $pdo->prepare("SELECT u.department_id, u.full_name, d.name AS dept_name FROM users u LEFT JOIN departments d ON u.department_id = d.id WHERE u.id = ?");
    $os->execute([$organizer_id]);
    $orgInfo = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id = (int)($orgInfo['department_id'] ?? 0);
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
    header('Location: ../manage_organizations.php'); exit;
}

if (!$dept_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'You are not assigned to a department.'];
    header('Location: ../manage_organizations.php'); exit;
}

// Verify organization belongs to organizer's department and is approved
try {
    $stmt = $pdo->prepare("SELECT id, name, status, department_id FROM organizations WHERE id = ? AND department_id = ? AND status = 'approved'");
    $stmt->execute([$org_id, $dept_id]);
    $org = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $org = null; }

if (!$org) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Organization not found, not in your department, or not eligible for deletion.'];
    header('Location: ../manage_organizations.php'); exit;
}

// Check no pending deletion request already exists for this org
try {
    $chk = $pdo->prepare("SELECT id FROM org_deletion_requests WHERE org_id = ? AND status = 'pending' LIMIT 1");
    $chk->execute([$org_id]);
    if ($chk->fetch()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'A deletion request for this organization is already pending admin review.'];
        header('Location: ../manage_organizations.php'); exit;
    }
} catch (PDOException $e) {
    // Table may not exist yet — handled below with CREATE IF NOT EXISTS
}

// Ensure org_deletion_requests table exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS org_deletion_requests (
            id             INT AUTO_INCREMENT PRIMARY KEY,
            org_id         INT NOT NULL,
            requested_by   INT NOT NULL,
            reason         TEXT NOT NULL,
            note           TEXT NULL,
            status         ENUM('pending','approved','rejected') DEFAULT 'pending',
            admin_note     TEXT NULL,
            reviewed_by    INT NULL,
            reviewed_at    TIMESTAMP NULL,
            created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_org    (org_id),
            INDEX idx_status (status),
            FOREIGN KEY (org_id)       REFERENCES organizations(id) ON DELETE CASCADE,
            FOREIGN KEY (requested_by) REFERENCES users(id)         ON DELETE CASCADE,
            FOREIGN KEY (reviewed_by)  REFERENCES users(id)         ON DELETE SET NULL
        )
    ");
} catch (PDOException $e) { /* already exists */ }

// Insert the deletion request
try {
    $ins = $pdo->prepare("
        INSERT INTO org_deletion_requests (org_id, requested_by, reason, note, status)
        VALUES (?, ?, ?, ?, 'pending')
    ");
    $ins->execute([$org_id, $organizer_id, $reason, $note ?: null]);
    $req_id = (int)$pdo->lastInsertId();
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to submit deletion request. Please try again.'];
    header('Location: ../manage_organizations.php'); exit;
}

// Notify all admins
try {
    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $admin_id) {
        $msg = "Organizer {$orgInfo['full_name']} ({$orgInfo['dept_name']}) has requested deletion of organization \"{$org['name']}\". Reason: $reason";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'org')")
            ->execute([$admin_id, $msg]);
    }
} catch (PDOException $e) { /* notifications are non-critical */ }

// Audit log
try {
    audit_log($pdo, $organizer_id, 'org.request_delete', 'organization', $org_id, $org['name'],
        "Organizer requested deletion. Dept: {$dept_id}. Reason: $reason");
} catch (PDOException $e) { /* non-critical */ }

$_SESSION['flash'] = ['type' => 'success', 'msg' => "Deletion request for \"{$org['name']}\" submitted. Admin has been notified and will review your request."];
header('Location: ../manage_organizations.php'); exit;
