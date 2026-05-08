<?php
/**
 * organizer/deletion_requests.php — Redesigned unified deletion centre
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];
$active_page  = 'deletion_requests';
$page_title   = 'Deletion Requests';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

try {
    $os = $pdo->prepare("SELECT u.department_id, u.full_name, d.name AS dept_name FROM users u LEFT JOIN departments d ON u.department_id=d.id WHERE u.id=?");
    $os->execute([$organizer_id]);
    $orgInfo = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id = (int)($orgInfo['department_id'] ?? 0);
} catch (PDOException $e) { $dept_id = 0; $orgInfo = []; }

$evtPending = []; $evtHistory = [];
if ($dept_id) {
    try {
        $stmtP = $pdo->prepare("SELECT dr.id AS req_id, dr.event_id, dr.reason, dr.officer_note, dr.officer_id, dr.created_at, dr.requested_by_role, dr.organizer_status, e.title AS event_title, e.event_date, e.location, e.status AS event_status, ou.full_name AS officer_name, ou.email AS officer_email, o.name AS org_name, o.acronym AS org_acronym, (SELECT COUNT(*) FROM registrations rr WHERE rr.event_id = e.id) AS reg_count FROM deletion_requests dr JOIN events e ON dr.event_id = e.id LEFT JOIN users ou ON dr.officer_id = ou.id LEFT JOIN organizations o ON e.org_id = o.id WHERE e.department_id = ? AND dr.requested_by_role = 'officer' AND dr.status = 'pending' AND (dr.organizer_status = 'pending' OR dr.organizer_status IS NULL) ORDER BY dr.created_at ASC");
        $stmtP->execute([$dept_id]); $evtPending = $stmtP->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $evtPending = []; }
    try {
        $stmtH = $pdo->prepare("SELECT dr.id AS req_id, dr.event_id, dr.reason, dr.officer_note, dr.organizer_status, dr.status, dr.created_at, dr.resolved_at, dr.organizer_note, dr.organizer_reviewed_at, dr.organizer_id, e.title AS event_title, e.status AS event_status, e.event_date, ou.full_name AS officer_name, org_user.full_name AS organizer_name, o.name AS org_name FROM deletion_requests dr JOIN events e ON dr.event_id = e.id LEFT JOIN users ou ON dr.officer_id = ou.id LEFT JOIN users org_user ON dr.organizer_id = org_user.id LEFT JOIN organizations o ON e.org_id = o.id WHERE e.department_id = ? AND dr.requested_by_role = 'officer' AND (dr.organizer_status IS NOT NULL AND dr.organizer_status != 'pending') ORDER BY dr.organizer_reviewed_at DESC LIMIT 40");
        $stmtH->execute([$dept_id]); $evtHistory = $stmtH->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $evtHistory = []; }
}

$evtForwarded = array_values(array_filter($evtHistory, fn($r) => $r['organizer_status'] === 'forwarded' && $r['status'] === 'pending'));
$evtApproved  = array_values(array_filter($evtHistory, fn($r) => $r['status'] === 'approved'));
$evtRejected  = array_values(array_filter($evtHistory, fn($r) => $r['organizer_status'] === 'rejected' || ($r['status'] === 'rejected' && $r['organizer_status'] !== 'rejected')));

$orgDelPending = []; $orgDelApproved = []; $orgDelRejected = [];
try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'org_deletion_requests'")->rowCount();
    if ($tableCheck > 0) {
        $stmtOD = $pdo->prepare("SELECT odr.id AS req_id, odr.org_id, odr.reason, odr.status, odr.reject_reason, odr.created_at, odr.resolved_at, o.name AS org_name, o.acronym AS org_acronym, o.type AS org_type, d.name AS dept_name, ru.full_name AS resolved_by_name FROM org_deletion_requests odr JOIN organizations o ON odr.org_id = o.id LEFT JOIN departments d ON o.department_id = d.id LEFT JOIN users ru ON odr.resolved_by = ru.id WHERE odr.requested_by = ? ORDER BY odr.created_at DESC");
        $stmtOD->execute([$organizer_id]);
        foreach ($stmtOD->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ($r['status'] === 'pending') $orgDelPending[] = $r;
            elseif ($r['status'] === 'approved') $orgDelApproved[] = $r;
            else $orgDelRejected[] = $r;
        }
    }
} catch (PDOException $e) {}

$cntEvtPending = count($evtPending); $cntEvtFwd = count($evtForwarded); $cntEvtApproved = count($evtApproved); $cntEvtRejected = count($evtRejected);
$cntOrgPending = count($orgDelPending); $cntOrgApproved = count($orgDelApproved); $cntOrgRejected = count($orgDelRejected);
$totalEvt = $cntEvtPending + $cntEvtFwd + $cntEvtApproved + $cntEvtRejected;
$totalOrg = $cntOrgPending + $cntOrgApproved + $cntOrgRejected;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $page_title ?> – Organizer – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/organizer.css?v=<?= time() ?>">
  <style>
    .page-title{font-size:22px;font-weight:700;display:flex;align-items:center;gap:10px;}
    .page-sub{font-size:13px;color:var(--text-muted);margin-top:4px;}
    .alert{padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px;margin-bottom:18px;}
    .alert-success{background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46;}
    .alert-error{background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;}

    /* Top-level tabs */
    .type-tabs{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:22px;overflow-x:auto;}
    .type-tab{background:none;border:none;padding:12px 24px;font-size:13px;font-weight:600;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;transition:.15s;white-space:nowrap;display:flex;align-items:center;gap:8px;font-family:inherit;}
    .type-tab.active{color:#dc2626;border-bottom-color:#dc2626;}
    .type-tab:hover:not(.active){color:var(--text-primary);}
    .type-panel{display:none;}
    .type-panel.active{display:block;}

    /* Status sub-tabs */
    .status-tabs{display:flex;gap:4px;margin-bottom:20px;flex-wrap:wrap;}
    .status-tab{background:#f3f4f6;border:1px solid transparent;padding:7px 16px;font-size:12px;font-weight:600;color:#6b7280;cursor:pointer;border-radius:8px;transition:.15s;white-space:nowrap;display:flex;align-items:center;gap:6px;font-family:inherit;}
    .status-tab.active{background:#fff;border-color:var(--border);color:#111827;box-shadow:0 1px 4px rgba(0,0,0,.07);}
    .status-tab.active.s-pend{color:#d97706;border-color:#fde68a;background:#fffbeb;}
    .status-tab.active.s-fwd{color:#2563eb;border-color:#bfdbfe;background:#eff6ff;}
    .status-tab.active.s-appr{color:#059669;border-color:#6ee7b7;background:#ecfdf5;}
    .status-tab.active.s-rej{color:#dc2626;border-color:#fca5a5;background:#fef2f2;}
    .status-panel{display:none;}
    .status-panel.active{display:block;}

    /* Filter bar */
    .filter-bar{display:flex;gap:10px;margin-bottom:18px;flex-wrap:wrap;align-items:center;}
    .filter-wrap{position:relative;flex:1;min-width:200px;max-width:340px;}
    .filter-wrap i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#9ca3af;font-size:14px;pointer-events:none;}
    .filter-input{width:100%;padding:8px 14px 8px 36px;border:1px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;outline:none;background:#fff;transition:border-color .15s;box-sizing:border-box;}
    .filter-input:focus{border-color:#dc2626;}
    .filter-select{padding:8px 14px;border:1px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;outline:none;background:#fff;cursor:pointer;color:#374151;}
    .filter-count{font-size:12px;color:var(--text-muted);margin-left:auto;white-space:nowrap;}

    /* Table */
    .req-table-wrap{background:#fff;border:1px solid var(--border);border-radius:12px;overflow:hidden;box-shadow:0 1px 4px rgba(0,0,0,.05);}
    .req-table-head{padding:13px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:8px;}
    .req-table{width:100%;border-collapse:collapse;font-size:13px;}
    .req-table th{padding:10px 16px;text-align:left;font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;border-bottom:1px solid var(--border);background:#f9fafb;}
    .req-table td{padding:13px 16px;border-bottom:1px solid #f3f4f6;vertical-align:middle;}
    .req-table tr:last-child td{border-bottom:none;}
    .req-table tbody tr:hover td{background:#fef9f9;}

    /* Badges */
    .badge{font-size:10px;font-weight:700;padding:3px 10px;border-radius:20px;white-space:nowrap;display:inline-flex;align-items:center;gap:4px;}
    .b-pending{background:#fefce8;color:#d97706;}
    .b-forwarded{background:#eff6ff;color:#2563eb;}
    .b-approved{background:#ecfdf5;color:#059669;}
    .b-rejected{background:#fef2f2;color:#dc2626;}
    .tab-badge{font-size:10px;font-weight:700;padding:2px 8px;border-radius:20px;color:#fff;}
    .tb-red{background:#dc2626;} .tb-blue{background:#2563eb;} .tb-green{background:#059669;} .tb-grey{background:#6b7280;} .tb-pink{background:#be185d;}

    /* Buttons */
    .btn-sm-approve{background:#059669;color:#fff;border:none;padding:5px 13px;border-radius:6px;font-size:11px;font-weight:700;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:5px;transition:.13s;}
    .btn-sm-approve:hover{background:#047857;}
    .btn-sm-reject{background:#fff;color:#dc2626;border:1px solid #fca5a5;padding:5px 13px;border-radius:6px;font-size:11px;font-weight:700;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:5px;transition:.13s;}
    .btn-sm-reject:hover{background:#fef2f2;}

    /* Empty */
    .empty-state{text-align:center;padding:56px 24px;color:var(--text-muted);background:#fff;border:1px solid var(--border);border-radius:12px;}
    .empty-state i{font-size:44px;display:block;margin-bottom:12px;opacity:.3;}
    .empty-state p{font-size:14px;font-weight:600;margin:0 0 6px;}
    .empty-state small{font-size:12px;}
    .reason-cell{max-width:220px;}
    .reason-text{font-size:12px;color:var(--text-muted);overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;line-height:1.5;}

    /* Status line */
    .status-line{display:flex;align-items:center;gap:4px;margin-top:12px;flex-wrap:wrap;}
    .st-step{font-size:10px;font-weight:700;padding:4px 10px;border-radius:20px;display:flex;align-items:center;gap:4px;}
    .st-line{width:16px;height:2px;background:#e5e7eb;flex-shrink:0;}
    .st-green{background:#ecfdf5;color:#059669;} .st-yellow{background:#fefce8;color:#d97706;} .st-red{background:#fef2f2;color:#dc2626;} .st-grey{background:#f3f4f6;color:#9ca3af;}

    /* Org card */
    .org-card{background:#fff;border:1px solid var(--border);border-radius:12px;margin-bottom:14px;overflow:hidden;transition:box-shadow .18s;}
    .org-card:hover{box-shadow:0 4px 16px rgba(0,0,0,.07);}
    .org-card-inner{padding:18px 20px;}
    .org-card-title{font-size:15px;font-weight:700;margin-bottom:6px;}
    .org-card-meta{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:14px;}
    .org-card-reason{background:#fafafa;border:1px solid var(--border);border-radius:8px;padding:10px 14px;font-size:13px;line-height:1.6;margin-bottom:10px;}
    .org-card-note{background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:10px 14px;font-size:12px;color:#1e40af;line-height:1.6;margin-bottom:10px;}
    .org-card-reject{background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;padding:10px 14px;font-size:12px;color:#991b1b;line-height:1.6;}

    /* Modal */
    .modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:800;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:.2s;}
    .modal-bg.open{opacity:1;pointer-events:all;}
    .modal-box{background:#fff;border-radius:14px;width:min(500px,95vw);box-shadow:0 20px 60px rgba(0,0,0,.2);transform:translateY(20px);transition:.25s;max-height:92vh;overflow-y:auto;}
    .modal-bg.open .modal-box{transform:translateY(0);}
    .modal-head{padding:18px 22px 14px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;}
    .modal-body{padding:20px 22px;}
    .modal-foot{padding:14px 22px;border-top:1px solid var(--border);display:flex;gap:10px;justify-content:flex-end;}
    .form-label-sm{font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px;}
    .form-control{width:100%;border:1px solid var(--border);border-radius:8px;padding:9px 12px;font-size:13px;font-family:inherit;outline:none;box-sizing:border-box;transition:border-color .15s;}
    .form-control:focus{border-color:#dc2626;}
    textarea.form-control{resize:vertical;}
    .close-btn{width:30px;height:30px;border-radius:50%;border:none;background:#f3f4f6;cursor:pointer;font-size:17px;color:var(--text-muted);display:flex;align-items:center;justify-content:center;flex-shrink:0;}
    .req-row.hidden{display:none;}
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

  <div style="margin-bottom:24px;">
    <div class="page-title"><i class="bi bi-trash3" style="color:#dc2626;"></i>Deletion Requests</div>
    <div class="page-sub">Manage event &amp; organization deletion requests — <?= htmlspecialchars($orgInfo['dept_name'] ?? 'your department') ?></div>
  </div>

  <?php if (!$dept_id): ?>
  <div class="empty-state"><i class="bi bi-building"></i><p>Not assigned to a department.</p></div>
  <?php else: ?>

  <!-- TOP-LEVEL TABS -->
  <div class="type-tabs">
    <button class="type-tab active" id="type-tab-event" onclick="switchType('event')">
      <i class="bi bi-calendar-x"></i> Event Deletion Requests
      <?php if ($cntEvtPending > 0): ?><span class="tab-badge tb-red"><?= $cntEvtPending ?></span>
      <?php elseif ($totalEvt > 0): ?><span class="tab-badge tb-grey"><?= $totalEvt ?></span><?php endif; ?>
    </button>
    <button class="type-tab" id="type-tab-org" onclick="switchType('org')">
      <i class="bi bi-building-x"></i> Organization Deletion Requests
      <?php if ($cntOrgPending > 0): ?><span class="tab-badge tb-pink"><?= $cntOrgPending ?></span>
      <?php elseif ($totalOrg > 0): ?><span class="tab-badge tb-grey"><?= $totalOrg ?></span><?php endif; ?>
    </button>
  </div>

  <!-- ═══════ PANEL: EVENT DELETIONS ═══════ -->
  <div class="type-panel active" id="type-panel-event">
    <div class="status-tabs">
      <button class="status-tab s-pend active" id="evt-stab-pending" onclick="switchStatus('evt','pending')">
        <i class="bi bi-hourglass-split"></i> Pending
        <?php if ($cntEvtPending > 0): ?><span class="tab-badge tb-red"><?= $cntEvtPending ?></span><?php endif; ?>
      </button>
      <button class="status-tab s-fwd" id="evt-stab-forwarded" onclick="switchStatus('evt','forwarded')">
        <i class="bi bi-send"></i> Forwarded to Admin
        <?php if ($cntEvtFwd > 0): ?><span class="tab-badge tb-blue"><?= $cntEvtFwd ?></span><?php endif; ?>
      </button>
      <button class="status-tab s-appr" id="evt-stab-approved" onclick="switchStatus('evt','approved')">
        <i class="bi bi-check-circle"></i> Approved
        <?php if ($cntEvtApproved > 0): ?><span class="tab-badge tb-green"><?= $cntEvtApproved ?></span><?php endif; ?>
      </button>
      <button class="status-tab s-rej" id="evt-stab-rejected" onclick="switchStatus('evt','rejected')">
        <i class="bi bi-x-circle"></i> Rejected
        <?php if ($cntEvtRejected > 0): ?><span class="tab-badge tb-grey"><?= $cntEvtRejected ?></span><?php endif; ?>
      </button>
    </div>

    <!-- EVT PENDING -->
    <div class="status-panel active" id="evt-panel-pending">
      <?php if ($cntEvtPending > 0): ?>
      <div class="filter-bar">
        <div class="filter-wrap"><i class="bi bi-search"></i>
          <input type="text" class="filter-input" placeholder="Search event or officer…" oninput="filterRows('evt-pend-tbl',this.value,'evt-pend-sort')">
        </div>
        <select class="filter-select" id="evt-pend-sort" onchange="filterRows('evt-pend-tbl',document.querySelector('#evt-panel-pending .filter-input').value,'evt-pend-sort')">
          <option value="">Oldest First</option><option value="newest">Newest First</option>
        </select>
        <span class="filter-count" id="evt-pend-count"><?= $cntEvtPending ?> request<?= $cntEvtPending!==1?'s':'' ?></span>
      </div>
      <div class="req-table-wrap">
        <div class="req-table-head" style="background:#fffbeb;border-color:#fde68a;">
          <i class="bi bi-exclamation-circle-fill" style="color:#d97706;"></i>
          <span style="font-size:13px;font-weight:700;color:#92400e;"><?= $cntEvtPending ?> pending — action required</span>
        </div>
        <div style="overflow-x:auto;">
          <table class="req-table" id="evt-pend-tbl">
            <thead><tr><th>Event</th><th>Officer</th><th>Reason</th><th>Registered</th><th>Submitted</th><th style="width:165px;">Actions</th></tr></thead>
            <tbody>
              <?php foreach ($evtPending as $r): ?>
              <tr class="req-row" data-text="<?= strtolower(htmlspecialchars($r['event_title'].' '.$r['officer_name'])) ?>" data-date="<?= strtotime($r['created_at']) ?>">
                <td>
                  <div style="font-weight:600;"><?= htmlspecialchars($r['event_title']) ?></div>
                  <div style="font-size:11px;color:var(--text-muted);"><?= date('M d, Y', strtotime($r['event_date'])) ?> &bull; <?= htmlspecialchars($r['location'] ?? '—') ?></div>
                  <?php if ($r['org_name']): ?><div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['org_name']) ?><?= $r['org_acronym']?' ('.htmlspecialchars($r['org_acronym']).')':'' ?></div><?php endif; ?>
                </td>
                <td>
                  <div style="font-weight:500;"><?= htmlspecialchars($r['officer_name'] ?? 'Unknown') ?></div>
                  <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['officer_email'] ?? '') ?></div>
                </td>
                <td class="reason-cell">
                  <div class="reason-text"><?= htmlspecialchars($r['reason']) ?></div>
                  <?php if (!empty($r['officer_note'])): ?><div style="font-size:11px;color:#2563eb;margin-top:3px;font-style:italic;"><i class="bi bi-chat-left-text"></i> <?= htmlspecialchars(mb_substr($r['officer_note'],0,60)) ?></div><?php endif; ?>
                </td>
                <td style="text-align:center;">
                  <?php $rc=(int)$r['reg_count']; ?>
                  <?php if($rc>0):?><span style="background:#fef9c3;color:#92400e;padding:3px 9px;border-radius:20px;font-weight:700;font-size:11px;"><i class="bi bi-people-fill"></i> <?=$rc?></span>
                  <?php else:?><span style="color:var(--text-muted);font-size:11px;">—</span><?php endif;?>
                </td>
                <td style="font-size:12px;color:var(--text-muted);white-space:nowrap;"><?= date('M d, Y', strtotime($r['created_at'])) ?></td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <button class="btn-sm-reject" onclick="openEvtModal(<?=$r['req_id']?>, 'reject', '<?= htmlspecialchars(addslashes($r['event_title'])) ?>')"><i class="bi bi-x-lg"></i> Reject</button>
                    <button class="btn-sm-approve" onclick="openEvtModal(<?=$r['req_id']?>, 'approve', '<?= htmlspecialchars(addslashes($r['event_title'])) ?>')"><i class="bi bi-send"></i> Forward</button>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php else: ?>
      <div class="empty-state"><i class="bi bi-check-circle" style="color:#059669;opacity:1;"></i><p style="color:#059669;">No pending event deletion requests!</p><small>All officer requests for your department have been reviewed.</small></div>
      <?php endif; ?>
    </div>

    <!-- EVT FORWARDED -->
    <div class="status-panel" id="evt-panel-forwarded">
      <?php if (empty($evtForwarded)): ?>
      <div class="empty-state"><i class="bi bi-send"></i><p>No forwarded requests awaiting admin review.</p></div>
      <?php else: ?>
      <div class="filter-bar">
        <div class="filter-wrap"><i class="bi bi-search"></i><input type="text" class="filter-input" placeholder="Search event or officer…" oninput="filterRows('evt-fwd-tbl',this.value,null)"></div>
        <span class="filter-count"><?= $cntEvtFwd ?> request<?= $cntEvtFwd!==1?'s':'' ?></span>
      </div>
      <div class="req-table-wrap"><div style="overflow-x:auto;"><table class="req-table" id="evt-fwd-tbl">
        <thead><tr><th>Event</th><th>Officer</th><th>Reason</th><th>Submitted</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($evtForwarded as $r): ?>
          <tr class="req-row" data-text="<?= strtolower(htmlspecialchars($r['event_title'].' '.($r['officer_name']??''))) ?>">
            <td><div style="font-weight:600;"><?= htmlspecialchars($r['event_title']) ?></div><div style="font-size:11px;color:var(--text-muted);"><?= date('M d, Y', strtotime($r['event_date'])) ?></div></td>
            <td style="font-size:12px;"><?= htmlspecialchars($r['officer_name'] ?? '—') ?></td>
            <td class="reason-cell"><div class="reason-text"><?= htmlspecialchars($r['reason']) ?></div></td>
            <td style="font-size:12px;color:var(--text-muted);"><?= date('M d, Y', strtotime($r['created_at'])) ?></td>
            <td><span class="badge b-forwarded"><i class="bi bi-send"></i> Awaiting Admin</span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div></div>
      <?php endif; ?>
    </div>

    <!-- EVT APPROVED -->
    <div class="status-panel" id="evt-panel-approved">
      <?php if (empty($evtApproved)): ?>
      <div class="empty-state"><i class="bi bi-check-circle"></i><p>No approved event deletion requests.</p></div>
      <?php else: ?>
      <div class="filter-bar">
        <div class="filter-wrap"><i class="bi bi-search"></i><input type="text" class="filter-input" placeholder="Search event…" oninput="filterRows('evt-appr-tbl',this.value,null)"></div>
        <span class="filter-count"><?= $cntEvtApproved ?> request<?= $cntEvtApproved!==1?'s':'' ?></span>
      </div>
      <div class="req-table-wrap"><div style="overflow-x:auto;"><table class="req-table" id="evt-appr-tbl">
        <thead><tr><th>Event</th><th>Officer</th><th>Reason</th><th>Submitted</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($evtApproved as $r): ?>
          <tr class="req-row" data-text="<?= strtolower(htmlspecialchars($r['event_title'].' '.($r['officer_name']??''))) ?>">
            <td><div style="font-weight:600;"><?= htmlspecialchars($r['event_title']) ?></div><div style="font-size:11px;color:var(--text-muted);"><?= date('M d, Y', strtotime($r['event_date'])) ?></div></td>
            <td style="font-size:12px;"><?= htmlspecialchars($r['officer_name'] ?? '—') ?></td>
            <td class="reason-cell"><div class="reason-text"><?= htmlspecialchars($r['reason']) ?></div></td>
            <td style="font-size:12px;color:var(--text-muted);"><?= date('M d, Y', strtotime($r['created_at'])) ?></td>
            <td><span class="badge b-approved"><i class="bi bi-check-circle-fill"></i> Deleted</span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div></div>
      <?php endif; ?>
    </div>

    <!-- EVT REJECTED -->
    <div class="status-panel" id="evt-panel-rejected">
      <?php if (empty($evtRejected)): ?>
      <div class="empty-state"><i class="bi bi-x-circle"></i><p>No rejected event deletion requests.</p></div>
      <?php else: ?>
      <div class="filter-bar">
        <div class="filter-wrap"><i class="bi bi-search"></i><input type="text" class="filter-input" placeholder="Search event…" oninput="filterRows('evt-rej-tbl',this.value,null)"></div>
        <span class="filter-count"><?= $cntEvtRejected ?> request<?= $cntEvtRejected!==1?'s':'' ?></span>
      </div>
      <div class="req-table-wrap"><div style="overflow-x:auto;"><table class="req-table" id="evt-rej-tbl">
        <thead><tr><th>Event</th><th>Officer</th><th>Reason</th><th>Submitted</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($evtRejected as $r):
            $lbl = ($r['organizer_status']==='rejected') ? 'Rejected by You' : 'Admin Rejected';
          ?>
          <tr class="req-row" data-text="<?= strtolower(htmlspecialchars($r['event_title'].' '.($r['officer_name']??''))) ?>">
            <td><div style="font-weight:600;"><?= htmlspecialchars($r['event_title']) ?></div><div style="font-size:11px;color:var(--text-muted);"><?= date('M d, Y', strtotime($r['event_date'])) ?></div></td>
            <td style="font-size:12px;"><?= htmlspecialchars($r['officer_name'] ?? '—') ?></td>
            <td class="reason-cell">
              <div class="reason-text"><?= htmlspecialchars($r['reason']) ?></div>
              <?php if (!empty($r['organizer_note'])): ?><div style="font-size:11px;color:#6b7280;margin-top:3px;font-style:italic;">Your note: <?= htmlspecialchars(mb_substr($r['organizer_note'],0,60)) ?></div><?php endif; ?>
            </td>
            <td style="font-size:12px;color:var(--text-muted);"><?= date('M d, Y', strtotime($r['created_at'])) ?></td>
            <td><span class="badge b-rejected"><i class="bi bi-x-circle-fill"></i> <?= $lbl ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div></div>
      <?php endif; ?>
    </div>
  </div><!-- /type-panel-event -->


  <!-- ═══════ PANEL: ORG DELETIONS ═══════ -->
  <div class="type-panel" id="type-panel-org">
    <div class="status-tabs">
      <button class="status-tab s-pend active" id="org-stab-pending" onclick="switchStatus('org','pending')">
        <i class="bi bi-hourglass-split"></i> Pending
        <?php if ($cntOrgPending > 0): ?><span class="tab-badge tb-pink"><?= $cntOrgPending ?></span><?php endif; ?>
      </button>
      <button class="status-tab s-appr" id="org-stab-approved" onclick="switchStatus('org','approved')">
        <i class="bi bi-check-circle"></i> Approved
        <?php if ($cntOrgApproved > 0): ?><span class="tab-badge tb-green"><?= $cntOrgApproved ?></span><?php endif; ?>
      </button>
      <button class="status-tab s-rej" id="org-stab-rejected" onclick="switchStatus('org','rejected')">
        <i class="bi bi-x-circle"></i> Rejected
        <?php if ($cntOrgRejected > 0): ?><span class="tab-badge tb-grey"><?= $cntOrgRejected ?></span><?php endif; ?>
      </button>
    </div>

    <!-- ORG PENDING -->
    <div class="status-panel active" id="org-panel-pending">
      <?php if (empty($orgDelPending)): ?>
      <div class="empty-state"><i class="bi bi-building-check" style="color:#be185d;opacity:1;"></i><p>No pending organization deletion requests.</p><small>Requests you submit will appear here while Admin reviews them.</small></div>
      <?php else: ?>
      <div class="filter-bar">
        <div class="filter-wrap"><i class="bi bi-search"></i><input type="text" class="filter-input" placeholder="Search organization…" oninput="filterOrgCards('org-pend-list',this.value)"></div>
        <span class="filter-count"><?= $cntOrgPending ?> request<?= $cntOrgPending!==1?'s':'' ?></span>
      </div>
      <div id="org-pend-list">
        <?php foreach ($orgDelPending as $r): ?>
        <div class="org-card" data-text="<?= strtolower(htmlspecialchars($r['org_name'].' '.($r['org_acronym']??''))) ?>">
          <div class="org-card-inner">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
              <div>
                <div class="org-card-title"><?= htmlspecialchars($r['org_name']) ?></div>
                <div class="org-card-meta">
                  <span class="badge b-pending"><i class="bi bi-hourglass-split"></i> Pending Admin Review</span>
                  <?php if ($r['org_acronym']): ?><span style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['org_acronym']) ?></span><?php endif; ?>
                  <span style="font-size:11px;color:var(--text-muted);"><?= ucfirst(str_replace('_',' ',$r['org_type']??'')) ?></span>
                  <?php if ($r['dept_name']): ?><span style="font-size:11px;color:var(--text-muted);"><i class="bi bi-building"></i> <?= htmlspecialchars($r['dept_name']) ?></span><?php endif; ?>
                </div>
              </div>
              <div style="font-size:11px;color:var(--text-muted);text-align:right;flex-shrink:0;">Submitted<br><?= date('M d, Y', strtotime($r['created_at'])) ?></div>
            </div>
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Your Reason for Deletion</div>
            <div class="org-card-reason" style="border-color:#f5d0e8;background:#fdf2f8;color:#831843;"><?= nl2br(htmlspecialchars($r['reason'])) ?></div>
            <div class="status-line">
              <div class="st-step st-green"><i class="bi bi-check-circle-fill"></i> Submitted</div>
              <div class="st-line"></div>
              <div class="st-step st-yellow"><i class="bi bi-hourglass-split"></i> Awaiting Admin</div>
              <div class="st-line"></div>
              <div class="st-step st-grey"><i class="bi bi-circle"></i> Final Decision</div>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- ORG APPROVED -->
    <div class="status-panel" id="org-panel-approved">
      <?php if (empty($orgDelApproved)): ?>
      <div class="empty-state"><i class="bi bi-check-circle"></i><p>No approved organization deletion requests.</p></div>
      <?php else: ?>
      <div class="filter-bar">
        <div class="filter-wrap"><i class="bi bi-search"></i><input type="text" class="filter-input" placeholder="Search organization…" oninput="filterOrgCards('org-appr-list',this.value)"></div>
        <span class="filter-count"><?= $cntOrgApproved ?> request<?= $cntOrgApproved!==1?'s':'' ?></span>
      </div>
      <div id="org-appr-list">
        <?php foreach ($orgDelApproved as $r): ?>
        <div class="org-card" style="border-left:4px solid #059669;" data-text="<?= strtolower(htmlspecialchars($r['org_name'])) ?>">
          <div class="org-card-inner">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
              <div>
                <div class="org-card-title"><?= htmlspecialchars($r['org_name']) ?></div>
                <div class="org-card-meta">
                  <span class="badge b-approved"><i class="bi bi-check-circle-fill"></i> Approved — Organization Removed</span>
                  <?php if ($r['org_acronym']): ?><span style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['org_acronym']) ?></span><?php endif; ?>
                </div>
              </div>
              <?php if ($r['resolved_at']): ?><div style="font-size:11px;color:var(--text-muted);text-align:right;flex-shrink:0;">Resolved<br><?= date('M d, Y', strtotime($r['resolved_at'])) ?></div><?php endif; ?>
            </div>
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Your Reason</div>
            <div class="org-card-reason"><?= nl2br(htmlspecialchars($r['reason'])) ?></div>
            <?php if (!empty($r['resolved_by_name'])): ?><div class="org-card-note"><i class="bi bi-person-check-fill"></i> <strong>Reviewed by Admin:</strong> <?= htmlspecialchars($r['resolved_by_name']) ?></div><?php endif; ?>
            <div class="status-line">
              <div class="st-step st-green"><i class="bi bi-check-circle-fill"></i> Submitted</div>
              <div class="st-line"></div>
              <div class="st-step st-green"><i class="bi bi-check-circle-fill"></i> Admin Reviewed</div>
              <div class="st-line"></div>
              <div class="st-step st-green"><i class="bi bi-check-circle-fill"></i> Approved &amp; Removed</div>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- ORG REJECTED -->
    <div class="status-panel" id="org-panel-rejected">
      <?php if (empty($orgDelRejected)): ?>
      <div class="empty-state"><i class="bi bi-x-circle"></i><p>No rejected organization deletion requests.</p></div>
      <?php else: ?>
      <div class="filter-bar">
        <div class="filter-wrap"><i class="bi bi-search"></i><input type="text" class="filter-input" placeholder="Search organization…" oninput="filterOrgCards('org-rej-list',this.value)"></div>
        <span class="filter-count"><?= $cntOrgRejected ?> request<?= $cntOrgRejected!==1?'s':'' ?></span>
      </div>
      <div id="org-rej-list">
        <?php foreach ($orgDelRejected as $r): ?>
        <div class="org-card" style="border-left:4px solid #dc2626;" data-text="<?= strtolower(htmlspecialchars($r['org_name'])) ?>">
          <div class="org-card-inner">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
              <div>
                <div class="org-card-title"><?= htmlspecialchars($r['org_name']) ?></div>
                <div class="org-card-meta">
                  <span class="badge b-rejected"><i class="bi bi-x-circle-fill"></i> Rejected — Org Remains Active</span>
                  <?php if ($r['org_acronym']): ?><span style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['org_acronym']) ?></span><?php endif; ?>
                </div>
              </div>
              <?php if ($r['resolved_at']): ?><div style="font-size:11px;color:var(--text-muted);text-align:right;flex-shrink:0;">Resolved<br><?= date('M d, Y', strtotime($r['resolved_at'])) ?></div><?php endif; ?>
            </div>
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Your Reason</div>
            <div class="org-card-reason"><?= nl2br(htmlspecialchars($r['reason'])) ?></div>
            <?php if (!empty($r['reject_reason'])): ?>
            <div class="org-card-reject"><div style="font-weight:700;margin-bottom:4px;"><i class="bi bi-x-circle-fill"></i> Admin's Rejection Reason</div><?= nl2br(htmlspecialchars($r['reject_reason'])) ?></div>
            <?php endif; ?>
            <?php if (!empty($r['resolved_by_name'])): ?><div style="font-size:12px;color:var(--text-muted);margin-top:8px;"><i class="bi bi-person-check"></i> Reviewed by: <strong><?= htmlspecialchars($r['resolved_by_name']) ?></strong></div><?php endif; ?>
            <div class="status-line">
              <div class="st-step st-green"><i class="bi bi-check-circle-fill"></i> Submitted</div>
              <div class="st-line"></div>
              <div class="st-step st-red"><i class="bi bi-x-circle-fill"></i> Admin Rejected</div>
              <div class="st-line"></div>
              <div class="st-step st-grey"><i class="bi bi-building"></i> Org Still Active</div>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div><!-- /type-panel-org -->

  <?php endif; ?>
</main>
</div>

<!-- MODAL: Event deletion review -->
<div class="modal-bg" id="evtModal" onclick="if(event.target===this)closeEvtModal()">
  <div class="modal-box">
    <div class="modal-head">
      <div style="font-size:15px;font-weight:700;" id="evtModalTitle">Review Deletion Request</div>
      <button class="close-btn" onclick="closeEvtModal()">&times;</button>
    </div>
    <form method="POST" action="actions/review_officer_deletion.php">
      <div class="modal-body">
        <input type="hidden" name="request_id" id="evtReqId">
        <input type="hidden" name="action" id="evtAction">
        <div id="evtApproveInfo" style="display:none;background:#ecfdf5;border:1px solid #6ee7b7;border-radius:8px;padding:12px 14px;font-size:13px;color:#065f46;margin-bottom:16px;">
          <i class="bi bi-check-circle-fill"></i> This request will be <strong>forwarded to Admin</strong> for final approval.
        </div>
        <div id="evtRejectInfo" style="display:none;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;padding:12px 14px;font-size:13px;color:#991b1b;margin-bottom:16px;">
          <i class="bi bi-x-circle-fill"></i> This request will be <strong>rejected</strong>. The officer will be notified and the event remains active.
        </div>
        <label class="form-label-sm">Your Note to Officer <span style="color:var(--text-muted);font-weight:400;">(optional)</span></label>
        <textarea name="organizer_note" class="form-control" rows="3" placeholder="Add feedback or context for the officer…"></textarea>
      </div>
      <div class="modal-foot">
        <button type="button" onclick="closeEvtModal()" style="padding:9px 18px;border-radius:8px;border:1px solid var(--border);background:#fff;cursor:pointer;font-size:13px;font-weight:600;font-family:inherit;">Cancel</button>
        <button type="submit" id="evtSubmitBtn" style="padding:9px 20px;border-radius:8px;border:none;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:7px;color:#fff;"></button>
      </div>
    </form>
  </div>
</div>

<script>
function switchType(name){
  document.querySelectorAll('.type-tab').forEach(t=>t.classList.remove('active'));
  document.querySelectorAll('.type-panel').forEach(p=>p.classList.remove('active'));
  document.getElementById('type-tab-'+name).classList.add('active');
  document.getElementById('type-panel-'+name).classList.add('active');
}
function switchStatus(prefix,name){
  const pId=prefix==='evt'?'event':'org';
  const container=document.getElementById('type-panel-'+pId);
  container.querySelectorAll('.status-tab').forEach(t=>t.classList.remove('active'));
  container.querySelectorAll('.status-panel').forEach(p=>p.classList.remove('active'));
  document.getElementById(prefix+'-stab-'+name).classList.add('active');
  document.getElementById(prefix+'-panel-'+name).classList.add('active');
}
function filterRows(tableId,query,sortId){
  const q=query.toLowerCase().trim();
  const tbody=document.querySelector('#'+tableId+' tbody');
  if(!tbody)return;
  let rows=Array.from(tbody.querySelectorAll('tr.req-row'));
  if(sortId){
    const sort=document.getElementById(sortId)?.value;
    rows.sort((a,b)=>{const da=parseInt(a.dataset.date||0),db=parseInt(b.dataset.date||0);return sort==='newest'?db-da:da-db;});
    rows.forEach(r=>tbody.appendChild(r));
  }
  let vis=0;
  rows.forEach(r=>{const m=!q||(r.dataset.text||'').includes(q);r.classList.toggle('hidden',!m);if(m)vis++;});
  const cEl=document.getElementById(tableId.replace('-tbl','-count'));
  if(cEl)cEl.textContent=vis+' request'+(vis!==1?'s':'');
}
function filterOrgCards(listId,query){
  const q=query.toLowerCase().trim();
  document.getElementById(listId)?.querySelectorAll('.org-card').forEach(c=>{c.style.display=(!q||(c.dataset.text||'').includes(q))?'':'none';});
}
function openEvtModal(reqId,action,title){
  document.getElementById('evtReqId').value=reqId;
  document.getElementById('evtAction').value=action;
  document.getElementById('evtModalTitle').textContent=(action==='approve'?'Forward to Admin: "':'Reject Request: "')+title+'"';
  document.getElementById('evtApproveInfo').style.display=action==='approve'?'block':'none';
  document.getElementById('evtRejectInfo').style.display=action==='reject'?'block':'none';
  const btn=document.getElementById('evtSubmitBtn');
  if(action==='approve'){btn.style.background='#059669';btn.innerHTML='<i class="bi bi-send"></i> Forward to Admin';}
  else{btn.style.background='#dc2626';btn.innerHTML='<i class="bi bi-x-circle"></i> Reject Request';}
  document.getElementById('evtModal').classList.add('open');
  document.body.style.overflow='hidden';
}
function closeEvtModal(){
  document.getElementById('evtModal').classList.remove('open');
  document.body.style.overflow='';
}
if(location.hash==='#org')switchType('org');
</script>

<?php include 'footer.php'; ?>
</body>
</html>