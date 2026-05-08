<?php
header('Content-Type: application/json');
require_once '../../config.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'notifications' => [], 'unread' => 0]);
    exit;
}

$user_id = $_SESSION['user_id'];

// DB notifications
$stmt = $pdo->prepare("
    SELECT id, message, type, is_read, created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 15
");
$stmt->execute([$user_id]);
$dbNotifs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Officer's own event requests status updates
$stmtReq = $pdo->prepare("
    SELECT er.id, er.title, er.status, er.created_at,
           er.organizer_reviewed_at, er.admin_reviewed_at
    FROM event_requests er
    WHERE er.requested_by = ?
    ORDER BY COALESCE(er.admin_reviewed_at, er.organizer_reviewed_at, er.created_at) DESC
    LIMIT 5
");
$stmtReq->execute([$user_id]);
$requests = $stmtReq->fetchAll(PDO::FETCH_ASSOC);

$notifications = [];

foreach ($dbNotifs as $n) {
    $notifications[] = [
        'id'      => 'db_' . $n['id'],
        'db_id'   => (int)$n['id'],
        'type'    => $n['type'],
        'message' => $n['message'],
        'is_read' => (bool)$n['is_read'],
        'time'    => $n['created_at'],
    ];
}

foreach ($requests as $r) {
    $statusMsg = [
        'approved' => '✅ Approved',
        'rejected' => '❌ Rejected',
        'pending'  => '⏳ Pending review',
        'organizer_approved' => '✅ Organizer approved — awaiting admin',
    ][$r['status']] ?? ucfirst($r['status']);
    $notifications[] = [
        'id'      => 'req_' . $r['id'],
        'db_id'   => null,
        'type'    => 'event',
        'message' => 'Event request "' . htmlspecialchars($r['title']) . '" — ' . $statusMsg,
        'is_read' => in_array($r['status'], ['pending']),
        'time'    => $r['admin_reviewed_at'] ?? $r['organizer_reviewed_at'] ?? $r['created_at'],
    ];
}

$unread = count(array_filter($notifications, fn($n) => !$n['is_read']));

echo json_encode(['success' => true, 'notifications' => $notifications, 'unread' => $unread]);
