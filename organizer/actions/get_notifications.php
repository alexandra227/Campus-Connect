<?php
header('Content-Type: application/json');
require_once '../../config.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'notifications' => [], 'unread' => 0]);
    exit;
}

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT id, message, type, is_read, created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 15
");
$stmt->execute([$user_id]);
$dbNotifs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Organizer: pending event requests in their department
$stmtDept = $pdo->prepare("SELECT department_id FROM users WHERE id=?");
$stmtDept->execute([$user_id]);
$deptId = (int)($stmtDept->fetchColumn() ?: 0);

$pendingRequests = [];
if ($deptId) {
    $stmtPR = $pdo->prepare("
        SELECT er.id, er.title, er.created_at, u.full_name AS requester_name
        FROM event_requests er
        JOIN users u ON er.requested_by = u.id
        WHERE u.department_id = ?
          AND er.status = 'pending'
          AND er.requested_by != ?
        ORDER BY er.created_at DESC
        LIMIT 5
    ");
    $stmtPR->execute([$deptId, $user_id]);
    $pendingRequests = $stmtPR->fetchAll(PDO::FETCH_ASSOC);
}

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
foreach ($pendingRequests as $r) {
    $notifications[] = [
        'id'      => 'req_' . $r['id'],
        'db_id'   => null,
        'type'    => 'event',
        'message' => '📋 New event request: "' . htmlspecialchars($r['title']) . '" from ' . htmlspecialchars($r['requester_name']),
        'is_read' => false,
        'time'    => $r['created_at'],
    ];
}

$unread = count(array_filter($notifications, fn($n) => !$n['is_read']));
echo json_encode(['success' => true, 'notifications' => $notifications, 'unread' => $unread]);
