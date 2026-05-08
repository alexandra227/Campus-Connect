<?php
/**
 * admin/actions/update_org_autoapprove.php (v5)
 *
 * Admin updates the auto-approve thresholds for an organization.
 * Also allows changing trust_level (standard / trusted / restricted).
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

$admin_id = (int)$_SESSION['user_id'];
$org_id   = (int)($_POST['org_id'] ?? 0);

if (!$org_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Organization ID is required.'];
    header('Location: ../departments.php'); exit;
}

$max_attendees  = max(1, (int)($_POST['auto_approve_max_attendees'] ?? 300));
$days_advance   = max(0, (int)($_POST['auto_approve_days_advance']  ?? 3));
$open_only      = isset($_POST['auto_approve_open_only']) ? 1 : 0;
$trust_level    = in_array($_POST['trust_level'] ?? '', ['standard', 'trusted', 'restricted'])
                  ? $_POST['trust_level'] : 'standard';

try {
    $pdo->prepare("
        UPDATE organizations
        SET auto_approve_max_attendees = ?,
            auto_approve_days_advance  = ?,
            auto_approve_open_only     = ?,
            trust_level                = ?
        WHERE id = ?
    ")->execute([$max_attendees, $days_advance, $open_only, $trust_level, $org_id]);

    $orgName = $pdo->prepare("SELECT name FROM organizations WHERE id = ?");
    $orgName->execute([$org_id]);
    $name = $orgName->fetchColumn() ?: "Org #{$org_id}";

    audit_log($pdo, $admin_id, 'org.autoapprove_updated',
        'organization', $org_id, $name,
        "Max: {$max_attendees} | Days: {$days_advance} | OpenOnly: {$open_only} | Trust: {$trust_level}");

    $_SESSION['flash'] = ['type' => 'success', 'msg' => "Auto-approve settings updated for {$name}."];

} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error. Please try again.'];
}

header('Location: ../departments.php'); exit;
