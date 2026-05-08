<?php
/**
 * officer/my_deletion_requests.php
 * Shows all deletion requests: Pending, Rejected, History (approved)
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('officer');

$officer_id  = (int)$_SESSION['user_id'];
$active_page = 'my_deletion_requests';
$page_title  = 'My Deletion Requests';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$active_tab = $_GET['tab'] ?? 'pending';
if (!in_array($active_tab, ['pending','rejected','history'])) $active_tab = 'pending';

// Fetch ALL deletion requests by this officer
try {
    $stmt = $pdo->prepare("
        SELECT dr.id AS req_id, dr.event_id, dr.reason, dr.officer_note,
               dr.status, dr.organizer_status, dr.organizer_note,
               dr.created_at, dr.resolved_at, dr.organizer_reviewed_at,
               e.title AS event_title, e.event_date, e.location, e.status AS event_status,
               o.name AS org_name, o.acronym AS org_acronym,
               ou.full_name AS organizer_name
        FROM deletion_requests dr
        JOIN events e ON dr.event_id = e.id
        LEFT JOIN organizations o ON e.org_id = o.id
        LEFT JOIN users ou ON dr.organizer_id = ou.id
        WHERE dr.officer_id = ? AND dr.requested_by_role = 'officer'
        ORDER BY dr.created_at DESC
    ");
    $stmt->execute([$officer_id]);
    $allRequests = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $allRequests = []; }

$pending  = [];
$rejected = [];
$history  = [];
foreach ($allRequests as $r) {
    if ($r['status'] === 'approved')      $history[]  = $r;
    elseif ($r['status'] === 'rejected')  $rejected[] = $r;
    else                                   $pending[]  = $r;
}

function getStatusDisplay($dr) {
    $s = $dr['status']; $o = $dr['organizer_status'];
    if ($s === 'approved') return ['label'=>'Approved — Event Deleted','color'=>'#059669','bg'=>'#ecfdf5','icon'=>'check-circle-fill'];
    if ($s === 'rejected' && $o === 'rejected') return ['label'=>'Rejected by Organizer','color'=>'#dc2626','bg'=>'#fef2f2','icon'=>'x-circle-fill'];
    if ($s === 'rejected') return ['label'=>'Rejected by Admin','color'=>'#dc2626','bg'=>'#fef2f2','icon'=>'x-circle-fill'];
    if ($o === 'forwarded') return ['label'=>'Forwarded to Admin','color'=>'#2563eb','bg'=>'#eff6ff','icon'=>'arrow-up-circle-fill'];
    return ['label'=>'Pending — Awaiting Organizer Review','color'=>'#d97706','bg'=>'#fefce8','icon'=>'hourglass-split'];
}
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
    .tab-bar { display:flex;gap:4px;background:#f3f4f6;border-radius:12px;padding:5px;margin-bottom:22px;width:fit-content; }
    .tab-btn { display:flex;align-items:center;gap:7px;padding:9px 20px;border-radius:9px;font-size:13px;font-weight:600;cursor:pointer;border:none;background:none;font-family:inherit;color:var(--text-muted);transition:all .18s;white-space:nowrap; }
    .tab-btn.active { background:#fff;color:var(--text-primary);box-shadow:0 1px 6px rgba(0,0,0,.10); }
    .tab-btn.active.tab-pending  { color:#d97706; }
    .tab-btn.active.tab-rejected { color:#dc2626; }
    .tab-btn.active.tab-history  { color:#059669; }
    .tab-badge { display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 5px;border-radius:10px;font-size:11px;font-weight:700;line-height:1; }
    .badge-pending  { background:#fef9c3;color:#92400e; }
    .badge-rejected { background:#fee2e2;color:#991b1b; }
    .badge-history  { background:#d1fae5;color:#065f46; }
    .filter-bar { display:flex;align-items:center;gap:10px;margin-bottom:18px;flex-wrap:wrap; }
    .filter-search { display:flex;align-items:center;gap:8px;background:#fff;border:1.5px solid var(--border);border-radius:9px;padding:8px 13px;flex:1;min-width:200px;transition:.18s; }
    .filter-search:focus-within { border-color:var(--red); }
    .filter-search input { border:none;outline:none;background:none;font-size:13px;width:100%;font-family:inherit; }
    .filter-select { border:1.5px solid var(--border);border-radius:9px;padding:8px 13px;font-size:13px;font-weight:500;background:#fff;cursor:pointer;color:var(--text-primary);outline:none;font-family:inherit; }
    .req-card { background:#fff;border:1px solid var(--border);border-radius:13px;overflow:hidden;margin-bottom:14px;transition:box-shadow .18s; }
    .req-card:hover { box-shadow:0 4px 18px rgba(0,0,0,.07); }
    .req-card-top { padding:16px 20px;display:flex;align-items:flex-start;gap:14px;border-bottom:1px solid var(--border); }
    .req-card-body { padding:16px 20px; }
    .badge-chip { display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;padding:4px 10px;border-radius:20px; }
    .info-row { display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text-muted);margin-bottom:5px; }
    .reason-box { background:#fafafa;border:1px solid var(--border);border-radius:8px;padding:10px 14px;font-size:13px;color:var(--text);line-height:1.6; }
    .timeline { display:flex;flex-direction:column;gap:0;margin-top:14px; }
    .timeline-step { display:flex;gap:14px;align-items:flex-start;padding-bottom:14px;position:relative; }
    .timeline-step:not(:last-child)::before { content:'';position:absolute;left:15px;top:30px;bottom:0;width:2px;background:#e5e7eb; }
    .timeline-dot { width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:14px;z-index:1; }
    .timeline-content { flex:1;padding-top:5px; }
    .timeline-label { font-size:13px;font-weight:600; }
    .timeline-sub { font-size:12px;color:var(--text-muted);margin-top:2px; }
    .empty-state { padding:60px 20px;text-align:center;background:#fff;border:1px solid var(--border);border-radius:12px; }
    .alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px;margin-bottom:16px; }
    .alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
    .alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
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

  <div class="page-header" style="margin-bottom:20px;">
    <div>
      <div class="page-title"><i class="bi bi-trash3" style="color:#dc2626;margin-right:8px;"></i>My Deletion Requests</div>
      <div class="page-sub">Track and review all your event deletion requests</div>
    </div>
  </div>

  <!-- Tab Bar -->
  <div class="tab-bar">
    <button class="tab-btn tab-pending <?= $active_tab==='pending' ? 'active' : '' ?>" onclick="switchTab('pending')">
      <i class="bi bi-hourglass-split"></i> Pending
      <span class="tab-badge badge-pending"><?= count($pending) ?></span>
    </button>
    <button class="tab-btn tab-rejected <?= $active_tab==='rejected' ? 'active' : '' ?>" onclick="switchTab('rejected')">
      <i class="bi bi-x-circle"></i> Rejected
      <span class="tab-badge badge-rejected"><?= count($rejected) ?></span>
    </button>
    <button class="tab-btn tab-history <?= $active_tab==='history' ? 'active' : '' ?>" onclick="switchTab('history')">
      <i class="bi bi-clock-history"></i> History
      <span class="tab-badge badge-history"><?= count($history) ?></span>
    </button>
  </div>

  <!-- Filter Bar -->
  <div class="filter-bar">
    <div class="filter-search">
      <i class="bi bi-search" style="color:var(--text-muted);font-size:14px;flex-shrink:0;"></i>
      <input type="text" id="filterSearch" placeholder="Search by event name or reason…" oninput="applyFilter()">
    </div>
    <select class="filter-select" id="filterSort" onchange="applyFilter()">
      <option value="newest">Newest First</option>
      <option value="oldest">Oldest First</option>
    </select>
  </div>

  <!-- ═══════ TAB: PENDING ═══════ -->
  <div id="tab-pending" class="tab-panel" style="display:<?= $active_tab==='pending' ? 'block':'none' ?>;">
    <?php if (empty($pending)): ?>
    <div class="empty-state">
      <i class="bi bi-hourglass" style="font-size:40px;color:var(--text-muted);opacity:.3;display:block;margin-bottom:12px;"></i>
      <p style="font-size:14px;font-weight:500;">No pending deletion requests.</p>
      <p style="font-size:13px;color:var(--text-muted);margin-top:4px;">Requests awaiting organizer or admin review will appear here.</p>
    </div>
    <?php else: ?>
    <div style="background:#fefce8;border:1px solid #fde68a;border-radius:10px;padding:13px 16px;margin-bottom:18px;font-size:12px;color:#92400e;display:flex;align-items:center;gap:10px;">
      <i class="bi bi-hourglass-split" style="font-size:16px;flex-shrink:0;"></i>
      <span>These requests are awaiting review. You'll be notified once a decision is made.</span>
    </div>
    <div id="pending-list">
    <?php foreach ($pending as $r):
      $si = getStatusDisplay($r); $evDate = new DateTime($r['event_date']); $os = $r['organizer_status'];
    ?>
    <div class="req-card" data-title="<?= strtolower(htmlspecialchars($r['event_title'])) ?>" data-reason="<?= strtolower(htmlspecialchars($r['reason'])) ?>" data-date="<?= $r['created_at'] ?>">
      <div class="req-card-top">
        <div style="width:42px;height:42px;border-radius:10px;background:#fefce8;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
          <i class="bi bi-hourglass-split" style="color:#d97706;font-size:18px;"></i>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="font-size:15px;font-weight:700;margin-bottom:6px;"><?= htmlspecialchars($r['event_title']) ?></div>
          <span class="badge-chip" style="background:<?= $si['bg'] ?>;color:<?= $si['color'] ?>;"><i class="bi bi-<?= $si['icon'] ?>"></i> <?= $si['label'] ?></span>
          <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:12px;">
            <div class="info-row"><i class="bi bi-calendar3"></i> <?= $evDate->format('M d, Y · g:i A') ?></div>
            <div class="info-row"><i class="bi bi-geo-alt"></i> <?= htmlspecialchars($r['location'] ?? 'TBA') ?></div>
          </div>
        </div>
        <div style="font-size:11px;color:var(--text-muted);white-space:nowrap;text-align:right;">Submitted<br><?= date('M d, Y', strtotime($r['created_at'])) ?></div>
      </div>
      <div class="req-card-body">
        <div style="margin-bottom:14px;">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Your Reason</div>
          <div class="reason-box"><?= htmlspecialchars($r['reason']) ?></div>
        </div>
        <?php if (!empty($r['officer_note'])): ?>
        <div style="margin-bottom:14px;">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Your Note to Organizer</div>
          <div class="reason-box" style="background:#eff6ff;border-color:#bfdbfe;color:#1e40af;font-size:12px;"><?= htmlspecialchars($r['officer_note']) ?></div>
        </div>
        <?php endif; ?>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:10px;">Request Progress</div>
        <div class="timeline">
          <div class="timeline-step">
            <div class="timeline-dot" style="background:#ecfdf5;color:#059669;"><i class="bi bi-check-lg"></i></div>
            <div class="timeline-content"><div class="timeline-label" style="color:#059669;">Submitted</div><div class="timeline-sub"><?= date('M d, Y g:i A', strtotime($r['created_at'])) ?></div></div>
          </div>
          <?php $orgDot = match($os) { 'forwarded'=>['bg'=>'#ecfdf5','fg'=>'#059669','icon'=>'check-lg'], 'rejected'=>['bg'=>'#fef2f2','fg'=>'#dc2626','icon'=>'x-lg'], default=>['bg'=>'#fefce8','fg'=>'#d97706','icon'=>'hourglass-split'] }; ?>
          <div class="timeline-step">
            <div class="timeline-dot" style="background:<?= $orgDot['bg'] ?>;color:<?= $orgDot['fg'] ?>;"><i class="bi bi-<?= $orgDot['icon'] ?>"></i></div>
            <div class="timeline-content">
              <?php if ($os === 'forwarded'): ?>
              <div class="timeline-label" style="color:#059669;">Organizer Approved — Forwarded to Admin</div>
              <div class="timeline-sub"><?= $r['organizer_reviewed_at'] ? date('M d, Y', strtotime($r['organizer_reviewed_at'])) : '' ?><?= $r['organizer_name'] ? ' · by '.htmlspecialchars($r['organizer_name']) : '' ?></div>
              <?php if (!empty($r['organizer_note'])): ?><div style="margin-top:6px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:7px 10px;font-size:12px;color:#065f46;"><i class="bi bi-chat-left-text"></i> <?= htmlspecialchars($r['organizer_note']) ?></div><?php endif; ?>
              <?php else: ?>
              <div class="timeline-label" style="color:#d97706;">Awaiting Organizer Review</div>
              <div class="timeline-sub">Your organizer has been notified</div>
              <?php endif; ?>
            </div>
          </div>
          <?php $adminDot = ($os==='forwarded') ? ['bg'=>'#fefce8','fg'=>'#d97706','icon'=>'hourglass-split','label'=>'Admin Review Pending'] : ['bg'=>'#f3f4f6','fg'=>'#9ca3af','icon'=>'dash-circle','label'=>'Waiting (organizer must approve first)']; ?>
          <div class="timeline-step">
            <div class="timeline-dot" style="background:<?= $adminDot['bg'] ?>;color:<?= $adminDot['fg'] ?>;"><i class="bi bi-<?= $adminDot['icon'] ?>"></i></div>
            <div class="timeline-content"><div class="timeline-label" style="color:<?= $adminDot['fg'] ?>;"><?= $adminDot['label'] ?></div></div>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- ═══════ TAB: REJECTED ═══════ -->
  <div id="tab-rejected" class="tab-panel" style="display:<?= $active_tab==='rejected' ? 'block':'none' ?>;">
    <?php if (empty($rejected)): ?>
    <div class="empty-state">
      <i class="bi bi-x-circle" style="font-size:40px;color:var(--text-muted);opacity:.3;display:block;margin-bottom:12px;"></i>
      <p style="font-size:14px;font-weight:500;">No rejected requests.</p>
      <p style="font-size:13px;color:var(--text-muted);margin-top:4px;">Requests rejected by organizer or admin will appear here.</p>
    </div>
    <?php else: ?>
    <div style="background:#fef2f2;border:1px solid #fca5a5;border-radius:10px;padding:13px 16px;margin-bottom:18px;font-size:12px;color:#991b1b;display:flex;align-items:center;gap:10px;">
      <i class="bi bi-x-circle-fill" style="font-size:16px;flex-shrink:0;"></i>
      <span>These requests were rejected. Review the reason provided by the organizer or admin.</span>
    </div>
    <div id="rejected-list">
    <?php foreach ($rejected as $r):
      $si = getStatusDisplay($r); $evDate = new DateTime($r['event_date']); $os = $r['organizer_status'];
    ?>
    <div class="req-card" data-title="<?= strtolower(htmlspecialchars($r['event_title'])) ?>" data-reason="<?= strtolower(htmlspecialchars($r['reason'])) ?>" data-date="<?= $r['created_at'] ?>">
      <div class="req-card-top">
        <div style="width:42px;height:42px;border-radius:10px;background:#fef2f2;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
          <i class="bi bi-x-circle" style="color:#dc2626;font-size:18px;"></i>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="font-size:15px;font-weight:700;margin-bottom:6px;"><?= htmlspecialchars($r['event_title']) ?></div>
          <span class="badge-chip" style="background:<?= $si['bg'] ?>;color:<?= $si['color'] ?>;"><i class="bi bi-<?= $si['icon'] ?>"></i> <?= $si['label'] ?></span>
          <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:12px;">
            <div class="info-row"><i class="bi bi-calendar3"></i> <?= $evDate->format('M d, Y · g:i A') ?></div>
            <div class="info-row"><i class="bi bi-geo-alt"></i> <?= htmlspecialchars($r['location'] ?? 'TBA') ?></div>
          </div>
        </div>
        <div style="font-size:11px;color:var(--text-muted);white-space:nowrap;text-align:right;">
          Submitted<br><?= date('M d, Y', strtotime($r['created_at'])) ?>
          <?php $rejDate = $r['resolved_at'] ?? $r['organizer_reviewed_at']; ?>
          <?php if ($rejDate): ?><br><span style="color:#dc2626;">Rejected <?= date('M d, Y', strtotime($rejDate)) ?></span><?php endif; ?>
        </div>
      </div>
      <div class="req-card-body">
        <div style="margin-bottom:14px;">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Your Reason for Deletion</div>
          <div class="reason-box"><?= htmlspecialchars($r['reason']) ?></div>
        </div>
        <?php if (!empty($r['organizer_note'])): ?>
        <div style="margin-bottom:14px;">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#dc2626;margin-bottom:6px;"><?= $os==='rejected' ? "Organizer's" : "Admin's" ?> Rejection Reason</div>
          <div class="reason-box" style="background:#fef2f2;border-color:#fca5a5;color:#991b1b;"><?= htmlspecialchars($r['organizer_note']) ?></div>
        </div>
        <?php endif; ?>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:10px;">Request Progress</div>
        <div class="timeline">
          <div class="timeline-step">
            <div class="timeline-dot" style="background:#ecfdf5;color:#059669;"><i class="bi bi-check-lg"></i></div>
            <div class="timeline-content"><div class="timeline-label" style="color:#059669;">Submitted</div><div class="timeline-sub"><?= date('M d, Y g:i A', strtotime($r['created_at'])) ?></div></div>
          </div>
          <div class="timeline-step">
            <div class="timeline-dot" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-x-lg"></i></div>
            <div class="timeline-content">
              <?php if ($os === 'rejected'): ?>
              <div class="timeline-label" style="color:#dc2626;">Rejected by Organizer</div>
              <div class="timeline-sub"><?= $r['organizer_reviewed_at'] ? date('M d, Y', strtotime($r['organizer_reviewed_at'])) : '' ?><?= $r['organizer_name'] ? ' · by '.htmlspecialchars($r['organizer_name']) : '' ?></div>
              <?php else: ?>
              <div class="timeline-label" style="color:#059669;">Organizer Approved — Forwarded to Admin</div>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($os !== 'rejected'): ?>
          <div class="timeline-step">
            <div class="timeline-dot" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-x-lg"></i></div>
            <div class="timeline-content">
              <div class="timeline-label" style="color:#dc2626;">Rejected by Admin</div>
              <div class="timeline-sub"><?= $r['resolved_at'] ? date('M d, Y g:i A', strtotime($r['resolved_at'])) : '' ?></div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- ═══════ TAB: HISTORY (approved) ═══════ -->
  <div id="tab-history" class="tab-panel" style="display:<?= $active_tab==='history' ? 'block':'none' ?>;">
    <?php if (empty($history)): ?>
    <div class="empty-state">
      <i class="bi bi-clock-history" style="font-size:40px;color:var(--text-muted);opacity:.3;display:block;margin-bottom:12px;"></i>
      <p style="font-size:14px;font-weight:500;">No deletion history yet.</p>
      <p style="font-size:13px;color:var(--text-muted);margin-top:4px;">Events approved for deletion by admin will appear here.</p>
    </div>
    <?php else: ?>
    <div style="background:#ecfdf5;border:1px solid #6ee7b7;border-radius:10px;padding:13px 16px;margin-bottom:18px;font-size:12px;color:#065f46;display:flex;align-items:center;gap:10px;">
      <i class="bi bi-check-circle-fill" style="font-size:16px;flex-shrink:0;"></i>
      <span>These events were approved for deletion by admin. Registered students were notified.</span>
    </div>
    <div id="history-list">
    <?php foreach ($history as $r):
      $evDate = new DateTime($r['event_date']); $os = $r['organizer_status'];
    ?>
    <div class="req-card" data-title="<?= strtolower(htmlspecialchars($r['event_title'])) ?>" data-reason="<?= strtolower(htmlspecialchars($r['reason'])) ?>" data-date="<?= $r['created_at'] ?>">
      <div class="req-card-top">
        <div style="width:42px;height:42px;border-radius:10px;background:#ecfdf5;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
          <i class="bi bi-check-circle" style="color:#059669;font-size:18px;"></i>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="font-size:15px;font-weight:700;margin-bottom:6px;"><?= htmlspecialchars($r['event_title']) ?></div>
          <span class="badge-chip" style="background:#ecfdf5;color:#059669;"><i class="bi bi-check-circle-fill"></i> Approved — Event Deleted</span>
          <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:12px;">
            <div class="info-row"><i class="bi bi-calendar3"></i> <?= $evDate->format('M d, Y · g:i A') ?></div>
            <div class="info-row"><i class="bi bi-geo-alt"></i> <?= htmlspecialchars($r['location'] ?? 'TBA') ?></div>
          </div>
        </div>
        <div style="font-size:11px;color:var(--text-muted);white-space:nowrap;text-align:right;">
          Submitted<br><?= date('M d, Y', strtotime($r['created_at'])) ?>
          <?php if ($r['resolved_at']): ?><br><span style="color:#059669;">Deleted <?= date('M d, Y', strtotime($r['resolved_at'])) ?></span><?php endif; ?>
        </div>
      </div>
      <div class="req-card-body">
        <div style="margin-bottom:14px;">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Reason for Deletion</div>
          <div class="reason-box"><?= htmlspecialchars($r['reason']) ?></div>
        </div>
        <?php if (!empty($r['officer_note'])): ?>
        <div style="margin-bottom:14px;">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Your Note to Organizer</div>
          <div class="reason-box" style="background:#eff6ff;border-color:#bfdbfe;color:#1e40af;font-size:12px;"><?= htmlspecialchars($r['officer_note']) ?></div>
        </div>
        <?php endif; ?>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:10px;">Request Progress</div>
        <div class="timeline">
          <div class="timeline-step">
            <div class="timeline-dot" style="background:#ecfdf5;color:#059669;"><i class="bi bi-check-lg"></i></div>
            <div class="timeline-content"><div class="timeline-label" style="color:#059669;">Submitted</div><div class="timeline-sub"><?= date('M d, Y g:i A', strtotime($r['created_at'])) ?></div></div>
          </div>
          <div class="timeline-step">
            <div class="timeline-dot" style="background:#ecfdf5;color:#059669;"><i class="bi bi-check-lg"></i></div>
            <div class="timeline-content">
              <div class="timeline-label" style="color:#059669;">Organizer Approved — Forwarded to Admin</div>
              <?php if ($r['organizer_reviewed_at']): ?><div class="timeline-sub"><?= date('M d, Y', strtotime($r['organizer_reviewed_at'])) ?><?= $r['organizer_name'] ? ' · by '.htmlspecialchars($r['organizer_name']) : '' ?></div><?php endif; ?>
              <?php if (!empty($r['organizer_note'])): ?><div style="margin-top:6px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:7px 10px;font-size:12px;color:#065f46;"><i class="bi bi-chat-left-text"></i> <?= htmlspecialchars($r['organizer_note']) ?></div><?php endif; ?>
            </div>
          </div>
          <div class="timeline-step">
            <div class="timeline-dot" style="background:#ecfdf5;color:#059669;"><i class="bi bi-check-lg"></i></div>
            <div class="timeline-content">
              <div class="timeline-label" style="color:#059669;">Admin Approved — Event Deleted</div>
              <?php if ($r['resolved_at']): ?><div class="timeline-sub"><?= date('M d, Y g:i A', strtotime($r['resolved_at'])) ?></div><?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

</main>
</div>

<script>
function switchTab(tab) {
  document.querySelectorAll('.tab-panel').forEach(p => p.style.display = 'none');
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById('tab-' + tab).style.display = 'block';
  document.querySelector('.tab-btn.tab-' + tab).classList.add('active');
  document.getElementById('filterSearch').value = '';
  applyFilter();
  const url = new URL(window.location);
  url.searchParams.set('tab', tab);
  window.history.replaceState({}, '', url);
}

function applyFilter() {
  const q    = document.getElementById('filterSearch').value.toLowerCase();
  const sort = document.getElementById('filterSort').value;
  const activePanel = [...document.querySelectorAll('.tab-panel')].find(p => p.style.display !== 'none');
  if (!activePanel) return;
  const list = activePanel.querySelector('[id$="-list"]');
  if (!list) return;
  const cards = [...list.querySelectorAll('.req-card')];
  cards.forEach(card => {
    const match = (card.dataset.title||'').includes(q) || (card.dataset.reason||'').includes(q);
    card.style.display = match ? '' : 'none';
  });
  cards.filter(c => c.style.display !== 'none')
       .sort((a,b) => { const da=new Date(a.dataset.date),db=new Date(b.dataset.date); return sort==='newest'?db-da:da-db; })
       .forEach(c => list.appendChild(c));
}
</script>

<?php include 'footer.php'; ?>
</body>
</html>
