<?php
/**
 * Organizer — Event Analytics
 * Accurate metrics, Chart.js visualisations, CSV export.
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('organizer');

$user_id     = $_SESSION['user_id'];
$active_page = 'analytics';

/* ── Fetch events ──────────────────────────────────────────── */
$stmt = $pdo->prepare("
    SELECT id, title, event_date, max_attendees, status, location, category
    FROM events
    WHERE organizer_id = ?
      AND status NOT IN ('deleted','rejected')
    ORDER BY event_date DESC
");
$stmt->execute([$user_id]);
$eventsArr = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ── Build per-event analytics ─────────────────────────────── */
$analytics = [];
foreach ($eventsArr as $e) {
    $eid = (int)$e['id'];
    $cap = max(1, (int)($e['max_attendees'] ?? 100));

    $s = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND approval_status = 'approved'");
    $s->execute([$eid]);
    $participants = (int)$s->fetchColumn();

    $s = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ?");
    $s->execute([$eid]);
    $total_reg = (int)$s->fetchColumn();

    $s = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND approval_status = 'pending'");
    $s->execute([$eid]);
    $pending_reg = (int)$s->fetchColumn();

    $s = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE event_id = ? AND time_in IS NOT NULL");
    $s->execute([$eid]);
    $attended = (int)$s->fetchColumn();

    $s = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE event_id = ? AND time_in IS NOT NULL AND time_out IS NOT NULL");
    $s->execute([$eid]);
    $completed = (int)$s->fetchColumn();

    $no_show         = max(0, $participants - $attended);
    $dropped_off     = max(0, $attended - $completed);
    $attendance_rate = $participants > 0 ? round($attended    / $participants * 100, 1) : 0;
    $dropoff_rate    = $attended     > 0 ? round($dropped_off / $attended     * 100, 1) : 0;
    $cap_fill        = $cap          > 0 ? round($participants / $cap          * 100, 1) : 0;
    $completion_rate = $attended     > 0 ? round($completed   / $attended     * 100, 1) : 0;

    $analytics[] = [
        'id'              => $eid,
        'title'           => $e['title'],
        'event_date'      => $e['event_date'],
        'status'          => $e['status'],
        'capacity'        => $cap,
        'total_reg'       => $total_reg,
        'pending_reg'     => $pending_reg,
        'participants'    => $participants,
        'attended'        => $attended,
        'completed'       => $completed,
        'no_show'         => $no_show,
        'dropped_off'     => $dropped_off,
        'attendance_rate' => $attendance_rate,
        'dropoff_rate'    => $dropoff_rate,
        'cap_fill'        => $cap_fill,
        'completion_rate' => $completion_rate,
    ];
}

/* ── Summary totals ────────────────────────────────────────── */
$sum_participants  = array_sum(array_column($analytics, 'participants'));
$sum_attended      = array_sum(array_column($analytics, 'attended'));
$sum_completed     = array_sum(array_column($analytics, 'completed'));
$sum_dropped       = array_sum(array_column($analytics, 'dropped_off'));
$sum_no_show       = array_sum(array_column($analytics, 'no_show'));
$overall_att_rate  = $sum_participants > 0 ? round($sum_attended  / $sum_participants * 100, 1) : 0;
$overall_comp_rate = $sum_attended     > 0 ? round($sum_completed / $sum_attended     * 100, 1) : 0;
$overall_drop_rate = $sum_attended     > 0 ? round($sum_dropped   / $sum_attended     * 100, 1) : 0;
$completed_events  = count(array_filter($eventsArr, fn($e) => $e['status'] === 'completed'));
$total_events      = count($eventsArr);

/* ── Chart data ────────────────────────────────────────────── */
$chart_events = array_slice(
    array_filter($analytics, fn($a) => $a['participants'] > 0 || $a['attended'] > 0),
    0, 8
);
$chart_labels     = array_map(fn($a) => mb_strimwidth($a['title'], 0, 20, '…'), $chart_events);
$chart_registered = array_column($chart_events, 'participants');
$chart_attended   = array_column($chart_events, 'attended');
$chart_completed  = array_column($chart_events, 'completed');

$status_counts = [];
foreach ($analytics as $a) {
    $s = $a['status'];
    $status_counts[$s] = ($status_counts[$s] ?? 0) + 1;
}

$history = array_filter($analytics, fn($a) => $a['participants'] > 0);
usort($history, fn($a, $b) => strcmp($a['event_date'] ?? '', $b['event_date'] ?? ''));
$history  = array_slice($history, -10);
$hist_labels = array_map(fn($a) => $a['event_date'] ? date('M j', strtotime($a['event_date'])) : '—', $history);
$hist_att    = array_column($history, 'attendance_rate');
$hist_comp   = array_column($history, 'completion_rate');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Event Analytics — CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/organizer.css?v=<?= time() ?>">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <style>
    :root {
      --an-blue:   #2563eb; --an-green:  #16a34a;
      --an-amber:  #d97706; --an-red:    #dc2626;
      --an-purple: #7c3aed; --an-indigo: #4f46e5;
      --card-r: 14px;
      --shadow: 0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.05);
    }

    /* Page header */
    .an-ph { display:flex; align-items:flex-start; justify-content:space-between;
      flex-wrap:wrap; gap:14px; margin-bottom:24px; }
    .an-ph h1 { font-size:22px; font-weight:700; color:#0f172a; margin:0 0 3px; }
    .an-ph p  { font-size:13px; color:#64748b; margin:0; }
    .an-ph-actions { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }

    /* Buttons */
    .btn-x {
      display:inline-flex; align-items:center; gap:7px;
      padding:9px 18px; border-radius:8px;
      font-size:13px; font-weight:600; cursor:pointer;
      transition:all .18s; text-decoration:none; border:none; font-family:inherit;
    }
    .btn-x.g  { background:#16a34a; color:#fff; }
    .btn-x.g:hover  { background:#15803d; }
    .btn-x.ol { background:#fff; color:#374151; border:1.5px solid #d1d5db; }
    .btn-x.ol:hover { background:#f9fafb; }

    /* KPI cards */
    .an-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr));
      gap:14px; margin-bottom:26px; }
    .an-stat { background:#fff; border-radius:var(--card-r); padding:18px 20px;
      box-shadow:var(--shadow); display:flex; align-items:center; gap:14px;
      position:relative; overflow:hidden; }
    .an-stat::before { content:''; position:absolute; left:0;top:0;bottom:0;
      width:4px; border-radius:4px 0 0 4px; }
    .an-stat.bl::before { background:var(--an-blue); }
    .an-stat.gr::before { background:var(--an-green); }
    .an-stat.am::before { background:var(--an-amber); }
    .an-stat.re::before { background:var(--an-red); }
    .an-stat.pu::before { background:var(--an-purple); }
    .an-stat.in::before { background:var(--an-indigo); }
    .an-stat-ico { width:44px;height:44px; border-radius:11px;
      display:flex;align-items:center;justify-content:center; font-size:19px;flex-shrink:0; }
    .an-stat.bl .an-stat-ico { background:#eff6ff;color:var(--an-blue); }
    .an-stat.gr .an-stat-ico { background:#f0fdf4;color:var(--an-green); }
    .an-stat.am .an-stat-ico { background:#fffbeb;color:var(--an-amber); }
    .an-stat.re .an-stat-ico { background:#fef2f2;color:var(--an-red); }
    .an-stat.pu .an-stat-ico { background:#f5f3ff;color:var(--an-purple); }
    .an-stat.in .an-stat-ico { background:#eef2ff;color:var(--an-indigo); }
    .an-stat-val { font-size:28px;font-weight:700;color:#0f172a;line-height:1; }
    .an-stat-lbl { font-size:11.5px;color:#64748b;margin-top:3px; }
    .an-stat-sub { font-size:10.5px;color:#94a3b8;margin-top:1px; }

    /* Chart grid */
    .an-charts { display:grid; grid-template-columns:2fr 1fr; gap:16px; margin-bottom:20px; }
    @media(max-width:900px){.an-charts{grid-template-columns:1fr;}}
    .an-cc { background:#fff; border-radius:var(--card-r); box-shadow:var(--shadow); padding:20px 22px; }
    .an-cc-title { font-size:13px;font-weight:700;color:#0f172a;margin-bottom:3px; }
    .an-cc-sub   { font-size:11.5px;color:#64748b;margin-bottom:16px; }
    .cw canvas { max-height:240px; }
    .cw.dg canvas { max-height:200px; }

    /* Trend */
    .an-trend { background:#fff; border-radius:var(--card-r); box-shadow:var(--shadow);
      padding:20px 22px; margin-bottom:20px; }
    .an-trend .cw canvas { max-height:200px; }

    /* Toolbar */
    .an-tb { display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px; }
    .an-tb select,.an-tb input[type=text] {
      padding:8px 12px; border:1.5px solid #e2e8f0; border-radius:8px;
      font-size:13px; font-family:inherit; background:#fff; color:#374151; transition:border-color .15s;
    }
    .an-tb select:focus,.an-tb input[type=text]:focus { outline:none; border-color:var(--an-blue); }
    .an-tb input[type=text] { min-width:210px; }
    .an-tb-sp { flex:1; }

    /* Table card */
    .an-tc { background:#fff; border-radius:var(--card-r); box-shadow:var(--shadow); overflow:hidden; }
    .an-tc-h { padding:16px 20px 0; display:flex; align-items:center;
      justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:14px; }
    .an-tc-h-t { font-size:13px;font-weight:700;color:#0f172a; }
    .an-tc-h-s { font-size:11.5px;color:#64748b; }

    .an-tbl { width:100%;border-collapse:collapse; }
    .an-tbl thead th {
      font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;
      letter-spacing:.05em;padding:10px 16px;background:#f8fafc;
      border-bottom:1px solid #e2e8f0;white-space:nowrap;
    }
    .an-tbl tbody tr { transition:background .12s; }
    .an-tbl tbody tr:hover { background:#f8fafc; }
    .an-tbl tbody td { padding:13px 16px;font-size:13px;border-bottom:1px solid #f1f5f9;vertical-align:middle; }
    .an-tbl tbody tr:last-child td { border-bottom:none; }

    /* Mini bar */
    .mb { display:flex;align-items:center;gap:8px;min-width:110px; }
    .mb-t { flex:1;height:6px;background:#e2e8f0;border-radius:99px;overflow:hidden; }
    .mb-f { height:100%;border-radius:99px;transition:width .4s; }
    .mf-g { background:#22c55e; }
    .mf-y { background:#f59e0b; }
    .mf-r { background:#ef4444; }
    .mf-i { background:#6366f1; }
    .mb-p { font-size:12px;font-weight:600;width:40px;text-align:right;color:#374151; }

    /* Badges */
    .badge { display:inline-block;padding:2px 9px;border-radius:99px;font-size:11px;font-weight:600; }
    .b-completed { background:#f0fdf4;color:#15803d; }
    .b-approved  { background:#eff6ff;color:#1d4ed8; }
    .b-ongoing   { background:#fdf4ff;color:#7e22ce; }
    .b-pending   { background:#fefce8;color:#92400e; }
    .b-draft     { background:#f1f5f9;color:#475569; }
    .b-rejected  { background:#fef2f2;color:#b91c1c; }

    /* Count pills */
    .cpills { display:flex;gap:6px;flex-wrap:wrap; }
    .cpill  { display:inline-flex;align-items:center;gap:3px;font-size:11px;
              padding:2px 7px;border-radius:6px;font-weight:500; }
    .cp-bl { background:#eff6ff;color:#1d4ed8; }
    .cp-am { background:#fffbeb;color:#92400e; }

    /* Modal */
    .m-ov { display:none;position:fixed;inset:0;background:rgba(15,23,42,.5);
      z-index:2000;align-items:center;justify-content:center;padding:16px; }
    .m-ov.open { display:flex; }
    .m-box { background:#fff;border-radius:18px;padding:28px;width:100%;max-width:580px;
      box-shadow:0 24px 80px rgba(0,0,0,.22);max-height:92vh;overflow-y:auto;
      animation:slideUp .22s ease-out; }
    @keyframes slideUp { from{transform:translateY(16px);opacity:0} to{transform:translateY(0);opacity:1} }
    .m-hdr { display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:20px; }
    .m-title { font-size:16px;font-weight:700;color:#0f172a;margin:0 0 3px; }
    .m-sub   { font-size:12px;color:#64748b;margin:0; }
    .m-close { background:#f1f5f9;border:none;border-radius:8px;width:32px;height:32px;
      cursor:pointer;font-size:17px;color:#64748b;display:flex;align-items:center;
      justify-content:center;flex-shrink:0;transition:background .15s; }
    .m-close:hover { background:#e2e8f0; }

    .dkpig { display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:20px; }
    @media(max-width:480px){.dkpig{grid-template-columns:1fr 1fr;}}
    .dkpi  { border-radius:11px;padding:13px 14px;text-align:center; }
    .dkpi-val { font-size:26px;font-weight:700;line-height:1; }
    .dkpi-lbl { font-size:10.5px;color:#64748b;margin-top:4px; }
    .dkpi.dk-bl { background:#eff6ff; } .dkpi.dk-bl .dkpi-val { color:#1d4ed8; }
    .dkpi.dk-gr { background:#f0fdf4; } .dkpi.dk-gr .dkpi-val { color:#15803d; }
    .dkpi.dk-am { background:#fffbeb; } .dkpi.dk-am .dkpi-val { color:#92400e; }
    .dkpi.dk-re { background:#fef2f2; } .dkpi.dk-re .dkpi-val { color:#b91c1c; }
    .dkpi.dk-in { background:#eef2ff; } .dkpi.dk-in .dkpi-val { color:#4f46e5; }
    .dkpi.dk-pu { background:#f5f3ff; } .dkpi.dk-pu .dkpi-val { color:#6d28d9; }

    .dbars .db-row { margin-bottom:12px; }
    .dbars .db-lbl { display:flex;justify-content:space-between;font-size:12px;font-weight:600;color:#374151;margin-bottom:5px; }
    .dbars .db-tr  { height:9px;background:#e2e8f0;border-radius:99px;overflow:hidden; }
    .dbars .db-fi  { height:100%;border-radius:99px;transition:width .5s cubic-bezier(.4,0,.2,1); }

    .m-defs { background:#f8fafc;border-radius:10px;padding:14px 16px;
      margin-top:18px;font-size:11.5px;color:#64748b;line-height:1.7; }
    .m-defs strong { color:#374151; }

    /* Empty */
    .an-empty { text-align:center;padding:60px 20px;color:#94a3b8; }
    .an-empty i { font-size:52px;display:block;margin-bottom:12px;opacity:.4; }
    .an-empty p { font-size:14px;margin:0; }
  </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>
<main class="main">

  <!-- Page Header -->
  <div class="an-ph">
    <div>
      <h1><i class="bi bi-bar-chart-line-fill" style="color:#4f46e5;margin-right:8px;"></i>Event Analytics</h1>
      <p><?= $total_events ?> event<?= $total_events !== 1 ? 's' : '' ?> tracked &bull; Updated just now</p>
    </div>
    <div class="an-ph-actions">
      <a href="actions/export_analytics_csv.php" class="btn-x g">
        <i class="bi bi-file-earmark-spreadsheet"></i> Export CSV
      </a>
      <button class="btn-x ol" onclick="window.print()">
        <i class="bi bi-printer"></i> Print
      </button>
    </div>
  </div>

  <!-- KPI Cards -->
  <div class="an-stats">
    <div class="an-stat bl">
      <div class="an-stat-ico"><i class="bi bi-people-fill"></i></div>
      <div>
        <div class="an-stat-val"><?= number_format($sum_participants) ?></div>
        <div class="an-stat-lbl">Approved Participants</div>
        <div class="an-stat-sub">across all events</div>
      </div>
    </div>
    <div class="an-stat gr">
      <div class="an-stat-ico"><i class="bi bi-person-check-fill"></i></div>
      <div>
        <div class="an-stat-val"><?= $overall_att_rate ?>%</div>
        <div class="an-stat-lbl">Overall Attendance Rate</div>
        <div class="an-stat-sub"><?= number_format($sum_attended) ?> attended</div>
      </div>
    </div>
    <div class="an-stat in">
      <div class="an-stat-ico"><i class="bi bi-check2-circle"></i></div>
      <div>
        <div class="an-stat-val"><?= $overall_comp_rate ?>%</div>
        <div class="an-stat-lbl">Completion Rate</div>
        <div class="an-stat-sub"><?= number_format($sum_completed) ?> stayed full event</div>
      </div>
    </div>
    <div class="an-stat am">
      <div class="an-stat-ico"><i class="bi bi-person-x-fill"></i></div>
      <div>
        <div class="an-stat-val"><?= number_format($sum_no_show) ?></div>
        <div class="an-stat-lbl">Total No-Shows</div>
        <div class="an-stat-sub">registered but absent</div>
      </div>
    </div>
    <div class="an-stat re">
      <div class="an-stat-ico"><i class="bi bi-box-arrow-left"></i></div>
      <div>
        <div class="an-stat-val"><?= $overall_drop_rate ?>%</div>
        <div class="an-stat-lbl">Avg. Drop-off Rate</div>
        <div class="an-stat-sub"><?= number_format($sum_dropped) ?> left early</div>
      </div>
    </div>
    <div class="an-stat pu">
      <div class="an-stat-ico"><i class="bi bi-calendar-check-fill"></i></div>
      <div>
        <div class="an-stat-val"><?= $completed_events ?></div>
        <div class="an-stat-lbl">Completed Events</div>
        <div class="an-stat-sub">of <?= $total_events ?> total</div>
      </div>
    </div>
  </div>

  <?php if (!empty($analytics)): ?>

  <!-- Charts -->
  <div class="an-charts">
    <div class="an-cc">
      <div class="an-cc-title">Participants vs. Attendance</div>
      <div class="an-cc-sub">Top events — registered, attended, completed</div>
      <div class="cw"><canvas id="barChart"></canvas></div>
    </div>
    <div class="an-cc">
      <div class="an-cc-title">Event Status Distribution</div>
      <div class="an-cc-sub"><?= $total_events ?> events by status</div>
      <div class="cw dg"><canvas id="doughnutChart"></canvas></div>
    </div>
  </div>

  <?php if (count($history) >= 2): ?>
  <div class="an-trend">
    <div class="an-cc-title">Attendance &amp; Completion Rate — Trend</div>
    <div class="an-cc-sub">Last <?= count($history) ?> events with participant data, sorted by date</div>
    <div class="cw"><canvas id="trendChart"></canvas></div>
  </div>
  <?php endif; ?>

  <!-- Table -->
  <div class="an-tc">
    <div class="an-tc-h">
      <div>
        <div class="an-tc-h-t">All Events</div>
        <div class="an-tc-h-s"><?= $total_events ?> events — click <i class="bi bi-bar-chart-line" style="color:#6366f1;"></i> for full breakdown</div>
      </div>
    </div>
    <div class="an-tb" style="padding:0 20px 14px;">
      <input type="text" id="searchInput" placeholder="🔍  Search event…" oninput="filterTable()">
      <select id="statusFilter" onchange="filterTable()">
        <option value="">All Statuses</option>
        <option value="completed">Completed</option>
        <option value="ongoing">Ongoing</option>
        <option value="approved">Approved</option>
        <option value="pending">Pending</option>
        <option value="draft">Draft</option>
      </select>
      <select id="sortSelect" onchange="sortTable()">
        <option value="">Sort by…</option>
        <option value="att_desc">Attendance Rate ↓</option>
        <option value="att_asc">Attendance Rate ↑</option>
        <option value="comp_desc">Completion Rate ↓</option>
        <option value="drop_desc">Drop-off Rate ↓</option>
        <option value="participants_desc">Participants ↓</option>
        <option value="date_desc">Date (Newest)</option>
        <option value="date_asc">Date (Oldest)</option>
      </select>
      <div class="an-tb-sp"></div>
      <span id="rowCount" style="font-size:12px;color:#94a3b8;"></span>
    </div>

    <table class="an-tbl" id="analyticsTable">
      <thead>
        <tr>
          <th>Event</th>
          <th>Date</th>
          <th>Status</th>
          <th>Participants</th>
          <th title="Timed in ÷ Approved participants">Attendance Rate</th>
          <th title="Timed in + out ÷ timed in">Completion Rate</th>
          <th title="Left early ÷ timed in">Drop-off Rate</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($analytics as $a):
          $aC = $a['attendance_rate'] >= 70 ? 'g' : ($a['attendance_rate'] >= 40 ? 'y' : 'r');
          $cC = $a['completion_rate']  >= 70 ? 'g' : ($a['completion_rate']  >= 40 ? 'y' : 'r');
          $dC = $a['dropoff_rate']     <= 20 ? 'g' : ($a['dropoff_rate']     <= 50 ? 'y' : 'r');
          $bMap = ['completed'=>'b-completed','approved'=>'b-approved','ongoing'=>'b-ongoing',
                   'pending'=>'b-pending','draft'=>'b-draft','rejected'=>'b-rejected'];
          $bCls = $bMap[$a['status']] ?? 'b-draft';
        ?>
        <tr
          data-title="<?= strtolower(htmlspecialchars($a['title'])) ?>"
          data-status="<?= $a['status'] ?>"
          data-att="<?= $a['attendance_rate'] ?>"
          data-comp="<?= $a['completion_rate'] ?>"
          data-drop="<?= $a['dropoff_rate'] ?>"
          data-participants="<?= $a['participants'] ?>"
          data-date="<?= $a['event_date'] ?>"
        >
          <td><strong style="font-size:13px;color:#0f172a;"><?= htmlspecialchars($a['title']) ?></strong></td>
          <td style="font-size:12px;color:#64748b;white-space:nowrap;">
            <?= $a['event_date'] ? date('M j, Y', strtotime($a['event_date'])) : '—' ?>
          </td>
          <td><span class="badge <?= $bCls ?>"><?= ucfirst($a['status']) ?></span></td>
          <td>
            <div class="cpills">
              <span class="cpill cp-bl" title="Approved participants"><i class="bi bi-person-check"></i> <?= $a['participants'] ?></span>
              <?php if ($a['no_show'] > 0): ?>
              <span class="cpill cp-am" title="No-shows"><i class="bi bi-person-x"></i> <?= $a['no_show'] ?></span>
              <?php endif; ?>
            </div>
            <div style="font-size:10.5px;color:#94a3b8;margin-top:3px;">cap: <?= $a['capacity'] ?></div>
          </td>
          <td>
            <div class="mb">
              <div class="mb-t"><div class="mb-f mf-<?= $aC ?>" style="width:<?= $a['attendance_rate'] ?>%"></div></div>
              <span class="mb-p"><?= $a['attendance_rate'] ?>%</span>
            </div>
          </td>
          <td>
            <div class="mb">
              <div class="mb-t"><div class="mb-f mf-<?= $cC ?>" style="width:<?= $a['completion_rate'] ?>%"></div></div>
              <span class="mb-p"><?= $a['completion_rate'] ?>%</span>
            </div>
          </td>
          <td>
            <div class="mb">
              <div class="mb-t"><div class="mb-f mf-<?= $dC ?>" style="width:<?= $a['dropoff_rate'] ?>%"></div></div>
              <span class="mb-p"><?= $a['dropoff_rate'] ?>%</span>
            </div>
          </td>
          <td>
            <button
              style="background:#4f46e5;color:#fff;border:none;border-radius:8px;
                     padding:6px 10px;cursor:pointer;font-size:13px;transition:background .15s;"
              onmouseover="this.style.background='#4338ca'" onmouseout="this.style.background='#4f46e5'"
              title="View Full Breakdown"
              onclick='openDetail(<?= json_encode($a) ?>)'
            ><i class="bi bi-bar-chart-line"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php else: ?>
  <div class="an-tc">
    <div class="an-empty">
      <i class="bi bi-bar-chart-line"></i>
      <p>No events yet. Create your first event to see analytics here.</p>
    </div>
  </div>
  <?php endif; ?>

</main>
</div>

<!-- Detail Modal -->
<div class="m-ov" id="detailModal">
  <div class="m-box">
    <div class="m-hdr">
      <div>
        <div class="m-title" id="dm-title">—</div>
        <div class="m-sub"   id="dm-sub">—</div>
      </div>
      <button class="m-close" onclick="closeDetail()">&times;</button>
    </div>

    <div class="dkpig">
      <div class="dkpi dk-bl"><div class="dkpi-val" id="dm-participants">—</div><div class="dkpi-lbl">Approved Participants</div></div>
      <div class="dkpi dk-gr"><div class="dkpi-val" id="dm-attended">—</div><div class="dkpi-lbl">Attended (Timed In)</div></div>
      <div class="dkpi dk-in"><div class="dkpi-val" id="dm-completed">—</div><div class="dkpi-lbl">Completed Event</div></div>
      <div class="dkpi dk-am"><div class="dkpi-val" id="dm-no-show">—</div><div class="dkpi-lbl">No-Shows</div></div>
      <div class="dkpi dk-re"><div class="dkpi-val" id="dm-dropped">—</div><div class="dkpi-lbl">Left Early</div></div>
      <div class="dkpi dk-pu"><div class="dkpi-val" id="dm-cap">—</div><div class="dkpi-lbl">Capacity Fill</div></div>
    </div>

    <div class="dbars">
      <div class="db-row">
        <div class="db-lbl"><span>Attendance Rate</span><span id="dm-att-l">—</span></div>
        <div class="db-tr"><div class="db-fi" id="dm-att-b" style="width:0%;background:#22c55e;"></div></div>
      </div>
      <div class="db-row">
        <div class="db-lbl"><span>Completion Rate</span><span id="dm-comp-l">—</span></div>
        <div class="db-tr"><div class="db-fi" id="dm-comp-b" style="width:0%;background:#4f46e5;"></div></div>
      </div>
      <div class="db-row">
        <div class="db-lbl"><span>Drop-off Rate</span><span id="dm-drop-l">—</span></div>
        <div class="db-tr"><div class="db-fi" id="dm-drop-b" style="width:0%;background:#ef4444;"></div></div>
      </div>
      <div class="db-row" style="margin-bottom:0;">
        <div class="db-lbl"><span>Capacity Fill</span><span id="dm-capf-l">—</span></div>
        <div class="db-tr"><div class="db-fi" id="dm-cap-b" style="width:0%;background:#7c3aed;"></div></div>
      </div>
    </div>

    <div class="m-defs">
      <strong>How metrics are calculated:</strong><br>
      <strong>Attendance Rate</strong> = (timed in) ÷ (approved registrations) × 100<br>
      <strong>Completion Rate</strong> = (timed in <em>and</em> timed out) ÷ (timed in) × 100<br>
      <strong>Drop-off Rate</strong>   = (timed in but <em>not</em> timed out) ÷ (timed in) × 100<br>
      <strong>No-Shows</strong>        = approved registrations − students who timed in<br>
      <strong>Capacity Fill</strong>   = approved registrations ÷ event capacity × 100
    </div>
  </div>
</div>

<?php include 'footer.php'; ?>

<script>
Chart.defaults.font.family = "'Poppins', sans-serif";
Chart.defaults.font.size   = 11;
Chart.defaults.color       = '#64748b';

const CL = <?= json_encode(array_values($chart_labels)) ?>;
const CR = <?= json_encode(array_values($chart_registered)) ?>;
const CA = <?= json_encode(array_values($chart_attended)) ?>;
const CC = <?= json_encode(array_values($chart_completed)) ?>;
const SL = <?= json_encode(array_keys($status_counts)) ?>;
const SD = <?= json_encode(array_values($status_counts)) ?>;
const HL = <?= json_encode(array_values($hist_labels)) ?>;
const HA = <?= json_encode(array_values($hist_att)) ?>;
const HC = <?= json_encode(array_values($hist_comp)) ?>;

const SC = { completed:'#16a34a',approved:'#2563eb',ongoing:'#7c3aed',
             pending:'#d97706',draft:'#94a3b8',rejected:'#dc2626' };

if (document.getElementById('barChart')) {
  new Chart(document.getElementById('barChart'), {
    type: 'bar',
    data: {
      labels: CL,
      datasets: [
        { label:'Registered', data:CR, backgroundColor:'#bfdbfe', borderRadius:5 },
        { label:'Attended',   data:CA, backgroundColor:'#4ade80', borderRadius:5 },
        { label:'Completed',  data:CC, backgroundColor:'#4f46e5', borderRadius:5 },
      ]
    },
    options: {
      responsive:true,
      plugins:{ legend:{position:'top'}, tooltip:{mode:'index'} },
      scales:{
        x:{ grid:{display:false}, ticks:{maxRotation:30} },
        y:{ beginAtZero:true, grid:{color:'#f1f5f9'}, ticks:{precision:0} }
      }
    }
  });
}

if (document.getElementById('doughnutChart')) {
  new Chart(document.getElementById('doughnutChart'), {
    type: 'doughnut',
    data: {
      labels: SL.map(s => s.charAt(0).toUpperCase()+s.slice(1)),
      datasets:[{
        data: SD,
        backgroundColor: SL.map(s => SC[s]||'#94a3b8'),
        borderWidth:2, borderColor:'#fff', hoverOffset:4
      }]
    },
    options: {
      responsive:true, cutout:'65%',
      plugins:{ legend:{ position:'bottom', labels:{padding:12,boxWidth:12} } }
    }
  });
}

if (document.getElementById('trendChart') && HL.length >= 2) {
  new Chart(document.getElementById('trendChart'), {
    type:'line',
    data:{
      labels: HL,
      datasets:[
        { label:'Attendance Rate (%)', data:HA, borderColor:'#22c55e',
          backgroundColor:'rgba(34,197,94,.08)', tension:.4, fill:true,
          pointRadius:4, pointBackgroundColor:'#22c55e' },
        { label:'Completion Rate (%)', data:HC, borderColor:'#4f46e5',
          backgroundColor:'rgba(79,70,229,.06)', tension:.4, fill:false,
          pointRadius:4, pointBackgroundColor:'#4f46e5' }
      ]
    },
    options:{
      responsive:true,
      plugins:{ legend:{position:'top'}, tooltip:{mode:'index'} },
      scales:{
        x:{ grid:{display:false} },
        y:{ beginAtZero:true, max:100, grid:{color:'#f1f5f9'},
            ticks:{callback:v=>v+'%'} }
      }
    }
  });
}

function openDetail(a) {
  document.getElementById('dm-title').textContent = a.title;
  document.getElementById('dm-sub').textContent   = a.event_date
    ? new Date(a.event_date+'T00:00:00').toLocaleDateString('en-US',{month:'long',day:'numeric',year:'numeric'})
    : 'Date not set';
  document.getElementById('dm-participants').textContent = a.participants;
  document.getElementById('dm-attended').textContent     = a.attended;
  document.getElementById('dm-completed').textContent    = a.completed;
  document.getElementById('dm-no-show').textContent      = a.no_show;
  document.getElementById('dm-dropped').textContent      = a.dropped_off;
  var cp = a.capacity>0 ? Math.min(100,Math.round(a.participants/a.capacity*100)) : 0;
  document.getElementById('dm-cap').textContent    = cp+'%';
  document.getElementById('dm-att-l').textContent  = a.attendance_rate+'%';
  document.getElementById('dm-comp-l').textContent = a.completion_rate+'%';
  document.getElementById('dm-drop-l').textContent = a.dropoff_rate+'%';
  document.getElementById('dm-capf-l').textContent = cp+'% ('+a.participants+' / '+a.capacity+')';
  setTimeout(function(){
    document.getElementById('dm-att-b').style.width  = a.attendance_rate+'%';
    document.getElementById('dm-comp-b').style.width = a.completion_rate+'%';
    document.getElementById('dm-drop-b').style.width = a.dropoff_rate+'%';
    document.getElementById('dm-cap-b').style.width  = cp+'%';
  }, 60);
  document.getElementById('detailModal').classList.add('open');
}
function closeDetail() {
  document.getElementById('detailModal').classList.remove('open');
  ['dm-att-b','dm-comp-b','dm-drop-b','dm-cap-b'].forEach(id => {
    document.getElementById(id).style.width = '0%';
  });
}
document.getElementById('detailModal').addEventListener('click', e => { if(e.target===this||e.target.classList.contains('m-ov')) closeDetail(); });
document.querySelector('.m-ov').addEventListener('click', function(e) { if(e.target===this) closeDetail(); });

function updateRowCount() {
  var v = document.querySelectorAll('#analyticsTable tbody tr:not([style*="none"])').length;
  var t = document.querySelectorAll('#analyticsTable tbody tr').length;
  document.getElementById('rowCount').textContent = v===t ? t+' events' : v+' of '+t+' events';
}

function filterTable() {
  var q = document.getElementById('searchInput').value.toLowerCase();
  var s = document.getElementById('statusFilter').value;
  document.querySelectorAll('#analyticsTable tbody tr').forEach(function(tr){
    var ok = (!q||tr.dataset.title.includes(q)) && (!s||tr.dataset.status===s);
    tr.style.display = ok ? '' : 'none';
  });
  updateRowCount();
}

function sortTable() {
  var val = document.getElementById('sortSelect').value;
  var tbody = document.querySelector('#analyticsTable tbody');
  if (!tbody||!val) return;
  var rows = Array.from(tbody.querySelectorAll('tr'));
  rows.sort(function(a,b){
    switch(val){
      case 'att_desc':          return parseFloat(b.dataset.att)-parseFloat(a.dataset.att);
      case 'att_asc':           return parseFloat(a.dataset.att)-parseFloat(b.dataset.att);
      case 'comp_desc':         return parseFloat(b.dataset.comp)-parseFloat(a.dataset.comp);
      case 'drop_desc':         return parseFloat(b.dataset.drop)-parseFloat(a.dataset.drop);
      case 'participants_desc': return parseInt(b.dataset.participants)-parseInt(a.dataset.participants);
      case 'date_desc':         return (b.dataset.date||'').localeCompare(a.dataset.date||'');
      case 'date_asc':          return (a.dataset.date||'').localeCompare(b.dataset.date||'');
      default: return 0;
    }
  });
  rows.forEach(tr => tbody.appendChild(tr));
}

updateRowCount();
</script>
</body>
</html>
