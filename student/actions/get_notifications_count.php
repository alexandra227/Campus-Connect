<?php
header('Content-Type: application/json');
require_once '../../config.php';
session_start();

if (!isset($_SESSION['user_id'])) {
  echo json_encode(['unread' => 0]);
  exit;
}

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("
  SELECT COUNT(*) AS unread 
  FROM notifications 
  WHERE user_id = ? AND is_read = 0
");
$stmt->execute([$user_id]);
$count = $stmt->fetchColumn();

echo json_encode(['unread' => (int)$count]);
?>

