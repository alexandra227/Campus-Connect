<?php
header('Content-Type: application/json');
require_once '../../config.php';
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    echo json_encode(['success' => false, 'notifications' => [], 'unread' => 0]);
    exit;
}

$notifications = [];

// 1. Pending event requests needing admin review
try {
    $stmt = $pdo->query("
        SELECT er.id, er.title, er.created_at, u.full_name AS requester
        FROM event_requests er
        JOIN users u ON er.requested_by = u.id
        WHERE er.status IN ('pending','organizer_approved')
          AND er.requires_admin_review = 1
        ORDER BY er.created_at DESC
        LIMIT 5
    ");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $notifications[] = [
            'id'      => 'er_' . $r['id'],
            'type'    => 'event',
            'message' => '📋 Event request: "' . htmlspecialchars($r['title']) . '" needs review',
            'is_read' => false,
            'time'    => $r['created_at'],
            'link'    => 'event_requests.php',
        ];
    }
} catch (Exception $e) {}

// 2. Pending organization approvals
try {
    $stmt = $pdo->query("
        SELECT id, name, created_at FROM organizations
        WHERE status = 'pending'
        ORDER BY created_at DESC LIMIT 5
    ");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $notifications[] = [
            'id'      => 'org_' . $o['id'],
            'type'    => 'system',
            'message' => '🏛️ New organization pending: "' . htmlspecialchars($o['name']) . '"',
            'is_read' => false,
            'time'    => $o['created_at'],
            'link'    => 'manage_organizations.php',
        ];
    }
} catch (Exception $e) {}

// 3. Pending deletion requests
try {
    $stmt = $pdo->query("
        SELECT dr.id, e.title, dr.created_at
        FROM deletion_requests dr
        JOIN events e ON dr.event_id = e.id
        WHERE dr.admin_status = 'pending'
        ORDER BY dr.created_at DESC LIMIT 3
    ");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $notifications[] = [
            'id'      => 'dr_' . $d['id'],
            'type'    => 'system',
            'message' => '🗑️ Deletion request for: "' . htmlspecialchars($d['title']) . '"',
            'is_read' => false,
            'time'    => $d['created_at'],
            'link'    => 'all_requests.php',
        ];
    }
} catch (Exception $e) {}

// 4. DB notifications for this admin
try {
    $stmt = $pdo->prepare("
        SELECT id, message, type, is_read, created_at
        FROM notifications WHERE user_id = ?
        ORDER BY created_at DESC LIMIT 10
    ");
    $stmt->execute([$_SESSION['user_id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $n) {
        $notifications[] = [
            'id'      => 'db_' . $n['id'],
            'db_id'   => (int)$n['id'],
            'type'    => $n['type'],
            'message' => $n['message'],
            'is_read' => (bool)$n['is_read'],
            'time'    => $n['created_at'],
        ];
    }
} catch (Exception $e) {}

// Sort by time desc
usort($notifications, fn($a,$b) => strtotime($b['time']) - strtotime($a['time']));

$unread = count(array_filter($notifications, fn($n) => !$n['is_read']));

echo json_encode(['success' => true, 'notifications' => $notifications, 'unread' => $unread]);
