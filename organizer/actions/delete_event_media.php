<?php
/**
 * delete_event_media.php
 * AJAX endpoint — delete a single gallery image or attachment.
 *
 * POST params:
 *   type     = 'gallery' | 'attachment'
 *   media_id = int
 *
 * Returns JSON { success: bool, msg: string }
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('organizer');

header('Content-Type: application/json');

$user_id  = (int)$_SESSION['user_id'];
$type     = $_POST['type']     ?? '';
$media_id = (int)($_POST['media_id'] ?? 0);

if (!in_array($type, ['gallery', 'attachment'], true) || !$media_id) {
    echo json_encode(['success' => false, 'msg' => 'Invalid request.']);
    exit;
}

if ($type === 'gallery') {
    // Verify the gallery item belongs to an event owned by this user
    $stmt = $pdo->prepare("
        SELECT g.file_path
        FROM   event_gallery g
        JOIN   events e ON e.id = g.event_id
        WHERE  g.id = ? AND e.organizer_id = ?
    ");
    $stmt->execute([$media_id, $user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['success' => false, 'msg' => 'Item not found or access denied.']);
        exit;
    }

    @unlink(__DIR__ . '/../../' . $row['file_path']);
    $pdo->prepare("DELETE FROM event_gallery WHERE id = ?")->execute([$media_id]);

} else {
    // attachment
    $stmt = $pdo->prepare("
        SELECT a.file_path
        FROM   event_attachments a
        JOIN   events e ON e.id = a.event_id
        WHERE  a.id = ? AND e.organizer_id = ?
    ");
    $stmt->execute([$media_id, $user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['success' => false, 'msg' => 'Item not found or access denied.']);
        exit;
    }

    @unlink(__DIR__ . '/../../' . $row['file_path']);
    $pdo->prepare("DELETE FROM event_attachments WHERE id = ?")->execute([$media_id]);
}

echo json_encode(['success' => true, 'msg' => 'Deleted.']);
exit;
