<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('admin');

header('Content-Type: application/json');

$filter = $_GET['filter'] ?? '';

$where  = [];
$params = [];

if ($filter === 'user') {
    $where[]  = "action LIKE ?";
    $params[] = 'user.%';
} elseif ($filter === 'event') {
    $where[]  = "action LIKE ?";
    $params[] = 'event.%';
} elseif ($filter === 'login') {
    // Return from login_history table instead
    $stmt = $pdo->query("
        SELECT lh.logged_at, lh.ip_address, lh.status,
               u.full_name AS actor_name,
               'user.login' AS action,
               NULL AS target_label,
               NULL AS detail
        FROM login_history lh
        JOIN users u ON lh.user_id = u.id
        ORDER BY lh.logged_at DESC
        LIMIT 100
    ");
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT al.actor_name, al.action, al.target_label, al.detail, al.ip_address,
           DATE_FORMAT(al.created_at, '%M %d, %Y %h:%i %p') AS created_at
    FROM audit_logs al
    $whereSQL
    ORDER BY al.created_at DESC
    LIMIT 150
");
$stmt->execute($params);
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
?>
