<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('officer');

$officer_id    = (int)$_SESSION['user_id'];
$active_page = 'analytics';
$page_title  = 'Analytics';

// Fetch staff org info
try {
    $s = $pdo->prepare("
        SELECT u.org_id, o.name AS org_name, o.acronym AS org_acronym
        FROM users u
        LEFT JOIN organizations o ON u.org_id = o.id
        WHERE u.id = ?
    ");
    $s->execute([$officer_id]);
    $staffInfo = $s->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $staffInfo = null; }

$org_id   = (int)($staffInfo['org_id'] ?? 0);
$org_name = $staffInfo['org_name'] ?? 'Your Organization';

// Date range filter
$range     = $_GET['range'] ?? '12months';
$event_id  = (int)($_GET['event_id'] ?? 0);

$dateFilter = match($range) {
    '30days'   => 'AND e.event_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
    '3months'  => 'AND e.event_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)',
    '6months'  => 'AND e.event_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)',
    '12months' => 'AND e.event_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)',
    'alltime'  => '',
    default    => 'AND e.event_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)',
};

// ── All events for this org (for the filter dropdown) ──
$allEvents = [];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT id, title, event_date, status
            FROM events
            WHERE org_id = ? AND status NOT IN ('deleted','rejected','draft')
            ORDER BY event_date DESC
        ");
        $stmt->execute([$org_id]);
        $allEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $allEvents = []; }
}

// ── Summary stats ──
$summary = ['total_events'=>0,'total_registered'=>0,'total_attended'=>0,'avg_rate'=>0,'total_completed'=>0];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT
                COUNT(DISTINCT e.id) AS total_events,
                COUNT(r.id) AS total_registered,
                COUNT(DISTINCT CASE WHEN a.time_in IS NOT NULL THEN a.id END) AS total_attended,
                COUNT(DISTINCT CASE WHEN e.status = 'completed' THEN e.id END) AS total_completed
            FROM events e
            LEFT JOIN registrations r ON r.event_id = e.id AND r.approval_status = 'approved'
            LEFT JOIN attendance a    ON a.event_id  = e.id AND a.time_in IS NOT NULL
            WHERE e.org_id = ? AND e.status NOT IN ('deleted','rejected','draft') $dateFilter
        ");
        $stmt->execute([$org_id]);
        $summary = $stmt->fetch(PDO::FETCH_ASSOC);
        $summary['avg_rate'] = $summary['total_registered'] > 0
            ? round($summary['total_attended'] / $summary['total_registered'] * 100, 1)
            : 0;
    } catch (PDOException $e) {}
}

// ── Per-event breakdown ──
$eventStats = [];
if ($org_id) {
    try {
        $evFilter = $event_id ? "AND e.id = $event_id" : '';
        $stmt = $pdo->prepare("
            SELECT
                e.id, e.title, e.event_date, e.status, e.location,
                COUNT(DISTINCT r.user_id)                                          AS registered,
                COUNT(DISTINCT a.user_id)                                          AS attended,
                COUNT(DISTINCT CASE WHEN a.time_in  IS NOT NULL THEN a.user_id END) AS timed_in,
                COUNT(DISTINCT CASE WHEN a.time_out IS NOT NULL THEN a.user_id END) AS timed_out,
                COUNT(DISTINCT CASE WHEN
                    a.time_in IS NOT NULL AND
                    TIMESTAMPDIFF(MINUTE, e.event_date, a.time_in) <= 15
                THEN a.user_id END) AS ontime,
                COUNT(DISTINCT CASE WHEN
                    a.time_in IS NOT NULL AND
                    TIMESTAMPDIFF(MINUTE, e.event_date, a.time_in) > 15
                THEN a.user_id END) AS late
            FROM events e
            LEFT JOIN registrations r ON r.event_id = e.id AND r.approval_status = 'approved'
            LEFT JOIN attendance a    ON a.event_id  = e.id
            WHERE e.org_id = ? AND e.status NOT IN ('deleted','rejected','draft') $dateFilter $evFilter
            GROUP BY e.id
            ORDER BY e.event_date DESC
        ");
        $stmt->execute([$org_id]);
        $eventStats = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $eventStats = []; }
}

// ── Monthly trend (registrations + attendance per month) ──
$monthlyTrend = [];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT
                DATE_FORMAT(e.event_date, '%Y-%m') AS ym,
                DATE_FORMAT(e.event_date, '%b %Y')  AS label,
                COUNT(DISTINCT e.id)                AS events,
                COUNT(r.id)                         AS registered,
                COUNT(DISTINCT CASE WHEN a.time_in IS NOT NULL THEN a.id END) AS attended
            FROM events e
            LEFT JOIN registrations r ON r.event_id = e.id AND r.approval_status = 'approved'
            LEFT JOIN attendance a    ON a.event_id  = e.id AND a.time_in IS NOT NULL
            WHERE e.org_id = ? AND e.status NOT IN ('deleted','rejected','draft') $dateFilter
            GROUP BY ym, label
            ORDER BY ym ASC
        ");
        $stmt->execute([$org_id]);
        $monthlyTrend = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $monthlyTrend = []; }
}

// ── Top attendees ──
$topAttendees = [];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT u.full_name, u.email, u.student_id,
                   d.code AS dept_code,
                   COUNT(DISTINCT a.event_id) AS events_attended
            FROM attendance a
            JOIN users u ON u.id = a.user_id
            LEFT JOIN departments d ON d.id = u.department_id
            JOIN events e ON e.id = a.event_id
            WHERE e.org_id = ? AND a.time_in IS NOT NULL $dateFilter
            GROUP BY u.id
            ORDER BY events_attended DESC
            LIMIT 10
        ");
        $stmt->execute([$org_id]);
        $topAttendees = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $topAttendees = []; }
}

// ── Department breakdown ──
$deptBreakdown = [];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT d.name AS dept_name, d.code AS dept_code,
                   COUNT(DISTINCT a.user_id) AS attendees
            FROM attendance a
            JOIN users u ON u.id = a.user_id
            JOIN departments d ON d.id = u.department_id
            JOIN events e ON e.id = a.event_id
            WHERE e.org_id = ? AND a.time_in IS NOT NULL $dateFilter
            GROUP BY d.id
            ORDER BY attendees DESC
            LIMIT 8
        ");
        $stmt->execute([$org_id]);
        $deptBreakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $deptBreakdown = []; }
}

// ── Arrival breakdown (on-time vs late vs absent) aggregate ──
$arrivalTotal = ['ontime'=>0,'late'=>0,'absent'=>0];
foreach ($eventStats as $es) {
    $arrivalTotal['ontime'] += $es['ontime'];
    $arrivalTotal['late']   += $es['late'];
    $arrivalTotal['absent'] += max(0, $es['registered'] - $es['attended']);
}

// JSON for charts
$trendLabels    = json_encode(array_column($monthlyTrend, 'label'));
$trendRegistered= json_encode(array_column($monthlyTrend, 'registered'));
$trendAttended  = json_encode(array_column($monthlyTrend, 'attended'));
$trendEvents    = json_encode(array_column($monthlyTrend, 'events'));
$deptLabels     = json_encode(array_column($deptBreakdown, 'dept_code'));
$deptData       = json_encode(array_column($deptBreakdown, 'attendees'));
$now_label      = date('F d, Y g:i A');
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
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
  <style>
    /* ── Analytics-specific styles ── */
    .filter-bar {
      display: flex; gap: 10px; align-items: center; flex-wrap: wrap;
      background: #fff; border: 1px solid var(--border); border-radius: 10px;
      padding: 14px 18px; margin-bottom: 22px;
    }
    .filter-bar label { font-size: 12px; font-weight: 600; color: var(--text-muted); white-space: nowrap; }
    .filter-bar select {
      border: 1px solid var(--border); border-radius: 7px; padding: 7px 12px;
      font-size: 13px; background: #fff; cursor: pointer; font-family: inherit;
    }
    .filter-bar select:focus { outline: none; border-color: var(--red); }
    .filter-bar .spacer { flex: 1; }

    .analytics-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
    .analytics-grid.three { grid-template-columns: 2fr 1fr; }

    .chart-card { background: #fff; border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
    .chart-card-header {
      display: flex; align-items: center; justify-content: space-between;
      padding: 16px 20px; border-bottom: 1px solid var(--border);
    }
    .chart-card-header h4 { font-size: 14px; font-weight: 600; color: var(--text-primary); }
    .chart-card-header span { font-size: 12px; color: var(--text-muted); }
    .chart-body { padding: 20px; }
    .chart-body canvas { max-height: 240px; }

    /* Donut center text */
    .donut-wrap { position: relative; max-width: 220px; margin: 0 auto; }
    .donut-center {
      position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%);
      text-align: center; pointer-events: none;
    }
    .donut-center .big { font-size: 28px; font-weight: 700; color: var(--text-primary); line-height: 1; }
    .donut-center .small { font-size: 11px; color: var(--text-muted); margin-top: 3px; }

    /* Legend */
    .legend { display: flex; gap: 14px; flex-wrap: wrap; justify-content: center; margin-top: 14px; }
    .legend-item { display: flex; align-items: center; gap: 5px; font-size: 12px; color: var(--text-secondary); }
    .legend-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }

    /* Event table in analytics */
    .event-analytics-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .event-analytics-table th {
      font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .07em;
      color: var(--text-muted); padding: 10px 14px; text-align: left;
      border-bottom: 1px solid var(--border); background: #fafafa; white-space: nowrap;
    }
    .event-analytics-table td { padding: 11px 14px; border-bottom: 1px solid #f5f5f5; vertical-align: middle; }
    .event-analytics-table tr:last-child td { border-bottom: none; }
    .event-analytics-table tr:hover td { background: #fafafa; }

    /* Mini progress bar */
    .mini-bar-wrap { display: flex; align-items: center; gap: 8px; }
    .mini-bar { flex: 1; height: 6px; background: #f3f4f6; border-radius: 99px; overflow: hidden; min-width: 60px; }
    .mini-bar-fill { height: 100%; border-radius: 99px; background: var(--red); transition: width .4s; }
    .mini-bar-pct { font-size: 11px; font-weight: 600; color: var(--text-secondary); min-width: 34px; text-align: right; }

    /* Top attendees */
    .top-list { list-style: none; padding: 0; }
    .top-list li {
      display: flex; align-items: center; gap: 12px;
      padding: 10px 0; border-bottom: 1px solid #f5f5f5;
    }
    .top-list li:last-child { border-bottom: none; }
    .top-rank {
      width: 26px; height: 26px; border-radius: 50%; background: #f3f4f6;
      color: var(--text-muted); font-size: 11px; font-weight: 700;
      display: flex; align-items: center; justify-content: center; flex-shrink: 0;
    }
    .top-rank.gold   { background: #fef9c3; color: #854d0e; }
    .top-rank.silver { background: #f1f5f9; color: #475569; }
    .top-rank.bronze { background: #fef3e9; color: #9a3412; }
    .top-name { font-size: 13px; font-weight: 500; flex: 1; min-width: 0; }
    .top-sub  { font-size: 11px; color: var(--text-muted); }
    .top-badge {
      background: var(--red-light); color: var(--red);
      font-size: 11px; font-weight: 700; padding: 2px 9px; border-radius: 20px; flex-shrink: 0;
    }

    /* Export/Print button row */
    .action-bar {
      display: flex; gap: 10px; align-items: center; flex-wrap: wrap;
      margin-bottom: 22px;
    }

    /* ═══════════════ PRINT STYLES ═══════════════ */
    @media print {
      body { background: #fff !important; }
      .topbar, .sidebar, .action-bar, .filter-bar, .no-print { display: none !important; }
      .layout { display: block !important; }
      .main { padding: 0 !important; }
      .analytics-grid, .analytics-grid.three { grid-template-columns: 1fr 1fr !important; }
      .chart-card { break-inside: avoid; box-shadow: none !important; border: 1px solid #ddd !important; margin-bottom: 16px; }
      .stats-row { grid-template-columns: repeat(5,1fr) !important; }
      .stat-card { break-inside: avoid; }
      .print-header { display: block !important; }
      .event-analytics-table tr:hover td { background: transparent !important; }
      canvas { max-height: 200px !important; }
      @page { margin: 18mm 14mm; }
    }
    .print-header {
      display: none;
      text-align: center; margin-bottom: 20px; padding-bottom: 14px;
      border-bottom: 2px solid #C0272D;
    }
    .print-header h1 { font-size: 20px; font-weight: 700; color: #C0272D; }
    .print-header p  { font-size: 12px; color: #666; margin-top: 4px; }
  </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>
<main class="main">

<!-- Print header (hidden on screen) -->
<div class="print-header">
  <h1>CampusConnect — Analytics Report</h1>
  <p><?= htmlspecialchars($org_name) ?> &nbsp;|&nbsp; Generated: <?= $now_label ?></p>
</div>

<!-- Page header -->
<div class="page-header">
  <div>
    <div class="page-title">Analytics</div>
    <div class="page-sub"><?= htmlspecialchars($org_name) ?></div>
  </div>
  <div class="action-bar no-print" style="margin-bottom:0;">
    <button class="btn-outline" onclick="exportCSV()">
      <i class="bi bi-download"></i> Export CSV
    </button>
    <button class="btn-primary" onclick="window.print()">
      <i class="bi bi-printer"></i> Print Report
    </button>
  </div>
</div>

<?php if (!$org_id): ?>
<div class="no-event-wrap">
  <i class="bi bi-building"></i>
  <h3>Not Linked to an Organization</h3>
  <p>Your account hasn't been assigned to an organization yet.</p>
</div>
<?php elseif (empty($allEvents)): ?>
<div class="no-event-wrap">
  <i class="bi bi-bar-chart"></i>
  <h3>No Events Yet</h3>
  <p>Analytics will appear once your organization has approved events.</p>
</div>
<?php else: ?>

<!-- Filters -->
<div class="filter-bar no-print">
  <label><i class="bi bi-funnel"></i> Period:</label>
  <select onchange="applyFilter()" id="rangeSelect">
    <option value="30days"   <?= $range==='30days'   ? 'selected':'' ?>>Last 30 Days</option>
    <option value="3months"  <?= $range==='3months'  ? 'selected':'' ?>>Last 3 Months</option>
    <option value="6months"  <?= $range==='6months'  ? 'selected':'' ?>>Last 6 Months</option>
    <option value="12months" <?= $range==='12months' ? 'selected':'' ?>>Last 12 Months</option>
    <option value="alltime"  <?= $range==='alltime'  ? 'selected':'' ?>>All Time</option>
  </select>
  <label style="margin-left:8px;"><i class="bi bi-calendar3"></i> Event:</label>
  <select onchange="applyFilter()" id="eventSelect" style="max-width:300px;">
    <option value="0">All Events</option>
    <?php foreach ($allEvents as $ae): ?>
    <option value="<?= $ae['id'] ?>" <?= $ae['id']==$event_id ? 'selected':'' ?>>
      <?= htmlspecialchars($ae['title']) ?> — <?= (new DateTime($ae['event_date']))->format('M d, Y') ?>
    </option>
    <?php endforeach; ?>
  </select>
  <div class="spacer"></div>
  <span style="font-size:12px;color:var(--text-muted);">Updated: <?= $now_label ?></span>
</div>

<!-- ── KPI CARDS ── -->
<div class="stats-row" style="grid-template-columns:repeat(5,1fr);margin-bottom:20px;">
  <div class="stat-card">
    <div class="stat-icon blue"><i class="bi bi-calendar-check"></i></div>
    <div><div class="stat-value"><?= $summary['total_events'] ?></div><div class="stat-label">Total Events</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-icon" style="background:#f3e8ff;color:#7c3aed;"><i class="bi bi-check2-circle"></i></div>
    <div><div class="stat-value"><?= $summary['total_completed'] ?></div><div class="stat-label">Completed</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-icon blue"><i class="bi bi-people"></i></div>
    <div><div class="stat-value"><?= number_format($summary['total_registered']) ?></div><div class="stat-label">Registrations</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-icon green"><i class="bi bi-person-check"></i></div>
    <div><div class="stat-value"><?= number_format($summary['total_attended']) ?></div><div class="stat-label">Attended</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-icon <?= $summary['avg_rate'] >= 75 ? 'green' : ($summary['avg_rate'] >= 50 ? 'yellow' : 'red') ?>">
      <i class="bi bi-graph-up"></i>
    </div>
    <div><div class="stat-value"><?= $summary['avg_rate'] ?>%</div><div class="stat-label">Avg Attendance</div></div>
  </div>
</div>

<!-- ── CHARTS ROW 1: Trend + Arrival Breakdown ── -->
<div class="analytics-grid" style="grid-template-columns:2fr 1fr;margin-bottom:20px;">
  <!-- Monthly Trend -->
  <div class="chart-card">
    <div class="chart-card-header">
      <h4><i class="bi bi-graph-up" style="color:var(--red);margin-right:6px;"></i>Monthly Trend</h4>
      <span>Registrations vs Attendance</span>
    </div>
    <div class="chart-body">
      <?php if (empty($monthlyTrend)): ?>
      <div class="empty-state"><i class="bi bi-bar-chart"></i><p>No data for this period.</p></div>
      <?php else: ?>
      <canvas id="trendChart"></canvas>
      <?php endif; ?>
    </div>
  </div>

  <!-- Arrival Donut -->
  <div class="chart-card">
    <div class="chart-card-header">
      <h4><i class="bi bi-clock-history" style="color:var(--red);margin-right:6px;"></i>Arrival Breakdown</h4>
    </div>
    <div class="chart-body" style="display:flex;flex-direction:column;align-items:center;">
      <?php $arrivalSum = array_sum($arrivalTotal); ?>
      <?php if ($arrivalSum === 0): ?>
      <div class="empty-state"><i class="bi bi-clock"></i><p>No attendance data yet.</p></div>
      <?php else: ?>
      <div class="donut-wrap">
        <canvas id="arrivalChart" style="max-height:200px;"></canvas>
        <div class="donut-center">
          <div class="big"><?= $arrivalSum ?></div>
          <div class="small">students</div>
        </div>
      </div>
      <div class="legend" style="margin-top:16px;">
        <div class="legend-item"><div class="legend-dot" style="background:#059669;"></div>On-Time (<?= $arrivalTotal['ontime'] ?>)</div>
        <div class="legend-item"><div class="legend-dot" style="background:#d97706;"></div>Late (<?= $arrivalTotal['late'] ?>)</div>
        <div class="legend-item"><div class="legend-dot" style="background:#e5e7eb;"></div>Absent (<?= $arrivalTotal['absent'] ?>)</div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ── CHARTS ROW 2: Department + Events Count ── -->
<div class="analytics-grid" style="margin-bottom:20px;">
  <!-- Dept Bar -->
  <div class="chart-card">
    <div class="chart-card-header">
      <h4><i class="bi bi-building" style="color:var(--red);margin-right:6px;"></i>Attendance by Department</h4>
      <span>Top 8 departments</span>
    </div>
    <div class="chart-body">
      <?php if (empty($deptBreakdown)): ?>
      <div class="empty-state"><i class="bi bi-building"></i><p>No department data yet.</p></div>
      <?php else: ?>
      <canvas id="deptChart"></canvas>
      <?php endif; ?>
    </div>
  </div>

  <!-- Events per month bar -->
  <div class="chart-card">
    <div class="chart-card-header">
      <h4><i class="bi bi-calendar3" style="color:var(--red);margin-right:6px;"></i>Events Per Month</h4>
    </div>
    <div class="chart-body">
      <?php if (empty($monthlyTrend)): ?>
      <div class="empty-state"><i class="bi bi-calendar3"></i><p>No data for this period.</p></div>
      <?php else: ?>
      <canvas id="eventsPerMonthChart"></canvas>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ── PER-EVENT TABLE ── -->
<div class="chart-card" style="margin-bottom:20px;">
  <div class="chart-card-header">
    <h4><i class="bi bi-table" style="color:var(--red);margin-right:6px;"></i>Event-by-Event Breakdown</h4>
    <span><?= count($eventStats) ?> event<?= count($eventStats) !== 1 ? 's' : '' ?></span>
  </div>
  <div style="overflow-x:auto;">
    <table class="event-analytics-table" id="eventTable">
      <thead>
        <tr>
          <th>#</th>
          <th>Event</th>
          <th>Date</th>
          <th>Status</th>
          <th>Registered</th>
          <th>Attended</th>
          <th>On-Time</th>
          <th>Late</th>
          <th>Attendance Rate</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($eventStats)): ?>
        <tr><td colspan="9"><div class="empty-state"><i class="bi bi-calendar-x"></i><p>No events found.</p></div></td></tr>
        <?php else: ?>
        <?php foreach ($eventStats as $i => $es):
          $rate = $es['registered'] > 0 ? round($es['attended'] / $es['registered'] * 100) : 0;
          $rateColor = $rate >= 75 ? '#059669' : ($rate >= 50 ? '#d97706' : '#C0272D');
          $statusColor = match($es['status']) {
            'completed' => 'badge-green',
            'ongoing'   => 'badge-yellow',
            'approved'  => 'badge-gray',
            default     => 'badge-gray',
          };
        ?>
        <tr>
          <td style="color:var(--text-muted);font-size:12px;"><?= $i+1 ?></td>
          <td>
            <div style="font-weight:500;max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($es['title']) ?></div>
            <?php if ($es['location']): ?><div style="font-size:11px;color:var(--text-muted);"><i class="bi bi-geo-alt" style="font-size:10px;"></i> <?= htmlspecialchars($es['location']) ?></div><?php endif; ?>
          </td>
          <td style="white-space:nowrap;font-size:12px;"><?= (new DateTime($es['event_date']))->format('M d, Y') ?><br><span style="color:var(--text-muted);"><?= (new DateTime($es['event_date']))->format('g:i A') ?></span></td>
          <td><span class="badge <?= $statusColor ?>"><?= ucfirst($es['status']) ?></span></td>
          <td style="font-weight:600;"><?= $es['registered'] ?></td>
          <td style="font-weight:600;color:#059669;"><?= $es['attended'] ?></td>
          <td><span style="color:#059669;font-weight:600;"><?= $es['ontime'] ?></span></td>
          <td><span style="color:#d97706;font-weight:600;"><?= $es['late'] ?></span></td>
          <td>
            <div class="mini-bar-wrap">
              <div class="mini-bar"><div class="mini-bar-fill" style="width:<?= $rate ?>%;background:<?= $rateColor ?>;"></div></div>
              <span class="mini-bar-pct" style="color:<?= $rateColor ?>;"><?= $rate ?>%</span>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── TOP ATTENDEES + DEPT LIST ── -->
<div class="analytics-grid" style="margin-bottom:20px;">
  <!-- Top Attendees -->
  <div class="chart-card">
    <div class="chart-card-header">
      <h4><i class="bi bi-trophy" style="color:var(--red);margin-right:6px;"></i>Top Attendees</h4>
      <span>Most events attended</span>
    </div>
    <div class="chart-body" style="padding:16px 20px;">
      <?php if (empty($topAttendees)): ?>
      <div class="empty-state"><i class="bi bi-people"></i><p>No attendance data yet.</p></div>
      <?php else: ?>
      <ul class="top-list">
        <?php foreach ($topAttendees as $ri => $ta): ?>
        <li>
          <div class="top-rank <?= $ri===0 ? 'gold' : ($ri===1 ? 'silver' : ($ri===2 ? 'bronze' : '')) ?>"><?= $ri+1 ?></div>
          <div style="flex:1;min-width:0;">
            <div class="top-name"><?= htmlspecialchars($ta['full_name']) ?></div>
            <div class="top-sub"><?= htmlspecialchars($ta['dept_code'] ?? '') ?> <?= $ta['student_id'] ? '· '.$ta['student_id'] : '' ?></div>
          </div>
          <div class="top-badge"><?= $ta['events_attended'] ?> event<?= $ta['events_attended'] != 1 ? 's' : '' ?></div>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </div>

  <!-- Dept Table -->
  <div class="chart-card">
    <div class="chart-card-header">
      <h4><i class="bi bi-bar-chart-steps" style="color:var(--red);margin-right:6px;"></i>Department Attendees</h4>
    </div>
    <div class="chart-body" style="padding:0;">
      <?php if (empty($deptBreakdown)): ?>
      <div class="empty-state" style="padding:32px;"><i class="bi bi-building"></i><p>No data yet.</p></div>
      <?php else:
        $maxDept = max(array_column($deptBreakdown, 'attendees'));
      ?>
      <table style="width:100%;border-collapse:collapse;font-size:13px;">
        <thead>
          <tr>
            <th style="padding:10px 16px;text-align:left;font-size:11px;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;border-bottom:1px solid var(--border);background:#fafafa;">Department</th>
            <th style="padding:10px 16px;text-align:right;font-size:11px;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;border-bottom:1px solid var(--border);background:#fafafa;">Attendees</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($deptBreakdown as $db): ?>
          <tr>
            <td style="padding:11px 16px;border-bottom:1px solid #f5f5f5;">
              <div style="font-weight:500;"><?= htmlspecialchars($db['dept_name']) ?></div>
              <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($db['dept_code']) ?></div>
            </td>
            <td style="padding:11px 16px;border-bottom:1px solid #f5f5f5;">
              <div class="mini-bar-wrap" style="justify-content:flex-end;">
                <div class="mini-bar" style="max-width:80px;"><div class="mini-bar-fill" style="width:<?= $maxDept > 0 ? round($db['attendees']/$maxDept*100) : 0 ?>%;"></div></div>
                <span class="mini-bar-pct"><?= $db['attendees'] ?></span>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php endif; // org + events ?>
</main>
</div>

<script>
// ── Filter apply ──
function applyFilter() {
  const range = document.getElementById('rangeSelect').value;
  const eid   = document.getElementById('eventSelect').value;
  window.location.href = 'analytics.php?range=' + range + '&event_id=' + eid;
}

// ── Chart.js defaults ──
Chart.defaults.font.family = "'Poppins', sans-serif";
Chart.defaults.font.size   = 12;
Chart.defaults.color       = '#9ca3af';

<?php if (!empty($monthlyTrend)): ?>
// ── Trend Chart ──
new Chart(document.getElementById('trendChart'), {
  type: 'line',
  data: {
    labels:   <?= $trendLabels ?>,
    datasets: [
      {
        label: 'Registered',
        data:  <?= $trendRegistered ?>,
        borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,0.08)',
        borderWidth: 2.5, pointRadius: 4, pointHoverRadius: 6, tension: 0.4, fill: true,
      },
      {
        label: 'Attended',
        data:  <?= $trendAttended ?>,
        borderColor: '#C0272D', backgroundColor: 'rgba(192,39,45,0.08)',
        borderWidth: 2.5, pointRadius: 4, pointHoverRadius: 6, tension: 0.4, fill: true,
      }
    ]
  },
  options: {
    responsive: true, maintainAspectRatio: true,
    plugins: { legend: { position: 'top', labels: { boxWidth: 10, padding: 14 } } },
    scales: {
      x: { grid: { color: '#f3f4f6' } },
      y: { grid: { color: '#f3f4f6' }, beginAtZero: true, ticks: { precision: 0 } }
    }
  }
});

// ── Events per month ──
new Chart(document.getElementById('eventsPerMonthChart'), {
  type: 'bar',
  data: {
    labels: <?= $trendLabels ?>,
    datasets: [{
      label: 'Events',
      data: <?= $trendEvents ?>,
      backgroundColor: 'rgba(192,39,45,0.75)',
      borderRadius: 6, borderSkipped: false,
    }]
  },
  options: {
    responsive: true, maintainAspectRatio: true,
    plugins: { legend: { display: false } },
    scales: {
      x: { grid: { display: false } },
      y: { grid: { color: '#f3f4f6' }, beginAtZero: true, ticks: { precision: 0 } }
    }
  }
});
<?php endif; ?>

<?php if (array_sum($arrivalTotal) > 0): ?>
// ── Arrival Donut ──
new Chart(document.getElementById('arrivalChart'), {
  type: 'doughnut',
  data: {
    labels: ['On-Time', 'Late', 'Absent'],
    datasets: [{
      data: [<?= $arrivalTotal['ontime'] ?>, <?= $arrivalTotal['late'] ?>, <?= $arrivalTotal['absent'] ?>],
      backgroundColor: ['#059669','#d97706','#e5e7eb'],
      borderWidth: 0, hoverOffset: 6,
    }]
  },
  options: {
    cutout: '68%', responsive: true,
    plugins: { legend: { display: false }, tooltip: { callbacks: {
      label: ctx => ' ' + ctx.label + ': ' + ctx.raw + ' (' + Math.round(ctx.raw / <?= array_sum($arrivalTotal) ?> * 100) + '%)'
    }}}
  }
});
<?php endif; ?>

<?php if (!empty($deptBreakdown)): ?>
// ── Dept Bar ──
new Chart(document.getElementById('deptChart'), {
  type: 'bar',
  data: {
    labels: <?= $deptLabels ?>,
    datasets: [{
      label: 'Attendees',
      data: <?= $deptData ?>,
      backgroundColor: [
        '#C0272D','#e05c61','#3b82f6','#059669','#d97706','#7c3aed','#0891b2','#db2777'
      ].slice(0, <?= count($deptBreakdown) ?>),
      borderRadius: 6, borderSkipped: false,
    }]
  },
  options: {
    indexAxis: 'y', responsive: true, maintainAspectRatio: true,
    plugins: { legend: { display: false } },
    scales: {
      x: { grid: { color: '#f3f4f6' }, beginAtZero: true, ticks: { precision: 0 } },
      y: { grid: { display: false } }
    }
  }
});
<?php endif; ?>

// ── CSV Export ──
function exportCSV() {
  const rows = [['#','Event','Date','Status','Registered','Attended','On-Time','Late','Absent','Attendance Rate']];
  const data = <?= json_encode(array_map(fn($es) => [
    $es['title'],
    (new DateTime($es['event_date']))->format('Y-m-d H:i'),
    ucfirst($es['status']),
    $es['registered'],
    $es['attended'],
    $es['ontime'],
    $es['late'],
    max(0, $es['registered'] - $es['attended']),
    $es['registered'] > 0 ? round($es['attended']/$es['registered']*100).'%' : '0%',
  ], $eventStats)) ?>;

  data.forEach((r, i) => rows.push([i+1, ...r]));

  const csv = rows.map(r => r.map(v => '"' + String(v).replace(/"/g,'""') + '"').join(',')).join('\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const url  = URL.createObjectURL(blob);
  const a    = document.createElement('a');
  a.href     = url;
  a.download = 'analytics_<?= date('Y-m-d') ?>.csv';
  a.click();
  URL.revokeObjectURL(url);
}
</script>
</body>
</html>