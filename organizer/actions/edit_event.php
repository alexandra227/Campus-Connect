<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../media_helper.php';
require_login('organizer');

$user_id  = $_SESSION['user_id'];
$event_id = (int)($_POST['event_id'] ?? 0);

// Verify ownership
$stmt = $pdo->prepare("SELECT id FROM events WHERE id = ? AND organizer_id = ?");
$stmt->execute([$event_id, $user_id]);
if (!$stmt->fetch()) {
  $_SESSION['flash'] = ['type'=>'error','msg'=>'Access denied.'];
  header('Location: ../my_events.php');
  exit;
}

$title                = trim($_POST['title']       ?? '');
$description          = trim($_POST['description'] ?? '');
$event_date           = trim($_POST['event_date']  ?? '');
$event_time           = trim($_POST['event_time']  ?? '00:00:00');
$full_datetime        = $event_date . ' ' . $event_time;
$end_date_raw         = trim($_POST['end_date']    ?? '');
$end_time_raw         = trim($_POST['end_time']    ?? '23:59:00');
$full_end_datetime    = ($end_date_raw !== '') ? ($end_date_raw . ' ' . $end_time_raw) : null;
$location             = trim($_POST['location']    ?? '');
$max_attendees        = max(1, (int)($_POST['max_attendees'] ?? 100));
$registration_deadline = trim($_POST['registration_deadline'] ?? '') ?: null;
$category             = trim($_POST['category']    ?? 'general');

// Validate deadline
if ($registration_deadline && $event_date && $registration_deadline >= $event_date) {
  $_SESSION['flash'] = ['type'=>'error','msg'=>'Registration deadline must be before the event date.'];
  header('Location: ../my_events.php');
  exit;
}

if ($full_end_datetime && $full_end_datetime <= $full_datetime) {
  $_SESSION['flash'] = ['type'=>'error','msg'=>'End date/time must be after the event start date/time.'];
  header('Location: ../my_events.php');
  exit;
}

$upd = $pdo->prepare("
  UPDATE events
  SET title=?, description=?, event_date=?, end_date=?, location=?,
      max_attendees=?, capacity=?, registration_deadline=?, category=?
  WHERE id=? AND organizer_id=?
");
$upd->execute([
  $title, $description, $full_datetime, $full_end_datetime, $location,
  $max_attendees, $max_attendees,  // keep both columns in sync
  $registration_deadline, $category,
  $event_id, $user_id
]);

// ── Banner (replace if new one uploaded) ──────────────────────────────────────
if (!empty($_FILES['banner']['name'])) {
  $banner = upload_event_banner($_FILES['banner'], $event_id);
  if ($banner['success'] && $banner['path']) {
    $pdo->prepare("UPDATE events SET banner_path = ? WHERE id = ?")
        ->execute([$banner['path'], $event_id]);
  }
}

// ── Gallery (append new images) ───────────────────────────────────────────────
if (!empty($_FILES['gallery']['name'][0])) {
  $sort_stmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) + 1 FROM event_gallery WHERE event_id = ?");
  $sort_stmt->execute([$event_id]);
  $sort = (int)$sort_stmt->fetchColumn();

  $gallery_results = upload_event_gallery($_FILES['gallery'], $event_id);
  foreach ($gallery_results as $g) {
    if ($g['success'] && $g['path']) {
      $pdo->prepare("INSERT INTO event_gallery (event_id, file_path, sort_order) VALUES (?,?,?)")
          ->execute([$event_id, $g['path'], $sort++]);
    }
  }
}

// ── Attachments (append new files) ───────────────────────────────────────────
if (!empty($_FILES['attachments']['name'][0])) {
  $att_results = upload_event_attachments($_FILES['attachments'], $event_id);
  foreach ($att_results as $a) {
    if ($a['success'] && $a['path']) {
      $pdo->prepare("
        INSERT INTO event_attachments (event_id, file_path, original_name, file_size, mime_type)
        VALUES (?,?,?,?,?)
      ")->execute([$event_id, $a['path'], $a['original_name'], $a['size'], $a['mime']]);
    }
  }
}

// ── Remove gallery items marked for deletion ──────────────────────────────────
if (!empty($_POST['delete_gallery'])) {
  foreach ((array)$_POST['delete_gallery'] as $gid) {
    $gs = $pdo->prepare("SELECT file_path FROM event_gallery WHERE id = ? AND event_id = ?");
    $gs->execute([(int)$gid, $event_id]);
    $row = $gs->fetch(PDO::FETCH_ASSOC);
    if ($row) {
      @unlink(__DIR__ . '/../../' . $row['file_path']);
      $pdo->prepare("DELETE FROM event_gallery WHERE id = ?")->execute([(int)$gid]);
    }
  }
}

// ── Remove attachments marked for deletion ────────────────────────────────────
if (!empty($_POST['delete_attachments'])) {
  foreach ((array)$_POST['delete_attachments'] as $aid) {
    $as = $pdo->prepare("SELECT file_path FROM event_attachments WHERE id = ? AND event_id = ?");
    $as->execute([(int)$aid, $event_id]);
    $row = $as->fetch(PDO::FETCH_ASSOC);
    if ($row) {
      @unlink(__DIR__ . '/../../' . $row['file_path']);
      $pdo->prepare("DELETE FROM event_attachments WHERE id = ?")->execute([(int)$aid]);
    }
  }
}

$_SESSION['flash'] = ['type'=>'success','msg'=>'Event updated successfully.'];
header('Location: ../my_events.php');
exit;
