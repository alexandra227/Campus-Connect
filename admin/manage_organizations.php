<?php
/**
 * admin/manage_organizations.php
 * Filter bar instead of sidebar panel — professional redesign
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_once '../audit_helper.php';
require_login('admin');

$active_page = 'manage_organizations';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

try {
    $departments = $pdo->query("
        SELECT d.*, COUNT(DISTINCT o.id) AS org_count
        FROM departments d
        LEFT JOIN organizations o ON o.department_id = d.id AND o.status = 'approved'
        GROUP BY d.id ORDER BY d.name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $departments = []; }

try {
    $allOrganizations = $pdo->query("
        SELECT o.*, d.name AS dept_name, d.code AS dept_code,
               u.full_name AS requested_by_name, u2.full_name AS approved_by_name,
               (SELECT COUNT(*) FROM events e WHERE e.org_id = o.id AND e.status != 'deleted') AS total_events,
               (SELECT COUNT(*) FROM events e WHERE e.org_id = o.id AND e.status = 'approved') AS approved_events,
               (SELECT COUNT(*) FROM events e WHERE e.org_id = o.id AND e.status IN ('ongoing','completed')) AS past_events,
               (SELECT COUNT(*) FROM event_requests er WHERE er.org_id = o.id AND er.admin_status = 'pending') AS pending_requests
        FROM organizations o
        LEFT JOIN departments d ON o.department_id = d.id
        LEFT JOIN users u  ON o.requested_by = u.id
        LEFT JOIN users u2 ON o.approved_by  = u2.id
        WHERE o.status = 'approved'
        ORDER BY d.name ASC, o.name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $allOrganizations = []; }

try {
    $allEvents = $pdo->query("
        SELECT e.*, o.name AS org_name, o.id AS org_id_ref, d.name AS dept_name
        FROM events e
        LEFT JOIN organizations o ON e.org_id = o.id
        LEFT JOIN departments   d ON e.department_id = d.id
        WHERE e.status != 'deleted' ORDER BY e.event_date DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $allEvents = []; }

$eventsByOrg = [];
foreach ($allEvents as $ev) $eventsByOrg[$ev['org_id_ref']][] = $ev;

// Fetch officers assigned to organizations
try {
    $allOfficers = $pdo->query("
        SELECT u.id, u.full_name, u.email, u.username, u.status, u.org_id
        FROM users u
        WHERE u.role = 'officer' AND u.org_id IS NOT NULL
        ORDER BY u.full_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $allOfficers = []; }

$officersByOrg = [];
foreach ($allOfficers as $off) $officersByOrg[$off['org_id']][] = $off;

// Which departments have active organizers? (needed to enforce assign rule)
try {
    $deptsWithOrganizer = $pdo->query("
        SELECT DISTINCT department_id FROM dept_organizer_map WHERE is_active = 1
    ")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) { $deptsWithOrganizer = []; }
$jsDeptsWithOrganizer = json_encode(array_map('intval', $deptsWithOrganizer));

$totalOrgs     = count($allOrganizations);
$totalEvents   = count($allEvents);
$totalApproved = array_sum(array_column($allOrganizations, 'approved_events'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Organizations – Admin – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
  <style>
    .stats-row { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:24px; }
    @media(max-width:900px){.stats-row{grid-template-columns:repeat(2,1fr);}}
    @media(max-width:520px){.stats-row{grid-template-columns:1fr;}}
    .stat-card { background:#fff; border:1px solid var(--border); border-radius:14px; padding:18px 20px; display:flex; align-items:center; gap:14px; box-shadow:var(--shadow-sm); }
    .stat-icon { width:46px;height:46px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:21px;flex-shrink:0; }
    .stat-val { font-size:26px;font-weight:800;color:var(--text-primary);line-height:1; }
    .stat-label { font-size:11px;font-weight:600;color:var(--text-muted);margin-top:3px;text-transform:uppercase;letter-spacing:.04em; }

    .filter-bar { background:#fff;border:1px solid var(--border);border-radius:14px;padding:14px 18px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-bottom:20px;box-shadow:var(--shadow-sm); }
    .filter-divider { width:1px;height:28px;background:var(--border);flex-shrink:0; }
    .search-wrap { position:relative;flex:1;min-width:200px; }
    .search-wrap i { position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--text-muted);font-size:14px; }
    .search-wrap input { width:100%;padding:8px 12px 8px 34px;border:1px solid var(--border);border-radius:9px;font-size:13px;outline:none;background:#f9fafb;transition:border-color .15s,background .15s; }
    .search-wrap input:focus { border-color:var(--red);background:#fff; }
    .fsel { padding:8px 12px;border:1px solid var(--border);border-radius:9px;font-size:13px;background:#f9fafb;color:var(--text-primary);outline:none;cursor:pointer; }
    .fsel:focus { border-color:var(--red); }
    .clear-btn { padding:8px 14px;background:#f3f4f6;border:1px solid var(--border);border-radius:9px;font-size:12px;font-weight:600;cursor:pointer;color:var(--text-secondary); }
    .clear-btn:hover { background:#e5e7eb; }

    .results-meta { font-size:12px;color:var(--text-muted);margin-bottom:14px;font-weight:500; }

    .org-grid { display:grid;grid-template-columns:repeat(auto-fill,minmax(295px,1fr));gap:18px; }
    .org-card { background:#fff;border:1px solid var(--border);border-radius:16px;overflow:hidden;box-shadow:var(--shadow-sm);cursor:pointer;transition:box-shadow .18s,transform .18s,border-color .18s; }
    .org-card:hover { box-shadow:var(--shadow-md);transform:translateY(-3px);border-color:#fca5a5; }
    .org-card-banner { height:88px;background:linear-gradient(135deg,#1e293b,#374151);display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden; }
    .org-card-banner img { width:100%;height:100%;object-fit:cover;opacity:.75; }
    .org-card-banner-icon { font-size:34px;color:rgba(255,255,255,.3); }
    .org-card-body { padding:16px; }
    .org-card-name { font-size:14px;font-weight:700;color:var(--text-primary);margin-bottom:2px; }
    .org-card-acronym { font-size:11px;font-weight:700;color:var(--red);margin-bottom:5px; }
    .org-card-dept { display:flex;align-items:center;gap:5px;font-size:11px;color:var(--text-muted);margin-bottom:10px; }
    .org-card-type { display:inline-block;font-size:10px;font-weight:700;padding:2px 9px;border-radius:20px;background:#f3f4f6;color:var(--text-secondary);text-transform:capitalize;margin-bottom:12px; }
    .org-card-stats { display:flex;gap:7px;flex-wrap:wrap; }
    .sp { font-size:11px;font-weight:600;padding:3px 9px;border-radius:20px;display:flex;align-items:center;gap:4px; }
    .sp-blue{background:#eff6ff;color:#1d4ed8;} .sp-green{background:#f0fdf4;color:#15803d;} .sp-orange{background:#fff7ed;color:#c2410c;} .sp-purple{background:#faf5ff;color:#7c3aed;}

    /* Add Officer button on card */
    .org-card-footer {
      padding: 0 16px 14px; display: flex;
    }
    .btn-add-staff {
      display: inline-flex; align-items: center; gap: 6px;
      padding: 7px 14px; border-radius: 8px; font-size: 11.5px; font-weight: 600;
      font-family: inherit; cursor: pointer;
      border: 1.5px solid var(--red); background: #fff; color: var(--red);
      transition: all .18s ease; text-decoration: none;
    }
    .btn-add-staff:hover {
      background: var(--red); color: #fff;
      box-shadow: 0 3px 10px rgba(192,39,45,0.25);
      transform: translateY(-1px);
    }
    .btn-add-staff i { font-size: 13px; }

    /* Officer cards in modal */
    .officer-card {
      display: flex; align-items: center; gap: 14px;
      padding: 14px 16px; border: 1px solid var(--border);
      border-radius: 12px; background: #fafbfc;
      transition: all .15s;
    }
    .officer-card:hover { background: #f3f4f6; border-color: #d1d5db; }
    .officer-card + .officer-card { margin-top: 10px; }
    .officer-avatar {
      width: 42px; height: 42px; border-radius: 50%;
      background: linear-gradient(135deg, var(--red), #e11d48);
      color: #fff; display: flex; align-items: center; justify-content: center;
      font-size: 16px; font-weight: 700; flex-shrink: 0;
      box-shadow: 0 2px 8px rgba(192,39,45,0.25);
    }
    .officer-info { flex: 1; min-width: 0; }
    .officer-name { font-size: 13.5px; font-weight: 700; color: var(--text-primary); }
    .officer-email { font-size: 11.5px; color: var(--text-muted); margin-top: 2px; }
    .officer-username { font-size: 10.5px; color: var(--text-muted); margin-top: 1px; font-family: monospace; }
    .officer-status {
      font-size: 10px; font-weight: 700; padding: 3px 10px;
      border-radius: 20px; white-space: nowrap; flex-shrink: 0;
    }
    .officer-status.active { background: #f0fdf4; color: #15803d; }
    .officer-status.suspended { background: #fef2f2; color: #dc2626; }
    .btn-remove-officer {
      padding: 5px 10px; border-radius: 7px; border: 1.5px solid #fca5a5;
      background: #fff; color: #dc2626; font-size: 10.5px; font-weight: 600;
      cursor: pointer; font-family: inherit; display: inline-flex; align-items: center;
      gap: 4px; transition: all .15s; white-space: nowrap; flex-shrink: 0;
    }
    .btn-remove-officer:hover { background: #fef2f2; border-color: #dc2626; }

    /* Assign officer button & form */
    .assign-officer-bar {
      display: flex; align-items: center; gap: 12px; margin-bottom: 16px;
      padding: 14px 16px; background: #f9fafb; border: 1px solid var(--border);
      border-radius: 12px; flex-wrap: wrap;
    }
    .btn-assign-officer {
      display: inline-flex; align-items: center; gap: 7px;
      padding: 9px 18px; border-radius: 10px; font-size: 13px; font-weight: 600;
      font-family: inherit; cursor: pointer; border: 1.5px solid var(--red);
      background: var(--red); color: #fff;
      transition: all .2s ease; text-decoration: none;
    }
    .btn-assign-officer:hover { background: var(--red-dark); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(192,39,45,0.3); }
    .btn-assign-officer:disabled { opacity: .45; cursor: not-allowed; transform: none; box-shadow: none; }
    .no-organizer-warning {
      display: flex; align-items: center; gap: 8px;
      padding: 10px 14px; background: #fff7ed; border: 1px solid #fed7aa;
      border-radius: 10px; font-size: 12px; color: #92400e; font-weight: 500;
      line-height: 1.4;
    }
    .no-organizer-warning i { font-size: 16px; flex-shrink: 0; color: #f59e0b; }
    .assign-form {
      display: none; padding: 18px 20px; background: #fff;
      border: 1.5px solid var(--border); border-radius: 14px;
      margin-bottom: 16px; animation: slideUp .2s ease;
    }
    .assign-form.open { display: block; }
    .assign-form-title {
      font-size: 14px; font-weight: 700; color: var(--text-primary);
      margin-bottom: 14px; display: flex; align-items: center; gap: 8px;
    }
    .assign-form-title i { color: var(--red); }
    .assign-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    @media(max-width:600px){ .assign-form-grid { grid-template-columns: 1fr; } }
    .af-field label {
      font-size: 10px; font-weight: 700; color: var(--text-muted);
      display: block; margin-bottom: 4px; text-transform: uppercase; letter-spacing: .05em;
    }
    .af-field input {
      width: 100%; padding: 9px 12px; border: 1.5px solid var(--border);
      border-radius: 8px; font-size: 13px; outline: none; font-family: inherit;
      transition: border-color .15s;
    }
    .af-field input:focus { border-color: var(--red); }
    .assign-form-actions { display: flex; gap: 10px; margin-top: 16px; }
    .btn-create-officer {
      padding: 10px 22px; border-radius: 9px; background: var(--red); color: #fff;
      border: none; font-size: 13px; font-weight: 600; cursor: pointer;
      font-family: inherit; display: inline-flex; align-items: center; gap: 6px;
      transition: background .15s;
    }
    .btn-create-officer:hover { background: var(--red-dark); }
    .btn-cancel-assign {
      padding: 10px 18px; border-radius: 9px; border: 1.5px solid var(--border);
      background: none; color: var(--text-secondary); font-size: 13px; font-weight: 500;
      cursor: pointer; font-family: inherit; transition: all .15s;
    }
    .btn-cancel-assign:hover { border-color: var(--red); color: var(--red); }

    .empty-state { padding:64px 0;text-align:center;color:var(--text-muted); }
    .empty-state i { font-size:44px;opacity:.25;display:block;margin-bottom:12px; }
    .empty-state p { font-size:13px;font-weight:500; }

    .org-detail-overlay { position:fixed;inset:0;background:rgba(0,0,0,.52);z-index:9000;display:none;align-items:flex-start;justify-content:center;padding:40px 16px;overflow-y:auto; }
    .org-detail-overlay.active { display:flex; }
    .org-detail-modal { background:#fff;border-radius:20px;width:100%;max-width:880px;box-shadow:0 25px 60px rgba(0,0,0,.25);position:relative;animation:slideUp .2s ease; }
    @keyframes slideUp { from{transform:translateY(28px);opacity:0} to{transform:none;opacity:1} }
    .org-detail-header { padding:24px 28px 18px;border-bottom:1px solid var(--border);display:flex;align-items:flex-start;gap:16px; }
    .org-detail-banner { width:72px;height:72px;border-radius:14px;overflow:hidden;background:linear-gradient(135deg,#1e293b,#374151);display:flex;align-items:center;justify-content:center;flex-shrink:0; }
    .org-detail-banner img { width:100%;height:100%;object-fit:cover; }
    .org-detail-banner i { font-size:30px;color:rgba(255,255,255,.4); }
    .org-detail-close { position:absolute;top:16px;right:16px;background:#f3f4f6;border:none;font-size:18px;cursor:pointer;color:var(--text-muted);width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;transition:background .13s; }
    .org-detail-close:hover { background:#e5e7eb;color:var(--text-primary); }
    .org-detail-body { padding:22px 28px 30px; }
    .modal-tabs { display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:20px; }
    .modal-tab-btn { background:none;border:none;padding:9px 18px;font-size:13px;font-weight:600;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;transition:.13s; }
    .modal-tab-btn.active { color:var(--red);border-bottom-color:var(--red); }
    .modal-tab-panel { display:none; }
    .modal-tab-panel.active { display:block; }
    .event-row { display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid #f3f4f6; }
    .event-row:last-child { border-bottom:none; }
    .event-date-badge { width:48px;height:48px;border-radius:11px;background:#f3f4f6;display:flex;flex-direction:column;align-items:center;justify-content:center;flex-shrink:0;font-size:10px;font-weight:700;color:var(--text-secondary);line-height:1.1; }
    .event-date-badge .day { font-size:19px;color:var(--text-primary);line-height:1; }
    .event-info { flex:1;min-width:0; }
    .event-title-text { font-size:13px;font-weight:600;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
    .event-meta { font-size:11px;color:var(--text-muted);margin-top:2px;display:flex;gap:8px;flex-wrap:wrap; }
    .status-badge { font-size:10px;font-weight:700;padding:3px 9px;border-radius:20px;white-space:nowrap; }
    .status-approved{background:#f0fdf4;color:#15803d;} .status-pending{background:#fff7ed;color:#c2410c;} .status-draft{background:#f3f4f6;color:var(--text-muted);} .status-rejected{background:#fef2f2;color:#dc2626;} .status-ongoing{background:#eff6ff;color:#1d4ed8;} .status-completed{background:#faf5ff;color:#7c3aed;}
    .info-grid { display:grid;grid-template-columns:1fr 1fr;gap:12px 20px;margin-bottom:20px; }
    .info-item label { font-size:10px;font-weight:700;color:var(--text-muted);display:block;margin-bottom:3px;text-transform:uppercase;letter-spacing:.05em; }
    .info-item span { font-size:13px;font-weight:500;color:var(--text-primary); }
    @media(max-width:600px){.info-grid{grid-template-columns:1fr;}}
  </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>
<main class="main">

  <?php if ($flash): ?>
  <div class="alert alert-<?= $flash['type']==='success'?'success':'error' ?>" style="margin-bottom:20px;">
    <i class="bi bi-<?= $flash['type']==='success'?'check-circle':'exclamation-circle' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <div class="page-title">Manage Organizations</div>
      <div class="page-sub">Browse and filter organizations by department, type, or name</div>
    </div>
  </div>

  <!-- Stats -->
  <div class="stats-row">
    <div class="stat-card">
      <div class="stat-icon" style="background:#eff6ff;"><i class="bi bi-building" style="color:#1d4ed8;"></i></div>
      <div><div class="stat-val"><?= count($departments) ?></div><div class="stat-label">Departments</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#fef2f2;"><i class="bi bi-people-fill" style="color:var(--red);"></i></div>
      <div><div class="stat-val"><?= $totalOrgs ?></div><div class="stat-label">Active Organizations</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#fff7ed;"><i class="bi bi-calendar-event" style="color:#c2410c;"></i></div>
      <div><div class="stat-val"><?= $totalEvents ?></div><div class="stat-label">Total Events</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#f0fdf4;"><i class="bi bi-check-circle-fill" style="color:#15803d;"></i></div>
      <div><div class="stat-val"><?= $totalApproved ?></div><div class="stat-label">Approved Events</div></div>
    </div>
  </div>

  <!-- Filter bar (Department · All Types · Sort By · Search) -->
  <div class="filter-bar">
    <span style="font-size:12px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;white-space:nowrap;"><i class="bi bi-funnel-fill" style="color:var(--red);"></i> Filter</span>
    <div class="filter-divider"></div>

    <!-- Department dropdown — FIRST filter -->
    <div style="display:flex;flex-direction:column;gap:3px;">
      <label style="font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">Department</label>
      <select id="orgDeptFilter" class="fsel" onchange="applyFilters()">
        <option value="">All Departments</option>
        <?php foreach ($departments as $dept): ?>
        <option value="<?= $dept['id'] ?>"><?= htmlspecialchars($dept['code']) ?> — <?= htmlspecialchars($dept['name']) ?> (<?= $dept['org_count'] ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="filter-divider"></div>

    <!-- Type filter -->
    <div style="display:flex;flex-direction:column;gap:3px;">
      <label style="font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">Type</label>
      <select id="orgTypeFilter" class="fsel" onchange="applyFilters()">
        <option value="">All Types</option>
        <option value="academic">Academic</option>
        <option value="religious">Religious</option>
        <option value="cultural">Cultural</option>
        <option value="sports">Sports</option>
        <option value="civic">Civic</option>
        <option value="student_gov">Student Gov</option>
      </select>
    </div>

    <div class="filter-divider"></div>

    <!-- Sort -->
    <div style="display:flex;flex-direction:column;gap:3px;">
      <label style="font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">Sort By</label>
      <select id="orgSortFilter" class="fsel" onchange="applyFilters()">
        <option value="name">Name A–Z</option>
        <option value="events_desc">Most Events</option>
        <option value="approved_desc">Most Approved</option>
      </select>
    </div>

    <div class="filter-divider"></div>

    <!-- Search -->
    <div style="display:flex;flex-direction:column;gap:3px;flex:1;min-width:180px;">
      <label style="font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;">Search</label>
      <div class="search-wrap">
        <i class="bi bi-search"></i>
        <input type="text" id="orgSearchInput" placeholder="Name or acronym…" oninput="applyFilters()">
      </div>
    </div>

    <button class="clear-btn" onclick="clearFilters()" style="align-self:flex-end;"><i class="bi bi-x-circle"></i> Clear</button>
  </div>

  <div class="results-meta" id="resultsMeta">Showing <?= $totalOrgs ?> organizations</div>

  <!-- Org Grid -->
  <div class="org-grid" id="orgGrid">
    <?php foreach ($allOrganizations as $org):
      $events  = $eventsByOrg[$org['id']] ?? [];
      $officers = $officersByOrg[$org['id']] ?? [];
      $evJson  = htmlspecialchars(json_encode($events), ENT_QUOTES);
      $orgJson = htmlspecialchars(json_encode($org), ENT_QUOTES);
      $offJson = htmlspecialchars(json_encode($officers), ENT_QUOTES);
      $typeLabel = str_replace('_',' ', $org['type'] ?? 'academic');
    ?>
    <div class="org-card"
         data-dept="<?= $org['department_id'] ?? 0 ?>"
         data-type="<?= htmlspecialchars($org['type'] ?? '') ?>"
         data-name="<?= htmlspecialchars(strtolower($org['name'].' '.($org['acronym']??''))) ?>"
         data-events="<?= (int)$org['total_events'] ?>"
         data-approved="<?= (int)$org['approved_events'] ?>"
         onclick="openOrgDetail(<?= $orgJson ?>, <?= $evJson ?>, <?= $offJson ?>)">
      <div class="org-card-banner">
        <?php if ($org['banner_path']): ?>
          <img src="../<?= htmlspecialchars($org['banner_path']) ?>" alt="">
        <?php else: ?>
          <i class="bi bi-people-fill org-card-banner-icon"></i>
        <?php endif; ?>
      </div>
      <div class="org-card-body">
        <div class="org-card-name"><?= htmlspecialchars($org['name']) ?></div>
        <?php if ($org['acronym']): ?><div class="org-card-acronym"><?= htmlspecialchars($org['acronym']) ?></div><?php endif; ?>
        <div class="org-card-dept">
          <i class="bi bi-building" style="font-size:10px;"></i>
          <?= htmlspecialchars($org['dept_name'] ?? 'University-wide') ?>
          <?php if ($org['dept_code']): ?>
          <span style="background:#f3f4f6;border-radius:4px;padding:0 5px;font-size:10px;font-weight:700;"><?= htmlspecialchars($org['dept_code']) ?></span>
          <?php endif; ?>
        </div>
        <div class="org-card-type"><?= htmlspecialchars(ucwords($typeLabel)) ?></div>
        <div class="org-card-stats">
          <span class="sp sp-blue"><i class="bi bi-calendar3"></i> <?= $org['total_events'] ?> events</span>
          <span class="sp sp-green"><i class="bi bi-check2-circle"></i> <?= $org['approved_events'] ?> approved</span>
          <?php if ($org['pending_requests'] > 0): ?>
          <span class="sp sp-orange"><i class="bi bi-hourglass-split"></i> <?= $org['pending_requests'] ?> pending</span>
          <?php endif; ?>
          <span class="sp sp-purple"><i class="bi bi-person-badge"></i> <?= count($officers) ?> officer<?= count($officers) !== 1 ? 's' : '' ?></span>
        </div>
      </div>
      <div class="org-card-footer">
        <button class="btn-add-staff" onclick="event.stopPropagation(); openOrgAddOfficer(<?= $orgJson ?>, <?= $evJson ?>, <?= $offJson ?>)" title="Add officer to this organization">
          <i class="bi bi-person-plus-fill"></i> Add Officer
        </button>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <div id="noOrgResults" style="display:none;">
    <div class="empty-state"><i class="bi bi-search"></i><p>No organizations match your filters.</p></div>
  </div>

</main>
</div>

<!-- DETAIL MODAL -->
<div class="org-detail-overlay" id="orgDetailOverlay" onclick="closeOrgDetail(event)">
  <div class="org-detail-modal">
    <button class="org-detail-close" onclick="closeOrgDetailDirect()">&times;</button>
    <div class="org-detail-header">
      <div class="org-detail-banner" id="detailBanner"><i class="bi bi-people-fill"></i></div>
      <div style="flex:1;min-width:0;">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <span style="font-size:19px;font-weight:800;color:var(--text-primary);" id="detailName">—</span>
          <span style="font-size:12px;font-weight:700;color:var(--red);" id="detailAcronym"></span>
        </div>
        <div style="font-size:12px;color:var(--text-muted);margin-top:3px;" id="detailDept"></div>
        <div style="margin-top:9px;display:flex;gap:6px;flex-wrap:wrap;" id="detailBadges"></div>
      </div>
    </div>
    <div class="org-detail-body">
      <div style="display:flex;gap:10px;margin-bottom:22px;flex-wrap:wrap;" id="detailStats"></div>
      <div class="info-grid" id="detailInfoGrid"></div>
      <div id="detailDescBlock" style="margin-bottom:20px;display:none;">
        <div style="font-size:10px;font-weight:700;color:var(--text-muted);margin-bottom:6px;text-transform:uppercase;letter-spacing:.05em;">About</div>
        <div style="font-size:13px;color:var(--text-secondary);line-height:1.65;" id="detailDesc"></div>
      </div>
      <div class="modal-tabs">
        <button class="modal-tab-btn active" id="modalTabAll" onclick="switchModalTab('all')"><i class="bi bi-calendar3"></i> All <span id="countAll" style="font-size:11px;background:#f3f4f6;border-radius:20px;padding:1px 7px;margin-left:4px;"></span></button>
        <button class="modal-tab-btn" id="modalTabApproved" onclick="switchModalTab('approved')"><i class="bi bi-check-circle"></i> Approved <span id="countApproved" style="font-size:11px;background:#f0fdf4;color:#15803d;border-radius:20px;padding:1px 7px;margin-left:4px;"></span></button>
        <button class="modal-tab-btn" id="modalTabPending" onclick="switchModalTab('pending')"><i class="bi bi-hourglass-split"></i> Pending <span id="countPending" style="font-size:11px;background:#fff7ed;color:#c2410c;border-radius:20px;padding:1px 7px;margin-left:4px;"></span></button>
        <button class="modal-tab-btn" id="modalTabPast" onclick="switchModalTab('past')"><i class="bi bi-archive"></i> Past <span id="countPast" style="font-size:11px;background:#faf5ff;color:#7c3aed;border-radius:20px;padding:1px 7px;margin-left:4px;"></span></button>
        <button class="modal-tab-btn" id="modalTabOfficers" onclick="switchModalTab('officers')"><i class="bi bi-person-badge"></i> Officers <span id="countOfficers" style="font-size:11px;background:#faf5ff;color:#7c3aed;border-radius:20px;padding:1px 7px;margin-left:4px;"></span></button>
      </div>
      <div id="modalPanelAll"      class="modal-tab-panel active"><div id="eventListAll"></div></div>
      <div id="modalPanelApproved" class="modal-tab-panel"><div id="eventListApproved"></div></div>
      <div id="modalPanelPending"  class="modal-tab-panel"><div id="eventListPending"></div></div>
      <div id="modalPanelPast"     class="modal-tab-panel"><div id="eventListPast"></div></div>
      <div id="modalPanelOfficers" class="modal-tab-panel">
        <!-- Assign bar -->
        <div class="assign-officer-bar" id="assignOfficerBar">
          <button class="btn-assign-officer" id="btnAssignOfficer" onclick="toggleAssignForm()">
            <i class="bi bi-person-plus-fill"></i> Assign Officer
          </button>
          <div class="no-organizer-warning" id="noOrganizerWarn" style="display:none;">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span>Cannot assign — this department has no active organizer. Assign an organizer first in <a href="departments.php" style="color:#c2410c;font-weight:700;">Departments</a>.</span>
          </div>
        </div>
        <!-- Assign form (hidden by default) -->
        <div class="assign-form" id="assignForm">
          <div class="assign-form-title"><i class="bi bi-person-plus-fill"></i> Create & Assign New Officer</div>
          <div class="assign-form-grid">
            <div class="af-field">
              <label>Full Name *</label>
              <input type="text" id="offFullName" placeholder="e.g. Juan D. Cruz">
            </div>
            <div class="af-field">
              <label>Username *</label>
              <input type="text" id="offUsername" placeholder="e.g. juan.officer">
            </div>
            <div class="af-field">
              <label>Email *</label>
              <input type="email" id="offEmail" placeholder="e.g. juan@wmsu.edu.ph">
            </div>
            <div class="af-field">
              <label>Password * <span style="font-weight:400;text-transform:none;letter-spacing:0;">(min 6 chars)</span></label>
              <input type="password" id="offPassword" placeholder="Initial password">
            </div>
          </div>
          <div style="font-size:11px;color:var(--text-muted);margin-top:10px;">
            <i class="bi bi-info-circle"></i> Officer will be required to change their password on first login.
          </div>
          <div class="assign-form-actions">
            <button class="btn-create-officer" id="btnCreateOfficer" onclick="submitCreateOfficer()">
              <i class="bi bi-check-lg"></i> Create Officer
            </button>
            <button class="btn-cancel-assign" onclick="toggleAssignForm()">
              Cancel
            </button>
          </div>
        </div>
        <div id="officerList"></div>
      </div>
    </div>
  </div>
</div>

<script>
function applyFilters() {
  const q    = document.getElementById('orgSearchInput').value.toLowerCase().trim();
  const dept = document.getElementById('orgDeptFilter').value;
  const type = document.getElementById('orgTypeFilter').value;
  const sort = document.getElementById('orgSortFilter').value;
  const cards = Array.from(document.querySelectorAll('.org-card'));
  let visible = [];
  cards.forEach(card => {
    const show = (!dept || card.dataset.dept == dept)
              && (!type || card.dataset.type === type)
              && (!q    || card.dataset.name.includes(q));
    card.style.display = show ? '' : 'none';
    if (show) visible.push(card);
  });
  const grid = document.getElementById('orgGrid');
  visible.sort((a,b) => {
    if (sort === 'events_desc')   return parseInt(b.dataset.events)   - parseInt(a.dataset.events);
    if (sort === 'approved_desc') return parseInt(b.dataset.approved) - parseInt(a.dataset.approved);
    return a.dataset.name.localeCompare(b.dataset.name);
  });
  visible.forEach(c => grid.appendChild(c));
  document.getElementById('noOrgResults').style.display = visible.length === 0 ? 'block' : 'none';
  document.getElementById('resultsMeta').textContent = `Showing ${visible.length} organization${visible.length !== 1 ? 's' : ''}`;
}

function clearFilters() {
  document.getElementById('orgSearchInput').value  = '';
  document.getElementById('orgDeptFilter').value   = '';
  document.getElementById('orgTypeFilter').value   = '';
  document.getElementById('orgSortFilter').value   = 'name';
  applyFilters();
}

function openOrgDetail(org, events, officers) {
  officers = officers || [];
  const banner = document.getElementById('detailBanner');
  banner.innerHTML = org.banner_path ? `<img src="../${org.banner_path}" alt="">` : '<i class="bi bi-people-fill"></i>';
  document.getElementById('detailName').textContent    = org.name || '—';
  document.getElementById('detailAcronym').textContent = org.acronym ? `(${org.acronym})` : '';
  document.getElementById('detailDept').innerHTML = org.dept_name
    ? `<i class="bi bi-building" style="font-size:11px;"></i> ${org.dept_name}${org.dept_code ? ` &nbsp;<strong>${org.dept_code}</strong>` : ''}`
    : 'University-wide';
  const trustMap = { standard:'#eff6ff:#1d4ed8:Standard', trusted:'#f0fdf4:#15803d:Trusted', restricted:'#fef2f2:#dc2626:Restricted' };
  const [tbg, tc, tl] = (trustMap[org.trust_level] || trustMap.standard).split(':');
  const typeLabel = (org.type || 'academic').replace('_',' ').replace(/\b\w/g,c=>c.toUpperCase());
  document.getElementById('detailBadges').innerHTML = `
    <span style="background:${tbg};color:${tc};font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;"><i class="bi bi-shield-check"></i> ${tl}</span>
    <span style="background:#f3f4f6;color:var(--text-secondary);font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;">${typeLabel}</span>`;
  const allCnt      = events.length;
  const approvedCnt = events.filter(e=>e.status==='approved').length;
  const pendingCnt  = events.filter(e=>['draft','pending'].includes(e.status)).length;
  const pastCnt     = events.filter(e=>['completed','ongoing'].includes(e.status)).length;
  const officerCnt  = officers.length;
  document.getElementById('detailStats').innerHTML = `
    <div style="font-size:12px;font-weight:600;padding:7px 15px;border-radius:10px;display:flex;align-items:center;gap:6px;background:#eff6ff;color:#1d4ed8;"><i class="bi bi-calendar3"></i> ${allCnt} Total Events</div>
    <div style="font-size:12px;font-weight:600;padding:7px 15px;border-radius:10px;display:flex;align-items:center;gap:6px;background:#f0fdf4;color:#15803d;"><i class="bi bi-check2-circle"></i> ${approvedCnt} Approved</div>
    <div style="font-size:12px;font-weight:600;padding:7px 15px;border-radius:10px;display:flex;align-items:center;gap:6px;background:#fff7ed;color:#c2410c;"><i class="bi bi-hourglass-split"></i> ${pendingCnt} Pending</div>
    <div style="font-size:12px;font-weight:600;padding:7px 15px;border-radius:10px;display:flex;align-items:center;gap:6px;background:#faf5ff;color:#7c3aed;"><i class="bi bi-archive"></i> ${pastCnt} Past</div>
    <div style="font-size:12px;font-weight:600;padding:7px 15px;border-radius:10px;display:flex;align-items:center;gap:6px;background:#faf5ff;color:#7c3aed;"><i class="bi bi-person-badge"></i> ${officerCnt} Officer${officerCnt !== 1 ? 's' : ''}</div>`;
  document.getElementById('countAll').textContent      = allCnt;
  document.getElementById('countApproved').textContent = approvedCnt;
  document.getElementById('countPending').textContent  = pendingCnt;
  document.getElementById('countPast').textContent     = pastCnt;
  document.getElementById('countOfficers').textContent = officerCnt;
  const fd = v => v ? new Date(v).toLocaleDateString('en-PH',{year:'numeric',month:'short',day:'numeric'}) : '—';
  document.getElementById('detailInfoGrid').innerHTML = `
    <div class="info-item"><label>Approved By</label><span>${org.approved_by_name||'—'}</span></div>
    <div class="info-item"><label>Approved On</label><span>${fd(org.approved_at)}</span></div>
    <div class="info-item"><label>Created On</label><span>${fd(org.created_at)}</span></div>
    <div class="info-item"><label>Requested By</label><span>${org.requested_by_name||'—'}</span></div>
    <div class="info-item"><label>Auto-Approve Max Attendees</label><span>${org.auto_approve_max_attendees||'—'}</span></div>
    <div class="info-item"><label>Auto-Approve Days Advance</label><span>${org.auto_approve_days_advance?org.auto_approve_days_advance+' days':'—'}</span></div>`;
  if (org.description) {
    document.getElementById('detailDescBlock').style.display = 'block';
    document.getElementById('detailDesc').textContent = org.description;
  } else {
    document.getElementById('detailDescBlock').style.display = 'none';
  }
  renderEventList('eventListAll',      events);
  renderEventList('eventListApproved', events.filter(e=>e.status==='approved'));
  renderEventList('eventListPending',  events.filter(e=>['draft','pending'].includes(e.status)));
  renderEventList('eventListPast',     events.filter(e=>['completed','ongoing'].includes(e.status)));
  renderOfficerList(officers);
  _currentOfficers = officers.slice();
  setupAssignButton(org);
  switchModalTab('all');
  document.getElementById('orgDetailOverlay').classList.add('active');
  document.body.style.overflow = 'hidden';
}

function renderEventList(cid, events) {
  const el = document.getElementById(cid);
  if (!events || events.length === 0) {
    el.innerHTML = '<div class="empty-state" style="padding:32px 0;"><i class="bi bi-calendar-x"></i><p>No events in this category.</p></div>';
    return;
  }
  const sc = {approved:'status-approved',pending:'status-pending',draft:'status-draft',rejected:'status-rejected',ongoing:'status-ongoing',completed:'status-completed',deleted:'status-draft'};
  el.innerHTML = events.map(ev => {
    const d = new Date(ev.event_date);
    return `<div class="event-row">
      <div class="event-date-badge"><span class="day">${d.getDate()}</span><span>${d.toLocaleDateString('en-PH',{month:'short'})}</span></div>
      <div class="event-info">
        <div class="event-title-text">${ev.title||'(Untitled)'}</div>
        <div class="event-meta">${ev.location?`<span><i class="bi bi-geo-alt"></i> ${ev.location}</span>`:''}${ev.category?`<span><i class="bi bi-tag"></i> ${ev.category}</span>`:''}</div>
      </div>
      <span class="status-badge ${sc[ev.status]||'status-draft'}">${(ev.status||'draft').charAt(0).toUpperCase()+(ev.status||'draft').slice(1)}</span>
    </div>`;
  }).join('');
}

function renderOfficerList(officers) {
  const el = document.getElementById('officerList');
  if (!officers || officers.length === 0) {
    el.innerHTML = '<div class="empty-state" style="padding:32px 0;"><i class="bi bi-person-x"></i><p>No officers assigned to this organization.</p></div>';
    return;
  }
  el.innerHTML = officers.map(off => {
    const initial = (off.full_name || 'O').charAt(0).toUpperCase();
    const statusCls = off.status === 'active' ? 'active' : 'suspended';
    const statusLabel = off.status === 'active' ? '● Active' : '● Suspended';
    return `<div class="officer-card" id="officerCard_${off.id}">
      <div class="officer-avatar">${initial}</div>
      <div class="officer-info">
        <div class="officer-name">${off.full_name || '—'}</div>
        <div class="officer-email"><i class="bi bi-envelope" style="font-size:10px;margin-right:3px;"></i>${off.email || '—'}</div>
        <div class="officer-username">@${off.username || '—'}</div>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
        <span class="officer-status ${statusCls}">${statusLabel}</span>
        <button class="btn-remove-officer" onclick="removeOfficer(${off.id}, '${(off.full_name||'').replace(/'/g,"\\'")}')" title="Remove officer from this organization">
          <i class="bi bi-x-lg"></i> Remove
        </button>
      </div>
    </div>`;
  }).join('');
}

// ── Assign Officer Logic ──
const deptsWithOrganizer = <?= $jsDeptsWithOrganizer ?>;
let _currentOrgId = null;
let _currentOrgDeptId = null;
let _currentOfficers = [];

function setupAssignButton(org) {
  _currentOrgId = org.id;
  _currentOrgDeptId = org.department_id ? parseInt(org.department_id) : null;
  const btn = document.getElementById('btnAssignOfficer');
  const warn = document.getElementById('noOrganizerWarn');
  const form = document.getElementById('assignForm');
  form.classList.remove('open');

  // University-wide orgs (no department) — allow assignment freely
  if (!_currentOrgDeptId) {
    btn.disabled = false;
    warn.style.display = 'none';
    return;
  }
  // Check if department has organizer
  if (deptsWithOrganizer.includes(_currentOrgDeptId)) {
    btn.disabled = false;
    warn.style.display = 'none';
  } else {
    btn.disabled = true;
    warn.style.display = 'flex';
  }
}

function toggleAssignForm() {
  const form = document.getElementById('assignForm');
  form.classList.toggle('open');
  if (form.classList.contains('open')) {
    // Clear fields
    ['offFullName','offUsername','offEmail','offPassword'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('offFullName').focus();
  }
}

function submitCreateOfficer() {
  const full_name = document.getElementById('offFullName').value.trim();
  const username  = document.getElementById('offUsername').value.trim();
  const email     = document.getElementById('offEmail').value.trim();
  const password  = document.getElementById('offPassword').value;

  if (!full_name || !username || !email || !password) {
    showOrgToast('All fields are required.', false);
    return;
  }
  if (password.length < 6) {
    showOrgToast('Password must be at least 6 characters.', false);
    return;
  }

  const btn = document.getElementById('btnCreateOfficer');
  btn.disabled = true;
  btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Creating...';

  const fd = new FormData();
  fd.append('full_name', full_name);
  fd.append('username', username);
  fd.append('email', email);
  fd.append('password', password);
  fd.append('org_id', _currentOrgId);

  fetch('actions/create_officer.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-check-lg"></i> Create Officer';
      if (d.success) {
        showOrgToast(d.message || 'Officer created!', true);
        // Add to local list and re-render
        _currentOfficers.push(d.officer);
        renderOfficerList(_currentOfficers);
        document.getElementById('countOfficers').textContent = _currentOfficers.length;
        document.getElementById('assignForm').classList.remove('open');
      } else {
        showOrgToast(d.message || 'Failed to create officer.', false);
      }
    })
    .catch(() => {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-check-lg"></i> Create Officer';
      showOrgToast('Server error. Please try again.', false);
    });
}

function showOrgToast(msg, ok) {
  const el = document.createElement('div');
  el.style.cssText = 'position:fixed;top:70px;right:20px;z-index:99999;padding:12px 20px;border-radius:10px;font-size:13px;font-weight:500;box-shadow:0 4px 16px rgba(0,0,0,.15);display:flex;align-items:center;gap:8px;min-width:220px;animation:slideUp .2s ease;font-family:inherit;';
  if (ok) { el.style.background='#ecfdf5';el.style.color='#065f46';el.style.border='1px solid #6ee7b7'; }
  else    { el.style.background='#fef2f2';el.style.color='#991b1b';el.style.border='1px solid #fca5a5'; }
  el.innerHTML = '<i class="bi bi-' + (ok ? 'check-circle-fill' : 'exclamation-circle-fill') + '"></i> ' + msg;
  document.body.appendChild(el);
  setTimeout(() => { el.style.opacity='0'; el.style.transition='opacity .3s'; setTimeout(()=>el.remove(),300); }, 3500);
}

// Open modal directly to Officers tab with form open
function openOrgAddOfficer(org, events, officers) {
  openOrgDetail(org, events, officers);
  // Switch to Officers tab after a short delay to ensure modal is rendered
  setTimeout(() => {
    switchModalTab('officers');
    const btn = document.getElementById('btnAssignOfficer');
    if (btn && !btn.disabled) {
      const form = document.getElementById('assignForm');
      if (!form.classList.contains('open')) toggleAssignForm();
    }
  }, 100);
}

function removeOfficer(officerId, officerName) {
  if (!confirm(`Remove "${officerName}" from this organization?\n\nThis will unassign them but NOT delete their account.`)) return;

  const fd = new FormData();
  fd.append('officer_id', officerId);

  fetch('actions/remove_officer.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        showOrgToast(d.message || 'Officer removed!', true);
        _currentOfficers = _currentOfficers.filter(o => o.id != officerId);
        renderOfficerList(_currentOfficers);
        document.getElementById('countOfficers').textContent = _currentOfficers.length;
      } else {
        showOrgToast(d.message || 'Failed to remove officer.', false);
      }
    })
    .catch(() => showOrgToast('Server error. Please try again.', false));
}

function switchModalTab(tab) {
  ['all','approved','pending','past','officers'].forEach(t => {
    const T = t.charAt(0).toUpperCase()+t.slice(1);
    document.getElementById('modalPanel'+T).classList.toggle('active', t===tab);
    document.getElementById('modalTab'+T).classList.toggle('active', t===tab);
  });
}
function closeOrgDetail(e) { if (e.target===document.getElementById('orgDetailOverlay')) closeOrgDetailDirect(); }
function closeOrgDetailDirect() { document.getElementById('orgDetailOverlay').classList.remove('active'); document.body.style.overflow=''; }
document.addEventListener('keydown', e => { if (e.key==='Escape') closeOrgDetailDirect(); });
</script>
</body>
</html>