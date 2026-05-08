<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('admin');

header('Content-Type: application/json');

$user_id = (int)($_GET['user_id'] ?? 0);
if (!$user_id) { echo json_encode([]); exit; }

$stmt = $pdo->prepare("
    SELECT DATE_FORMAT(logged_at, '%M %d, %Y %h:%i %p') AS logged_at,
           ip_address,
           status,
           user_agent
    FROM login_history
    WHERE user_id = ?
    ORDER BY logged_at DESC
    LIMIT 50
");
$stmt->execute([$user_id]);
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
?>
