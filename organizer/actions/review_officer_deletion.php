<?php
/**
 * organizer/actions/review_officer_deletion.php
 *
 * Organizer approves (forwards to admin) or rejects an officer deletion request.
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('organizer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../deletion_requests.php'); exit;
}

$organizer_id  = (int)$_SESSION['user_id'];
$request_id    = (int)($_POST['request_id'] ?? 0);
$action        = trim($_POST['action'] ?? '');
$organizer_note= trim($_POST['organizer_note'] ?? '');

if (!$request_id || !in_array($action, ['approve','reject'])) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid request.'];
    header('Location: ../deletion_requests.php'); exit;
}

// Get organizer's department
$os = $pdo->prepare("SELECT department_id, full_name FROM users WHERE id = ?");
$os->execute([$organizer_id]);
$orgInfo = $os->fetch(PDO::FETCH_ASSOC);
$dept_id = (int)($orgInfo['department_id'] ?? 0);

if (!$dept_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Not assigned to a department.'];
    header('Location: ../deletion_requests.php'); exit;
}

// Fetch the request — must belong to this department and still be pending
$stmt = $pdo->prepare("
    SELECT dr.id, dr.event_id, dr.officer_id, dr.reason, dr.status, dr.organizer_status,
           e.title AS event_title, e.department_id AS event_dept_id,
           ou.full_name AS officer_name
    FROM deletion_requests dr
    JOIN events e ON dr.event_id = e.id
    LEFT JOIN users ou ON dr.officer_id = ou.id
    WHERE dr.id = ?
      AND dr.requested_by_role = 'officer'
      AND (dr.organizer_status = 'pending' OR dr.organizer_status IS NULL)
      AND dr.status = 'pending'
");
$stmt->execute([$request_id]);
$req = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$req) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Request not found or already reviewed.'];
    header('Location: ../deletion_requests.php'); exit;
}

// Verify the event is in the organizer's department
if ((int)$req['event_dept_id'] !== $dept_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'This event does not belong to your department.'];
    header('Location: ../deletion_requests.php'); exit;
}

if ($action === 'approve') {
    // Forward to admin — record the actual reviewing organizer_id accurately
    $pdo->prepare("
        UPDATE deletion_requests
        SET organizer_id = ?,
            organizer_status = 'forwarded',
            organizer_note = ?,
            organizer_reviewed_at = NOW()
        WHERE id = ?
    ")->execute([$organizer_id, $organizer_note ?: null, $request_id]);

    // Notify admin
    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $admin_id) {
        $msg = "Organizer {$orgInfo['full_name']} has forwarded an officer deletion request for \"{$req['event_title']}\" to admin for final approval.";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$admin_id, $msg]);
    }

    // Notify officer
    if ($req['officer_id']) {
        $msg = "Your deletion request for \"{$req['event_title']}\" was forwarded to admin by your organizer. Final decision pending.";
        if ($organizer_note) $msg .= " Organizer note: $organizer_note";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$req['officer_id'], $msg]);
    }

    $_SESSION['flash'] = ['type'=>'success','msg'=>"Deletion request for \"{$req['event_title']}\" forwarded to Admin. Officer has been notified."];

} else {
    // Reject — update both organizer_status and main status
    $pdo->prepare("
        UPDATE deletion_requests
        SET organizer_status = 'rejected',
            status = 'rejected',
            organizer_note = ?,
            organizer_reviewed_at = NOW(),
            resolved_at = NOW()
        WHERE id = ?
    ")->execute([$organizer_note ?: null, $request_id]);

    // Notify officer
    if ($req['officer_id']) {
        $msg = "Your deletion request for \"{$req['event_title']}\" was rejected by your organizer. The event remains active.";
        if ($organizer_note) $msg .= " Reason: $organizer_note";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$req['officer_id'], $msg]);
    }

    $_SESSION['flash'] = ['type'=>'success','msg'=>"Deletion request for \"{$req['event_title']}\" rejected. Officer has been notified."];
}

header('Location: ../deletion_requests.php'); exit;
?>
