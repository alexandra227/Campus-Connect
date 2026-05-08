<?php
header('Content-Type: application/json');
require_once '../../config.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'notifications' => []]);
    exit;
}

$user_id = $_SESSION['user_id'];

// 1. Fetch DB notifications (system/event/announcement)
$stmt = $pdo->prepare("
    SELECT id, message, type, is_read, created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 20
");
$stmt->execute([$user_id]);
$dbNotifs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch upcoming events (next 14 days) as smart notifications
$stmtEvt = $pdo->prepare("
    SELECT e.id, e.title, e.event_date, e.category,
           EXISTS(SELECT 1 FROM registrations r WHERE r.event_id = e.id AND r.user_id = ?) AS is_joined
    FROM events e
    WHERE e.status = 'approved'
      AND e.event_date >= NOW()
      AND e.event_date <= DATE_ADD(NOW(), INTERVAL 14 DAY)
    ORDER BY e.event_date ASC
    LIMIT 5
");
$stmtEvt->execute([$user_id]);
$upcomingEvents = $stmtEvt->fetchAll(PDO::FETCH_ASSOC);

$notifications = [];

// Map DB notifications
foreach ($dbNotifs as $n) {
    $notifications[] = [
        'id'        => 'db_' . $n['id'],
        'db_id'     => (int)$n['id'],
        'type'      => $n['type'],
        'message'   => $n['message'],
        'is_read'   => (bool)$n['is_read'],
        'time'      => $n['created_at'],
        'event_id'  => null,
    ];
}

// Map upcoming events
foreach ($upcomingEvents as $ev) {
    $diff = (int)ceil((strtotime($ev['event_date']) - time()) / 86400);
    $label = $diff <= 0 ? 'Today!' : ($diff === 1 ? 'Tomorrow' : "In $diff days");
    $notifications[] = [
        'id'        => 'evt_' . $ev['id'],
        'db_id'     => null,
        'type'      => 'event',
        'message'   => htmlspecialchars($ev['title']) . ' — ' . $label,
        'is_read'   => (bool)$ev['is_joined'],
        'time'      => $ev['event_date'],
        'event_id'  => (int)$ev['id'],
        'category'  => $ev['category'],
    ];
}

// Sort: unread cancellations first, then other unread, then read by time
usort($notifications, function($a, $b) {
    $aCancel = strpos($a['message'] ?? '', 'cancelled') !== false || strpos($a['message'] ?? '', 'cancelled') !== false;
    $bCancel = strpos($b['message'] ?? '', 'cancelled') !== false || strpos($b['message'] ?? '', 'cancelled') !== false;
    // Unread cancellations to top
    if (!$a['is_read'] && $aCancel && ($b['is_read'] || !$bCancel)) return -1;
    if (!$b['is_read'] && $bCancel && ($a['is_read'] || !$aCancel)) return 1;
    // Then other unread
    if (!$a['is_read'] && $b['is_read']) return -1;
    if (!$b['is_read'] && $a['is_read']) return 1;
    // Then by time desc
    return strtotime($b['time']) - strtotime($a['time']);
});

// Count total unread
$unreadCount = 0;
foreach ($notifications as $n) {
    if (!$n['is_read']) $unreadCount++;
}

echo json_encode([
    'success'       => true,
    'notifications' => $notifications,
    'unread'        => $unreadCount,
]);
