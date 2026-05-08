<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_once '../media_helper.php';
require_login('officer');

$officer_id    = (int)$_SESSION['user_id'];
$active_page = 'my_events';
$page_title  = 'My Events';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Fetch staff's org + dept
try {
    $stmt = $pdo->prepare("
        SELECT u.org_id, u.department_id,
               o.name AS org_name, o.acronym AS org_acronym,
               d.name AS dept_name, d.code AS dept_code, d.id AS dept_id
        FROM users u
        LEFT JOIN organizations o ON u.org_id = o.id
        LEFT JOIN departments   d ON u.department_id = d.id
        WHERE u.id = ?
    ");
    $stmt->execute([$officer_id]);
    $staffInfo = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $staffInfo = null; }

$org_id  = (int)($staffInfo['org_id'] ?? 0);
$dept_id = (int)($staffInfo['department_id'] ?? 0);

// Fetch all events for this org (with pending deletion request flag)
$events = [];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT e.*,
                   u.full_name AS organizer_name,
                   (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS reg_count,
                   (SELECT COUNT(*) FROM attendance   a WHERE a.event_id = e.id AND a.time_in IS NOT NULL) AS attended_count,
                   (SELECT COUNT(*) FROM deletion_requests dr WHERE dr.event_id = e.id AND dr.status = 'pending') AS has_pending_deletion
            FROM events e
            LEFT JOIN users u ON e.organizer_id = u.id
            WHERE e.org_id = ? AND e.status != 'deleted'
            ORDER BY e.event_date DESC
        ");
        $stmt->execute([$org_id]);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $events = []; }
}

// Handle banner upload for a specific event
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_event_banner'])) {
    $event_id = (int)($_POST['event_id'] ?? 0);
    $chk = $pdo->prepare("SELECT id FROM events WHERE id = ? AND org_id = ?");
    $chk->execute([$event_id, $org_id]);
    if (!$chk->fetch()) {
        $_SESSION['flash'] = ['type'=>'error','msg'=>'Unauthorized.'];
        header('Location: my_events.php'); exit;
    }
    if (!empty($_FILES['event_banner']['name']) && $_FILES['event_banner']['error'] === UPLOAD_ERR_OK) {
        $file     = $_FILES['event_banner'];
        $allowed  = ['image/jpeg','image/png','image/gif','image/webp'];
        $mime     = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowed)) {
            $_SESSION['flash'] = ['type'=>'error','msg'=>'Only JPG, PNG, GIF, WEBP allowed.'];
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $_SESSION['flash'] = ['type'=>'error','msg'=>'File too large. Max 5 MB.'];
        } else {
            $uploadDir = __DIR__ . '/../uploads/events/banners/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            // Delete old banner files for this event
            foreach (glob($uploadDir . 'banner_' . $event_id . '_*') as $old) @unlink($old);
            $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename = 'banner_' . $event_id . '_' . time() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
                // Store as relative path — rendered with ../ from staff/
                $relPath = 'uploads/events/banners/' . $filename;
                $pdo->prepare("UPDATE events SET banner_path = ? WHERE id = ?")->execute([$relPath, $event_id]);
                $_SESSION['flash'] = ['type'=>'success','msg'=>'Event banner updated!'];
            } else {
                $_SESSION['flash'] = ['type'=>'error','msg'=>'Failed to save file.'];
            }
        }
    } else {
        $_SESSION['flash'] = ['type'=>'error','msg'=>'No file selected.'];
    }
    header('Location: my_events.php'); exit;
}

// Fetch all departments for modal
try {
    $deptStmt = $pdo->query("SELECT id, code, name FROM departments ORDER BY code ASC");
    $allDepts = $deptStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $allDepts = []; }

$statusMeta = [
    'draft'     => ['color'=>'#6b7280','bg'=>'#f3f4f6','label'=>'Draft'],
    'pending'   => ['color'=>'#d97706','bg'=>'#fefce8','label'=>'Pending Approval'],
    'approved'  => ['color'=>'#059669','bg'=>'#ecfdf5','label'=>'Approved'],
    'ongoing'   => ['color'=>'#2563eb','bg'=>'#eff6ff','label'=>'Ongoing'],
    'completed' => ['color'=>'#374151','bg'=>'#f3f4f6','label'=>'Completed'],
    'rejected'  => ['color'=>'#dc2626','bg'=>'#fef2f2','label'=>'Rejected'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $page_title ?> – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/officer.css">
  <style>
    /* ── Event card ── */
    .event-card {
      background:#fff;border:1px solid var(--border);border-radius:14px;
      overflow:hidden;display:flex;flex-direction:column;
      transition:box-shadow .2s,transform .2s;
    }
    .event-card:hover { box-shadow:0 8px 28px rgba(0,0,0,.08);transform:translateY(-2px); }
    .event-card-banner {
      height:136px;background:linear-gradient(135deg,#1a0a0b,#c0272d);
      position:relative;overflow:hidden;cursor:pointer;flex-shrink:0;
    }
    .event-card-banner img { width:100%;height:100%;object-fit:cover; }
    .event-card-banner-overlay {
      position:absolute;inset:0;background:rgba(0,0,0,.28);
      display:flex;align-items:center;justify-content:center;
      opacity:0;transition:.2s;
    }
    .event-card-banner:hover .event-card-banner-overlay { opacity:1; }
    .event-card-body { padding:14px 16px 0; flex:1; }
    .event-card-meta { display:flex;flex-direction:column;gap:5px;margin-bottom:14px; }
    .event-card-meta-row {
      display:flex;align-items:center;gap:6px;
      font-size:12px;color:var(--text-muted);
    }
    .event-card-meta-row i { font-size:12px;width:14px;flex-shrink:0; }
    /* ── Action bar at card bottom ── */
    .event-card-actions {
      display:flex;align-items:center;
      border-top:1px solid var(--border);
      margin-top:auto;
    }
    .ev-action-btn {
      flex:1;display:flex;align-items:center;justify-content:center;gap:6px;
      padding:11px 6px;font-size:12px;font-weight:600;
      color:var(--text-secondary);background:none;border:none;
      cursor:pointer;font-family:inherit;transition:all .15s;
      text-decoration:none;white-space:nowrap;
    }
    .ev-action-btn:hover { background:#f9fafb;color:var(--text-primary); }
    .ev-action-btn i { font-size:15px; }
    .ev-action-btn + .ev-action-btn { border-left:1px solid var(--border); }
    .ev-action-btn.active-att { color:#2563eb; }
    .ev-action-btn.active-att:hover { background:#eff6ff;color:#1d4ed8; }
    .ev-action-btn.danger-del { color:#dc2626; }
    .ev-action-btn.danger-del:hover { background:#fef2f2;color:#b91c1c; }
    .ev-action-btn.pending-del { color:#d97706;cursor:default; }
    .ev-action-btn.pending-del:hover { background:none; }
    .ev-action-btn:disabled { opacity:.4;cursor:not-allowed;pointer-events:none; }
    .ev-action-divider { width:1px;height:32px;background:var(--border);flex-shrink:0; }
    /* ── Grid ── */
    .events-grid { display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px; }
    .alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px;margin-bottom:16px; }
    .alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
    .alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
    .toolbar { display:flex;gap:10px;align-items:center;margin-bottom:20px;flex-wrap:wrap; }
    .search-box { display:flex;align-items:center;gap:8px;background:#fff;border:1px solid var(--border);border-radius:8px;padding:7px 12px;flex:1;min-width:200px; }
    .search-box:focus-within { border-color:var(--red); }
    .search-box input { border:none;background:none;outline:none;font-size:13px;width:100%; }
    .filter-select { border:1px solid var(--border);border-radius:8px;padding:7px 12px;font-size:13px;background:#fff;cursor:pointer; }

    /* ── Request Event Modal ── */
    .req-overlay {
      position:fixed;inset:0;z-index:600;
      background:rgba(15,15,15,.55);
      backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);
      display:flex;align-items:center;justify-content:center;
      opacity:0;pointer-events:none;
      transition:opacity .25s ease;
    }
    .req-overlay.open { opacity:1;pointer-events:all; }
    .req-modal {
      background:#fff;border-radius:16px;
      width:min(700px,95vw);
      max-height:90vh;overflow-y:auto;
      box-shadow:0 24px 80px rgba(0,0,0,.22);
      transform:translateY(24px) scale(.97);
      transition:transform .28s cubic-bezier(.34,1.56,.64,1);
      position:relative;
    }
    .req-overlay.open .req-modal { transform:translateY(0) scale(1); }
    .req-modal-header {
      display:flex;align-items:center;justify-content:space-between;
      padding:20px 24px 16px;
      border-bottom:1px solid var(--border);
      position:sticky;top:0;background:#fff;z-index:10;
      border-radius:16px 16px 0 0;
    }
    .req-modal-title { font-size:16px;font-weight:700;display:flex;align-items:center;gap:8px; }
    .req-modal-body { padding:24px; }
    .req-close {
      width:32px;height:32px;border-radius:50%;border:none;background:#f3f4f6;
      cursor:pointer;display:flex;align-items:center;justify-content:center;
      font-size:18px;color:var(--text-muted);transition:.15s;
    }
    .req-close:hover { background:#e5e7eb;color:#111; }
    .form-label-sm { font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px; }
    .form-control-custom {
      width:100%;border:1px solid var(--border);border-radius:8px;
      padding:9px 12px;font-size:13px;font-family:inherit;
      background:#fff;color:var(--text);outline:none;
      transition:border-color .15s;box-sizing:border-box;
    }
    .form-control-custom:focus { border-color:#dc2626; }
    textarea.form-control-custom { resize:vertical; }
    /* ── req-* form classes matching dashboard modal ── */
    .req-field  { margin-bottom:14px; }
    .req-label  { font-size:12px;font-weight:600;color:var(--text-muted,#6b7280);display:block;margin-bottom:5px; }
    .req-req    { color:#dc2626; }
    .req-control {
      width:100%;border:1px solid var(--border,#e5e7eb);border-radius:8px;
      padding:9px 12px;font-size:13px;font-family:inherit;
      background:#fff;color:var(--text,#111);outline:none;
      transition:border-color .15s;box-sizing:border-box;
    }
    .req-control:focus { border-color:#dc2626; }
    textarea.req-control { resize:vertical; }
    .req-row    { display:flex;gap:14px;flex-wrap:wrap; }
    .req-col    { flex:1;min-width:160px; }
    .req-col-sm { min-width:120px;flex:1; }
    .req-section-divider { border-top:1px solid var(--border,#e5e7eb);padding-top:16px;margin-top:4px; }
    .req-section-label { font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted,#6b7280); }
    .req-info-box { background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:10px 14px;font-size:12px;color:#1e40af; }
    .req-summary-box { background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:10px 14px;font-size:12px;color:#166534;margin-bottom:8px; }
    .req-course-list { border:1px solid var(--border,#e5e7eb);border-radius:8px;padding:12px;background:var(--bg,#f9fafb);max-height:220px;overflow-y:auto; }
    .req-check-row { display:flex;align-items:center;gap:10px;padding:7px 10px;border-radius:6px;cursor:pointer;transition:background .12s;margin-bottom:3px; }
    .req-check-row:hover { background:rgba(220,38,38,.05); }
    .req-check-row:has(input:checked) { background:rgba(220,38,38,.07); }
    .req-mode-btn { display:flex;align-items:center;gap:6px;padding:7px 14px;border:1px solid var(--border,#e5e7eb);border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;transition:.15s;user-select:none; }
    .req-mode-btn:has(input:checked) { border-color:#dc2626;background:rgba(220,38,38,.06);color:#dc2626; }
    .req-org-badge { background:var(--bg,#f9fafb);border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:12px 16px;margin-bottom:18px; }
    .req-org-label  { font-size:11px;color:var(--text-muted,#9ca3af);font-weight:500; }
    .req-org-name   { font-size:14px;font-weight:600;margin-top:2px; }
    .req-org-acronym { color:var(--text-muted,#9ca3af);font-weight:400; }
    .req-org-dept   { font-size:11px;color:var(--text-muted,#9ca3af);margin-top:1px; }
    .re_checkCard {
      display:flex;align-items:center;gap:10px;
      padding:8px 10px;border-radius:6px;cursor:pointer;
      transition:background .12s;margin-bottom:4px;
    }
    .re_checkCard:hover { background:rgba(220,38,38,.05); }
    .re_checkCard:has(input:checked) { background:rgba(220,38,38,.07); }
    .org-badge {
      background:var(--bg);border:1px solid var(--border);border-radius:10px;
      padding:12px 16px;margin-bottom:20px;display:flex;align-items:center;gap:10px;
    }
    /* Banner modal */
    .modal-overlay { position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:500;display:none;align-items:center;justify-content:center; }
    .modal-overlay.active { display:flex; }
    .modal-box { background:#fff;border-radius:14px;padding:28px;max-width:460px;width:92%;position:relative; }
    .btn-danger-outline { display:inline-flex;align-items:center;gap:5px;padding:6px 12px;border-radius:8px;border:1px solid #fca5a5;background:#fff;color:#dc2626;font-size:11px;font-weight:700;cursor:pointer;font-family:inherit;transition:.15s; }
    .btn-danger-outline:hover { background:#fef2f2;border-color:#dc2626; }
    /* Deletion Request Modal */
    /* ── Deletion Modal ── */
    .del-overlay {
      position:fixed;inset:0;z-index:700;
      background:rgba(10,5,5,.65);
      backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);
      display:flex;align-items:center;justify-content:center;
      opacity:0;pointer-events:none;
      transition:opacity .3s ease;
      padding:16px;
    }
    .del-overlay.open { opacity:1;pointer-events:all; }
    .del-modal {
      background:#fff;border-radius:20px;
      width:min(540px,95vw);
      box-shadow:0 32px 100px rgba(220,38,38,.18), 0 8px 32px rgba(0,0,0,.15);
      transform:translateY(32px) scale(.96);
      transition:transform .32s cubic-bezier(.34,1.56,.64,1);
      overflow:hidden;position:relative;
    }
    .del-overlay.open .del-modal { transform:translateY(0) scale(1); }
    /* Red accent top bar */
    .del-modal::before {
      content:'';position:absolute;top:0;left:0;right:0;height:4px;
      background:linear-gradient(90deg,#dc2626,#ef4444,#fca5a5,#dc2626);
      background-size:200% auto;
      animation:delShimmer 2.5s linear infinite;
    }
    @keyframes delShimmer { to { background-position:200% center; } }
    .del-header {
      display:flex;align-items:center;justify-content:space-between;
      padding:22px 24px 18px;border-bottom:1px solid #fee2e2;
      background:linear-gradient(135deg,#fff 60%,#fff5f5);
    }
    .del-header-icon {
      width:46px;height:46px;border-radius:14px;
      background:linear-gradient(135deg,#fef2f2,#fee2e2);
      border:1.5px solid #fca5a5;
      display:flex;align-items:center;justify-content:center;
      flex-shrink:0;
    }
    .del-close-btn {
      width:34px;height:34px;border-radius:50%;border:1.5px solid #e5e7eb;
      background:#f9fafb;cursor:pointer;font-size:18px;
      color:#6b7280;display:flex;align-items:center;justify-content:center;
      transition:all .15s;line-height:1;
    }
    .del-close-btn:hover { background:#fef2f2;border-color:#fca5a5;color:#dc2626; }
    .del-body { padding:24px; }
    .del-event-banner {
      background:linear-gradient(135deg,#fffbeb,#fef3c7);
      border:1.5px solid #fde68a;border-radius:12px;
      padding:14px 16px;margin-bottom:20px;
      display:flex;align-items:flex-start;gap:12px;
    }
    .del-event-banner i { color:#d97706;font-size:20px;flex-shrink:0;margin-top:1px; }
    .del-flow-box {
      background:linear-gradient(135deg,#eff6ff,#dbeafe);
      border:1.5px solid #bfdbfe;border-radius:12px;
      padding:14px 16px;margin-bottom:20px;
    }
    .del-flow-step {
      display:flex;align-items:center;gap:10px;
      font-size:12.5px;color:#1e40af;padding:4px 0;
    }
    .del-flow-step-num {
      width:22px;height:22px;border-radius:50%;
      background:linear-gradient(135deg,#3b82f6,#2563eb);
      color:#fff;font-size:10px;font-weight:800;
      display:flex;align-items:center;justify-content:center;flex-shrink:0;
    }
    .del-form-label {
      font-size:12px;font-weight:700;color:#374151;
      margin-bottom:6px;display:block;letter-spacing:.02em;
      text-transform:uppercase;
    }
    .del-select, .del-input, .del-textarea {
      width:100%;border:1.5px solid #e5e7eb;border-radius:10px;
      padding:10px 14px;font-size:13.5px;font-family:inherit;
      color:#111;background:#fff;outline:none;
      transition:border-color .15s,box-shadow .15s;
      box-sizing:border-box;
    }
    .del-select:focus, .del-input:focus, .del-textarea:focus {
      border-color:#dc2626;
      box-shadow:0 0 0 3px rgba(220,38,38,.1);
    }
    .del-textarea { resize:vertical;min-height:90px;line-height:1.5; }
    .del-footer {
      padding:16px 24px 20px;border-top:1px solid #fee2e2;
      display:flex;gap:10px;justify-content:flex-end;
      background:linear-gradient(135deg,#fff 60%,#fff5f5);
    }
    .del-cancel-btn {
      padding:10px 20px;border-radius:10px;border:1.5px solid #e5e7eb;
      background:#fff;color:#374151;font-size:13px;font-weight:600;
      cursor:pointer;font-family:inherit;transition:all .15s;
    }
    .del-cancel-btn:hover { background:#f3f4f6;border-color:#d1d5db; }
    .del-submit-btn {
      padding:10px 22px;border-radius:10px;border:none;
      background:linear-gradient(135deg,#dc2626,#b91c1c);
      color:#fff;font-size:13px;font-weight:700;
      cursor:pointer;font-family:inherit;
      display:flex;align-items:center;gap:8px;
      transition:all .2s;box-shadow:0 4px 14px rgba(220,38,38,.35);
    }
    .del-submit-btn:hover:not(:disabled) {
      background:linear-gradient(135deg,#b91c1c,#991b1b);
      box-shadow:0 6px 18px rgba(220,38,38,.45);
      transform:translateY(-1px);
    }
    .del-submit-btn:disabled {
      opacity:.45;cursor:not-allowed;
      box-shadow:none;transform:none;
    }
    /* reason chips */
    .del-reason-chips {
      display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;
    }
    .del-reason-chip {
      padding:6px 14px;border-radius:20px;font-size:12px;font-weight:600;
      border:1.5px solid #e5e7eb;background:#f9fafb;color:#374151;
      cursor:pointer;transition:all .15s;white-space:nowrap;
    }
    .del-reason-chip:hover { border-color:#dc2626;color:#dc2626;background:#fff5f5; }
    .del-reason-chip.selected { border-color:#dc2626;background:#fef2f2;color:#dc2626; }
    .del-char-count { font-size:11px;color:#9ca3af;text-align:right;margin-top:4px; }
  </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>
<main class="main">

  <?php if ($flash): ?>
  <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
    <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <div class="page-title">My Events</div>
      <div class="page-sub">
        <?= $staffInfo['org_name'] ?? 'Your organization' ?> · <?= count($events) ?> events total
      </div>
    </div>
    <?php if ($org_id): ?>
    <button class="btn-primary" onclick="openRequestModal()">
      <i class="bi bi-calendar-plus"></i> Request New Event
    </button>
    <?php endif; ?>
  </div>

  <?php if (!$org_id): ?>
  <div style="padding:60px;text-align:center;background:#fff;border-radius:14px;border:1px solid var(--border);">
    <i class="bi bi-building" style="font-size:40px;color:var(--text-muted);opacity:.3;display:block;margin-bottom:12px;"></i>
    <p style="font-size:14px;font-weight:500;">Not linked to any organization.</p>
    <p style="font-size:13px;color:var(--text-muted);margin-top:4px;">Contact your organizer to get assigned to an org.</p>
  </div>

  <?php elseif (empty($events)): ?>
  <div style="padding:60px;text-align:center;background:#fff;border-radius:14px;border:1px solid var(--border);">
    <i class="bi bi-calendar-x" style="font-size:40px;color:var(--text-muted);opacity:.3;display:block;margin-bottom:12px;"></i>
    <p style="font-size:14px;font-weight:500;">No events yet for <?= htmlspecialchars($staffInfo['org_name']) ?>.</p>
    <button class="btn-primary" style="margin-top:14px;" onclick="openRequestModal()">
      <i class="bi bi-calendar-plus"></i> Request Your First Event
    </button>
  </div>

  <?php else: ?>

  <!-- Toolbar -->
  <div class="toolbar">
    <div class="search-box">
      <i class="bi bi-search" style="color:var(--text-muted);"></i>
      <input type="text" id="searchInput" placeholder="Search events…" oninput="filterEvents()">
    </div>
    <select class="filter-select" id="statusFilter" onchange="filterEvents()">
      <option value="all">All Status</option>
      <option value="approved">Approved</option>
      <option value="pending">Pending</option>
      <option value="ongoing">Ongoing</option>
      <option value="completed">Completed</option>
      <option value="rejected">Rejected</option>
    </select>
  </div>

  <!-- Events Grid -->
  <div class="events-grid" id="eventsGrid">
    <?php foreach ($events as $ev):
      $meta = $statusMeta[$ev['status']] ?? $statusMeta['draft'];
      $evDate = new DateTime($ev['event_date']);
    ?>
    <div class="event-card" data-title="<?= strtolower(htmlspecialchars($ev['title'])) ?>" data-status="<?= $ev['status'] ?>">
      <div class="event-card-banner" onclick="openBannerModal(<?= $ev['id'] ?>, '<?= htmlspecialchars(addslashes($ev['title'])) ?>')">
        <?php if (!empty($ev['banner_path'])):
          // Support both old absolute paths (/CAMPUS_CONNECT/...) and new relative paths (uploads/...)
          $bannerSrc = (str_starts_with($ev['banner_path'], '/') || str_starts_with($ev['banner_path'], 'http'))
            ? htmlspecialchars($ev['banner_path'])
            : '../' . htmlspecialchars($ev['banner_path']);
        ?>
          <img src="<?= $bannerSrc ?>" alt="Banner" onerror="this.style.display='none';">
        <?php else: ?>
          <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;opacity:.35;">
            <i class="bi bi-image" style="font-size:28px;color:#fff;"></i>
            <span style="font-size:11px;color:#fff;font-weight:500;">No banner</span>
          </div>
        <?php endif; ?>
        <div class="event-card-banner-overlay">
          <div style="background:rgba(255,255,255,.9);border-radius:8px;padding:8px 14px;font-size:12px;font-weight:700;display:flex;align-items:center;gap:6px;color:#111;">
            <i class="bi bi-camera"></i> <?= empty($ev['banner_path']) ? 'Add Banner' : 'Change Banner' ?>
          </div>
        </div>
      </div>
      <div class="event-card-body">
        <!-- Title + status badge -->
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;margin-bottom:10px;">
          <h4 style="font-size:14px;font-weight:700;line-height:1.35;margin:0;color:var(--text-primary);"><?= htmlspecialchars($ev['title']) ?></h4>
          <span style="background:<?= $meta['bg'] ?>;color:<?= $meta['color'] ?>;font-size:10px;font-weight:700;padding:3px 10px;border-radius:20px;white-space:nowrap;flex-shrink:0;letter-spacing:.02em;"><?= $meta['label'] ?></span>
        </div>
        <!-- Meta rows -->
        <div class="event-card-meta">
          <div class="event-card-meta-row">
            <i class="bi bi-calendar3"></i>
            <span><?= $evDate->format('M d, Y') ?> &middot; <?= $evDate->format('g:i A') ?></span>
          </div>
          <div class="event-card-meta-row">
            <i class="bi bi-geo-alt"></i>
            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($ev['location'] ?? 'TBA') ?></span>
          </div>
          <div class="event-card-meta-row">
            <i class="bi bi-people"></i>
            <span>
              <strong style="color:var(--text-primary);"><?= $ev['reg_count'] ?></strong> registered
              <?php if ($ev['max_attendees']): ?>&nbsp;/ <?= $ev['max_attendees'] ?> max<?php endif; ?>
              <?php if ($ev['attended_count'] > 0): ?>
                &nbsp;&middot;&nbsp;<i class="bi bi-clipboard2-check" style="color:#059669;"></i>
                <span style="color:#059669;font-weight:600;"><?= $ev['attended_count'] ?> attended</span>
              <?php endif; ?>
            </span>
          </div>
        </div>
      </div>
      <!-- Action bar -->
      <div class="event-card-actions">
        <!-- Registrations — always visible -->
        <a href="registrations.php?event_id=<?= $ev['id'] ?>"
           class="ev-action-btn"
           title="View Registrations">
          <i class="bi bi-people"></i>
          <span>Registrations</span>
        </a>
        <!-- Attendance — only for approved / ongoing -->
        <?php if (in_array($ev['status'], ['approved','ongoing','completed'])): ?>
        <a href="attendance.php?event_id=<?= $ev['id'] ?>"
           class="ev-action-btn active-att"
           title="Mark Attendance">
          <i class="bi bi-clipboard2-check"></i>
          <span>Attendance</span>
        </a>
        <?php endif; ?>
        <!-- Delete Request button -->
        <?php if ($ev['has_pending_deletion']): ?>
        <button class="ev-action-btn pending-del" disabled title="Deletion request already pending">
          <i class="bi bi-hourglass-split"></i>
          <span>Pending</span>
        </button>
        <?php elseif ($ev['status'] !== 'deleted'): ?>
        <button
          class="ev-action-btn danger-del"
          title="Request Event Deletion"
          onclick="openDeletionModal(<?= $ev['id'] ?>, '<?= htmlspecialchars(addslashes($ev['title'])) ?>', <?= (int)$ev['reg_count'] ?>)">
          <i class="bi bi-trash3"></i>
          <span>Delete</span>
        </button>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

</main>
</div>

<!-- ══════════════════════════════════════════════════════════
     REQUEST NEW EVENT MODAL OVERLAY
════════════════════════════════════════════════════════════ -->
<div class="req-overlay" id="reqOverlay" onclick="handleOverlayClick(event)">
  <div class="req-modal" id="reqModal">

    <div class="req-modal-header">
      <div class="req-modal-title">
        <i class="bi bi-calendar-plus" style="color:var(--red);font-size:18px;"></i>
        Request New Event
      </div>
      <button class="req-close" onclick="closeRequestModal()" title="Close">&times;</button>
    </div>

    <div class="req-modal-body">

      <!-- Organization badge -->
      <div class="req-org-badge">
        <div>
          <div class="req-org-label">Submitting for Organization</div>
          <div class="req-org-name">
            <?= htmlspecialchars($staffInfo['org_name'] ?? '') ?>
            <?php if (!empty($staffInfo['org_acronym'])): ?>
              <span class="req-org-acronym">(<?= htmlspecialchars($staffInfo['org_acronym']) ?>)</span>
            <?php endif; ?>
          </div>
          <div class="req-org-dept">
            <?= htmlspecialchars($staffInfo['dept_code'] ?? '') ?> — <?= htmlspecialchars($staffInfo['dept_name'] ?? '') ?>
          </div>
        </div>
      </div>

      <form method="POST" action="actions/submit_event_request.php" id="reqEventForm" onsubmit="return reqValidateForm()">

        <!-- Title -->
        <div class="req-field">
          <label class="req-label">Event Title <span class="req-req">*</span></label>
          <input type="text" name="title" required placeholder="e.g. Engineering Summit 2027" class="req-control">
        </div>

        <!-- Description -->
        <div class="req-field">
          <label class="req-label">Description</label>
          <textarea name="description" rows="3" placeholder="Describe the event, its goals, and activities…" class="req-control"></textarea>
        </div>

        <!-- Date + Time -->
        <div class="req-row req-field">
          <div class="req-col">
            <label class="req-label">Event Date <span class="req-req">*</span></label>
            <input type="date" name="event_date" id="me_event_date" required class="req-control">
          </div>
          <div class="req-col req-col-sm">
            <label class="req-label">Start Time <span class="req-req">*</span></label>
            <input type="time" name="event_time" required class="req-control">
          </div>
        </div>

        <!-- End Date + End Time -->
        <div class="req-row req-field">
          <div class="req-col">
            <label class="req-label">End Date <span class="req-req">*</span></label>
            <input type="date" name="end_date" id="me_end_date" required class="req-control">
          </div>
          <div class="req-col req-col-sm">
            <label class="req-label">End Time <span class="req-req">*</span></label>
            <input type="time" name="end_time" value="17:00" required class="req-control">
          </div>
        </div>

        <!-- Location + Max Attendees -->
        <div class="req-row req-field">
          <div class="req-col" style="flex:2;min-width:180px;">
            <label class="req-label">Location / Venue <span class="req-req">*</span></label>
            <input type="text" name="location" required placeholder="e.g. COE Auditorium" class="req-control">
          </div>
          <div class="req-col req-col-sm">
            <label class="req-label">Max Attendees</label>
            <input type="number" name="max_attendees" value="100" min="1" class="req-control">
          </div>
        </div>

        <!-- ── ELIGIBILITY ───────────────────────────────────── -->
        <div class="req-section-divider req-field">
          <span class="req-section-label">Eligibility — Who Can Register?</span>
        </div>

        <div class="req-field">
          <label class="req-label">Event Open To <span class="req-req">*</span></label>
          <select name="eligibility_type" id="re_eligibility" onchange="reHandleEligibility()" class="req-control">
            <option value="open">Open to All Students (University-wide)</option>
            <option value="department">Specific Department (select courses below)</option>
          </select>
        </div>

        <!-- Hidden fields -->
        <input type="hidden" name="allowed_department_id"   id="re_hiddenDeptId"      value="">
        <input type="hidden" name="allowed_course_id"       id="re_hiddenCourseId"    value="">
        <input type="hidden" name="allowed_course_ids_json" id="re_hiddenCourseJson"  value="">
        <input type="hidden" name="own_dept_mode"           id="re_hiddenOwnDeptMode" value="">

        <!-- ── BLOCK: Specific Department ── -->
        <div id="re_allDeptBlock" style="display:none;">
          <div class="req-info-box req-field">
            Choose a department, then choose <strong>All Courses</strong> or select
            <strong>specific courses</strong> (multiple allowed). Optionally narrow by year level.
          </div>

          <div class="req-field">
            <label class="req-label">Select Department <span class="req-req">*</span></label>
            <select id="re_deptPicker" class="req-control" onchange="reLoadCoursesForDept()">
              <option value="">— Choose a Department —</option>
              <?php foreach ($allDepts as $d): ?>
              <option value="<?= $d['id'] ?>"
                      data-code="<?= htmlspecialchars($d['code']) ?>"
                      data-name="<?= htmlspecialchars($d['name']) ?>">
                <?= htmlspecialchars($d['code']) ?> — <?= htmlspecialchars($d['name']) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Course mode (shown after dept picked) -->
          <div id="re_courseModeBlock" style="display:none;margin-bottom:12px;">
            <label class="req-label">Course Restriction</label>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
              <label class="req-mode-btn" id="re_modeAllLabel">
                <input type="radio" name="re_course_mode" value="all" checked onchange="reCourseMode()" style="accent-color:#dc2626;">
                All Courses
              </label>
              <label class="req-mode-btn" id="re_modeSpecificLabel">
                <input type="radio" name="re_course_mode" value="specific" onchange="reCourseMode()" style="accent-color:#dc2626;">
                Specific Course(s)
              </label>
            </div>

            <!-- Specific course checkboxes -->
            <div id="re_allDeptCourseBlock" style="display:none;margin-bottom:10px;">
              <label class="req-label">
                Select Course(s) <span class="req-req">*</span>
                <span style="font-size:11px;color:var(--text-muted,#9ca3af);font-weight:400;"> — check one or more</span>
              </label>
              <div style="margin-bottom:6px;">
                <label style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:#dc2626;cursor:pointer;padding:4px 0;">
                  <input type="checkbox" id="re_selectAll" onchange="reToggleAllCourses(this)" style="accent-color:#dc2626;width:15px;height:15px;">
                  Select / Deselect All
                </label>
              </div>
              <div id="re_allDeptCourseList" class="req-course-list"></div>
            </div>

            <!-- Year Level -->
            <div id="re_yearBlock" style="display:none;margin-top:10px;">
              <label class="req-label">
                Year Level
                <span style="font-size:11px;color:var(--text-muted,#9ca3af);font-weight:400;"> — optional, blank = all year levels</span>
              </label>
              <select id="re_yearSel" name="allowed_year_level" class="req-control" onchange="reUpdateSummary()">
                <option value="">— All Year Levels —</option>
                <option value="1st Year">1st Year</option>
                <option value="2nd Year">2nd Year</option>
                <option value="3rd Year">3rd Year</option>
                <option value="4th Year">4th Year</option>
                <option value="5th Year">5th Year</option>
                <option value="Graduate">Graduate</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Eligibility summary -->
        <div id="re_eligSummary" class="req-summary-box" style="display:none;">
          <i class="bi bi-check-circle-fill"></i> <span id="re_eligText"></span>
        </div>
        <!-- ── END ELIGIBILITY ── -->

        <div class="req-actions">
          <button type="button" onclick="closeRequestModal()" class="req-cancel-btn">Cancel</button>
          <button type="submit" class="req-submit-btn" onclick="return reqValidateForm()">
            <i class="bi bi-send"></i> Submit Request
          </button>
        </div>

      </form>
    </div>
  </div>
</div>

<!-- BANNER UPLOAD MODAL -->
<div class="modal-overlay" id="bannerModal">
  <div class="modal-box">
    <button onclick="document.getElementById('bannerModal').classList.remove('active')" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:16px;font-weight:700;margin-bottom:4px;"><i class="bi bi-image" style="color:var(--red);margin-right:6px;"></i>Upload Event Banner</h3>
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:4px;">For: <strong id="bannerEventTitle"></strong></p>
    <p style="font-size:12px;color:var(--text-muted);margin-bottom:16px;">Recommended 1200×400px · Max 5 MB · JPG, PNG, WEBP</p>
    <form method="POST" enctype="multipart/form-data" action="my_events.php">
      <input type="hidden" name="upload_event_banner" value="1">
      <input type="hidden" name="event_id" id="bannerEventId">
      <div id="evBannerPreviewWrap" style="display:none;margin-bottom:14px;border-radius:10px;overflow:hidden;height:130px;">
        <img id="evBannerPreview" style="width:100%;height:100%;object-fit:cover;" src="" alt="">
      </div>
      <div style="border:2px dashed var(--border);border-radius:10px;padding:24px;text-align:center;cursor:pointer;margin-bottom:16px;" onclick="document.getElementById('evBannerFile').click()">
        <i class="bi bi-cloud-arrow-up" style="font-size:26px;color:var(--text-muted);display:block;margin-bottom:6px;"></i>
        <p style="font-size:13px;color:var(--text-muted);" id="evBannerLabel">Click to choose a banner image</p>
        <input type="file" name="event_banner" id="evBannerFile" accept="image/*" style="display:none;" onchange="previewEvBanner(this)">
      </div>
      <div style="display:flex;gap:10px;">
        <button type="button" onclick="document.getElementById('bannerModal').classList.remove('active')" class="req-cancel-btn" style="flex:1;justify-content:center;">Cancel</button>
        <button type="submit" class="req-submit-btn" style="flex:1;justify-content:center;"><i class="bi bi-upload"></i> Upload</button>
      </div>
    </form>
  </div>
</div>

<script>
// ── Modal open/close ──────────────────────────────────────────
function openRequestModal() {
  document.getElementById('reqOverlay').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeRequestModal() {
  document.getElementById('reqOverlay').classList.remove('open');
  document.body.style.overflow = '';
}
function handleOverlayClick(e) {
  if (e.target === document.getElementById('reqOverlay')) closeRequestModal();
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeRequestModal(); });

// ── Eligibility logic (matches dashboard modal exactly) ───────
function reHandleEligibility() {
  const val   = document.getElementById('re_eligibility').value;
  const blk   = document.getElementById('re_allDeptBlock');
  const hDept = document.getElementById('re_hiddenDeptId');
  const hCrs  = document.getElementById('re_hiddenCourseId');
  const hJson = document.getElementById('re_hiddenCourseJson');

  blk.style.display = 'none';
  hDept.value = ''; hCrs.value = ''; hJson.value = '';

  if (val === 'department') {
    blk.style.display = 'block';
    document.getElementById('re_deptPicker').value = '';
    document.getElementById('re_courseModeBlock').style.display = 'none';
    document.getElementById('re_allDeptCourseBlock').style.display = 'none';
    document.getElementById('re_allDeptCourseList').innerHTML = '';
    document.getElementById('re_yearBlock').style.display = 'none';
    const allRadio = document.querySelector('input[name="re_course_mode"][value="all"]');
    if (allRadio) allRadio.checked = true;
  }
  reUpdateSummary();
}

function reLoadCoursesForDept() {
  const sel     = document.getElementById('re_deptPicker');
  const deptId  = sel.value;
  const hDept   = document.getElementById('re_hiddenDeptId');
  const hCrs    = document.getElementById('re_hiddenCourseId');
  const hJson   = document.getElementById('re_hiddenCourseJson');
  const modeBlk = document.getElementById('re_courseModeBlock');
  const crseBlk = document.getElementById('re_allDeptCourseBlock');
  const list    = document.getElementById('re_allDeptCourseList');
  const yrBlk   = document.getElementById('re_yearBlock');

  hDept.value = deptId || ''; hCrs.value = ''; hJson.value = '';
  list.innerHTML = '';
  modeBlk.style.display = 'none';
  crseBlk.style.display = 'none';
  yrBlk.style.display   = 'none';

  if (!deptId) { reUpdateSummary(); return; }

  list.innerHTML = '<div style="font-size:12px;color:var(--text-muted,#9ca3af);padding:6px 0;">Loading courses…</div>';

  fetch('../get_courses_by_dept.php?dept_id=' + deptId)
    .then(r => r.json())
    .then(courses => {
      list.innerHTML = '';
      const allRadio = document.querySelector('input[name="re_course_mode"][value="all"]');
      if (allRadio) allRadio.checked = true;

      modeBlk.style.display = 'block';
      yrBlk.style.display   = 'block';

      if (!courses.length) {
        list.innerHTML = '<div style="font-size:12px;color:var(--text-muted,#9ca3af);padding:4px 0;">No courses found for this department.</div>';
        reUpdateSummary(); return;
      }

      const levels = {
        undergraduate: 'Undergraduate',
        associate:     'Associate / Short-term',
        diploma:       'Diploma',
        graduate:      'Graduate'
      };
      const byLvl = {};
      courses.forEach(c => { (byLvl[c.level] = byLvl[c.level] || []).push(c); });

      Object.entries(levels).forEach(([lvl, label]) => {
        if (!byLvl[lvl]) return;
        const g = document.createElement('div');
        g.style.cssText = 'margin-bottom:10px;';
        g.innerHTML = `<div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--text-muted,#9ca3af);margin-bottom:6px;padding-bottom:4px;border-bottom:1px solid var(--border,#e5e7eb);">${label}</div>`;
        byLvl[lvl].forEach(c => {
          const lbl = document.createElement('label');
          lbl.className = 'req-check-row';
          lbl.innerHTML = `
            <input type="checkbox" name="allowed_course_ids[]" value="${c.id}"
                   onchange="reOnCourseChange()" style="accent-color:#dc2626;width:16px;height:16px;flex-shrink:0;">
            <div>
              <span style="font-weight:600;font-size:13px;">${c.code}</span>
              <span style="color:var(--text-muted,#6b7280);font-size:12px;"> — ${c.name}</span>
            </div>`;
          g.appendChild(lbl);
        });
        list.appendChild(g);
      });
      reUpdateSummary();
    })
    .catch(() => {
      list.innerHTML = '<div style="font-size:12px;color:#dc2626;">Failed to load courses.</div>';
      reUpdateSummary();
    });
}

function reCourseMode() {
  const mode    = document.querySelector('input[name="re_course_mode"]:checked')?.value;
  const crseBlk = document.getElementById('re_allDeptCourseBlock');
  const hCrs    = document.getElementById('re_hiddenCourseId');
  const hJson   = document.getElementById('re_hiddenCourseJson');
  const selAll  = document.getElementById('re_selectAll');

  if (mode === 'all') {
    crseBlk.style.display = 'none';
    document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]').forEach(cb => cb.checked = false);
    if (selAll) selAll.checked = false;
    hCrs.value = ''; hJson.value = '';
  } else {
    crseBlk.style.display = 'block';
  }
  reUpdateSummary();
}

function reToggleAllCourses(masterCb) {
  document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]').forEach(cb => {
    cb.checked = masterCb.checked;
  });
  reOnCourseChange();
}

function reOnCourseChange() {
  const checked = [...document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]:checked')];
  const all     = [...document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]')];
  const hJson   = document.getElementById('re_hiddenCourseJson');
  const hCrs    = document.getElementById('re_hiddenCourseId');
  const selAll  = document.getElementById('re_selectAll');

  if (selAll) {
    selAll.checked = checked.length === all.length && all.length > 0;
    selAll.indeterminate = checked.length > 0 && checked.length < all.length;
  }

  if (checked.length > 0) {
    const ids = checked.map(cb => parseInt(cb.value));
    hCrs.value  = ids[0];
    hJson.value = JSON.stringify(ids);
  } else {
    hCrs.value = ''; hJson.value = '';
  }
  reUpdateSummary();
}

function reUpdateSummary() {
  const val     = document.getElementById('re_eligibility').value;
  const summary = document.getElementById('re_eligSummary');
  const text    = document.getElementById('re_eligText');
  let msg = '';

  if (val === 'open') {
    msg = 'Any WMSU student (any department, any course) can register for this event.';
  } else if (val === 'department') {
    const sel = document.getElementById('re_deptPicker');
    const opt = sel.options[sel.selectedIndex];
    if (!sel.value) { summary.style.display = 'none'; return; }

    const deptCode = opt.dataset.code;
    const deptName = opt.dataset.name;
    const mode     = document.querySelector('input[name="re_course_mode"]:checked')?.value;
    const checked  = [...document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]:checked')];
    const yrSel    = document.getElementById('re_yearSel');
    const year     = yrSel ? yrSel.value : '';
    const yearTxt  = year ? ` · ${year}` : '';

    if (mode === 'all' || !checked.length) {
      msg = `Open to ALL courses in ${deptCode} — ${deptName}${yearTxt}.`;
    } else {
      const codes = checked.map(cb => cb.closest('label').querySelector('span').textContent.trim());
      msg = `Restricted to ${deptCode} students in: ${codes.join(', ')}${yearTxt}.`;
    }
  }

  if (msg) { summary.style.display = 'block'; text.textContent = msg; }
  else      { summary.style.display = 'none'; }
}

function reqValidateForm() {
  const val = document.getElementById('re_eligibility').value;
  if (val === 'department') {
    const deptSel = document.getElementById('re_deptPicker');
    if (!deptSel.value) {
      deptSel.style.borderColor = '#dc2626';
      deptSel.focus();
      alert('Please select a department.');
      return false;
    }
    deptSel.style.borderColor = '';

    const mode = document.querySelector('input[name="re_course_mode"]:checked')?.value;
    if (mode === 'specific') {
      const checked = document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]:checked');
      if (!checked.length) {
        alert('Please select at least one course, or switch to "All Courses".');
        return false;
      }
    }
  }
  const startDate = document.getElementById('me_event_date')?.value;
  const endDate   = document.getElementById('me_end_date')?.value;
  if (startDate && endDate && endDate < startDate) {
    alert('End date must be on or after the event start date.');
    document.getElementById('me_end_date').focus();
    return false;
  }
  return true;
}

// ── Banner modal ──────────────────────────────────────────────
function openBannerModal(eventId, eventTitle) {
  document.getElementById('bannerEventId').value = eventId;
  document.getElementById('bannerEventTitle').textContent = eventTitle;
  document.getElementById('evBannerPreviewWrap').style.display = 'none';
  document.getElementById('evBannerLabel').textContent = 'Click to choose a banner image';
  document.getElementById('bannerModal').classList.add('active');
}
function previewEvBanner(input) {
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = e => {
      document.getElementById('evBannerPreview').src = e.target.result;
      document.getElementById('evBannerPreviewWrap').style.display = 'block';
      document.getElementById('evBannerLabel').textContent = input.files[0].name;
    };
    reader.readAsDataURL(input.files[0]);
  }
}
function filterEvents() {
  const q      = document.getElementById('searchInput').value.toLowerCase();
  const status = document.getElementById('statusFilter').value;
  document.querySelectorAll('#eventsGrid .event-card').forEach(card => {
    const matchQ = card.dataset.title.includes(q);
    const matchS = status === 'all' || card.dataset.status === status;
    card.style.display = matchQ && matchS ? '' : 'none';
  });
}

document.addEventListener('DOMContentLoaded', () => {
  reHandleEligibility();
  const startInput = document.getElementById('me_event_date');
  const endInput   = document.getElementById('me_end_date');
  if (startInput && endInput) {
    startInput.addEventListener('change', function() {
      endInput.min = this.value;
      if (endInput.value && endInput.value < this.value) endInput.value = this.value;
    });
  }
});
</script>

<!-- ══════════════════════════════════════════════════════════
     OFFICER DELETION REQUEST MODAL  (redesigned)
════════════════════════════════════════════════════════════ -->
<div class="del-overlay" id="delOverlay" onclick="handleDelOverlay(event)">
  <div class="del-modal" id="delModal">

    <!-- ── Header ── -->
    <div class="del-header">
      <div style="display:flex;align-items:center;gap:14px;">
        <div class="del-header-icon">
          <i class="bi bi-trash3-fill" style="color:#dc2626;font-size:20px;"></i>
        </div>
        <div>
          <div style="font-size:16px;font-weight:800;color:#111;letter-spacing:-.01em;">Request Event Deletion</div>
          <div style="font-size:12px;color:#6b7280;margin-top:1px;">Reviewed by your organizer &amp; admin before action</div>
        </div>
      </div>
      <button class="del-close-btn" onclick="closeDeletionModal()" title="Close">&times;</button>
    </div>

    <!-- ── Body ── -->
    <div class="del-body">

      <!-- Event warning banner -->
      <div class="del-event-banner">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div style="flex:1;min-width:0;">
          <div style="font-size:14px;font-weight:800;color:#92400e;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" id="delEventTitle">Event Name</div>
          <div style="font-size:12px;color:#b45309;margin-top:3px;display:flex;align-items:center;gap:6px;" id="delEventRegInfo"></div>
        </div>
      </div>

      <!-- Approval flow steps -->
      <div class="del-flow-box">
        <div style="font-size:11px;font-weight:800;color:#1e40af;text-transform:uppercase;letter-spacing:.06em;margin-bottom:10px;">
          <i class="bi bi-diagram-3"></i>&nbsp; Approval Flow
        </div>
        <div class="del-flow-step">
          <div class="del-flow-step-num">1</div>
          <span>Your request goes to your <strong>Organizer</strong> for review</span>
        </div>
        <div style="width:1px;height:10px;background:#bfdbfe;margin-left:11px;"></div>
        <div class="del-flow-step">
          <div class="del-flow-step-num">2</div>
          <span>Organizer-approved requests go to <strong>Admin</strong> for final decision</span>
        </div>
        <div style="width:1px;height:10px;background:#bfdbfe;margin-left:11px;"></div>
        <div class="del-flow-step">
          <div class="del-flow-step-num">3</div>
          <span>Registered students are <strong>notified</strong> automatically if deleted</span>
        </div>
      </div>

      <form id="delForm" method="POST" action="actions/submit_deletion_request.php">
        <input type="hidden" name="event_id" id="delEventId">

        <!-- Quick-pick reason chips -->
        <div style="margin-bottom:18px;">
          <label class="del-form-label">
            Reason for Deletion <span style="color:#dc2626;">*</span>
          </label>
          <div class="del-reason-chips" id="delReasonChips">
            <button type="button" class="del-reason-chip" data-value="Event cancelled due to scheduling conflict">
              <i class="bi bi-calendar-x"></i> Scheduling conflict
            </button>
            <button type="button" class="del-reason-chip" data-value="Event cancelled — venue unavailable">
              <i class="bi bi-building-x"></i> Venue unavailable
            </button>
            <button type="button" class="del-reason-chip" data-value="Event cancelled due to insufficient registrations">
              <i class="bi bi-person-x"></i> Low registrations
            </button>
            <button type="button" class="del-reason-chip" data-value="Event cancelled due to budget constraints">
              <i class="bi bi-piggy-bank"></i> Budget constraints
            </button>
            <button type="button" class="del-reason-chip" data-value="Event postponed / will be rescheduled">
              <i class="bi bi-arrow-repeat"></i> Postponed / reschedule
            </button>
            <button type="button" class="del-reason-chip" data-value="Event cancelled — force majeure / weather">
              <i class="bi bi-cloud-lightning"></i> Force majeure
            </button>
            <button type="button" class="del-reason-chip" data-value="other">
              <i class="bi bi-pencil"></i> Other…
            </button>
          </div>
        </div>

        <!-- Custom reason text (shown when "Other" chip selected) -->
        <div style="margin-bottom:18px;display:none;" id="delOtherWrap">
          <label class="del-form-label">Specify Your Reason <span style="color:#dc2626;">*</span></label>
          <input type="text" id="delOtherReason" class="del-input"
            placeholder="Describe the reason for deletion (min. 5 characters)…"
            oninput="validateDelForm()">
          <div class="del-char-count" id="delCharCount">0 / 200</div>
        </div>

        <!-- Additional note -->
        <div style="margin-bottom:6px;">
          <label class="del-form-label" style="display:flex;align-items:center;justify-content:space-between;">
            <span>Note to Organizer <span style="font-weight:400;color:#9ca3af;text-transform:none;font-size:11px;">(optional)</span></span>
            <span style="font-size:10px;color:#9ca3af;text-transform:none;font-weight:400;">visible to organizer &amp; admin only</span>
          </label>
          <textarea name="officer_note" id="delNote" class="del-textarea"
            placeholder="Any extra context, urgency, or special instructions for your organizer…"
            maxlength="500"></textarea>
        </div>
        <div style="font-size:11px;color:#9ca3af;display:flex;align-items:center;gap:5px;">
          <i class="bi bi-shield-lock-fill" style="color:#d1d5db;"></i>
          This note is confidential — only your organizer and admin can see it.
        </div>
      </form>
    </div>

    <!-- ── Footer ── -->
    <div class="del-footer">
      <button type="button" onclick="closeDeletionModal()" class="del-cancel-btn">
        <i class="bi bi-x-lg"></i> Cancel
      </button>
      <button type="button" onclick="submitDeletion()" id="delSubmitBtn" class="del-submit-btn" disabled>
        <i class="bi bi-send-fill"></i> Submit Request
      </button>
    </div>
  </div>
</div>

<script>
// ── Deletion modal state ──────────────────────────────────────
let _delSelectedReason = '';

function openDeletionModal(eventId, eventTitle, regCount) {
  _delSelectedReason = '';
  document.getElementById('delEventId').value   = eventId;
  document.getElementById('delEventTitle').textContent = eventTitle;

  const regEl = document.getElementById('delEventRegInfo');
  if (regCount > 0) {
    regEl.innerHTML = `<i class="bi bi-people-fill" style="color:#d97706;"></i>
      <strong style="color:#92400e;">${regCount}</strong> student(s) registered — they'll be notified if deleted`;
  } else {
    regEl.innerHTML = `<i class="bi bi-check-circle" style="color:#059669;"></i>
      <span style="color:#065f46;">No registrations yet</span>`;
  }

  // Reset chips
  document.querySelectorAll('.del-reason-chip').forEach(c => c.classList.remove('selected'));
  document.getElementById('delOtherWrap').style.display = 'none';
  document.getElementById('delOtherReason').value = '';
  document.getElementById('delCharCount').textContent = '0 / 200';
  document.getElementById('delNote').value = '';
  document.getElementById('delSubmitBtn').disabled = true;

  document.getElementById('delOverlay').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeDeletionModal() {
  document.getElementById('delOverlay').classList.remove('open');
  document.body.style.overflow = '';
}

function handleDelOverlay(e) {
  if (e.target === document.getElementById('delOverlay')) closeDeletionModal();
}

// Chip click handler
document.getElementById('delReasonChips').addEventListener('click', function(e) {
  const chip = e.target.closest('.del-reason-chip');
  if (!chip) return;

  document.querySelectorAll('.del-reason-chip').forEach(c => c.classList.remove('selected'));
  chip.classList.add('selected');
  _delSelectedReason = chip.dataset.value;

  const otherWrap = document.getElementById('delOtherWrap');
  if (_delSelectedReason === 'other') {
    otherWrap.style.display = 'block';
    document.getElementById('delOtherReason').focus();
  } else {
    otherWrap.style.display = 'none';
    document.getElementById('delOtherReason').value = '';
  }
  validateDelForm();
});

// Character counter for custom reason
document.getElementById('delOtherReason').addEventListener('input', function() {
  const len = this.value.length;
  document.getElementById('delCharCount').textContent = `${len} / 200`;
  if (len > 180) this.setAttribute('maxlength', '200');
  validateDelForm();
});

function validateDelForm() {
  const other = document.getElementById('delOtherReason').value.trim();
  const valid = _delSelectedReason &&
    (_delSelectedReason !== 'other' || other.length >= 5);
  document.getElementById('delSubmitBtn').disabled = !valid;
}

function submitDeletion() {
  let finalReason = _delSelectedReason;
  if (finalReason === 'other') {
    finalReason = document.getElementById('delOtherReason').value.trim();
    if (!finalReason) { document.getElementById('delOtherReason').focus(); return; }
  }
  if (!finalReason) return;

  const form = document.getElementById('delForm');
  let existing = form.querySelector('input[name="reason"]');
  if (existing) existing.remove();
  const hidden = document.createElement('input');
  hidden.type  = 'hidden';
  hidden.name  = 'reason';
  hidden.value = finalReason;
  form.appendChild(hidden);

  const btn = document.getElementById('delSubmitBtn');
  btn.disabled = true;
  btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Submitting…';
  form.submit();
}
</script>

<?php include 'footer.php'; ?>
</body>
</html>
