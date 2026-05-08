<?php
require_once 'config.php';
header('Content-Type: application/json');
$stmt = $pdo->query("SELECT id, name FROM departments ORDER BY name ASC");
echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
