<?php
/**
 * admin/all_requests.php
 *
 * Unified Requests Centre — all four request types in one place:
 *   1. Event Requests   (flagged, awaiting admin review)
 *   2. Event Deletions  (organizer wants to delete a live event)
 *   3. Organization Approvals (organizer created a new org, needs admin sign-off)
 *   4. User Actions     (admin-initiated: suspend / reactivate / delete a user account)
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_once '../audit_helper.php';
require_login('admin');

$admin_id    = (int)$_SESSION['user_id'];
$active_page = 'event_requests';   // keeps sidebar "Event Requests" highlighted

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

/* ══════════════════════════════════════════════════════════════
   1. EVENT REQUESTS — flagged, organizer-approved, admin-pending
   ══════════════════════════════════════════════════════════════ */
try {
    $pendingEvents = $pdo->query("
        SELECT er.*,
               o.name  AS org_name, o.acronym AS org_acronym,
               su.full_name AS staff_name,
               ou.full_name AS organizer_name,
               d.name  AS dept_name,  d.code AS dept_code,
               cd.code AS allowed_dept_code,
               c.code  AS allowed_course_code,
               (SELECT COUNT(*) FROM event_request_course_eligibility rce WHERE rce.request_id = er.id) AS course_count
        FROM event_requests er
        JOIN organizations o  ON er.org_id       = o.id
        JOIN users        su  ON er.officer_id    = su.id
        JOIN departments   d  ON er.department_id = d.id
        LEFT JOIN users   ou  ON er.organizer_id  = ou.id
        LEFT JOIN departments cd ON er.allowed_department_id = cd.id
        LEFT JOIN courses      c ON er.allowed_course_id     = c.id
        WHERE er.organizer_status = 'approved'
          AND er.admin_status     = 'pending'
          AND (er.auto_approved   = 0 OR er.auto_approved IS NULL)
        ORDER BY er.organizer_reviewed_at ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $pendingEvents = []; }

$autoApprovedCount = 0;
try { $autoApprovedCount = (int)$pdo->query("SELECT COUNT(*) FROM event_requests WHERE auto_approved=1")->fetchColumn(); } catch(PDOException $e){}

/* ══════════════════════════════════════════════════════════════
   2. EVENT DELETION REQUESTS
   ══════════════════════════════════════════════════════════════ */
try {
    $pendingDeletions = $pdo->query("
        SELECT dr.id AS req_id, dr.event_id, dr.reason, dr.created_at,
               dr.requested_by_role, dr.officer_id, dr.officer_note,
               dr.organizer_status, dr.organizer_note,
               e.title AS event_title, e.event_date, e.location, e.max_attendees, e.status AS event_status,
               u.full_name AS requester_name, u.email AS requester_email,
               ou.full_name AS officer_name, ou.email AS officer_email,
               o.name AS org_name, o.acronym AS org_acronym,
               d.name AS dept_name, d.code AS dept_code,
               (SELECT COUNT(*) FROM registrations rr WHERE rr.event_id = e.id) AS reg_count
        FROM deletion_requests dr
        JOIN events        e ON dr.event_id    = e.id
        LEFT JOIN users    u ON dr.organizer_id = u.id
        LEFT JOIN users   ou ON dr.officer_id   = ou.id
        LEFT JOIN organizations o ON e.org_id   = o.id
        LEFT JOIN departments   d ON e.department_id = d.id
        WHERE dr.status = 'pending'
          AND (dr.requested_by_role = 'organizer'
               OR (dr.requested_by_role = 'officer' AND dr.organizer_status = 'forwarded'))
        ORDER BY dr.created_at ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $pendingDeletions = []; }

/* ══════════════════════════════════════════════════════════════
   3. ORGANIZATION APPROVAL REQUESTS (organizer-created, pending)
   ══════════════════════════════════════════════════════════════ */
try {
    $pendingOrgs = $pdo->query("
        SELECT o.*, d.name AS dept_name, d.code AS dept_code,
               u.full_name AS requester_name, u.email AS requester_email
        FROM organizations o
        LEFT JOIN departments d ON o.department_id = d.id
        LEFT JOIN users       u ON o.requested_by  = u.id
        WHERE o.status = 'pending'
        ORDER BY o.created_at ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $pendingOrgs = []; }


/* ══════════════════════════════════════════════════════════════
   4. ORGANIZATION DELETION REQUESTS
   ══════════════════════════════════════════════════════════════ */
$pendingOrgDeletions = [];
try {
    // Only query if the table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'org_deletion_requests'")->rowCount();
    if ($tableCheck > 0) {
        $pendingOrgDeletions = $pdo->query("
            SELECT odr.id AS req_id, odr.org_id, odr.reason, odr.created_at,
                   odr.requested_by,
                   o.name AS org_name, o.acronym AS org_acronym, o.type AS org_type,
                   o.status AS org_status, o.description AS org_description,
                   d.name AS dept_name, d.code AS dept_code,
                   u.full_name AS requester_name, u.email AS requester_email, u.role AS requester_role
            FROM org_deletion_requests odr
            JOIN organizations o ON odr.org_id = o.id
            LEFT JOIN departments d ON o.department_id = d.id
            LEFT JOIN users u ON odr.requested_by = u.id
            WHERE odr.status = 'pending'
            ORDER BY odr.created_at ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) { $pendingOrgDeletions = []; }

/* ── Badge counts for tab labels ─────────────────────────────── */
$cntEvents      = count($pendingEvents);
$cntDeletions   = count($pendingDeletions);
$cntOrgs        = count($pendingOrgs);
$cntOrgDels     = count($pendingOrgDeletions);
$totalPending   = $cntEvents + $cntDeletions + $cntOrgs + $cntOrgDels;

/* ── Helper: eligibility badge ───────────────────────────────── */
function eligibilityBadge($r) {
    $deptCode   = htmlspecialchars($r['allowed_dept_code']   ?? '—');
    $courseCode = htmlspecialchars($r['allowed_course_code'] ?? '—');
    $year       = htmlspecialchars($r['allowed_year_level']  ?? '');
    $yearSuffix = $year ? " · {$year}" : '';
    $courseCount = (int)($r['course_count'] ?? 0);

    switch ($r['eligibility_type'] ?? 'open') {
        case 'department':
            return '<span class="elig-badge dept">Dept: '.$deptCode.$yearSuffix.'</span>';
        case 'dept_course':
            $label = $courseCount > 1 ? $courseCode.' +'.($courseCount-1).' more' : $courseCode;
            return '<span class="elig-badge course">'.$deptCode.': '.$label.$yearSuffix.'</span>';
        case 'course':
            return '<span class="elig-badge course">Course: '.$courseCode.$yearSuffix.'</span>';
        case 'specific':
            return '<span class="elig-badge specific">'.$courseCode.' '.$year.'</span>';
        default:
            return '<span class="elig-badge open">Open to All</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>All Requests – Admin – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
  <style>
    /* ── Tab bar ─────────────────────────────────────────────── */
    .req-tabs { display:flex; gap:0; border-bottom:2px solid var(--border); margin-bottom:26px; overflow-x:auto; }
    .req-tab  { background:none; border:none; padding:11px 22px; font-size:13px; font-weight:600;
                color:var(--text-muted); cursor:pointer; border-bottom:2px solid transparent;
                margin-bottom:-2px; transition:.15s; white-space:nowrap; display:flex; align-items:center; gap:7px; }
    .req-tab.active { color:var(--red); border-bottom-color:var(--red); }
    .req-tab:hover:not(.active) { color:var(--text-primary); }
    .tab-badge { background:#dc2626; color:#fff; font-size:10px; font-weight:700;
                 padding:1px 7px; border-radius:20px; }
    .tab-badge.grey { background:#e5e7eb; color:#6b7280; }

    /* ── Summary stat cards ──────────────────────────────────── */
    .stat-row  { display:grid; grid-template-columns:repeat(auto-fill,minmax(200px,1fr)); gap:14px; margin-bottom:26px; }
    .stat-card { border-radius:12px; padding:16px 20px; display:flex; align-items:center; gap:14px; }
    .stat-card .sc-icon { font-size:26px; flex-shrink:0; }
    .stat-card .sc-val  { font-size:22px; font-weight:800; line-height:1; }
    .stat-card .sc-lbl  { font-size:12px; margin-top:2px; }

    /* ── Alert ───────────────────────────────────────────────── */
    .alert { padding:12px 16px; border-radius:8px; font-size:13px; display:flex; align-items:center; gap:8px; margin-bottom:20px; }
    .alert-success { background:#ecfdf5; border:1px solid #6ee7b7; color:#065f46; }
    .alert-error   { background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; }

    /* ── Request cards (event requests) ─────────────────────── */
    .req-card  { background:#fff; border:1px solid var(--border); border-radius:14px; margin-bottom:18px;
                 box-shadow:var(--shadow-sm); overflow:hidden; }
    .req-card-header { padding:16px 20px 12px; border-bottom:1px solid var(--border);
                       display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap; }
    .req-card-body   { padding:16px 20px; }
    .req-card-footer { padding:0 20px 16px; display:flex; gap:10px; flex-wrap:wrap; }

    .detail-label { font-size:11px; font-weight:600; color:var(--text-muted); margin-bottom:2px; display:block; text-transform:uppercase; letter-spacing:.04em; }
    .detail-val   { font-size:13px; font-weight:500; }
    .detail-grid  { display:grid; grid-template-columns:repeat(auto-fill,minmax(170px,1fr)); gap:14px; margin-bottom:14px; }

    .elig-badge { font-size:11px; font-weight:600; padding:3px 10px; border-radius:20px; display:inline-block; }
    .elig-badge.open     { background:#dcfce7; color:#16a34a; }
    .elig-badge.dept     { background:#dbeafe; color:#1d4ed8; }
    .elig-badge.course   { background:#dbeafe; color:#1d4ed8; }
    .elig-badge.specific { background:#ede9fe; color:#6d28d9; }

    /* ── Deletion request table ──────────────────────────────── */
    .del-table { width:100%; border-collapse:collapse; font-size:13px; }
    .del-table th { padding:10px 16px; text-align:left; font-size:10px; font-weight:700;
                    color:var(--text-muted); text-transform:uppercase; letter-spacing:.05em;
                    border-bottom:1px solid var(--border); background:#f9fafb; }
    .del-table td { padding:11px 16px; border-bottom:1px solid #f3f4f6; vertical-align:middle; }
    .del-table tr:last-child td { border-bottom:none; }
    .del-table tr:hover td { background:#fef2f2; }

    /* ── Org requests table ──────────────────────────────────── */
    .org-table { width:100%; border-collapse:collapse; font-size:13px; }
    .org-table th { padding:10px 16px; text-align:left; font-size:10px; font-weight:700;
                    color:var(--text-muted); text-transform:uppercase; letter-spacing:.05em;
                    border-bottom:1px solid var(--border); background:#f9fafb; }
    .org-table td { padding:11px 16px; border-bottom:1px solid #f3f4f6; vertical-align:middle; }
    .org-table tr:last-child td { border-bottom:none; }
    .org-table tr:hover td { background:#fef9f9; }
    /* ── Action buttons ──────────────────────────────────────── */
    .btn-approve { background:#059669; color:#fff; border:none; padding:6px 14px; border-radius:7px;
                   font-size:12px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:5px; transition:.13s; }
    .btn-approve:hover { background:#047857; }
    .btn-reject  { background:#fef2f2; color:#dc2626; border:1px solid #fca5a5; padding:6px 14px; border-radius:7px;
                   font-size:12px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:5px; transition:.13s; }
    .btn-reject:hover  { background:#fee2e2; }    /* ── Empty state ─────────────────────────────────────────── */
    .empty-state { text-align:center; padding:60px 24px; color:var(--text-muted); }
    .empty-state i { font-size:48px; display:block; margin-bottom:14px; opacity:.3; }
    .empty-state p { font-size:14px; font-weight:600; }

    /* ── Modal ───────────────────────────────────────────────── */
    .modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:600;
                     display:none; align-items:center; justify-content:center; padding:16px; }
    .modal-overlay.open { display:flex; animation:fadeIn .2s ease; }
    @keyframes fadeIn { from{opacity:0} to{opacity:1} }
    .modal-box { background:#fff; border-radius:18px; width:100%; max-width:520px; position:relative;
                 box-shadow:0 20px 60px rgba(0,0,0,.18); max-height:92vh; overflow-y:auto; }
    .modal-head { padding:22px 24px 16px; border-bottom:1px solid var(--border); display:flex; align-items:center; gap:10px; }
    .modal-head-icon { width:38px; height:38px; border-radius:10px; display:flex; align-items:center;
                       justify-content:center; font-size:18px; flex-shrink:0; }
    .modal-body { padding:20px 24px; }
    .modal-foot { padding:0 24px 20px; display:flex; gap:10px; justify-content:flex-end; }
    .modal-close { position:absolute; top:14px; right:16px; background:none; border:none;
                   font-size:20px; cursor:pointer; color:var(--text-muted); line-height:1; }
    .form-label  { font-size:12px; font-weight:600; color:var(--text-muted); display:block; margin-bottom:5px; }
    .form-ctrl   { width:100%; border:1px solid var(--border); border-radius:8px; padding:9px 12px;
                   font-size:13px; font-family:inherit; resize:vertical; }
    .form-ctrl:focus { outline:none; border-color:var(--red); }

    /* ── Tabs panel hidden ───────────────────────────────────── */
    .req-panel { display:none; }
    .req-panel.active { display:block; }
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

  <!-- Page header -->
  <div class="page-header" style="margin-bottom:22px;">
    <div>
      <div class="page-title">All Requests</div>
      <div class="page-sub">Event approvals · Event deletions · Organization approvals · User management</div>
    </div>
  </div>

  <!-- Summary stat cards -->
  <div class="stat-row">
    <div class="stat-card" style="background:#fef2f2;border:1px solid #fecaca;">
      <i class="bi bi-inbox-fill sc-icon" style="color:#dc2626;"></i>
      <div>
        <div class="sc-val" style="color:#dc2626;"><?= $cntEvents ?></div>
        <div class="sc-lbl" style="color:#991b1b;">Event Requests</div>
      </div>
    </div>
    <div class="stat-card" style="background:#fff7ed;border:1px solid #fed7aa;">
      <i class="bi bi-trash3-fill sc-icon" style="color:#c2410c;"></i>
      <div>
        <div class="sc-val" style="color:#c2410c;"><?= $cntDeletions ?></div>
        <div class="sc-lbl" style="color:#92400e;">Deletion Requests</div>
      </div>
    </div>
    <div class="stat-card" style="background:#faf5ff;border:1px solid #e9d5ff;">
      <i class="bi bi-diagram-3-fill sc-icon" style="color:#7c3aed;"></i>
      <div>
        <div class="sc-val" style="color:#7c3aed;"><?= $cntOrgs ?></div>
        <div class="sc-lbl" style="color:#6d28d9;">Org Approvals</div>
      </div>
    </div>
    <div class="stat-card" style="background:#fdf2f8;border:1px solid #f5d0e8;">
      <i class="bi bi-building-x sc-icon" style="color:#be185d;"></i>
      <div>
        <div class="sc-val" style="color:#be185d;"><?= $cntOrgDels ?></div>
        <div class="sc-lbl" style="color:#9d174d;">Org Deletion Requests</div>
      </div>
    </div>
    <div class="stat-card" style="background:#f0fdf4;border:1px solid #bbf7d0;">
      <i class="bi bi-lightning-charge-fill sc-icon" style="color:#16a34a;"></i>
      <div>
        <div class="sc-val" style="color:#16a34a;"><?= $autoApprovedCount ?></div>
        <div class="sc-lbl" style="color:#166534;">Auto-Approved Events</div>
      </div>
    </div>
  </div>

  <!-- Tab bar -->
  <div class="req-tabs">
    <button class="req-tab active" id="tab-events" onclick="switchTab('events')">
      <i class="bi bi-calendar-check"></i> Event Requests
      <?php if ($cntEvents > 0): ?>
      <span class="tab-badge"><?= $cntEvents ?></span>
      <?php endif; ?>
    </button>
    <button class="req-tab" id="tab-deletions" onclick="switchTab('deletions')">
      <i class="bi bi-trash3"></i> Event Deletions
      <?php if ($cntDeletions > 0): ?>
      <span class="tab-badge"><?= $cntDeletions ?></span>
      <?php endif; ?>
    </button>
    <button class="req-tab" id="tab-orgs" onclick="switchTab('orgs')">
      <i class="bi bi-diagram-3"></i> Org Approvals
      <?php if ($cntOrgs > 0): ?>
      <span class="tab-badge"><?= $cntOrgs ?></span>
      <?php endif; ?>
    </button>
    <button class="req-tab" id="tab-org-deletions" onclick="switchTab('org-deletions')">
      <i class="bi bi-building-x"></i> Org Deletions
      <?php if ($cntOrgDels > 0): ?>
      <span class="tab-badge"><?= $cntOrgDels ?></span>
      <?php endif; ?>
    </button>  </div>


  <!-- ══════════════════════════════════════════════════════════
       TAB 1 — EVENT REQUESTS
       ══════════════════════════════════════════════════════════ -->
  <div class="req-panel active" id="panel-events">
    <?php if (empty($pendingEvents)): ?>
    <div class="empty-state">
      <i class="bi bi-check-circle"></i>
      <p>No event requests awaiting review.</p>
      <small style="font-size:12px;">Routine events are auto-approved by the system.</small>
    </div>
    <?php else: ?>
    <?php foreach ($pendingEvents as $r): ?>
    <div class="req-card">
      <div class="req-card-header">
        <div>
          <div style="font-size:15px;font-weight:700;"><?= htmlspecialchars($r['title']) ?></div>
          <div style="font-size:12px;color:var(--text-muted);margin-top:3px;">
            <?= htmlspecialchars($r['org_name']) ?>
            <?php if ($r['org_acronym']): ?>(<?= htmlspecialchars($r['org_acronym']) ?>)<?php endif; ?>
            &bull; <?= htmlspecialchars($r['dept_name']) ?>
          </div>
        </div>
        <div style="display:flex;gap:7px;flex-wrap:wrap;align-items:center;">
          <?= eligibilityBadge($r) ?>
          <?php if ($r['flag_reason']): ?>
          <span style="background:#fef9c3;color:#92400e;font-size:11px;font-weight:600;padding:4px 10px;border-radius:20px;">
            <i class="bi bi-flag-fill"></i> <?= htmlspecialchars($r['flag_reason']) ?>
          </span>
          <?php endif; ?>
        </div>
      </div>
      <div class="req-card-body">
        <div class="detail-grid">
          <div>
            <span class="detail-label">Event Date</span>
            <span class="detail-val"><?= (new DateTime($r['event_date']))->format('M d, Y g:i A') ?></span>
          </div>
          <div>
            <span class="detail-label">Location</span>
            <span class="detail-val"><?= htmlspecialchars($r['location'] ?? '—') ?></span>
          </div>
          <div>
            <span class="detail-label">Max Attendees</span>
            <span class="detail-val"><?= (int)$r['max_attendees'] ?></span>
          </div>
          <div>
            <span class="detail-label">Category</span>
            <span class="detail-val"><?= htmlspecialchars($r['category'] ?? 'General') ?></span>
          </div>
          <div>
            <span class="detail-label">Submitted By</span>
            <span class="detail-val"><?= htmlspecialchars($r['staff_name']) ?></span>
          </div>
          <div>
            <span class="detail-label">Organizer Approved By</span>
            <span class="detail-val" style="color:#16a34a;"><?= htmlspecialchars($r['organizer_name'] ?? '—') ?></span>
          </div>
          <div>
            <span class="detail-label">Submitted</span>
            <span class="detail-val" style="font-size:12px;"><?= date('M d, Y', strtotime($r['created_at'])) ?></span>
          </div>
        </div>
        <?php if ($r['description']): ?>
        <div style="background:#f9fafb;border-radius:8px;padding:11px;font-size:13px;color:var(--text);line-height:1.6;margin-bottom:4px;">
          <?= nl2br(htmlspecialchars($r['description'])) ?>
        </div>
        <?php endif; ?>
      </div>
      <div class="req-card-footer">
        <button class="btn-approve"
          onclick="openEventApproveModal(<?= $r['id'] ?>, '<?= htmlspecialchars(addslashes($r['title'])) ?>')">
          <i class="bi bi-check-lg"></i> Approve &amp; Create Event
        </button>
        <button class="btn-reject"
          onclick="openEventRejectModal(<?= $r['id'] ?>, '<?= htmlspecialchars(addslashes($r['title'])) ?>')">
          <i class="bi bi-x-lg"></i> Reject
        </button>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div><!-- /#panel-events -->


  <!-- ══════════════════════════════════════════════════════════
       TAB 2 — EVENT DELETION REQUESTS
       ══════════════════════════════════════════════════════════ -->
  <div class="req-panel" id="panel-deletions">
    <?php if (empty($pendingDeletions)): ?>
    <div class="empty-state">
      <i class="bi bi-trash3"></i>
      <p>No pending event deletion requests.</p>
    </div>
    <?php else: ?>
    <div style="background:#fff;border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:var(--shadow-sm);">
      <div style="padding:14px 20px;border-bottom:1px solid var(--border);background:#fff7ed;display:flex;align-items:center;gap:8px;">
        <i class="bi bi-trash3-fill" style="color:#c2410c;"></i>
        <span style="font-size:13px;font-weight:700;color:#c2410c;">
          <?= $cntDeletions ?> event deletion request<?= $cntDeletions !== 1 ? 's' : '' ?> awaiting review
        </span>
      </div>
      <div style="overflow-x:auto;">
        <table class="del-table">
          <thead>
            <tr>
              <th>Event</th>
              <th>Organization / Dept</th>
              <th>Requested By</th>
              <th>Reason</th>
              <th>Registered</th>
              <th>Date</th>
              <th style="width:160px;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pendingDeletions as $d): ?>
            <tr>
              <td>
                <div style="font-weight:600;"><?= htmlspecialchars($d['event_title']) ?></div>
                <div style="font-size:11px;color:var(--text-muted);"><?= (new DateTime($d['event_date']))->format('M d, Y') ?> &bull; <?= htmlspecialchars($d['location'] ?? '—') ?></div>
              </td>
              <td style="font-size:12px;">
                <div><?= htmlspecialchars($d['org_name'] ?? '—') ?> <?= $d['org_acronym'] ? '('.htmlspecialchars($d['org_acronym']).')' : '' ?></div>
                <?php if (!empty($d['dept_name'])): ?>
                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($d['dept_code']??'') ?> — <?= htmlspecialchars($d['dept_name']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($d['requested_by_role'] === 'officer'): ?>
                  <div style="display:inline-flex;align-items:center;gap:4px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;padding:2px 8px;font-size:10px;font-weight:700;color:#1e40af;margin-bottom:4px;">
                    <i class="bi bi-person-badge"></i> OFFICER REQUEST
                  </div>
                  <div style="font-weight:500;font-size:12px;"><?= htmlspecialchars($d['officer_name'] ?? 'Unknown') ?></div>
                  <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($d['officer_email'] ?? '') ?></div>
                  <?php if ($d['organizer_status'] === 'forwarded'): ?>
                  <div style="font-size:10px;color:#059669;margin-top:3px;"><i class="bi bi-check-circle-fill"></i> Organizer approved</div>
                  <?php endif; ?>
                <?php else: ?>
                  <div style="display:inline-flex;align-items:center;gap:4px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:2px 8px;font-size:10px;font-weight:700;color:#065f46;margin-bottom:4px;">
                    <i class="bi bi-person-gear"></i> ORGANIZER REQUEST
                  </div>
                  <div style="font-weight:500;font-size:12px;"><?= htmlspecialchars($d['requester_name'] ?? '—') ?></div>
                  <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($d['requester_email'] ?? '') ?></div>
                <?php endif; ?>
              </td>
              <td style="font-size:12px;color:var(--text-muted);max-width:200px;">
                <?= htmlspecialchars(mb_substr($d['reason'], 0, 100)) ?><?= strlen($d['reason']) > 100 ? '…' : '' ?>
                <?php if (!empty($d['officer_note'])): ?>
                <div style="margin-top:4px;font-size:11px;color:#1e40af;font-style:italic;">
                  <i class="bi bi-chat-left-text"></i> <?= htmlspecialchars(mb_substr($d['officer_note'],0,80)) ?>
                </div>
                <?php endif; ?>
                <?php if (!empty($d['organizer_note'])): ?>
                <div style="margin-top:4px;font-size:11px;color:#065f46;font-style:italic;">
                  <i class="bi bi-person-gear"></i> Org note: <?= htmlspecialchars(mb_substr($d['organizer_note'],0,80)) ?>
                </div>
                <?php endif; ?>
              </td>
              <td style="font-size:12px;text-align:center;">
                <?php $rc = (int)($d['reg_count'] ?? 0); ?>
                <?php if ($rc > 0): ?>
                <span style="background:#fef9c3;color:#92400e;padding:3px 8px;border-radius:20px;font-weight:700;font-size:11px;">
                  <i class="bi bi-people-fill"></i> <?= $rc ?>
                </span>
                <?php else: ?>
                <span style="color:var(--text-muted);font-size:11px;">—</span>
                <?php endif; ?>
              </td>
              <td style="font-size:12px;color:var(--text-muted);white-space:nowrap;">
                <?= date('M d, Y', strtotime($d['created_at'])) ?>
              </td>
              <td>
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                  <button class="btn-approve"
                    onclick="openDelApproveModal(<?= $d['req_id'] ?>, <?= $d['event_id'] ?>, '<?= htmlspecialchars(addslashes($d['event_title'])) ?>')">
                    <i class="bi bi-check-lg"></i> Approve
                  </button>
                  <button class="btn-reject"
                    onclick="openDelRejectModal(<?= $d['req_id'] ?>, '<?= htmlspecialchars(addslashes($d['event_title'])) ?>')">
                    <i class="bi bi-x-lg"></i> Reject
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div><!-- /#panel-deletions -->


  <!-- ══════════════════════════════════════════════════════════
       TAB 3 — ORGANIZATION APPROVAL REQUESTS
       ══════════════════════════════════════════════════════════ -->
  <div class="req-panel" id="panel-orgs">
    <?php if (empty($pendingOrgs)): ?>
    <div class="empty-state">
      <i class="bi bi-diagram-3"></i>
      <p>No pending organization requests.</p>
    </div>
    <?php else: ?>
    <div style="background:#fff;border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:var(--shadow-sm);">
      <div style="padding:14px 20px;border-bottom:1px solid var(--border);background:#faf5ff;display:flex;align-items:center;gap:8px;">
        <i class="bi bi-diagram-3-fill" style="color:#7c3aed;"></i>
        <span style="font-size:13px;font-weight:700;color:#7c3aed;">
          <?= $cntOrgs ?> organization request<?= $cntOrgs !== 1 ? 's' : '' ?> awaiting approval
        </span>
      </div>
      <div style="overflow-x:auto;">
        <table class="org-table">
          <thead>
            <tr>
              <th>Organization</th>
              <th>Department</th>
              <th>Type</th>
              <th>Requested By</th>
              <th>Submitted</th>
              <th style="width:180px;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pendingOrgs as $po): ?>
            <tr>
              <td>
                <div style="font-weight:600;"><?= htmlspecialchars($po['name']) ?></div>
                <?php if ($po['acronym']): ?>
                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($po['acronym']) ?></div>
                <?php endif; ?>
                <?php if ($po['description'] ?? ''): ?>
                <div style="font-size:11px;color:var(--text-muted);margin-top:2px;"><?= htmlspecialchars(mb_substr($po['description'], 0, 60)) ?>…</div>
                <?php endif; ?>
              </td>
              <td>
                <span style="font-weight:700;color:var(--red);font-size:12px;"><?= htmlspecialchars($po['dept_code'] ?? '—') ?></span>
                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($po['dept_name'] ?? '') ?></div>
              </td>
              <td style="font-size:12px;text-transform:capitalize;"><?= htmlspecialchars(str_replace('_', ' ', $po['type'] ?? '—')) ?></td>
              <td>
                <div style="font-weight:500;"><?= htmlspecialchars($po['requester_name'] ?? '—') ?></div>
                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($po['requester_email'] ?? '') ?></div>
              </td>
              <td style="font-size:12px;color:var(--text-muted);white-space:nowrap;">
                <?= (new DateTime($po['created_at']))->format('M d, Y') ?>
              </td>
              <td>
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                  <form method="POST" action="actions/approve_organization.php" style="display:inline;">
                    <input type="hidden" name="org_id" value="<?= $po['id'] ?>">
                    <input type="hidden" name="action" value="approve">
                    <button type="submit"
                      onclick="return confirm('Approve organization \'<?= htmlspecialchars(addslashes($po['name'])) ?>\'?')"
                      class="btn-approve">
                      <i class="bi bi-check-lg"></i> Approve
                    </button>
                  </form>
                  <button class="btn-reject"
                    onclick="openOrgRejectModal(<?= $po['id'] ?>, '<?= htmlspecialchars(addslashes($po['name'])) ?>')">
                    <i class="bi bi-x-lg"></i> Reject
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div><!-- /#panel-orgs -->


  <!-- ══════════════════════════════════════════════════════════
       TAB 4 — ORGANIZATION DELETION REQUESTS
       ══════════════════════════════════════════════════════════ -->
  <div class="req-panel" id="panel-org-deletions">
    <?php if (empty($pendingOrgDeletions)): ?>
    <div class="empty-state">
      <i class="bi bi-building-check"></i>
      <p>No pending organization deletion requests.</p>
    </div>
    <?php else: ?>
    <div style="background:#fff;border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:var(--shadow-sm);">
      <div style="padding:14px 20px;border-bottom:1px solid var(--border);background:#fdf2f8;display:flex;align-items:center;gap:8px;">
        <i class="bi bi-building-x" style="color:#be185d;font-size:16px;"></i>
        <span style="font-size:13px;font-weight:600;color:#9d174d;">
          <?= $cntOrgDels ?> Organization Deletion Request<?= $cntOrgDels !== 1 ? 's' : '' ?> Awaiting Review
        </span>
      </div>
      <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;">
          <thead>
            <tr style="background:#fafafa;font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.04em;">
              <th style="padding:10px 16px;text-align:left;">Organization</th>
              <th style="padding:10px 16px;text-align:left;">Department</th>
              <th style="padding:10px 16px;text-align:left;">Requested By</th>
              <th style="padding:10px 16px;text-align:left;">Reason</th>
              <th style="padding:10px 16px;text-align:left;">Submitted</th>
              <th style="padding:10px 16px;text-align:left;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pendingOrgDeletions as $od): ?>
            <tr style="border-top:1px solid var(--border);font-size:13px;">
              <td style="padding:14px 16px;">
                <div style="font-weight:700;"><?= htmlspecialchars($od['org_name']) ?></div>
                <?php if ($od['org_acronym']): ?>
                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($od['org_acronym']) ?></div>
                <?php endif; ?>
                <span style="font-size:10px;font-weight:600;padding:2px 8px;border-radius:20px;background:#f3f4f6;color:#6b7280;display:inline-block;margin-top:4px;">
                  <?= ucfirst(str_replace('_',' ',$od['org_type'] ?? 'academic')) ?>
                </span>
              </td>
              <td style="padding:14px 16px;color:var(--text-muted);">
                <?= htmlspecialchars($od['dept_name'] ?? '—') ?>
                <?php if ($od['dept_code']): ?>
                <br><span style="font-size:11px;">(<?= htmlspecialchars($od['dept_code']) ?>)</span>
                <?php endif; ?>
              </td>
              <td style="padding:14px 16px;">
                <div style="font-weight:600;"><?= htmlspecialchars($od['requester_name'] ?? '—') ?></div>
                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($od['requester_email'] ?? '') ?></div>
                <span style="font-size:10px;font-weight:600;padding:2px 8px;border-radius:20px;background:#ede9fe;color:#6d28d9;display:inline-block;margin-top:3px;">
                  <?= ucfirst($od['requester_role'] ?? '') ?>
                </span>
              </td>
              <td style="padding:14px 16px;max-width:260px;">
                <div style="background:#fdf2f8;border:1px solid #f5d0e8;border-radius:8px;padding:8px 12px;font-size:12px;color:#831843;line-height:1.5;">
                  <?= nl2br(htmlspecialchars($od['reason'])) ?>
                </div>
              </td>
              <td style="padding:14px 16px;color:var(--text-muted);white-space:nowrap;">
                <?= date('M d, Y', strtotime($od['created_at'])) ?><br>
                <span style="font-size:11px;"><?= date('g:i A', strtotime($od['created_at'])) ?></span>
              </td>
              <td style="padding:14px 16px;">
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                  <button class="btn-approve" style="background:#be185d;border-color:#be185d;"
                    onclick="openOrgDelApproveModal(<?= $od['req_id'] ?>, '<?= htmlspecialchars(addslashes($od['org_name'])) ?>')">
                    <i class="bi bi-check-lg"></i> Approve
                  </button>
                  <button class="btn-reject"
                    onclick="openOrgDelRejectModal(<?= $od['req_id'] ?>, '<?= htmlspecialchars(addslashes($od['org_name'])) ?>')">
                    <i class="bi bi-x-lg"></i> Reject
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div><!-- /#panel-org-deletions -->
</div><!-- /.layout -->


<!-- ══════════════════════════════════════════════════════════
     MODAL: Approve Event Request
     ══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="modalEventApprove" onclick="if(event.target===this)closeModal('modalEventApprove')">
  <div class="modal-box">
    <button class="modal-close" onclick="closeModal('modalEventApprove')">&times;</button>
    <div class="modal-head">
      <div class="modal-head-icon" style="background:#dcfce7;color:#16a34a;"><i class="bi bi-check-circle-fill"></i></div>
      <div>
        <div style="font-size:15px;font-weight:700;">Approve Event Request</div>
        <div id="mEAName" style="font-size:12px;color:var(--text-muted);margin-top:2px;"></div>
      </div>
    </div>
    <div class="modal-body">
      <p style="font-size:13px;color:var(--text-muted);margin-bottom:14px;">
        Approving will create a live event and auto-assign the requesting staff member.
      </p>
      <form method="POST" action="actions/admin_review_request.php">
        <input type="hidden" name="request_id" id="mEAId">
        <input type="hidden" name="decision" value="approve">
        <label class="form-label">Admin Note <span style="color:var(--text-muted);font-weight:400;">(optional)</span></label>
        <textarea name="note" rows="3" class="form-ctrl" placeholder="Add a note…"></textarea>
        <div style="margin-top:16px;">
          <button type="submit" class="btn-approve" style="width:100%;justify-content:center;padding:10px;">
            <i class="bi bi-check-lg"></i> Approve &amp; Create Live Event
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     MODAL: Reject Event Request
     ══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="modalEventReject" onclick="if(event.target===this)closeModal('modalEventReject')">
  <div class="modal-box">
    <button class="modal-close" onclick="closeModal('modalEventReject')">&times;</button>
    <div class="modal-head">
      <div class="modal-head-icon" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-x-circle-fill"></i></div>
      <div>
        <div style="font-size:15px;font-weight:700;">Reject Event Request</div>
        <div id="mERName" style="font-size:12px;color:var(--text-muted);margin-top:2px;"></div>
      </div>
    </div>
    <div class="modal-body">
      <form method="POST" action="actions/admin_review_request.php">
        <input type="hidden" name="request_id" id="mERId">
        <input type="hidden" name="decision" value="reject">
        <label class="form-label">Rejection Reason <span style="color:#dc2626;">*</span></label>
        <textarea name="note" rows="4" required class="form-ctrl" placeholder="Explain why this event request is being rejected…"></textarea>
        <div style="margin-top:16px;">
          <button type="submit" class="btn-reject" style="width:100%;justify-content:center;padding:10px;border-radius:8px;">
            <i class="bi bi-x-lg"></i> Confirm Rejection
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     MODAL: Approve Event Deletion
     ══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="modalDelApprove" onclick="if(event.target===this)closeModal('modalDelApprove')">
  <div class="modal-box">
    <button class="modal-close" onclick="closeModal('modalDelApprove')">&times;</button>
    <div class="modal-head">
      <div class="modal-head-icon" style="background:#fff7ed;color:#c2410c;"><i class="bi bi-trash3-fill"></i></div>
      <div>
        <div style="font-size:15px;font-weight:700;">Approve Event Deletion</div>
        <div id="mDAName" style="font-size:12px;color:var(--text-muted);margin-top:2px;"></div>
      </div>
    </div>
    <div class="modal-body">
      <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:9px;padding:11px 14px;font-size:13px;color:#92400e;margin-bottom:16px;display:flex;gap:8px;">
        <i class="bi bi-exclamation-triangle-fill" style="flex-shrink:0;margin-top:1px;"></i>
        <span>This will permanently delete the event and notify all registered students.</span>
      </div>
      <form method="POST" action="actions/approve_deletion.php">
        <input type="hidden" name="event_id" id="mDAEventId">
        <div style="margin-top:4px;">
          <button type="submit" class="btn-approve" style="width:100%;justify-content:center;padding:10px;background:#c2410c;"
            onclick="return confirm('Are you sure? This will delete the event permanently.')">
            <i class="bi bi-trash3"></i> Confirm Deletion
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     MODAL: Reject Event Deletion
     ══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="modalDelReject" onclick="if(event.target===this)closeModal('modalDelReject')">
  <div class="modal-box">
    <button class="modal-close" onclick="closeModal('modalDelReject')">&times;</button>
    <div class="modal-head">
      <div class="modal-head-icon" style="background:#f9fafb;color:#6b7280;"><i class="bi bi-shield-check"></i></div>
      <div>
        <div style="font-size:15px;font-weight:700;">Reject Deletion Request</div>
        <div id="mDRName" style="font-size:12px;color:var(--text-muted);margin-top:2px;"></div>
      </div>
    </div>
    <div class="modal-body">
      <p style="font-size:13px;color:var(--text-muted);margin-bottom:14px;">
        The event will remain active and the organizer will be notified.
      </p>
      <form method="POST" action="actions/reject_deletion.php">
        <input type="hidden" name="request_id" id="mDRId">
        <div>
          <button type="submit" class="btn-reject" style="width:100%;justify-content:center;padding:10px;border-radius:8px;">
            <i class="bi bi-x-lg"></i> Reject &amp; Keep Event Active
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     MODAL: Reject Organization
     ══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="modalOrgReject" onclick="if(event.target===this)closeModal('modalOrgReject')">
  <div class="modal-box">
    <button class="modal-close" onclick="closeModal('modalOrgReject')">&times;</button>
    <div class="modal-head">
      <div class="modal-head-icon" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-x-circle-fill"></i></div>
      <div>
        <div style="font-size:15px;font-weight:700;">Reject Organization</div>
        <div id="mORName" style="font-size:12px;color:var(--text-muted);margin-top:2px;"></div>
      </div>
    </div>
    <div class="modal-body">
      <form method="POST" action="actions/approve_organization.php">
        <input type="hidden" name="org_id" id="mORId">
        <input type="hidden" name="action" value="reject">
        <label class="form-label">Rejection Reason <span style="color:#dc2626;">*</span></label>
        <textarea name="reject_reason" rows="4" required class="form-ctrl" placeholder="Explain why this organization is being rejected…"></textarea>
        <div style="margin-top:16px;">
          <button type="submit" class="btn-reject" style="width:100%;justify-content:center;padding:10px;border-radius:8px;">
            <i class="bi bi-x-lg"></i> Reject Organization
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     MODAL: Approve Org Deletion
     ══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="modalOrgDelApprove" onclick="if(event.target===this)closeModal('modalOrgDelApprove')">
  <div class="modal-box">
    <button class="modal-close" onclick="closeModal('modalOrgDelApprove')">&times;</button>
    <div class="modal-head">
      <div class="modal-head-icon" style="background:#fdf2f8;color:#be185d;"><i class="bi bi-building-x"></i></div>
      <div>
        <div style="font-size:15px;font-weight:700;">Approve Organization Deletion</div>
        <div id="mODAName" style="font-size:12px;color:var(--text-muted);margin-top:2px;"></div>
      </div>
    </div>
    <div class="modal-body">
      <div style="background:#fdf2f8;border:1px solid #f5d0e8;border-radius:9px;padding:11px 14px;font-size:13px;color:#9d174d;margin-bottom:16px;display:flex;gap:8px;">
        <i class="bi bi-exclamation-triangle-fill" style="flex-shrink:0;margin-top:1px;"></i>
        <span>This will remove the organization from the system. Members and officers will be notified.</span>
      </div>
      <form method="POST" action="actions/approve_org_deletion.php">
        <input type="hidden" name="request_id" id="mODAId">
        <div style="margin-top:4px;">
          <button type="submit" class="btn-approve" style="width:100%;justify-content:center;padding:10px;background:#be185d;border-color:#be185d;"
            onclick="return confirm('Are you sure? This will remove the organization permanently.')">
            <i class="bi bi-building-x"></i> Confirm Org Deletion
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     MODAL: Reject Org Deletion
     ══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="modalOrgDelReject" onclick="if(event.target===this)closeModal('modalOrgDelReject')">
  <div class="modal-box">
    <button class="modal-close" onclick="closeModal('modalOrgDelReject')">&times;</button>
    <div class="modal-head">
      <div class="modal-head-icon" style="background:#f9fafb;color:#6b7280;"><i class="bi bi-shield-check"></i></div>
      <div>
        <div style="font-size:15px;font-weight:700;">Reject Org Deletion Request</div>
        <div id="mODRName" style="font-size:12px;color:var(--text-muted);margin-top:2px;"></div>
      </div>
    </div>
    <div class="modal-body">
      <p style="font-size:13px;color:var(--text-muted);margin-bottom:14px;">
        The organization will remain active and the requester will be notified.
      </p>
      <form method="POST" action="actions/reject_org_deletion.php">
        <input type="hidden" name="request_id" id="mODRId">
        <label class="form-label">Rejection Reason <span style="color:var(--text-muted);font-weight:400;">(optional)</span></label>
        <textarea name="reject_reason" rows="3" class="form-ctrl" placeholder="Explain why the deletion is being rejected…"></textarea>
        <div style="margin-top:16px;">
          <button type="submit" class="btn-reject" style="width:100%;justify-content:center;padding:10px;border-radius:8px;">
            <i class="bi bi-x-lg"></i> Reject &amp; Keep Organization Active
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
/* ── Tab switching ─────────────────────────────────────── */
function switchTab(name) {
  document.querySelectorAll('.req-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.req-tab').forEach(t => t.classList.remove('active'));
  document.getElementById('panel-' + name).classList.add('active');
  document.getElementById('tab-' + name).classList.add('active');
}

/* ── Modal helpers ─────────────────────────────────────── */
function closeModal(id) {
  document.getElementById(id).classList.remove('open');
}
function openModal(id) {
  document.getElementById(id).classList.add('open');
}

/* ── Event request modals ──────────────────────────────── */
function openEventApproveModal(id, title) {
  document.getElementById('mEAId').value   = id;
  document.getElementById('mEAName').textContent = title;
  openModal('modalEventApprove');
}
function openEventRejectModal(id, title) {
  document.getElementById('mERId').value   = id;
  document.getElementById('mERName').textContent = title;
  openModal('modalEventReject');
}

/* ── Deletion request modals ───────────────────────────── */
function openDelApproveModal(reqId, eventId, title) {
  document.getElementById('mDAEventId').value = eventId;
  document.getElementById('mDAName').textContent = title;
  openModal('modalDelApprove');
}
function openDelRejectModal(reqId, title) {
  document.getElementById('mDRId').value  = reqId;
  document.getElementById('mDRName').textContent = title;
  openModal('modalDelReject');
}

/* ── Org reject modal ──────────────────────────────────── */
function openOrgRejectModal(id, name) {
  document.getElementById('mORId').value  = id;
  document.getElementById('mORName').textContent = name;
  openModal('modalOrgReject');
}

/* ── Org Deletion modals ───────────────────────────────── */
function openOrgDelApproveModal(reqId, name) {
  document.getElementById('mODAId').value = reqId;
  document.getElementById('mODAName').textContent = name;
  openModal('modalOrgDelApprove');
}
function openOrgDelRejectModal(reqId, name) {
  document.getElementById('mODRId').value = reqId;
  document.getElementById('mODRName').textContent = name;
  openModal('modalOrgDelReject');
}

/* ── Open to correct tab if URL hash is set ────────────── */
const tabMap = { '#events':'events', '#deletions':'deletions', '#orgs':'orgs', '#org-deletions':'org-deletions', '#users':'users' };
if (tabMap[location.hash]) switchTab(tabMap[location.hash]);
</script>

</body>
</html>
