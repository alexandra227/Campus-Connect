<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('officer');

$officer_id    = (int)$_SESSION['user_id'];
$active_page = 'registrations';
$page_title  = 'Registrations';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Fetch staff's org
try {
    $stmt = $pdo->prepare("
        SELECT u.org_id, u.department_id, o.name AS org_name, o.acronym
        FROM users u LEFT JOIN organizations o ON u.org_id = o.id
        WHERE u.id = ?
    ");
    $stmt->execute([$officer_id]);
    $staffInfo = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $staffInfo = null; }

$org_id = (int)($staffInfo['org_id'] ?? 0);

// Selected event filter
$selected_event = (int)($_GET['event_id'] ?? 0);

// Events for this org (for dropdown filter)
$orgEvents = [];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT id, title, event_date, status
            FROM events WHERE org_id = ? AND status != 'deleted'
            ORDER BY event_date DESC
        ");
        $stmt->execute([$org_id]);
        $orgEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $orgEvents = []; }
}

// Registrations query
$registrations = [];
if ($org_id) {
    try {
        $where = "WHERE e.org_id = ? AND e.status != 'deleted'";
        $params = [$org_id];
        if ($selected_event) {
            $where  .= " AND e.id = ?";
            $params[] = $selected_event;
        }
        $stmt = $pdo->prepare("
            SELECT r.id AS reg_id, r.registered_at, r.approval_status,
                   u.id AS user_id, u.full_name, u.email, u.student_id, u.year_level,
                   d.code AS dept_code, d.name AS dept_name,
                   e.id AS event_id, e.title AS event_title, e.event_date, e.status AS event_status,
                   a.time_in, a.time_out
            FROM registrations r
            JOIN users  u ON r.user_id  = u.id
            JOIN events e ON r.event_id = e.id
            LEFT JOIN departments d ON u.department_id = d.id
            LEFT JOIN attendance  a ON a.event_id = r.event_id AND a.user_id = r.user_id
            $where
            ORDER BY e.event_date DESC, u.full_name ASC
        ");
        $stmt->execute($params);
        $registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $registrations = []; }
}

// Group by event for summary
$byEvent = [];
foreach ($registrations as $r) {
    $byEvent[$r['event_id']]['title']  = $r['event_title'];
    $byEvent[$r['event_id']]['count']  = ($byEvent[$r['event_id']]['count'] ?? 0) + 1;
    $byEvent[$r['event_id']]['date']   = $r['event_date'];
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
    .alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px;margin-bottom:16px; }
    .alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
    .alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
    .toolbar { display:flex;gap:10px;align-items:center;padding:16px 20px;border-bottom:1px solid var(--border);background:#fafafa;flex-wrap:wrap; }
    .search-wrap { position:relative;flex:1;min-width:200px; }
    .search-wrap i { position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted);font-size:15px;pointer-events:none; }
    .search-wrap input { width:100%;padding:9px 12px 9px 36px;border:1px solid var(--border);border-radius:9px;font-size:13px;outline:none;color:var(--text-primary);background:#fff;transition:all .2s; }
    .search-wrap input:focus { border-color:var(--red);box-shadow:0 0 0 3px var(--red-light); }
    .filter-select { border:1px solid var(--border);border-radius:9px;padding:9px 14px;font-size:13px;font-weight:500;background:#fff;cursor:pointer;color:var(--text-primary);outline:none;transition:all .2s; }
    .filter-select:focus { border-color:var(--red);box-shadow:0 0 0 3px var(--red-light); }
    .btn-export { display:inline-flex;align-items:center;gap:6px;padding:9px 16px;background:linear-gradient(135deg,#059669,#10b981);color:#fff;border:none;border-radius:9px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;box-shadow:0 2px 8px rgba(5,150,105,.2);transition:all .2s; }
    .btn-export:hover { transform:translateY(-1px);box-shadow:0 4px 14px rgba(5,150,105,.3); }
    .btn-clear-filter { display:inline-flex;align-items:center;gap:6px;padding:7px 14px;background:#fff;color:var(--red);border:1.5px solid var(--red);border-radius:9px;font-size:12px;font-weight:600;cursor:pointer;text-decoration:none;transition:all .2s; }
    .btn-clear-filter:hover { background:var(--red);color:#fff; }
    .event-summary-card { text-decoration:none;display:block; }
    .event-summary-card .card-inner { background:#fff;border:1.5px solid var(--border);border-radius:12px;padding:18px;transition:all .2s;box-shadow:0 1px 4px rgba(0,0,0,.04); }
    .event-summary-card:hover .card-inner { border-color:var(--red);box-shadow:0 4px 16px rgba(217,22,54,.1);transform:translateY(-2px); }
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
      <div class="page-title">Registrations</div>
      <div class="page-sub">
        <?= htmlspecialchars($staffInfo['org_name'] ?? 'Your org') ?> · <?= count($registrations) ?> registered student<?= count($registrations) !== 1 ? 's' : '' ?>
      </div>
    </div>
    <?php if (!empty($registrations)): ?>
    <a href="actions/export_registrations_csv.php?org_id=<?= $org_id ?><?= $selected_event ? '&event_id='.$selected_event : '' ?>" class="btn-export">
      <i class="bi bi-download"></i> Export CSV
    </a>
    <?php endif; ?>
  </div>

  <?php if (!$org_id): ?>
  <div style="padding:60px;text-align:center;background:#fff;border-radius:14px;border:1px solid var(--border);">
    <i class="bi bi-building" style="font-size:40px;color:var(--text-muted);opacity:.3;display:block;margin-bottom:12px;"></i>
    <p style="font-size:14px;font-weight:500;">Not linked to any organization.</p>
  </div>

  <?php else: ?>

  <!-- ── TOP: Event filter dropdown ── -->
  <div style="background:#fff;border:1px solid var(--border);border-radius:12px;padding:18px 20px;margin-bottom:20px;display:flex;align-items:center;gap:14px;flex-wrap:wrap;box-shadow:0 1px 4px rgba(0,0,0,.04);">
    <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
      <span style="width:34px;height:34px;border-radius:9px;background:rgba(217,22,54,.08);display:flex;align-items:center;justify-content:center;">
        <i class="bi bi-funnel-fill" style="color:var(--red);font-size:15px;"></i>
      </span>
      <span style="font-size:13px;font-weight:600;color:var(--text-primary);">Filter by Event</span>
    </div>
    <form method="GET" action="registrations.php" style="display:flex;align-items:center;gap:10px;flex:1;min-width:260px;">
      <select name="event_id" id="topEventFilter"
        onchange="this.form.submit()"
        style="flex:1;border:1.5px solid var(--border);border-radius:9px;padding:9px 14px;font-size:13px;font-weight:500;background:#fff;cursor:pointer;color:var(--text-primary);outline:none;transition:all .2s;min-width:220px;"
        onfocus="this.style.borderColor='var(--red)';this.style.boxShadow='0 0 0 3px var(--red-light)'"
        onblur="this.style.borderColor='var(--border)';this.style.boxShadow='none'">
        <option value="">— All Events —</option>
        <?php foreach ($orgEvents as $oe): ?>
        <option value="<?= $oe['id'] ?>" <?= $selected_event == $oe['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($oe['title']) ?>
          (<?= (new DateTime($oe['event_date']))->format('M d, Y') ?>)
        </option>
        <?php endforeach; ?>
      </select>
      <?php if ($selected_event): ?>
      <a href="registrations.php" class="btn-clear-filter" title="Show all events">
        <i class="bi bi-x-circle"></i> Clear
      </a>
      <?php endif; ?>
    </form>
    <?php if ($selected_event && isset($byEvent[$selected_event])): ?>
    <div style="display:flex;align-items:center;gap:8px;background:rgba(217,22,54,.05);border:1px solid rgba(217,22,54,.15);border-radius:9px;padding:8px 14px;flex-shrink:0;">
      <span style="font-size:22px;font-weight:800;color:var(--red);line-height:1;"><?= $byEvent[$selected_event]['count'] ?></span>
      <span style="font-size:12px;color:var(--text-muted);font-weight:500;">registered</span>
    </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <h4><i class="bi bi-people" style="color:var(--red);"></i>&nbsp;
        <?= $selected_event ? htmlspecialchars($byEvent[$selected_event]['title'] ?? 'Event') . ' — Registrations' : 'All Registrations' ?>
      </h4>
      <span style="font-size:12px;color:var(--text-muted);"><?= count($registrations) ?> student<?= count($registrations) !== 1 ? 's' : '' ?></span>
    </div>

    <?php if (!empty($registrations)): ?>
    <div class="toolbar">
      <div class="search-wrap">
        <i class="bi bi-search"></i>
        <input type="text" id="searchInput" placeholder="Search by name, email, student ID…" oninput="filterTable()">
      </div>
      <select class="filter-select" id="attendFilter" onchange="filterTable()">
        <option value="">All Attendance</option>
        <option value="attended">Attended</option>
        <option value="absent">Absent</option>
      </select>
    </div>
    <?php endif; ?>

    <?php if (empty($registrations)): ?>
    <div style="padding:48px;text-align:center;color:var(--text-muted);">
      <i class="bi bi-people" style="font-size:36px;display:block;margin-bottom:10px;opacity:.3;"></i>
      <p style="font-size:14px;font-weight:500;">No registrations yet.</p>
    </div>
    <?php else: ?>
    <div style="overflow-x:auto;">
      <table class="data-table" id="regTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Student</th>
            <th>Dept</th>
            <?php if (!$selected_event): ?><th>Event</th><?php endif; ?>
            <th>Registered</th>
            <th>Attendance</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($registrations as $i => $r): ?>
          <tr data-name="<?= strtolower(htmlspecialchars($r['full_name'].' '.$r['email'].' '.($r['student_id']??''))) ?>"
              data-event="<?= $r['event_id'] ?>"
              data-attend="<?= $r['time_in'] ? 'attended' : 'absent' ?>">
            <td style="color:var(--text-muted);font-size:12px;"><?= $i+1 ?></td>
            <td>
              <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($r['full_name']) ?></div>
              <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['email']) ?></div>
              <?php if ($r['student_id']): ?>
              <div style="font-size:10px;color:var(--text-muted);"><?= htmlspecialchars($r['student_id']) ?></div>
              <?php endif; ?>
            </td>
            <td style="font-size:12px;"><?= htmlspecialchars($r['dept_code'] ?? '—') ?></td>
            <?php if (!$selected_event): ?>
            <td>
              <div style="font-size:12px;font-weight:500;"><?= htmlspecialchars($r['event_title']) ?></div>
              <div style="font-size:11px;color:var(--text-muted);"><?= (new DateTime($r['event_date']))->format('M d, Y') ?></div>
            </td>
            <?php endif; ?>
            <td style="font-size:12px;color:var(--text-muted);"><?= (new DateTime($r['registered_at']))->format('M d, Y g:i A') ?></td>
            <td>
              <?php if ($r['time_in']): ?>
                <div style="font-size:11px;font-weight:600;color:#059669;"><i class="bi bi-check-circle-fill"></i> Attended</div>
                <div style="font-size:10px;color:var(--text-muted);">In: <?= (new DateTime($r['time_in']))->format('g:i A') ?><?= $r['time_out'] ? ' · Out: '.(new DateTime($r['time_out']))->format('g:i A') : '' ?></div>
              <?php else: ?>
                <span style="font-size:11px;color:#9ca3af;"><i class="bi bi-dash-circle"></i> Not yet</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</main>
</div>
<script>
function filterTable() {
  const q         = (document.getElementById('searchInput')?.value || '').toLowerCase();
  const attFilter = (document.getElementById('attendFilter')?.value || '');
  document.querySelectorAll('#regTable tbody tr').forEach(row => {
    const matchQ  = row.dataset.name.includes(q);
    const matchAt = !attFilter || row.dataset.attend === attFilter;
    row.style.display = matchQ && matchAt ? '' : 'none';
  });
}
</script>
<?php include 'footer.php'; ?>
</body>
</html>
