<?php
/**
 * officer/actions/submit_deletion_request.php
 *
 * Officer submits a deletion request for an event belonging to their org.
 * Flow: Officer → Organizer reviews (same dept) → Admin final approval
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('officer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../my_events.php'); exit;
}

$officer_id = (int)$_SESSION['user_id'];
$event_id   = (int)($_POST['event_id'] ?? 0);
$reason     = trim($_POST['reason'] ?? '');
$note       = trim($_POST['officer_note'] ?? '');

if (!$event_id || !$reason) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Please provide an event and reason for deletion.'];
    header('Location: ../my_events.php'); exit;
}

// Get officer info (org + department)
$stmt = $pdo->prepare("
    SELECT u.org_id, u.department_id, u.full_name,
           o.name AS org_name, d.name AS dept_name
    FROM users u
    LEFT JOIN organizations o ON u.org_id = o.id
    LEFT JOIN departments   d ON u.department_id = d.id
    WHERE u.id = ?
");
$stmt->execute([$officer_id]);
$officerInfo = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$officerInfo || !$officerInfo['org_id']) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'You are not assigned to any organization.'];
    header('Location: ../my_events.php'); exit;
}

$org_id  = (int)$officerInfo['org_id'];
$dept_id = (int)($officerInfo['department_id'] ?? 0);

// Verify event belongs to officer's org and is not already deleted / has pending request
$stmt = $pdo->prepare("
    SELECT e.id, e.title, e.status, e.organizer_id,
           (SELECT COUNT(*) FROM deletion_requests dr
            WHERE dr.event_id = e.id AND dr.status = 'pending') AS pending_count
    FROM events e
    WHERE e.id = ? AND e.org_id = ?
");
$stmt->execute([$event_id, $org_id]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Event not found or does not belong to your organization.'];
    header('Location: ../my_events.php'); exit;
}
if ($event['status'] === 'deleted') {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'This event has already been deleted.'];
    header('Location: ../my_events.php'); exit;
}
if ((int)$event['pending_count'] > 0) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'A deletion request for this event is already pending.'];
    header('Location: ../my_events.php'); exit;
}

// Find the organizer for this event's department (to route request)
$organiStmt = $pdo->prepare("
    SELECT id FROM users
    WHERE department_id = ? AND role = 'organizer'
    LIMIT 1
");
$organiStmt->execute([$dept_id]);
$organizerRow = $organiStmt->fetch(PDO::FETCH_ASSOC);
$organizer_id = $organizerRow ? (int)$organizerRow['id'] : null;

// Insert deletion request (officer-initiated)
$insert = $pdo->prepare("
    INSERT INTO deletion_requests
        (event_id, organizer_id, requested_by_role, officer_id, reason, officer_note, status, organizer_status)
    VALUES (?, ?, 'officer', ?, ?, ?, 'pending', 'pending')
");

if ($insert->execute([$event_id, $organizer_id, $officer_id, $reason, $note ?: null])) {
    $req_id = $pdo->lastInsertId();

    // Notify the organizer (if found)
    if ($organizer_id) {
        $notifMsg = "Officer {$officerInfo['full_name']} has requested deletion of event \"{$event['title']}\". Reason: $reason";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$organizer_id, $notifMsg]);
    }

    // Notify admin
    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $admin_id) {
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$admin_id, "New officer deletion request for event \"{$event['title']}\" from {$officerInfo['full_name']} ({$officerInfo['org_name']})."]);
    }

    $_SESSION['flash'] = ['type'=>'success','msg'=>"Deletion request submitted for \"{$event['title']}\". Your organizer and admin have been notified."];
} else {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Failed to submit deletion request. Please try again.'];
}

header('Location: ../my_events.php'); exit;
?>
