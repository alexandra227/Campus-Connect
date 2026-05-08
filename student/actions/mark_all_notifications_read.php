<?php
header('Content-Type: application/json');
require_once '../../config.php';
session_start();

if (!isset($_SESSION['user_id'])) { echo json_encode(['success'=>false]); exit; }

$pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")
    ->execute([$_SESSION['user_id']]);

echo json_encode(['success' => true]);
