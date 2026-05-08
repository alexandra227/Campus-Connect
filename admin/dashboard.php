<?php
/**
 * admin/dashboard.php (v5)
 *
 * Highlights:
 *  - Auto-approve savings counter (shows how much work was handled automatically)
 *  - Only flagged requests shown in the queue widget
 *  - Department organizer coverage overview
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('admin');

$active_page = 'dashboard';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Auto-update event statuses based on date/time
auto_update_event_statuses($pdo);

// Core stats
$pending_events      = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status = 'pending'")->fetchColumn();
$approved_events     = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status = 'approved'")->fetchColumn();
$total_users         = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_announcements = (int)($pdo->query("SELECT COUNT(*) FROM announcements")->fetchColumn() ?: 0);
$total_departments   = (int)($pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn() ?: 0);
$pending_requests    = count_pending_requests_for_admin($pdo);   // flagged only (v5)

// Auto-approve savings
$auto_approved_total = 0;
try {
    $auto_approved_total = (int)$pdo->query("SELECT COUNT(*) FROM event_requests WHERE auto_approved = 1")->fetchColumn();
} catch (PDOException $e) {}

// Flagged requests for the queue widget
$pending_req_list = [];
try {
    $prStmt = $pdo->query("
        SELECT er.id, er.title, er.event_date, er.flag_reason, er.max_attendees,
               su.full_name AS staff_name, ou.full_name AS organizer_name,
               o.name AS org_name, d.name AS dept_name, d.code AS dept_code
        FROM event_requests er
        JOIN users su        ON er.officer_id     = su.id
        JOIN organizations o ON er.org_id       = o.id
        JOIN departments   d ON er.department_id = d.id
        LEFT JOIN users ou   ON er.organizer_id  = ou.id
        WHERE er.organizer_status = 'approved'
          AND er.admin_status     = 'pending'
          AND (er.auto_approved   = 0 OR er.auto_approved IS NULL)
        ORDER BY er.organizer_reviewed_at ASC
        LIMIT 6
    ");
    $pending_req_list = $prStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Direct pending events (organizer-created, old flow)
$pending_list = $pdo->query("
    SELECT e.*, u.full_name AS organizer_name
    FROM events e LEFT JOIN users u ON e.organizer_id = u.id
    WHERE e.status = 'pending'
    ORDER BY e.created_at DESC LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

// Recent activity
$recent_events = $pdo->query("
    SELECT e.*, u.full_name AS organizer_name
    FROM events e LEFT JOIN users u ON e.organizer_id = u.id
    ORDER BY e.updated_at DESC LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

// Dept organizer coverage
$deptOrganizers = get_all_dept_organizers($pdo);
$unassignedDepts = array_filter($deptOrganizers, fn($d) => !$d['organizer_name']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard – CampusConnect Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
</head>
<body>

<?php include 'header.php'; ?>

<div class="layout">
<?php include 'sidebar.php'; ?>

<div class="main">

  <?php if ($flash): ?>
  <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>" style="margin-bottom:20px;">
    <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <div class="page-title">Dashboard</div>
      <div class="page-sub">Welcome back, <?= htmlspecialchars($_SESSION['full_name'] ?? 'Administrator') ?></div>
    </div>
  </div>

  <!-- Unassigned dept warning -->
  <?php if (!empty($unassignedDepts)): ?>
  <div style="background:#fffbeb;border:1px solid #fcd34d;border-radius:10px;padding:12px 16px;margin-bottom:20px;font-size:13px;color:#92400e;display:flex;align-items:center;gap:10px;">
    <i class="bi bi-exclamation-triangle-fill" style="font-size:18px;"></i>
    <div>
      <strong><?= count($unassignedDepts) ?> department<?= count($unassignedDepts) > 1 ? 's have' : ' has' ?> no organizer assigned:</strong>
      <?= implode(', ', array_map(fn($d) => htmlspecialchars($d['dept_code']), array_values($unassignedDepts))) ?>
      — <a href="departments.php" style="color:#92400e;font-weight:600;">Assign organizers →</a>
    </div>
  </div>
  <?php endif; ?>

  <!-- Stats Row -->
  <div class="stats-row">
    <!-- Auto-approve savings highlight -->
    <div class="stat-card" style="border:1px solid #bbf7d0;background:#f0fdf4;">
      <div class="stat-icon green"><i class="bi bi-lightning-charge-fill"></i></div>
      <div>
        <div class="stat-value" style="color:#16a34a;"><?= $auto_approved_total ?></div>
        <div class="stat-label">Auto-Approved (saved you work)</div>
      </div>
    </div>

    <a href="event_requests.php" class="stat-card" style="text-decoration:none;cursor:pointer;<?= $pending_requests > 0 ? 'border:1px solid #fca5a5;background:#fef2f2;' : '' ?>">
      <div class="stat-icon red"><i class="bi bi-inbox"></i></div>
      <div>
        <div class="stat-value" style="<?= $pending_requests > 0 ? 'color:#dc2626;' : '' ?>"><?= $pending_requests ?></div>
        <div class="stat-label">Flagged — Need Your Review</div>
      </div>
    </a>

    <div class="stat-card">
      <div class="stat-icon orange"><i class="bi bi-hourglass-split"></i></div>
      <div>
        <div class="stat-value"><?= $pending_events ?></div>
        <div class="stat-label">Direct Pending Events</div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon green"><i class="bi bi-calendar-check"></i></div>
      <div>
        <div class="stat-value"><?= $approved_events ?></div>
        <div class="stat-label">Approved Events</div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-people"></i></div>
      <div>
        <div class="stat-value"><?= number_format($total_users) ?></div>
        <div class="stat-label">Total Users</div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon purple"><i class="bi bi-building"></i></div>
      <div>
        <div class="stat-value"><?= $total_departments ?></div>
        <div class="stat-label">Departments</div>
      </div>
    </div>
  </div>

  <div class="two-col">
    <div>

      <!-- Flagged Event Requests -->
      <?php if (!empty($pending_req_list)): ?>
      <div class="card" style="margin-bottom:20px;">
        <div class="card-header">
          <h4><i class="bi bi-flag-fill" style="color:#dc2626;"></i>&nbsp; Flagged Requests — Your Action Needed</h4>
          <a href="event_requests.php" class="card-link">Review all →</a>
        </div>
        <table class="data-table">
          <thead>
            <tr><th>Event</th><th>Org / Dept</th><th>Flag Reason</th><th>Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($pending_req_list as $pr): ?>
            <tr>
              <td>
                <div style="font-weight:500;font-size:13px;"><?= htmlspecialchars($pr['title']) ?></div>
                <div style="font-size:11px;color:var(--text-muted);">
                  <?= (new DateTime($pr['event_date']))->format('M d, Y') ?>
                  &bull; <?= (int)$pr['max_attendees'] ?> attendees
                </div>
              </td>
              <td style="font-size:12px;">
                <?= htmlspecialchars($pr['org_name']) ?><br>
                <span style="color:var(--text-muted);"><?= htmlspecialchars($pr['dept_code']) ?></span>
              </td>
              <td style="font-size:11px;color:#92400e;max-width:200px;">
                <?= htmlspecialchars(mb_strimwidth($pr['flag_reason'] ?? '—', 0, 80, '…')) ?>
              </td>
              <td>
                <a href="event_requests.php" class="action-btn" title="Review"><i class="bi bi-arrow-right-circle"></i></a>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
      <div class="card" style="margin-bottom:20px;text-align:center;padding:40px 24px;">
        <i class="bi bi-check-circle" style="font-size:40px;color:#16a34a;display:block;margin-bottom:10px;"></i>
        <div style="font-size:14px;font-weight:600;color:var(--text-muted);">No flagged requests!</div>
        <p style="font-size:13px;color:var(--text-muted);margin-top:4px;">The auto-approve engine is handling routine events automatically.</p>
      </div>
      <?php endif; ?>

      <!-- Direct Pending Events -->
      <?php if (!empty($pending_list)): ?>
      <div class="card" style="margin-bottom:20px;">
        <div class="card-header">
          <h4>Direct Pending Events</h4>
          <a href="event_management.php" class="card-link">View all →</a>
        </div>
        <table class="data-table">
          <thead>
            <tr><th>Event</th><th>Organizer</th><th>Category</th><th>Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($pending_list as $ev): ?>
            <tr>
              <td style="font-weight:500;"><?= htmlspecialchars($ev['title']) ?></td>
              <td style="color:var(--text-secondary);"><?= htmlspecialchars($ev['organizer_name'] ?? 'N/A') ?></td>
              <td><span class="badge badge-academic"><?= htmlspecialchars($ev['category'] ?? 'General') ?></span></td>
              <td><a href="event_management.php" class="action-btn" title="Review"><i class="bi bi-arrow-right-circle"></i></a></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>

      <!-- Department Organizer Coverage -->
      <div class="card">
        <div class="card-header">
          <h4><i class="bi bi-building"></i>&nbsp; Department Organizer Coverage</h4>
          <a href="departments.php" class="card-link">Manage →</a>
        </div>
        <table class="data-table">
          <thead>
            <tr><th>Department</th><th>Organizer</th><th>Pending Requests</th><th>Status</th></tr>
          </thead>
          <tbody>
            <?php foreach (array_slice($deptOrganizers, 0, 8) as $do): ?>
            <tr>
              <td>
                <div style="font-weight:500;font-size:13px;"><?= htmlspecialchars($do['dept_code']) ?></div>
                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars(mb_strimwidth($do['dept_name'], 0, 35, '…')) ?></div>
              </td>
              <td style="font-size:12px;"><?= $do['organizer_name'] ? htmlspecialchars($do['organizer_name']) : '<span style="color:#dc2626;">Not assigned</span>' ?></td>
              <td>
                <?php $p = (int)($do['pending_requests'] ?? 0); ?>
                <?php if ($p > 0): ?>
                <span style="background:#fef2f2;color:#dc2626;font-size:11px;font-weight:600;padding:2px 8px;border-radius:20px;"><?= $p ?></span>
                <?php else: ?>
                <span style="color:var(--text-muted);font-size:12px;">—</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!$do['organizer_name']): ?>
                <span style="background:#fef2f2;color:#dc2626;font-size:11px;font-weight:600;padding:2px 8px;border-radius:20px;">Unassigned</span>
                <?php elseif ($do['organizer_account_status'] === 'suspended'): ?>
                <span style="background:#fef2f2;color:#dc2626;font-size:11px;font-weight:600;padding:2px 8px;border-radius:20px;">Suspended</span>
                <?php else: ?>
                <span style="background:#dcfce7;color:#16a34a;font-size:11px;font-weight:600;padding:2px 8px;border-radius:20px;">Active</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    </div>

    <!-- Right column -->
    <div class="right-col">
      <div class="card">
        <div class="card-header"><h4>Recent Activity</h4></div>
        <ul class="activity-list">
          <?php foreach ($recent_events as $ev): ?>
          <?php $status = $ev['status'] ?? 'pending'; ?>
          <li>
            <?php if ($status === 'approved'): ?>
              <div class="act-dot green"><i class="bi bi-check-lg"></i></div>
              <div class="act-text"><strong><?= htmlspecialchars(mb_strimwidth($ev['title'], 0, 40, '…')) ?></strong> approved<div class="act-time">Recently</div></div>
            <?php elseif ($status === 'rejected'): ?>
              <div class="act-dot red"><i class="bi bi-x-lg"></i></div>
              <div class="act-text"><strong><?= htmlspecialchars(mb_strimwidth($ev['title'], 0, 40, '…')) ?></strong> rejected<div class="act-time">Recently</div></div>
            <?php else: ?>
              <div class="act-dot yellow"><i class="bi bi-clock"></i></div>
              <div class="act-text"><strong><?= htmlspecialchars(mb_strimwidth($ev['title'], 0, 40, '…')) ?></strong> submitted<div class="act-time">Recently</div></div>
            <?php endif; ?>
          </li>
          <?php endforeach; ?>
          <?php if (empty($recent_events)): ?>
          <li><div class="act-text" style="color:var(--text-muted);">No recent activity</div></li>
          <?php endif; ?>
        </ul>
      </div>

      <!-- Quick links -->
      <div class="card">
        <div class="card-header"><h4>Quick Actions</h4></div>
        <div style="padding:12px;display:flex;flex-direction:column;gap:8px;">
          <a href="departments.php" class="btn-outline" style="justify-content:flex-start;">
            <i class="bi bi-person-badge"></i> Assign Dept Organizers
          </a>
          <a href="departments.php#orgs" class="btn-outline" style="justify-content:flex-start;">
            <i class="bi bi-gear"></i> Auto-Approve Settings
          </a>
          <a href="event_requests.php" class="btn-outline" style="justify-content:flex-start;">
            <i class="bi bi-inbox"></i> Review Flagged Requests
          </a>
          <a href="user_management.php" class="btn-outline" style="justify-content:flex-start;">
            <i class="bi bi-people"></i> Manage Users
          </a>
          <a href="announcements.php" class="btn-outline" style="justify-content:flex-start;">
            <i class="bi bi-megaphone"></i> Post Announcement
          </a>
        </div>
      </div>
    </div>
  </div>

</div>
</div>

<style>
.alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px; }
.alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
.alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
</style>

</body>
</html>
