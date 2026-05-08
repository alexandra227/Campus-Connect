<?php
header('Content-Type: application/json');
require_once '../../config.php';
session_start();

if (!isset($_SESSION['user_id'])) { echo json_encode(['success'=>false]); exit; }

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$id) { echo json_encode(['success'=>false]); exit; }

$pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")
    ->execute([$id, $_SESSION['user_id']]);

echo json_encode(['success' => true]);
