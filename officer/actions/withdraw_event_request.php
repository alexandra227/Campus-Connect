<?php
/**
 * staff/actions/withdraw_event_request.php
 * Staff withdraws a pending event request (only while organizer_status = pending).
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('officer');

$officer_id   = (int)$_SESSION['user_id'];
$request_id = (int)($_POST['request_id'] ?? 0);

if (!$request_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid request.'];
    header('Location: ../my_requests.php'); exit;
}

try {
    // Verify it belongs to this staff and is still pending organizer review
    $check = $pdo->prepare("
        SELECT id, title FROM event_requests
        WHERE id = ? AND officer_id = ? AND organizer_status = 'pending'
    ");
    $check->execute([$request_id, $officer_id]);
    $req = $check->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $req = null;
}

if (!$req) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Request not found or cannot be withdrawn at this stage.'];
    header('Location: ../my_requests.php'); exit;
}

try {
    $pdo->prepare("DELETE FROM event_requests WHERE id = ? AND officer_id = ?")->execute([$request_id, $officer_id]);
    audit_log($pdo, $officer_id, 'event_request.withdrawn', 'event_request', $request_id, $req['title'], 'Withdrawn by staff');
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to withdraw request.'];
    header('Location: ../my_requests.php'); exit;
}

$_SESSION['flash'] = ['type' => 'success', 'msg' => "Request \"{$req['title']}\" has been withdrawn."];
header('Location: ../my_requests.php'); exit;
