<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../all_requests.php'); exit;
}

$admin_id    = (int)$_SESSION['user_id'];
$bulk_action = $_POST['bulk_action'] ?? '';
$user_ids    = array_values(array_filter(array_map('intval', (array)($_POST['user_ids'] ?? []))));

// Always remove self
$user_ids = array_values(array_filter($user_ids, fn($id) => $id !== $admin_id));

if (empty($user_ids) || !in_array($bulk_action, ['delete','suspend','activate'])) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Nothing to do. Select at least one user and an action.'];
    header('Location: ../all_requests.php'); exit;
}

$placeholders = implode(',', array_fill(0, count($user_ids), '?'));

// Fetch user details for checks + audit
$names_stmt = $pdo->prepare("SELECT id, full_name, role FROM users WHERE id IN ($placeholders)");
$names_stmt->execute($user_ids);
$users_info = $names_stmt->fetchAll(PDO::FETCH_ASSOC);
$users_map  = array_column($users_info, null, 'id'); // id => row

if ($bulk_action === 'delete') {
    // ── Count how many admins exist ──────────────────────────────
    $total_admins = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();

    $deleted  = [];
    $skipped  = [];

    foreach ($user_ids as $uid) {
        $u = $users_map[$uid] ?? null;
        $name = $u['full_name'] ?? "User #$uid";

        // Block if deleting this admin would leave zero admins
        if (($u['role'] ?? '') === 'admin' && $total_admins <= 1) {
            $skipped[] = "$name (last admin — cannot delete)";
            continue;
        }

        // Block organizers who still own active/pending/ongoing events
        if (($u['role'] ?? '') === 'organizer') {
            $evt_stmt = $pdo->prepare("SELECT COUNT(*) FROM events WHERE organizer_id=? AND status IN ('pending','approved','ongoing')");
            $evt_stmt->execute([$uid]);
            $active_events = (int)$evt_stmt->fetchColumn();
            if ($active_events > 0) {
                $skipped[] = "$name (owns $active_events active event(s) — reassign first)";
                continue;
            }
        }

        // Snapshot to audit before cascade-delete wipes everything
        audit_log($pdo, $admin_id, 'user.delete', 'user', $uid, $name, 'Bulk delete by admin');

        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);

        // Adjust admin count if we just deleted one
        if (($u['role'] ?? '') === 'admin') $total_admins--;

        $deleted[] = $name;
    }

    $msg = count($deleted) . ' user(s) deleted.';
    if ($skipped) $msg .= ' Skipped: ' . implode('; ', $skipped);
    $_SESSION['flash'] = ['type' => count($deleted) ? 'success' : 'error', 'msg' => $msg];

} elseif ($bulk_action === 'suspend') {
    $pdo->prepare("UPDATE users SET status='suspended', suspended_at=NOW() WHERE id IN ($placeholders)")
        ->execute($user_ids);
    foreach ($user_ids as $uid) {
        audit_log($pdo, $admin_id, 'user.suspend', 'user', $uid,
                  $users_map[$uid]['full_name'] ?? "User #$uid", 'Bulk suspend by admin');
    }
    $_SESSION['flash'] = ['type'=>'success','msg'=>count($user_ids) . ' user(s) suspended.'];

} elseif ($bulk_action === 'activate') {
    $pdo->prepare("UPDATE users SET status='active', suspended_reason=NULL, suspended_at=NULL WHERE id IN ($placeholders)")
        ->execute($user_ids);
    foreach ($user_ids as $uid) {
        audit_log($pdo, $admin_id, 'user.unsuspend', 'user', $uid,
                  $users_map[$uid]['full_name'] ?? "User #$uid", 'Bulk reactivate by admin');
    }
    $_SESSION['flash'] = ['type'=>'success','msg'=>count($user_ids) . ' user(s) reactivated.'];
}

header('Location: ../all_requests.php'); exit;
?>
