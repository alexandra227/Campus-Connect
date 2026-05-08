<?php
header('Content-Type: application/json');
require_once '../../config.php';
session_start();

if (!isset($_SESSION['user_id'])) { echo json_encode(['unread' => 0]); exit; }

$unread = 0;

try {
    // Pending event requests
    $r1 = $pdo->query("SELECT COUNT(*) FROM event_requests WHERE status IN ('pending','organizer_approved') AND requires_admin_review=1")->fetchColumn();
    // Pending org approvals
    $r2 = $pdo->query("SELECT COUNT(*) FROM organizations WHERE status='pending'")->fetchColumn();
    // Pending deletion requests
    $r3 = $pdo->query("SELECT COUNT(*) FROM deletion_requests WHERE admin_status='pending'")->fetchColumn();
    // DB notifications
    $r4s = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
    $r4s->execute([$_SESSION['user_id']]);
    $r4 = $r4s->fetchColumn();

    $unread = (int)$r1 + (int)$r2 + (int)$r3 + (int)$r4;
} catch (Exception $e) {}

echo json_encode(['unread' => $unread]);
