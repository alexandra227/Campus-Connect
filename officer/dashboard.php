<?php
/**
 * staff/dashboard.php (v5)
 *
 * Shows staff their:
 *  - Assigned events (can have multiple now)
 *  - In-progress event requests with live status tracking
 *  - Quick-submit button
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('officer');

$officer_id    = (int)$_SESSION['user_id'];
$active_page = 'dashboard';
$page_title  = 'Dashboard';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Fetch staff info with org
try {
    $s = $pdo->prepare("
        SELECT u.full_name, u.email, u.org_id, u.department_id,
               o.name AS org_name, o.acronym AS org_acronym, o.type AS org_type,
               o.banner_path, o.status AS org_status,
               d.name AS dept_name, d.code AS dept_code
        FROM users u
        LEFT JOIN organizations o ON u.org_id = o.id
        LEFT JOIN departments   d ON u.department_id = d.id
        WHERE u.id = ?
    ");
    $s->execute([$officer_id]);
    $staffInfo = $s->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $staffInfo = []; }

$org_id = (int)($staffInfo['org_id'] ?? 0);

// Events for this org
$orgEvents = [];
$upcomingCount = 0;
$totalRegCount = 0;
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT e.id, e.title, e.event_date, e.status, e.location,
                   (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS reg_count
            FROM events e
            WHERE e.org_id = ? AND e.status != 'deleted'
            ORDER BY e.event_date DESC
            LIMIT 8
        ");
        $stmt->execute([$org_id]);
        $orgEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $upcomingCount = count(array_filter($orgEvents, fn($e) => in_array($e['status'],['approved','ongoing']) && strtotime($e['event_date']) >= time()));
        $totalRegCount = array_sum(array_column($orgEvents, 'reg_count'));
    } catch (PDOException $e) { $orgEvents = []; }
}

// Recent event requests by this staff
try {
    $reqStmt = $pdo->prepare("
        SELECT er.*,
               o.name AS org_name,
               ou.full_name AS organizer_name
        FROM event_requests er
        LEFT JOIN organizations o ON er.org_id = o.id
        LEFT JOIN users ou ON er.organizer_id = ou.id
        WHERE er.officer_id = ?
        ORDER BY er.created_at DESC
        LIMIT 8
    ");
    $reqStmt->execute([$officer_id]);
    $myRequests = $reqStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $myRequests = []; }

$totalRequests    = count($myRequests);
$approvedRequests = count(array_filter($myRequests, fn($r) => $r['admin_status'] === 'approved' || $r['auto_approved']));
$pendingRequests  = count(array_filter($myRequests, fn($r) => $r['organizer_status'] === 'pending' || ($r['organizer_status'] === 'approved' && $r['admin_status'] === 'pending' && !$r['auto_approved'])));
$rejectedRequests = count(array_filter($myRequests, fn($r) => $r['organizer_status'] === 'rejected' || $r['admin_status'] === 'rejected'));

function requestStatusInfo($r) {
    if ($r['organizer_status'] === 'pending') {
        return ['color' => '#d97706', 'bg' => '#fefce8', 'icon' => 'hourglass-split', 'label' => 'Awaiting Organizer'];
    }
    if ($r['organizer_status'] === 'rejected') {
        return ['color' => '#dc2626', 'bg' => '#fef2f2', 'icon' => 'x-circle', 'label' => 'Rejected by Organizer'];
    }
    if ($r['auto_approved'] || $r['admin_status'] === 'approved') {
        return ['color' => '#16a34a', 'bg' => '#f0fdf4', 'icon' => 'check-circle-fill', 'label' => $r['auto_approved'] ? 'Live (Auto-approved)' : 'Live (Admin approved)'];
    }
    if ($r['admin_status'] === 'rejected') {
        return ['color' => '#dc2626', 'bg' => '#fef2f2', 'icon' => 'x-circle', 'label' => 'Rejected by Admin'];
    }
    return ['color' => '#1d4ed8', 'bg' => '#eff6ff', 'icon' => 'clock-history', 'label' => 'Awaiting Admin'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $page_title ?> – CampusConnect Staff</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/officer.css">
</head>
<body>

<?php include 'header.php'; ?>

<div class="layout">
<?php include 'sidebar.php'; ?>

<main class="main">

  <?php if ($flash): ?>
  <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>" style="margin-bottom:20px;">
    <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <div class="page-title">Staff Dashboard</div>
      <div class="page-sub">Welcome back, <?= htmlspecialchars($staffInfo['full_name'] ?? 'Staff') ?> &mdash; <?= htmlspecialchars($staffInfo['org_name'] ?? 'No organization assigned') ?></div>
    </div>
    <button class="btn-primary" onclick="openRequestModal()">
      <i class="bi bi-calendar-plus"></i> Request New Event
    </button>
  </div>

  <?php if ($org_id && !empty($staffInfo['banner_path'])): ?>
  <!-- Org Banner Strip -->
  <div style="width:100%;height:100px;border-radius:12px;overflow:hidden;margin-bottom:20px;position:relative;">
    <img src="../<?= htmlspecialchars($staffInfo['banner_path']) ?>" alt="Org Banner" style="width:100%;height:100%;object-fit:cover;">
    <div style="position:absolute;inset:0;background:linear-gradient(to right,rgba(0,0,0,.55) 0%,transparent 60%);display:flex;align-items:center;padding:0 24px;gap:14px;">
      <div style="width:52px;height:52px;border-radius:50%;background:var(--red);color:#fff;font-size:18px;font-weight:700;display:flex;align-items:center;justify-content:center;border:3px solid #fff;flex-shrink:0;">
        <?= strtoupper(substr($staffInfo['org_name']??'O',0,1)) ?>
      </div>
      <div>
        <div style="font-size:16px;font-weight:700;color:#fff;"><?= htmlspecialchars($staffInfo['org_name']) ?></div>
        <div style="font-size:11px;color:rgba(255,255,255,.75);"><?= htmlspecialchars($staffInfo['dept_name'] ?? '') ?> &bull; <?= htmlspecialchars(str_replace('_',' ',ucfirst($staffInfo['org_type']??''))) ?></div>
      </div>
      <a href="org.php" style="margin-left:auto;background:rgba(255,255,255,.15);color:#fff;border:1px solid rgba(255,255,255,.4);padding:6px 14px;border-radius:8px;font-size:12px;font-weight:600;text-decoration:none;backdrop-filter:blur(4px);">
        <i class="bi bi-building"></i> Manage Org
      </a>
    </div>
  </div>
  <?php endif; ?>

  <!-- Stats -->
  <div class="stats-row">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-calendar-event"></i></div>
      <div><div class="stat-value"><?= count($orgEvents) ?></div><div class="stat-label">Org Events</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green"><i class="bi bi-calendar-check"></i></div>
      <div><div class="stat-value"><?= $upcomingCount ?></div><div class="stat-label">Upcoming</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon yellow"><i class="bi bi-people"></i></div>
      <div><div class="stat-value"><?= $totalRegCount ?></div><div class="stat-label">Registrations</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon red"><i class="bi bi-hourglass-split"></i></div>
      <div><div class="stat-value"><?= $pendingRequests ?></div><div class="stat-label">In Review</div></div>
    </div>
  </div>

  <!-- Org not linked warning -->
  <?php if (!$org_id): ?>
  <div style="background:#fef3c7;border:1px solid #fde68a;border-radius:10px;padding:16px 20px;margin-bottom:20px;display:flex;gap:12px;align-items:center;font-size:13px;color:#92400e;">
    <i class="bi bi-exclamation-triangle" style="font-size:18px;flex-shrink:0;"></i>
    <div>Your account is not linked to any organization. Contact your organizer to get assigned to an org before you can manage events.</div>
  </div>
  <?php endif; ?>

  <!-- Org Events -->
  <div class="card" style="margin-bottom:20px;">
    <div class="card-header">
      <h4><i class="bi bi-calendar-check" style="color:var(--red)"></i>&nbsp; Our Events</h4>
      <a href="my_events.php" style="font-size:13px;color:var(--red);">View all →</a>
    </div>
    <?php if (empty($orgEvents)): ?>
    <div style="text-align:center;padding:40px 24px;color:var(--text-muted);">
      <i class="bi bi-calendar-x" style="font-size:40px;display:block;margin-bottom:10px;"></i>
      <div style="font-size:14px;font-weight:500;">No events yet</div>
      <p style="font-size:13px;margin-top:6px;">Request an event below. Once approved it'll appear here.</p>
    </div>
    <?php else: ?>
    <div style="display:grid;gap:12px;padding:16px;">
      <?php foreach ($orgEvents as $ev):
        $evDate = new DateTime($ev['event_date']);
        $statusMeta = [
          'draft'     => ['gray',  'Pending Request'],
          'pending'   => ['yellow','Awaiting Approval'],
          'approved'  => ['green', 'Approved'],
          'ongoing'   => ['blue',  'Live Now'],
          'completed' => ['gray',  'Completed'],
          'rejected'  => ['red',   'Rejected'],
        ][$ev['status']] ?? ['gray', ucfirst($ev['status'])];
      ?>
      <div style="border:1px solid var(--border);border-radius:10px;padding:14px 16px;display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;">
        <div>
          <div style="font-size:14px;font-weight:600;"><?= htmlspecialchars($ev['title']) ?></div>
          <div style="font-size:12px;color:var(--text-muted);margin-top:3px;">
            <i class="bi bi-calendar-event"></i> <?= $evDate->format('M d, Y · g:i A') ?>
            &nbsp;&bull;&nbsp;
            <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($ev['location'] ?? 'TBA') ?>
            &nbsp;&bull;&nbsp;
            <i class="bi bi-people"></i> <?= $ev['reg_count'] ?> registered
          </div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <span class="badge badge-<?= $statusMeta[0] ?>"><?= $statusMeta[1] ?></span>
          <?php if (in_array($ev['status'],['approved','ongoing','completed'])): ?>
          <a href="attendance.php?event_id=<?= $ev['id'] ?>" class="btn-outline btn-sm">
            <i class="bi bi-clipboard2-check"></i> Attendance
          </a>
          <a href="registrations.php?event_id=<?= $ev['id'] ?>" class="btn-outline btn-sm">
            <i class="bi bi-people"></i> Registrations
          </a>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- My Requests -->
  <div class="card">
    <div class="card-header">
      <h4><i class="bi bi-list-check" style="color:var(--red)"></i>&nbsp; My Event Requests</h4>
    </div>
    <?php if (empty($myRequests)): ?>
    <div style="text-align:center;padding:40px 24px;color:var(--text-muted);">
      <i class="bi bi-inbox" style="font-size:40px;display:block;margin-bottom:10px;"></i>
      <div style="font-size:14px;font-weight:500;">No requests submitted yet</div>
      <button class="btn-primary" onclick="openRequestModal()" style="margin-top:12px;">
        <i class="bi bi-plus-lg"></i> Submit Your First Request
      </button>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>Event</th>
          <th>Submitted</th>
          <th>Event Date</th>
          <th>Status</th>
          <th>Notes</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($myRequests as $r):
          $si = requestStatusInfo($r);
        ?>
        <tr>
          <td>
            <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($r['title']) ?></div>
            <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['org_name'] ?? '—') ?></div>
          </td>
          <td style="font-size:12px;color:var(--text-muted);"><?= date('M d, Y', strtotime($r['created_at'])) ?></td>
          <td style="font-size:12px;"><?= (new DateTime($r['event_date']))->format('M d, Y') ?></td>
          <td>
            <span style="background:<?= $si['bg'] ?>;color:<?= $si['color'] ?>;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;white-space:nowrap;">
              <i class="bi bi-<?= $si['icon'] ?>"></i> <?= $si['label'] ?>
            </span>
          </td>
          <td style="font-size:12px;color:var(--text-muted);max-width:200px;">
            <?php
              $note = $r['organizer_note'] ?? null;
              if ($r['organizer_status'] === 'rejected') $note = $r['organizer_note'];
              elseif ($r['admin_status'] === 'rejected')  $note = $r['admin_note'];
              elseif ($r['flag_reason'])                  $note = 'Sent to admin: ' . $r['flag_reason'];
              echo $note ? htmlspecialchars(mb_strimwidth($note, 0, 80, '…')) : '—';
            ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

</main>
</div>

<style>
.alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px; }
.alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
.alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
.btn-sm { padding:5px 12px;font-size:12px;border-radius:6px; }
.badge-yellow { background:#fef9c3;color:#92400e;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px; }
.badge-green  { background:#dcfce7;color:#16a34a;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px; }
.badge-gray   { background:#f3f4f6;color:#6b7280;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px; }
</style>

<?php include 'request_event_modal.php'; ?>

</body>
</html>
