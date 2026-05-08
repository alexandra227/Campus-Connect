<?php
session_start();
date_default_timezone_set('Asia/Manila'); // Fix: server was using UTC, causing 8-hour offset
require_once '../config.php';
require_once '../db_functions.php';
require_login('officer');

$officer_id    = (int)$_SESSION['user_id'];
$active_page = 'attendance';
$page_title  = 'Attendance';

// Fetch staff's org
try {
    $s = $pdo->prepare("SELECT u.org_id, o.name AS org_name FROM users u LEFT JOIN organizations o ON u.org_id = o.id WHERE u.id = ?");
    $s->execute([$officer_id]);
    $staffInfo = $s->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $staffInfo = null; }

$org_id = (int)($staffInfo['org_id'] ?? 0);

// All active events for this org (approved / ongoing)
$orgEvents = [];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT id, title, event_date, status, location
            FROM events
            WHERE org_id = ? AND status IN ('approved','ongoing','completed')
            ORDER BY event_date DESC
        ");
        $stmt->execute([$org_id]);
        $orgEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $orgEvents = []; }
}

// Selected event — from GET or default to most recent active
$selected_id = (int)($_GET['event_id'] ?? 0);
if (!$selected_id && !empty($orgEvents)) {
    // Default: first ongoing, else first approved upcoming, else first overall
    foreach ($orgEvents as $oe) {
        if ($oe['status'] === 'ongoing') { $selected_id = $oe['id']; break; }
    }
    if (!$selected_id) {
        foreach ($orgEvents as $oe) {
            if ($oe['status'] === 'approved' && strtotime($oe['event_date']) >= time()) {
                $selected_id = $oe['id']; break;
            }
        }
    }
    if (!$selected_id && !empty($orgEvents)) $selected_id = $orgEvents[0]['id'];
}

// Load chosen event
$event      = null;
$registered = [];
$status     = 'none';

if ($selected_id && $org_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND org_id = ?");
        $stmt->execute([$selected_id, $org_id]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $event = null; }
}

if ($event) {
    $now        = new DateTime();
    $event_date = new DateTime($event['event_date']);
    $event_end  = (clone $event_date)->modify('+6 hours');

    if ($now < $event_date)                            $status = 'upcoming';
    elseif ($now >= $event_date && $now <= $event_end) $status = 'ongoing';
    else                                               $status = 'ended';

    // Fetch registered students 
    try {
        $stmt = $pdo->prepare("
            SELECT u.id AS user_id, u.full_name, u.email, u.student_id,
                   d.code AS dept_code
            FROM registrations r
            JOIN users u ON r.user_id = u.id
            LEFT JOIN departments d ON u.department_id = d.id
            WHERE r.event_id = ?
            ORDER BY u.full_name ASC
        ");
        $stmt->execute([$event['id']]);
        $registered = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $registered = []; }
}

$GRACE_MINUTES  = 15;
$event_start_ts = $event ? strtotime($event['event_date']) : 0;
$late_threshold = $event_start_ts + ($GRACE_MINUTES * 60);

function getArrivalStatus($time_in_str, $late_threshold) {
    if (empty($time_in_str)) return null;
    return (strtotime($time_in_str) <= $late_threshold) ? 'ontime' : 'late';
}

$total           = count($registered);

// Pre-calculate stats (needed for initial render)
$timed_in_count = 0;
$ontime_count   = 0;
$late_count     = 0;
$absent_count   = 0;
if ($event) {
    foreach ($registered as $r) {
        if (!empty($r['time_in'])) {
            $timed_in_count++;
            if ($late_threshold > 0 && strtotime($r['time_in']) <= $late_threshold) $ontime_count++;
            else $late_count++;
        }
    }
    $absent_count = max(0, $total - $timed_in_count);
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
    /* attendance.php page-level overrides — base classes in officer.css */
  </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>
<main class="main">

<?php if (!$org_id): ?>
  <div class="no-event-wrap">
    <i class="bi bi-building"></i>
    <h3>Not Linked to an Organization</h3>
    <p>Your account hasn't been assigned to an organization yet. Contact your organizer.</p>
  </div>

<?php elseif (empty($orgEvents)): ?>
  <div class="no-event-wrap">
    <i class="bi bi-calendar-x"></i>
    <h3>No Events Yet</h3>
    <p>Your organization has no approved events yet. Request one to get started.</p>
    <button onclick="openRequestModal()" style="display:inline-flex;align-items:center;gap:6px;margin-top:16px;padding:10px 20px;background:var(--red);color:#fff;border-radius:8px;font-size:13px;font-weight:600;border:none;cursor:pointer;font-family:inherit;">
      <i class="bi bi-calendar-plus"></i> Request Event
    </button>
  </div>

<?php else: ?>

  <div class="page-header">
    <div>
      <div class="page-title">Attendance</div>
      <div class="page-sub"><?= htmlspecialchars($staffInfo['org_name'] ?? '') ?></div>
    </div>
    <?php if ($event && ($status === 'ongoing' || $status === 'ended')): ?>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">

      <button class="btn-primary" id="sendCertsBtn" onclick="sendCertificates()"><i class="bi bi-envelope-check"></i> Send Certificates</button>
    </div>
    <?php endif; ?>
  </div>

  <!-- Event Switcher -->
  <div class="att-event-switcher">
    <label><i class="bi bi-calendar3" style="color:var(--red);"></i>&nbsp;Event</label>
    <select onchange="window.location.href='attendance.php?event_id='+this.value">
      <option value="">— Select an event —</option>
      <?php foreach ($orgEvents as $oe): ?>
      <option value="<?= $oe['id'] ?>" <?= $oe['id'] == $selected_id ? 'selected' : '' ?>>
        <?= htmlspecialchars($oe['title']) ?> — <?= (new DateTime($oe['event_date']))->format('M d, Y') ?>
        (<?= ucfirst($oe['status']) ?>)
      </option>
      <?php endforeach; ?>
    </select>
    <?php if ($event): ?>
    <a href="registrations.php?event_id=<?= $event['id'] ?>" class="btn-outline" style="white-space:nowrap;flex-shrink:0;">
      <i class="bi bi-people"></i> Registrations
    </a>
    <?php endif; ?>
  </div>

  <?php if (!$event): ?>
  <div style="padding:48px;text-align:center;background:#fff;border-radius:12px;border:1px solid var(--border);color:var(--text-muted);">
    <i class="bi bi-calendar2" style="font-size:36px;display:block;margin-bottom:12px;opacity:.3;"></i>
    <p style="font-size:14px;">Select an event above to manage attendance.</p>
  </div>

  <?php else: ?>

  <!-- STATUS BANNER -->
  <?php if ($status === 'upcoming'): ?>
  <div class="status-banner upcoming">
    <i class="bi bi-clock"></i>
    <div>
      <strong>Event has not started yet.</strong>
      Starts on <strong><?= (new DateTime($event['event_date']))->format('F d, Y \a\t g:i A') ?></strong>.
      The page will <strong>automatically update</strong> when the event begins — no action needed.
      <span id="countdownWrap"> Starting in <strong id="countdownTimer">...</strong>.</span>
    </div>
  </div>
  <?php elseif ($status === 'ongoing'): ?>
  <div class="status-banner ongoing">
    <i class="bi bi-broadcast"></i>
    <div><strong>Event is ongoing.</strong> All attendance features are active. The table refreshes automatically every 10 seconds.</div>
  </div>
  <?php else: ?>
  <div class="status-banner ended">
    <i class="bi bi-check2-all"></i>
    <div><strong>Event has ended.</strong> You may still correct records manually and send certificates to attendees.</div>
  </div>
  <?php endif; ?>

  <!-- LIVE CLOCK BAR -->
  <div class="att-clock-bar">
    <div class="att-clock-left">
      <div class="att-clock-dot <?= $status ?>" id="clockDot"></div>
      <div>
        <div class="att-clock-label">
          <?php if ($status==='ongoing'): ?>Live — Event in Progress
          <?php elseif ($status==='upcoming'): ?>Waiting for Event to Start
          <?php else: ?>Event Ended
          <?php endif; ?>
        </div>
        <div class="att-clock-sub">
          <?php if ($event): ?>
            <?= htmlspecialchars($event['title']) ?> &middot;
            <?= (new DateTime($event['event_date']))->format('F d, Y \a\t g:i A') ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div style="text-align:right;">
      <div class="att-live-time" id="liveClock">--:-- --</div>
      <div class="att-live-date" id="liveDate">Loading…</div>
    </div>
  </div>

  <!-- QUICK STATS -->
  <div class="stats-row" style="grid-template-columns:repeat(5,1fr);margin-bottom:16px;">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-people"></i></div>
      <div><div class="stat-value"><?= $total ?></div><div class="stat-label">Registered</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green"><i class="bi bi-check2-circle"></i></div>
      <div><div class="stat-value" id="statIn"><?= $timed_in_count ?></div><div class="stat-label">Timed In</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#ecfdf5;color:#059669;"><i class="bi bi-clock-history"></i></div>
      <div><div class="stat-value" id="statOntime"><?= $ontime_count ?></div><div class="stat-label">On-Time</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon yellow"><i class="bi bi-clock-fill"></i></div>
      <div><div class="stat-value" id="statLate"><?= $late_count ?></div><div class="stat-label">Late</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon red"><i class="bi bi-x-circle"></i></div>
      <div><div class="stat-value" id="statAbsent"><?= $absent_count ?></div><div class="stat-label">Absent</div></div>
    </div>
  </div>

  <!-- ATTENDANCE TABLE -->
  <div class="card">
    <div class="toolbar">
      <div class="search-box">
        <i class="bi bi-search"></i>
        <input type="text" id="searchInput" placeholder="Search by name or department..." oninput="filterTable()">
      </div>
      <select class="filter-select" id="statusFilter" onchange="filterTable()">
        <option value="all">All Students</option>
        <option value="in">Timed In</option>
        <option value="absent">Absent</option>
        <option value="out">Timed Out</option>
        <option value="ontime">On-Time</option>
        <option value="late">Late</option>
      </select>
      <button class="btn-outline" onclick="toggleSummaryPanel()" id="summaryToggleBtn" style="white-space:nowrap;">
        <i class="bi bi-bar-chart-line"></i> Summary
      </button>
      <span style="font-size:12px;color:var(--text-muted);margin-left:auto;" id="rowCount"><?= $total ?> students</span>
    </div>

    <!-- SUMMARY PANEL -->
    <div id="summaryPanel" style="display:none;padding:18px 20px;border-bottom:1px solid var(--border);background:#fafafa;">
      <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:14px;display:flex;align-items:center;gap:8px;">
        <i class="bi bi-bar-chart-line" style="color:var(--red);"></i> Attendance Summary
        <span style="font-size:11px;color:var(--text-muted);font-weight:400;margin-left:4px;">— <?= htmlspecialchars($event['title']) ?></span>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-bottom:16px;">
        <div style="background:#fff;border:1px solid var(--border);border-radius:10px;padding:14px 16px;">
          <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Total Registered</div>
          <div style="font-size:28px;font-weight:700;"><?= $total ?></div>
        </div>
        <div style="background:#fff;border:1px solid var(--border);border-radius:10px;padding:14px 16px;">
          <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Attendance Rate</div>
          <div style="font-size:28px;font-weight:700;color:#059669;"><?= $total > 0 ? round($timed_in_count/$total*100) : 0 ?>%</div>
          <div style="font-size:11px;color:var(--text-muted);"><?= $timed_in_count ?> of <?= $total ?> students</div>
        </div>
        <div style="background:#fff;border:1px solid var(--border);border-radius:10px;padding:14px 16px;">
          <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">On-Time vs Late</div>
          <div style="display:flex;align-items:center;gap:10px;margin-top:2px;">
            <div style="text-align:center;"><div style="font-size:22px;font-weight:700;color:#059669;"><?= $ontime_count ?></div><div style="font-size:11px;color:var(--text-muted);">On-Time</div></div>
            <div style="width:1px;height:36px;background:var(--border);"></div>
            <div style="text-align:center;"><div style="font-size:22px;font-weight:700;color:#d97706;"><?= $late_count ?></div><div style="font-size:11px;color:var(--text-muted);">Late</div></div>
          </div>
        </div>
        <div style="background:#fff;border:1px solid var(--border);border-radius:10px;padding:14px 16px;">
          <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px;">Absent</div>
          <div style="font-size:28px;font-weight:700;color:#c0272d;"><?= $absent_count ?></div>
          <div style="font-size:11px;color:var(--text-muted);"><?= $total > 0 ? round($absent_count/$total*100) : 0 ?>% absent rate</div>
        </div>
      </div>
      <?php if ($total > 0): ?>
      <div style="background:#fff;border:1px solid var(--border);border-radius:10px;padding:14px 16px;">
        <div style="font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:10px;text-transform:uppercase;letter-spacing:.06em;">Breakdown</div>
        <div style="display:flex;border-radius:6px;overflow:hidden;height:10px;gap:2px;margin-bottom:8px;">
          <?php if ($ontime_count > 0): ?><div style="flex:<?= $ontime_count ?>;background:#059669;" title="On-Time"></div><?php endif; ?>
          <?php if ($late_count > 0): ?><div style="flex:<?= $late_count ?>;background:#d97706;" title="Late"></div><?php endif; ?>
          <?php if ($absent_count > 0): ?><div style="flex:<?= $absent_count ?>;background:#e5e7eb;" title="Absent"></div><?php endif; ?>
        </div>
        <div style="display:flex;gap:16px;font-size:11px;color:var(--text-muted);">
          <span><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#059669;margin-right:4px;"></span>On-Time (<?= $ontime_count ?>)</span>
          <span><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#d97706;margin-right:4px;"></span>Late (<?= $late_count ?>)</span>
          <span><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#e5e7eb;margin-right:4px;"></span>Absent (<?= $absent_count ?>)</span>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <div style="overflow-x:auto;">
      <table class="data-table" id="attendanceTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Student</th>
            <th>Dept</th>
            <th>Time In</th>
            <th>Time Out</th>
            <th>Arrival</th>
            <th>Status</th>
            <?php if ($status !== 'upcoming'): ?><th>Actions</th><?php endif; ?>
          </tr>
        </thead>
        <tbody id="attendanceBody">
          <?php if (empty($registered)): ?>
          <tr>
            <td colspan="8">
              <div class="empty-state"><i class="bi bi-people"></i><p>No students registered for this event yet.</p></div>
            </td>
          </tr>
          <?php else: ?>
          <?php foreach ($registered as $i => $r):
            $hasTin  = !empty($r['time_in']);
            $hasTout = !empty($r['time_out']);
            $rowStatus     = $hasTin ? ($hasTout ? 'out' : 'in') : ($status === 'upcoming' ? 'none' : 'absent');
            $arrivalStatus = getArrivalStatus($r['time_in'] ?? '', $late_threshold);
          ?>
          <tr data-status="<?= $rowStatus ?>" data-arrival="<?= $arrivalStatus ?? '' ?>"
              data-name="<?= strtolower(htmlspecialchars($r['full_name'])) ?>"
              data-dept="<?= strtolower($r['dept_code'] ?? '') ?>">
            <td style="color:var(--text-muted);font-size:12px;"><?= $i+1 ?></td>
            <td>
              <div style="font-weight:500;"><?= htmlspecialchars($r['full_name']) ?></div>
              <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['email']) ?></div>
              <?php if ($r['student_id']): ?>
              <div style="font-size:10px;color:var(--text-muted);"><?= htmlspecialchars($r['student_id']) ?></div>
              <?php endif; ?>
            </td>
            <td><?= htmlspecialchars($r['dept_code'] ?? '—') ?></td>
            <td class="cell-timein-<?= $r['user_id'] ?>">
              <?php if ($hasTin): ?>
                <span class="time-chip timein">
                  <i class="bi bi-box-arrow-in-right"></i>
                  <?= (new DateTime($r['time_in']))->format('g:i A') ?>
                </span>
              <?php else: ?>
                <span style="color:var(--text-muted);font-size:13px;">—</span>
              <?php endif; ?>
            </td>
            <td class="cell-timeout-<?= $r['user_id'] ?>">
              <?php if ($hasTout): ?>
                <span class="time-chip timeout">
                  <i class="bi bi-box-arrow-right"></i>
                  <?= (new DateTime($r['time_out']))->format('g:i A') ?>
                </span>
              <?php else: ?>
                <span style="color:var(--text-muted);font-size:13px;">—</span>
              <?php endif; ?>
            </td>
            <td class="cell-arrival-<?= $r['user_id'] ?>">
              <?php if ($arrivalStatus === 'ontime'): ?>
                <span class="badge" style="background:#d1fae5;color:#065f46;font-size:10px;padding:3px 8px;border-radius:20px;font-weight:600;"><i class="bi bi-check-circle" style="font-size:9px"></i> On-Time</span>
              <?php elseif ($arrivalStatus === 'late'): ?>
                <span class="badge" style="background:#fffbeb;color:#92400e;font-size:10px;padding:3px 8px;border-radius:20px;font-weight:600;"><i class="bi bi-clock" style="font-size:9px"></i> Late</span>
              <?php else: ?>
                <span style="color:var(--text-muted);font-size:12px;">—</span>
              <?php endif; ?>
            </td>
            <td class="cell-status-<?= $r['user_id'] ?>">
              <?php if ($hasTout): ?>
                <span class="badge badge-yellow"><i class="bi bi-door-closed" style="font-size:9px"></i> Out</span>
              <?php elseif ($hasTin): ?>
                <span class="badge badge-green"><i class="bi bi-check2" style="font-size:9px"></i> Present</span>
              <?php elseif ($status === 'upcoming'): ?>
                <span style="color:var(--text-muted);font-size:12px;">—</span>
              <?php else: ?>
                <span class="badge badge-gray">Absent</span>
              <?php endif; ?>
            </td>
            <?php if ($status !== 'upcoming'): ?>
            <td>
              <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <button class="btn-green btn-sm"
                  onclick="markTime(<?= $event['id'] ?>, <?= $r['user_id'] ?>, 'timein', this)"
                  <?= $hasTin ? 'disabled title="Already timed in"' : '' ?>>
                  <i class="bi bi-box-arrow-in-right"></i> In
                </button>
                <button class="btn-orange btn-sm"
                  onclick="markTime(<?= $event['id'] ?>, <?= $r['user_id'] ?>, 'timeout', this)"
                  <?= (!$hasTin || $hasTout) ? 'disabled title="Must time in first"' : '' ?>>
                  <i class="bi bi-box-arrow-right"></i> Out
                </button>
              </div>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php endif; // $event ?>

<?php endif; // orgEvents ?>
</main>
</div>

<!-- QR overlay removed -->

<!-- TOAST -->
<div id="toast" style="position:fixed;bottom:28px;right:28px;background:#1a0a0b;color:#fff;padding:12px 20px;border-radius:10px;font-size:13px;font-weight:500;display:none;align-items:center;gap:8px;z-index:9999;box-shadow:0 4px 20px rgba(0,0,0,0.3);"></div>

<script>
const EVENT_ID         = <?= $event ? $event['id'] : 0 ?>;
const STATUS           = '<?= $status ?>';
const EVENT_START_MS   = <?= $event ? (strtotime($event['event_date']) * 1000) : 0 ?>;
const EVENT_END_MS     = <?= $event ? ((strtotime($event['event_date']) + 6*3600) * 1000) : 0 ?>;

function filterTable() {
  const q      = document.getElementById('searchInput').value.toLowerCase();
  const filter = document.getElementById('statusFilter').value;
  const rows   = document.querySelectorAll('#attendanceBody tr[data-status]');
  let visible  = 0;
  rows.forEach(row => {
    const name    = row.dataset.name    || '';
    const dept    = row.dataset.dept    || '';
    const status  = row.dataset.status;
    const arrival = row.dataset.arrival || '';
    const matchQ  = name.includes(q) || dept.includes(q);
    let matchF;
    if (filter === 'ontime')    matchF = arrival === 'ontime';
    else if (filter === 'late') matchF = arrival === 'late';
    else                        matchF = filter === 'all' || status === filter;
    row.style.display = (matchQ && matchF) ? '' : 'none';
    if (matchQ && matchF) visible++;
  });
  document.getElementById('rowCount').textContent = visible + ' students';
}

function toggleSummaryPanel() {
  const panel = document.getElementById('summaryPanel');
  const btn   = document.getElementById('summaryToggleBtn');
  const shown = panel.style.display !== 'none';
  panel.style.display    = shown ? 'none' : 'block';
  btn.style.background   = shown ? '' : 'var(--red)';
  btn.style.color        = shown ? '' : '#fff';
  btn.style.borderColor  = shown ? '' : 'var(--red)';
}

function markTime(eventId, userId, action, btn) {
  btn.disabled = true;
  fetch('actions/' + (action === 'timein' ? 'mark_timein.php' : 'mark_timeout.php'), {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: `event_id=${eventId}&user_id=${userId}`
  })
  .then(r => r.json())
  .then(data => {
    if (data.success) {
      showToast('✅ ' + data.msg);
      if (data.time_in)  document.querySelector('.cell-timein-'  + userId).innerHTML = renderTimeChip(data.time_in,  'timein');
      if (data.time_out) document.querySelector('.cell-timeout-' + userId).innerHTML = renderTimeChip(data.time_out, 'timeout');
      const sc = document.querySelector('.cell-status-' + userId);
      if (data.time_out) sc.innerHTML = '<span class="badge badge-yellow"><i class="bi bi-door-closed" style="font-size:9px"></i> Out</span>';
      else if (data.time_in) sc.innerHTML = '<span class="badge badge-green"><i class="bi bi-check2" style="font-size:9px"></i> Present</span>';
      refreshStats();
    } else {
      showToast('❌ ' + (data.msg || 'Error'), true);
      btn.disabled = false;
    }
  })
  .catch(() => { showToast('❌ Network error', true); btn.disabled = false; });
}

function refreshStats() {
  fetch('actions/get_attendance.php?event_id=' + EVENT_ID)
    .then(r => r.json())
    .then(data => {
      if (data.timed_in  !== undefined) document.getElementById('statIn').textContent     = data.timed_in;
      if (data.absent    !== undefined) document.getElementById('statAbsent').textContent = data.absent;
      if (data.ontime    !== undefined && document.getElementById('statOntime')) document.getElementById('statOntime').textContent = data.ontime;
      if (data.late      !== undefined && document.getElementById('statLate'))   document.getElementById('statLate').textContent   = data.late;
    });
}

function sendCertificates() {
  if (!confirm('Send certificates to all students who have timed in?')) return;
  const btn = document.getElementById('sendCertsBtn');
  btn.disabled = true;
  btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Sending...';
  fetch('actions/send_certificates.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: `event_id=${EVENT_ID}`
  })
  .then(r => r.json())
  .then(data => {
    showToast(data.success ? '✅ ' + data.sent + ' certificate(s) sent!' : '❌ ' + (data.msg || 'Failed'), !data.success);
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-envelope-check"></i> Send Certificates';
  })
  .catch(() => { showToast('❌ Network error', true); btn.disabled = false; btn.innerHTML = '<i class="bi bi-envelope-check"></i> Send Certificates'; });
}

// openQR/closeQR removed

// ── Time chip renderer ────────────────────────────────────────────
function renderTimeChip(time, type) {
  const icon = type === 'timein' ? 'bi-box-arrow-in-right' : 'bi-box-arrow-right';
  return `<span class="time-chip ${type}"><i class="bi ${icon}"></i> ${time}</span>`;
}

// ── Live clock ─────────────────────────────────────────────────────
(function liveClock() {
  const clockEl = document.getElementById('liveClock');
  const dateEl  = document.getElementById('liveDate');
  const days    = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
  const months  = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
  function tick() {
    const now = new Date();
    let h = now.getHours(), m = now.getMinutes(), s = now.getSeconds();
    const ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    clockEl.textContent = `${h}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')} ${ampm}`;
    dateEl.textContent  = `${days[now.getDay()]}, ${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()}`;
  }
  tick();
  setInterval(tick, 1000);
})();

function showToast(msg, isError = false) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.style.background = isError ? '#991b1b' : '#1a0a0b';
  t.style.display = 'flex';
  setTimeout(() => t.style.display = 'none', 3500);
}

<?php if ($status === 'ongoing'): ?>
setInterval(() => {
  fetch('actions/get_attendance.php?event_id=' + EVENT_ID)
    .then(r => r.json())
    .then(data => {
      if (data.rows) {
        data.rows.forEach(row => {
          if (row.time_in) {
            const cellIn = document.querySelector('.cell-timein-' + row.user_id);
            if (cellIn) cellIn.innerHTML = renderTimeChip(row.time_in, 'timein');
            const cellArrival = document.querySelector('.cell-arrival-' + row.user_id);
            if (cellArrival && row.arrival) {
              cellArrival.innerHTML = row.arrival === 'ontime'
                ? '<span class="badge" style="background:#d1fae5;color:#065f46;font-size:10px;padding:3px 8px;border-radius:20px;font-weight:600;"><i class="bi bi-check-circle" style="font-size:9px"></i> On-Time</span>'
                : '<span class="badge" style="background:#fffbeb;color:#92400e;font-size:10px;padding:3px 8px;border-radius:20px;font-weight:600;"><i class="bi bi-clock" style="font-size:9px"></i> Late</span>';
            }
          }
          if (row.time_out) {
            const cellOut = document.querySelector('.cell-timeout-' + row.user_id);
            if (cellOut) cellOut.innerHTML = renderTimeChip(row.time_out, 'timeout');
          }
        });
        if (data.timed_in !== undefined) document.getElementById('statIn').textContent     = data.timed_in;
        if (data.absent   !== undefined) document.getElementById('statAbsent').textContent = data.absent;
        if (data.ontime   !== undefined && document.getElementById('statOntime')) document.getElementById('statOntime').textContent = data.ontime;
        if (data.late     !== undefined && document.getElementById('statLate'))   document.getElementById('statLate').textContent   = data.late;
      }
    });
}, 10000);

// Auto-reload when ongoing event ends (6 hours after start)
if (EVENT_END_MS > 0) {
  const msUntilEnd = EVENT_END_MS - Date.now();
  if (msUntilEnd > 0 && msUntilEnd < 24 * 3600 * 1000) {
    setTimeout(() => location.reload(), msUntilEnd);
  }
}
<?php endif; ?>

<?php if ($status === 'upcoming' && $event): ?>
// Real-time auto-transition: reload as soon as event starts — no admin button needed
(function autoReloadOnStart() {
  const msUntilStart = EVENT_START_MS - Date.now();
  if (msUntilStart <= 0) {
    // Already past start time — reload immediately
    location.reload();
    return;
  }
  if (msUntilStart < 24 * 3600 * 1000) {
    // Within 24 hours: set a precise timer to reload at the exact start moment
    setTimeout(() => location.reload(), msUntilStart);
  }
  // Also poll every 15 seconds as a safety net (handles clock drift / tab sleep)
  setInterval(() => {
    if (Date.now() >= EVENT_START_MS) location.reload();
  }, 15000);

  // Live countdown display
  const timerEl = document.getElementById('countdownTimer');
  if (timerEl) {
    function updateCountdown() {
      const diff = Math.max(0, EVENT_START_MS - Date.now());
      const h = Math.floor(diff / 3600000);
      const m = Math.floor((diff % 3600000) / 60000);
      const s = Math.floor((diff % 60000) / 1000);
      if (h > 0)      timerEl.textContent = h + 'h ' + m + 'm ' + s + 's';
      else if (m > 0) timerEl.textContent = m + 'm ' + s + 's';
      else            timerEl.textContent = s + 's';
    }
    updateCountdown();
    setInterval(updateCountdown, 1000);
  }
})();
<?php endif; ?>
</script>
<?php include 'request_event_modal.php'; ?>
</body>
</html>
