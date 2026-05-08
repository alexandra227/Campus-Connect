<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../registrations.php'); exit;
}

$officer_id = (int)$_SESSION['user_id'];
$reg_id     = (int)($_POST['registration_id'] ?? 0);
$message    = trim($_POST['message'] ?? '');
$force      = ($_POST['force_remove'] ?? '') === '1'; // confirmed despite attendance

if (!$reg_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Invalid registration.'];
    header('Location: ../registrations.php'); exit;
}

// Fetch registration + verify officer owns the event
$stmt = $pdo->prepare("
    SELECT r.id, r.user_id, r.event_id,
           u.full_name AS user_name, u.email AS user_email,
           e.title AS event_title, e.organizer_id
    FROM registrations r
    JOIN users  u ON r.user_id  = u.id
    JOIN events e ON r.event_id = e.id
    WHERE r.id = ?
");
$stmt->execute([$reg_id]);
$reg = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$reg || (int)$reg['organizer_id'] !== $officer_id) {
    $_SESSION['flash'] = ['type'=>'error','msg'=>'Not authorized or registration not found.'];
    header('Location: ../registrations.php'); exit;
}

// Check if attendance record exists
$att_stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE event_id=? AND user_id=?");
$att_stmt->execute([$reg['event_id'], $reg['user_id']]);
$has_attendance = (int)$att_stmt->fetchColumn() > 0;

// If attendance exists and admin hasn't confirmed force-remove, redirect back with a warning flag
if ($has_attendance && !$force) {
    $_SESSION['flash'] = [
        'type'         => 'warn',
        'msg'          => 'This student has an attendance record. Removing their registration will also delete their attendance. Confirm below.',
        'confirm_reg'  => $reg_id,
        'confirm_msg'  => $message,
    ];
    header('Location: ../registrations.php'); exit;
}

// Audit before delete (CASCADE will remove attendance_tokens too)
audit_log($pdo, $officer_id, 'registration.remove', 'registration', $reg_id,
          $reg['user_name'] . ' / ' . $reg['event_title'],
          $has_attendance
              ? 'Removed WITH attendance record. Reason: ' . ($message ?: 'none')
              : 'Removed. Reason: ' . ($message ?: 'none'));

// Delete registration — attendance CASCADE-deletes automatically
$pdo->prepare("DELETE FROM registrations WHERE id = ?")->execute([$reg_id]);

// Notify student via in-app notification
$notif_msg = "Your registration for \"{$reg['event_title']}\" has been removed by the organizer."
           . ($message ? " Reason: $message" : '');
$pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
    ->execute([$reg['user_id'], $notif_msg]);

$_SESSION['flash'] = ['type'=>'success','msg'=>"Registration for {$reg['user_name']} removed successfully."];
header('Location: ../registrations.php'); exit;
?>
