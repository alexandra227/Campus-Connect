<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_once '../audit_helper.php';
require_login('admin');
$admin_id = (int)$_SESSION['user_id'];

$active_page = 'events';
$success_msg = '';
$error_msg   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $event_id   = (int)($_POST['event_id']   ?? 0);
  $request_id = (int)($_POST['request_id'] ?? 0);
  $action     = $_POST['action'] ?? '';

  if ($event_id > 0) {
    $etitle_s = $pdo->prepare("SELECT title FROM events WHERE id=?"); $etitle_s->execute([$event_id]);
    $etitle   = $etitle_s->fetchColumn() ?: "Event #$event_id";

    if ($action === 'approve') {
      $pdo->prepare("UPDATE events SET status='approved', updated_at=NOW() WHERE id=?")->execute([$event_id]);
      audit_log($pdo, $admin_id, 'event.approve', 'event', $event_id, $etitle);
      $success_msg = 'Event approved successfully.';
    } elseif ($action === 'reject') {
      $pdo->prepare("UPDATE events SET status='rejected', updated_at=NOW() WHERE id=?")->execute([$event_id]);
      audit_log($pdo, $admin_id, 'event.reject', 'event', $event_id, $etitle);
      $success_msg = 'Event rejected.';
    } elseif ($action === 'delete') {
      // Notify registered students BEFORE soft-deleting
      $regD = $pdo->prepare("SELECT DISTINCT u.id AS user_id FROM registrations r JOIN users u ON r.user_id=u.id WHERE r.event_id=?");
      $regD->execute([$event_id]);
      $studentsD = $regD->fetchAll(PDO::FETCH_COLUMN);
      foreach ($studentsD as $sid) {
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$sid, "⚠️ The event \"$etitle\" you registered for has been cancelled by the administrator."]);
      }
      $pdo->prepare("UPDATE events SET status='deleted', updated_at=NOW() WHERE id=?")->execute([$event_id]);
      audit_log($pdo, $admin_id, 'event.delete', 'event', $event_id, $etitle, 'Admin direct delete. Notified ' . count($studentsD) . ' student(s).');
      $success_msg = 'Event deleted.' . (count($studentsD) > 0 ? ' ' . count($studentsD) . ' student(s) notified.' : '');
    } elseif ($action === 'approve_deletion') {
      $stmt = $pdo->prepare("SELECT id, reason FROM deletion_requests WHERE event_id=? AND status='pending'");
      $stmt->execute([$event_id]);
      if ($request = $stmt->fetch()) {
        // Notify registered students BEFORE soft-deleting
        $regA = $pdo->prepare("SELECT DISTINCT u.id AS user_id FROM registrations r JOIN users u ON r.user_id=u.id WHERE r.event_id=?");
        $regA->execute([$event_id]);
        $studentsA = $regA->fetchAll(PDO::FETCH_COLUMN);
        $reasonText = $request['reason'] ? ' Reason: ' . $request['reason'] : '';
        foreach ($studentsA as $sid) {
          $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
              ->execute([$sid, "⚠️ The event \"$etitle\" you registered for has been cancelled.$reasonText"]);
        }
        $pdo->prepare("UPDATE deletion_requests SET status='approved', resolved_at=NOW() WHERE id=?")->execute([$request['id']]);
        $pdo->prepare("UPDATE events SET status='deleted', updated_at=NOW() WHERE id=?")->execute([$event_id]);
        audit_log($pdo, $admin_id, 'event.delete_approved', 'event', $event_id, $etitle,
                  'Deletion request approved. Notified ' . count($studentsA) . ' student(s). Reason: ' . ($request['reason'] ?? ''));
        $success_msg = 'Deletion approved and event removed.' . (count($studentsA) > 0 ? ' ' . count($studentsA) . ' student(s) notified.' : '');
      }
    }
  }

  if ($request_id > 0 && $action === 'reject_deletion') {
    $rs = $pdo->prepare("SELECT dr.event_id, e.title FROM deletion_requests dr JOIN events e ON dr.event_id=e.id WHERE dr.id=?");
    $rs->execute([$request_id]);
    $rrow = $rs->fetch();
    $pdo->prepare("UPDATE deletion_requests SET status='rejected', resolved_at=NOW() WHERE id=?")->execute([$request_id]);
    audit_log($pdo, $admin_id, 'event.delete_rejected', 'event', $rrow['event_id']??null, $rrow['title']??null, 'Deletion request rejected by admin');
    $success_msg = 'Deletion request rejected.';
  }
}

$filter_status = $_GET['status'] ?? 'all';
$search_query  = trim($_GET['q'] ?? '');

// Auto-update event statuses based on date/time
auto_update_event_statuses($pdo);

$where_parts   = ["e.status != 'pending'"]; // Pending events handled in All Requests
if ($filter_status !== 'all') $where_parts[] = "e.status = " . $pdo->quote($filter_status);
if ($search_query !== '')     $where_parts[] = "(e.title LIKE " . $pdo->quote('%'.$search_query.'%') . " OR u.full_name LIKE " . $pdo->quote('%'.$search_query.'%') . ")";
$where = 'WHERE ' . implode(' AND ', $where_parts);

$events = $pdo->query("SELECT e.*, u.full_name AS organizer_name FROM events e LEFT JOIN users u ON e.organizer_id = u.id $where ORDER BY e.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

$cnt_draft     = $pdo->query("SELECT COUNT(*) FROM events WHERE status='draft'")->fetchColumn();
$cnt_approved  = $pdo->query("SELECT COUNT(*) FROM events WHERE status='approved'")->fetchColumn();
$cnt_ongoing   = $pdo->query("SELECT COUNT(*) FROM events WHERE status='ongoing'")->fetchColumn();
$cnt_completed = $pdo->query("SELECT COUNT(*) FROM events WHERE status='completed'")->fetchColumn();
$cnt_rejected  = $pdo->query("SELECT COUNT(*) FROM events WHERE status='rejected'")->fetchColumn();
$cnt_total     = $cnt_draft + $cnt_approved + $cnt_ongoing + $cnt_completed + $cnt_rejected;
$pending_requests_count = $pdo->query("SELECT COUNT(*) FROM deletion_requests WHERE status='pending'")->fetchColumn();

$requests = $pdo->query("SELECT r.*, e.title, u.full_name FROM deletion_requests r JOIN events e ON r.event_id=e.id JOIN users u ON r.organizer_id=u.id WHERE r.status='pending' ORDER BY r.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Event Management – CampusConnect Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
  <style>
    /* ── Status dropdown filter ── */
    .filter-bar {
      display: flex; align-items: center; gap: 14px; margin-bottom: 22px; flex-wrap: wrap;
    }
    .filter-bar .filter-label {
      font-size: 13px; font-weight: 600; color: var(--text-secondary);
      display: flex; align-items: center; gap: 6px;
    }
    .filter-bar .filter-label i { font-size: 15px; color: var(--red); }
    .status-filter-select {
      appearance: none; -webkit-appearance: none;
      padding: 9px 38px 9px 14px; border-radius: 10px;
      border: 1.5px solid var(--border); background: var(--bg-card);
      font-size: 13px; font-weight: 500; color: var(--text-primary);
      font-family: inherit; cursor: pointer; min-width: 180px;
      transition: all .2s ease;
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236b7280' d='M2.5 4.5L6 8l3.5-3.5'/%3E%3C/svg%3E");
      background-repeat: no-repeat; background-position: right 12px center; background-size: 14px;
    }
    .status-filter-select:hover { border-color: var(--red); }
    .status-filter-select:focus { border-color: var(--red); outline: none; box-shadow: 0 0 0 3px rgba(220,38,38,0.1); }
    .filter-count {
      display: inline-flex; align-items: center; gap: 5px;
      background: var(--red-light); color: var(--red); font-size: 12px; font-weight: 600;
      padding: 5px 12px; border-radius: 20px;
    }

    /* ── Summary stat cards ── */
    .stat-row {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
      gap: 12px; margin-bottom: 24px;
    }
    .stat-card {
      background: var(--bg-card); border: 1px solid var(--border);
      border-radius: 12px; padding: 14px 16px;
      display: flex; flex-direction: column; gap: 4px;
    }
    .stat-card .stat-num { font-size: 24px; font-weight: 700; color: var(--text-primary); line-height: 1; }
    .stat-card .stat-label { font-size: 11px; color: var(--text-muted); font-weight: 500; text-transform: uppercase; letter-spacing: .06em; }
    .stat-card .stat-icon { font-size: 18px; margin-bottom: 4px; }

    /* ── Search bar ── */
    .events-toolbar {
      display: flex; align-items: center; gap: 12px; margin-bottom: 16px; flex-wrap: wrap;
    }
    .search-box {
      display: flex; align-items: center; gap: 8px;
      background: var(--bg-card); border: 1.5px solid var(--border);
      border-radius: 9px; padding: 8px 14px; flex: 1; min-width: 200px; max-width: 360px;
      transition: border-color .15s;
    }
    .search-box:focus-within { border-color: var(--red); }
    .search-box i { color: var(--text-muted); font-size: 14px; }
    .search-box input { border: none; outline: none; background: none; font-size: 13px; color: var(--text-primary); width: 100%; }

    /* ── Table improvements ── */
    .event-title-cell { max-width: 220px; }
    .event-title-cell .title-text { font-weight: 600; color: var(--text-primary); font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .event-title-cell .title-desc { font-size: 11px; color: var(--text-muted); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .organizer-cell { display: flex; align-items: center; gap: 8px; }
    .organizer-avatar {
      width: 28px; height: 28px; border-radius: 50%;
      background: var(--red-light); color: var(--red);
      font-size: 11px; font-weight: 700;
      display: flex; align-items: center; justify-content: center;
      flex-shrink: 0;
    }

    /* Action button group */
    .action-group { display: flex; align-items: center; gap: 5px; }
    .act-btn {
      width: 30px; height: 30px; border-radius: 7px; border: none; cursor: pointer;
      display: inline-flex; align-items: center; justify-content: center;
      font-size: 13px; transition: all .15s; flex-shrink: 0;
    }
    .act-btn.approve { background: #dcfce7; color: #16a34a; }
    .act-btn.approve:hover { background: #16a34a; color: #fff; }
    .act-btn.reject  { background: #fee2e2; color: #dc2626; }
    .act-btn.reject:hover  { background: #dc2626; color: #fff; }
    .act-btn.ongoing { background: #fef3c7; color: #d97706; }
    .act-btn.ongoing:hover { background: #d97706; color: #fff; }
    .act-btn.complete { background: #ede9fe; color: #7c3aed; }
    .act-btn.complete:hover { background: #7c3aed; color: #fff; }
    .act-btn.delete  { background: #f3f4f6; color: #6b7280; }
    .act-btn.delete:hover  { background: #ef4444; color: #fff; }

    /* Deletion request card style */
    .del-request-row td { vertical-align: middle; }
    .reason-cell { max-width: 200px; font-size: 12px; color: var(--text-secondary); }

    /* Empty state */
    .empty-state {
      text-align: center; padding: 48px 24px; color: var(--text-muted);
    }
    .empty-state i { font-size: 40px; display: block; margin-bottom: 10px; opacity: .4; }
    .empty-state p { font-size: 14px; }

    /* Pending deletion badge on card header */
    .del-badge {
      display: inline-flex; align-items: center; gap: 5px;
      background: #fef3c7; color: #92400e;
      font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 12px;
    }

    /* Tooltip on action buttons */
    .act-btn[title]:hover::after {
      content: attr(title);
      position: absolute; bottom: calc(100% + 4px); left: 50%; transform: translateX(-50%);
      background: #1f2937; color: #fff; font-size: 11px; padding: 3px 8px;
      border-radius: 5px; white-space: nowrap; pointer-events: none; z-index: 50;
    }
    .act-btn { position: relative; }
  </style>
</head>

<body>
<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>

<div class="main">

  <!-- Page header -->
  <div class="page-header">
    <div>
      <div class="page-title">Event Management</div>
      <div class="page-sub">Review, approve, and manage all submitted campus events</div>
    </div>
  </div>

  <?php if ($success_msg): ?>
  <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($success_msg) ?></div>
  <?php endif; ?>
  <?php if ($error_msg): ?>
  <div class="alert alert-error"><i class="bi bi-exclamation-circle-fill me-2"></i><?= htmlspecialchars($error_msg) ?></div>
  <?php endif; ?>

  <!-- ── Summary stat row ── -->
  <div class="stat-row">
    <div class="stat-card">
      <div class="stat-icon">📋</div>
      <div class="stat-num"><?= $cnt_total ?></div>
      <div class="stat-label">Total Events</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="color:#16a34a;">✅</div>
      <div class="stat-num" style="color:#16a34a;"><?= $cnt_approved ?></div>
      <div class="stat-label">Approved</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="color:#2563eb;">🔴</div>
      <div class="stat-num" style="color:#2563eb;"><?= $cnt_ongoing ?></div>
      <div class="stat-label">Ongoing</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="color:#7c3aed;">🏁</div>
      <div class="stat-num" style="color:#7c3aed;"><?= $cnt_completed ?></div>
      <div class="stat-label">Completed</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="color:#dc2626;">❌</div>
      <div class="stat-num" style="color:#dc2626;"><?= $cnt_rejected ?></div>
      <div class="stat-label">Rejected</div>
    </div>
  </div>

  <!-- ── Status dropdown filter ── -->
  <div class="filter-bar">
    <div class="filter-label">
      <i class="bi bi-funnel"></i> Filter by Status
    </div>
    <select class="status-filter-select" id="statusFilter" onchange="applyStatusFilter(this.value)">
      <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>All Events (<?= $cnt_total ?>)</option>
      <option value="approved" <?= $filter_status === 'approved' ? 'selected' : '' ?>>✅ Approved (<?= $cnt_approved ?>)</option>
      <option value="ongoing" <?= $filter_status === 'ongoing' ? 'selected' : '' ?>>🔴 Ongoing (<?= $cnt_ongoing ?>)</option>
      <option value="completed" <?= $filter_status === 'completed' ? 'selected' : '' ?>>🏁 Completed (<?= $cnt_completed ?>)</option>
      <option value="draft" <?= $filter_status === 'draft' ? 'selected' : '' ?>>📝 Draft (<?= $cnt_draft ?>)</option>
      <option value="rejected" <?= $filter_status === 'rejected' ? 'selected' : '' ?>>❌ Rejected (<?= $cnt_rejected ?>)</option>
    </select>
    <?php if ($filter_status !== 'all'): ?>
    <span class="filter-count">
      <i class="bi bi-filter-circle-fill"></i>
      <?= count($events) ?> result<?= count($events) !== 1 ? 's' : '' ?>
    </span>
    <a href="event_management.php" style="font-size:12px;color:var(--text-muted);text-decoration:none;display:flex;align-items:center;gap:4px;">
      <i class="bi bi-x-circle"></i> Clear Filter
    </a>
    <?php endif; ?>
  </div>

  <!-- ── Events card ── -->
  <div class="card">
    <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
      <h4 style="display:flex;align-items:center;gap:8px;">
        <i class="bi bi-calendar-event" style="color:var(--red);"></i>
        Events
        <span style="font-weight:400;color:var(--text-muted);font-size:13px;">(<?= count($events) ?>)</span>
      </h4>
      <!-- Search -->
      <form method="GET" action="event_management.php" style="display:flex;gap:8px;align-items:center;">
        <?php if ($filter_status !== 'all'): ?>
        <input type="hidden" name="status" value="<?= htmlspecialchars($filter_status) ?>">
        <?php endif; ?>
        <div class="search-box">
          <i class="bi bi-search"></i>
          <input type="text" name="q" value="<?= htmlspecialchars($search_query) ?>" placeholder="Search by title or organizer…">
        </div>
        <?php if ($search_query): ?>
        <a href="event_management.php<?= $filter_status !== 'all' ? '?status='.$filter_status : '' ?>" style="font-size:12px;color:var(--text-muted);text-decoration:none;white-space:nowrap;">
          <i class="bi bi-x-circle"></i> Clear
        </a>
        <?php endif; ?>
      </form>
    </div>

    <?php if (empty($events)): ?>
    <div class="empty-state">
      <i class="bi bi-calendar-x"></i>
      <p>No events found<?= $filter_status !== 'all' ? " with status <strong>$filter_status</strong>" : '' ?><?= $search_query ? " matching <strong>".htmlspecialchars($search_query)."</strong>" : '' ?>.</p>
    </div>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="data-table">
      <thead>
        <tr>
          <th>Event</th>
          <th>Organizer</th>
          <th>Category</th>
          <th>Date</th>
          <th>Status</th>
          <th style="text-align:center;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($events as $ev):
          $st = $ev['status'] ?? 'pending';
          $badgeMap = [
            'draft'     => 'badge-draft',
            'pending'   => 'badge-pending',
            'approved'  => 'badge-approved',
            'ongoing'   => 'badge-ongoing',
            'completed' => 'badge-completed',
            'rejected'  => 'badge-rejected',
            'deleted'   => 'badge-rejected',
          ];
          $badgeCls = $badgeMap[$st] ?? 'badge-pending';
          $org_initial = strtoupper(substr($ev['organizer_name'] ?? 'O', 0, 1));
        ?>
        <tr>
          <td>
            <div class="event-title-cell">
              <div class="title-text"><?= htmlspecialchars($ev['title']) ?></div>
              <?php if (!empty($ev['description'])): ?>
              <div class="title-desc"><?= htmlspecialchars(mb_strimwidth($ev['description'], 0, 60, '…')) ?></div>
              <?php endif; ?>
            </div>
          </td>
          <td>
            <div class="organizer-cell">
              <div class="organizer-avatar"><?= $org_initial ?></div>
              <span style="font-size:13px;color:var(--text-secondary);"><?= htmlspecialchars($ev['organizer_name'] ?? 'N/A') ?></span>
            </div>
          </td>
          <td><span class="badge badge-blue"><?= htmlspecialchars($ev['category'] ?? 'General') ?></span></td>
          <td style="white-space:nowrap;font-size:12px;color:var(--text-muted);">
            <?php if (!empty($ev['event_date'])): ?>
            <div><?= date('M j, Y', strtotime($ev['event_date'])) ?></div>
            <?php else: ?><span style="opacity:.5;">—</span><?php endif; ?>
          </td>
          <td><span class="badge <?= $badgeCls ?>"><?= ucfirst($st) ?></span></td>
          <td>
            <div class="action-group" style="justify-content:center;">
              <?php if ($st === 'pending'): ?>
              <form method="POST" style="display:contents;">
                <input type="hidden" name="event_id" value="<?= $ev['id'] ?>">
                <input type="hidden" name="action" value="approve">
                <button type="submit" class="act-btn approve" title="Approve"><i class="bi bi-check-lg"></i></button>
              </form>
              <form method="POST" style="display:contents;" onsubmit="return confirm('Reject this event?')">
                <input type="hidden" name="event_id" value="<?= $ev['id'] ?>">
                <input type="hidden" name="action" value="reject">
                <button type="submit" class="act-btn reject" title="Reject"><i class="bi bi-x-lg"></i></button>
              </form>
              <?php endif; ?>
              <?php if ($st === 'approved'): ?>
              <?php /* Ongoing is set automatically when event_date is reached */ ?>
              <?php endif; ?>
              <?php if (in_array($st, ['approved', 'ongoing'])): ?>
              <?php /* Completed is set automatically when end_date is reached */ ?>
              <?php endif; ?>
              <form method="POST" style="display:contents;" onsubmit="return confirm('Delete this event permanently?')">
                <input type="hidden" name="event_id" value="<?= $ev['id'] ?>">
                <input type="hidden" name="action" value="delete">
                <button type="submit" class="act-btn delete" title="Delete"><i class="bi bi-trash3"></i></button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── Deletion Requests card ── -->
  <div class="card" style="margin-top:24px;">
    <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;">
      <h4 style="display:flex;align-items:center;gap:8px;">
        <i class="bi bi-trash3" style="color:#dc2626;"></i>
        Deletion Requests
      </h4>
      <?php if ($pending_requests_count > 0): ?>
      <span class="del-badge"><i class="bi bi-exclamation-triangle-fill"></i> <?= $pending_requests_count ?> Pending</span>
      <?php endif; ?>
    </div>

    <?php if (empty($requests)): ?>
    <div class="empty-state">
      <i class="bi bi-inbox"></i>
      <p>No pending deletion requests</p>
    </div>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="data-table">
      <thead>
        <tr>
          <th>Event</th>
          <th>Requested By</th>
          <th>Reason</th>
          <th>Submitted</th>
          <th style="text-align:center;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($requests as $r):
          $req_initial = strtoupper(substr($r['full_name'] ?? 'O', 0, 1));
        ?>
        <tr class="del-request-row">
          <td>
            <div style="font-weight:600;font-size:13px;color:var(--text-primary);"><?= htmlspecialchars($r['title']) ?></div>
          </td>
          <td>
            <div class="organizer-cell">
              <div class="organizer-avatar"><?= $req_initial ?></div>
              <span style="font-size:13px;color:var(--text-secondary);"><?= htmlspecialchars($r['full_name']) ?></span>
            </div>
          </td>
          <td class="reason-cell">
            <?= htmlspecialchars(mb_strimwidth($r['reason'] ?? '', 0, 90, '…')) ?>
          </td>
          <td style="font-size:12px;color:var(--text-muted);white-space:nowrap;">
            <?= date('M j, Y · H:i', strtotime($r['created_at'])) ?>
          </td>
          <td>
            <div class="action-group" style="justify-content:center;">
              <form method="POST" style="display:contents;" onsubmit="return confirm('Approve deletion and notify students?')">
                <input type="hidden" name="event_id" value="<?= $r['event_id'] ?>">
                <input type="hidden" name="action" value="approve_deletion">
                <button type="submit" class="act-btn approve" title="Approve Deletion" style="width:auto;padding:0 12px;gap:5px;font-size:12px;font-weight:600;">
                  <i class="bi bi-check-lg"></i> Approve
                </button>
              </form>
              <form method="POST" style="display:contents;" onsubmit="return confirm('Reject this deletion request?')">
                <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                <input type="hidden" name="action" value="reject_deletion">
                <button type="submit" class="act-btn reject" title="Reject Deletion" style="width:auto;padding:0 12px;gap:5px;font-size:12px;font-weight:600;">
                  <i class="bi bi-x-lg"></i> Reject
                </button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>

</div><!-- /.main -->
</div><!-- /.layout -->

<script>
/* Status filter dropdown */
function applyStatusFilter(value) {
  if (value === 'all') {
    window.location.href = 'event_management.php';
  } else {
    window.location.href = 'event_management.php?status=' + encodeURIComponent(value);
  }
}

/* Auto-submit search form on Enter (already default) — optional: live search debounce */
const searchInput = document.querySelector('.search-box input');
if (searchInput) {
  let debounceTimer;
  searchInput.addEventListener('input', function() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => this.closest('form').submit(), 400);
  });
}
</script>
</body>
</html>
