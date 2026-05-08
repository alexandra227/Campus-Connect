<?php
/**
 * admin/actions/remove_officer.php
 * AJAX — Unassigns an officer from their organization (sets org_id to NULL).
 * Does NOT delete the user account.
 * Returns JSON.
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

header('Content-Type: application/json');

$admin_id   = (int)$_SESSION['user_id'];
$officer_id = (int)($_POST['officer_id'] ?? 0);

if (!$officer_id) {
    echo json_encode(['success' => false, 'message' => 'Officer ID is required.']);
    exit;
}

try {
    // Get officer info before updating
    $stmt = $pdo->prepare("SELECT u.id, u.full_name, u.email, u.org_id, o.name AS org_name
                           FROM users u LEFT JOIN organizations o ON u.org_id = o.id
                           WHERE u.id = ? AND u.role = 'officer'");
    $stmt->execute([$officer_id]);
    $officer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$officer) {
        echo json_encode(['success' => false, 'message' => 'Officer not found.']);
        exit;
    }

    // Unassign: set org_id to NULL
    $pdo->prepare("UPDATE users SET org_id = NULL WHERE id = ? AND role = 'officer'")
        ->execute([$officer_id]);

    audit_log($pdo, $admin_id, 'officer.unassign', 'user', $officer_id, $officer['full_name'],
              "Unassigned from org: " . ($officer['org_name'] ?? 'Unknown') . " (ID: {$officer['org_id']})");

    echo json_encode([
        'success' => true,
        'message' => 'Officer removed from organization successfully.',
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error. Could not remove officer.']);
}
