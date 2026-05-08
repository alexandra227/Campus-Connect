<?php
/**
 * admin/departments.php (v6)
 * Professional redesign - Department cards showing courses, enrolled students,
 * organizer info, pending requests. No extra sidebar panel.
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_once '../audit_helper.php';
require_login('admin');

$active_page = 'departments';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$deptOrganizers = get_all_dept_organizers($pdo);

try {
    // Load all organizers with their currently assigned department (from the map)
    $eligibleUsers = $pdo->query("
        SELECT u.id, u.full_name, u.email, u.role,
               d.code AS dept_code, d.name AS dept_name,
               ad.name AS assigned_dept_name, ad.code AS assigned_dept_code,
               dom.department_id AS assigned_dept_id
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN dept_organizer_map dom ON dom.organizer_id = u.id AND dom.is_active = 1
        LEFT JOIN departments ad ON dom.department_id = ad.id
        WHERE u.status = 'active' AND u.role = 'organizer'
        ORDER BY u.full_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $eligibleUsers = []; }

// Also load all departments for the quick-create form inside the modal
try {
    $allDepartments = $pdo->query("SELECT id, name, code FROM departments ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $allDepartments = []; }

try {
    $organizations = $pdo->query("
        SELECT o.*, d.name AS dept_name, d.code AS dept_code,
               (SELECT COUNT(*) FROM event_requests er WHERE er.org_id = o.id AND er.organizer_status='approved' AND er.admin_status='pending' AND (er.auto_approved=0 OR er.auto_approved IS NULL)) AS admin_pending_count,
               (SELECT COUNT(*) FROM event_requests er WHERE er.org_id = o.id AND er.auto_approved=1) AS auto_approved_count
        FROM organizations o
        LEFT JOIN departments d ON o.department_id = d.id
        WHERE o.status = 'approved' OR o.status IS NULL
        ORDER BY ISNULL(o.department_id) ASC, d.code ASC, o.name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $organizations = []; }



// ── Load courses per department ────────────────────────────────────────────────
try {
    $coursesByDept = [];
    $courses = $pdo->query("
        SELECT c.*, d.id AS dept_id, d.name AS dept_name,
               (SELECT COUNT(*) FROM users u WHERE u.course_id = c.id AND u.status = 'active' AND u.role = 'student') AS enrolled_count
        FROM courses c
        LEFT JOIN departments d ON c.department_id = d.id
        ORDER BY c.name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($courses as $c) {
        $coursesByDept[$c['dept_id']][] = $c;
    }
} catch (PDOException $e) { $coursesByDept = []; $courses = []; }

// ── Enrolled student count per department ─────────────────────────────────────
try {
    $enrolledByDept = [];
    $enrolled = $pdo->query("
        SELECT u.department_id, COUNT(*) AS cnt
        FROM users u
        WHERE u.status = 'active' AND u.role = 'student' AND u.department_id IS NOT NULL
        GROUP BY u.department_id
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($enrolled as $e) {
        $enrolledByDept[$e['department_id']] = (int)$e['cnt'];
    }
} catch (PDOException $e) { $enrolledByDept = []; }

// ── Load students per course (for filter panel) ─────────────────────────────
try {
    $studentsByCourse = [];
    $allStudents = $pdo->query("
        SELECT u.id, u.full_name, u.email, u.username, u.status,
               u.department_id, u.course_id,
               c.name AS course_name, c.code AS course_code,
               d.name AS dept_name, d.code AS dept_code
        FROM users u
        LEFT JOIN courses c ON u.course_id = c.id
        LEFT JOIN departments d ON u.department_id = d.id
        WHERE u.status = 'active' AND u.role = 'student'
        ORDER BY u.full_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($allStudents as $s) {
        $key = $s['course_id'] ?? 0;
        $studentsByCourse[$key][] = $s;
    }
} catch (PDOException $e) { $allStudents = []; $studentsByCourse = []; }

// Build dept info map for easy lookup
$deptInfoMap = [];
foreach ($deptOrganizers as $row) {
    $deptInfoMap[$row['department_id']] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Departments & Organizers – Admin – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
  <style>
    /* Tabs */
    .tab-btn { background:none;border:none;padding:10px 20px;font-size:13px;font-weight:600;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;transition:.15s; }
    .tab-btn.active { color:var(--red);border-bottom-color:var(--red); }
    .alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px; }
    .alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
    .alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }

    /* Dept cards grid */
    .dept-cards { display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:20px; }
    .dept-card { background:#fff;border:1px solid var(--border);border-radius:16px;overflow:hidden;box-shadow:var(--shadow-sm);transition:box-shadow .15s; }
    .dept-card:hover { box-shadow:var(--shadow-md); }

    .dept-card-header {
      padding:18px 20px 14px;
      background:linear-gradient(135deg,#1e293b 0%,#374151 100%);
      display:flex;align-items:flex-start;justify-content:space-between;gap:10px;
    }
    .dept-code-badge {
      display:inline-flex;align-items:center;font-size:11px;font-weight:800;
      background:rgba(255,255,255,.15);color:#fff;padding:3px 10px;border-radius:6px;
      letter-spacing:.05em;margin-bottom:6px;
    }
    .dept-card-name { font-size:15px;font-weight:700;color:#fff;line-height:1.3; }
    .dept-card-meta { font-size:11px;color:rgba(255,255,255,.55);margin-top:4px; }

    .dept-metrics { display:grid;grid-template-columns:repeat(3,1fr);gap:0;border-bottom:1px solid var(--border); }
    .dept-metric { padding:14px 16px;text-align:center;border-right:1px solid var(--border); }
    .dept-metric:last-child { border-right:none; }
    .metric-val { font-size:22px;font-weight:800;color:var(--text-primary);line-height:1; }
    .metric-lbl { font-size:10px;font-weight:600;color:var(--text-muted);margin-top:3px;text-transform:uppercase;letter-spacing:.04em; }

    .dept-card-body { padding:16px 20px; }

    /* Organizer info */
    .organizer-row { display:flex;align-items:center;gap:10px;margin-bottom:14px; }
    .org-avatar { width:36px;height:36px;border-radius:50%;background:var(--red-light);color:var(--red);display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;flex-shrink:0; }
    .org-info-name { font-size:13px;font-weight:600;color:var(--text-primary); }
    .org-info-sub  { font-size:11px;color:var(--text-muted); }

    /* Courses expandable */
    .courses-toggle {
      width:100%;background:#f9fafb;border:1px solid var(--border);border-radius:9px;
      padding:9px 14px;display:flex;align-items:center;justify-content:space-between;
      cursor:pointer;font-size:12px;font-weight:600;color:var(--text-secondary);
      transition:background .13s;
    }
    .courses-toggle:hover { background:#f3f4f6; }
    .courses-toggle i.toggle-arrow { transition:transform .2s; }
    .courses-toggle.open i.toggle-arrow { transform:rotate(180deg); }
    .courses-list { display:none;margin-top:10px; }
    .courses-list.open { display:block; }
    .course-row {
      display:flex;align-items:center;justify-content:space-between;
      padding:8px 12px;border-radius:8px;margin-bottom:4px;
      background:#f9fafb;border:1px solid #f3f4f6;
    }
    .course-row:last-child { margin-bottom:0; }
    .course-code { font-size:11px;font-weight:700;color:var(--red);min-width:60px; }
    .course-name { font-size:12px;font-weight:500;color:var(--text-primary);flex:1;padding:0 10px; }
    .course-level { font-size:10px;font-weight:600;background:#f3f4f6;color:var(--text-muted);border-radius:4px;padding:1px 7px;white-space:nowrap; }
    .course-students { font-size:11px;font-weight:700;color:#1d4ed8;background:#eff6ff;border-radius:20px;padding:2px 8px;white-space:nowrap; }

    /* Action buttons */
    .dept-card-footer { padding:0 20px 18px;display:flex;gap:8px; }
    .btn-assign { flex:1;padding:8px 0;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer;border:1.5px solid var(--border);background:#fff;color:var(--text-primary);transition:all .13s; }
    .btn-assign:hover { border-color:var(--red);color:var(--red);background:var(--red-light); }

    /* Pending badge on tab */
    .pending-badge { background:#dc2626;color:#fff;font-size:10px;padding:1px 7px;border-radius:20px;margin-left:6px; }

    /* Data table adjustments */
    .btn-sm { padding:5px 12px;font-size:12px;border-radius:6px; }
    .detail-label { font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:4px;display:block; }
    .form-ctrl { width:100%;border:1px solid var(--border);border-radius:8px;padding:8px 12px;font-size:13px;font-family:inherit;background:#fff;color:var(--text);outline:none;transition:border-color .15s; }
    .form-ctrl:focus { border-color:#dc2626; }
    .modal-overlay { position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:500;display:none;align-items:center;justify-content:center; }
    .modal-overlay.active { display:flex; }

    /* Student filter bar */
    .student-filter-bar { background:#fff;border:1px solid var(--border);border-radius:14px;padding:16px 20px;margin-bottom:22px;box-shadow:var(--shadow-sm); }
    .sfb-row { display:flex;gap:16px;align-items:flex-end;flex-wrap:wrap; }
    .sfb-group { display:flex;flex-direction:column;gap:4px; }
    .sfb-label { font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em; }
    .sfb-select { padding:9px 13px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;background:#f9fafb;color:var(--text-primary);outline:none;cursor:pointer;min-width:220px;transition:border-color .15s; }
    .sfb-select:focus { border-color:var(--red);background:#fff; }
    .sfb-divider { width:1px;height:38px;background:var(--border);align-self:flex-end; }
    .sfb-search-wrap { position:relative;flex:1;min-width:200px; }
    .sfb-search-wrap i { position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--text-muted);font-size:13px; }
    .sfb-search-wrap input { width:100%;padding:9px 12px 9px 34px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;background:#f9fafb;outline:none;transition:border-color .15s,background .15s;box-sizing:border-box; }
    .sfb-search-wrap input:focus { border-color:var(--red);background:#fff; }
    .sfb-clear { padding:9px 16px;background:#f3f4f6;border:1.5px solid var(--border);border-radius:9px;font-size:12px;font-weight:700;cursor:pointer;color:var(--text-secondary);align-self:flex-end;white-space:nowrap; }
    .sfb-clear:hover { background:#e5e7eb; }

    /* Student results panel */
    .student-panel { background:#fff;border:1px solid var(--border);border-radius:14px;margin-bottom:24px;overflow:hidden;box-shadow:var(--shadow-sm);display:none; }
    .student-panel.visible { display:block; }
    .student-panel-header { padding:14px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:12px;background:linear-gradient(135deg,#1e293b,#374151); }
    .student-panel-title { font-size:14px;font-weight:700;color:#fff;display:flex;align-items:center;gap:8px; }
    .student-panel-count { font-size:11px;background:rgba(255,255,255,.18);color:#fff;border-radius:20px;padding:2px 10px;font-weight:700; }
    .student-table-wrap { overflow-x:auto; }
    .student-table { width:100%;border-collapse:collapse;font-size:13px; }
    .student-table th { padding:11px 16px;text-align:left;font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;border-bottom:1px solid var(--border);background:#f9fafb; }
    .student-table td { padding:11px 16px;border-bottom:1px solid #f3f4f6;color:var(--text-primary); }
    .student-table tr:last-child td { border-bottom:none; }
    .student-table tr:hover td { background:#fef2f2; }
    .s-avatar { width:30px;height:30px;border-radius:50%;background:var(--red-light);color:var(--red);display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0; }
    .s-course-badge { font-size:10px;font-weight:700;background:#eff6ff;color:#1d4ed8;padding:2px 8px;border-radius:20px; }
    .s-dept-badge { font-size:10px;font-weight:700;background:#f3f4f6;color:var(--text-secondary);padding:2px 8px;border-radius:20px; }
    .no-students { padding:40px;text-align:center;color:var(--text-muted); }
    .no-students i { font-size:36px;opacity:.25;display:block;margin-bottom:10px; }
    @media(max-width:900px){.stats-row{grid-template-columns:repeat(2,1fr);}}
    .stat-card { background:#fff;border:1px solid var(--border);border-radius:14px;padding:16px 18px;display:flex;align-items:center;gap:12px;box-shadow:var(--shadow-sm); }
    .stat-icon { width:42px;height:42px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:19px;flex-shrink:0; }
    .stat-val { font-size:22px;font-weight:800;color:var(--text-primary);line-height:1; }
    .stat-lbl { font-size:11px;font-weight:600;color:var(--text-muted);margin-top:2px;text-transform:uppercase;letter-spacing:.04em; }

    @media(max-width:720px){.dept-cards{grid-template-columns:1fr;}}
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
      <div class="page-title">Departments &amp; Organizers</div>
      <div class="page-sub">Manage departments · View courses &amp; enrolled students · Assign organizers · Auto-approve settings</div>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <button onclick="openAddDepartmentModal()" 
        style="padding:10px 18px;border-radius:9px;border:1.5px solid var(--red);background:var(--red);color:#fff;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:6px;font-family:inherit;transition:all .15s;"
        onmouseover="this.style.opacity='.85'" onmouseout="this.style.opacity='1'">
        <i class="bi bi-building-add"></i> Add Department
      </button>
      <button onclick="openAddCourseModal()" 
        style="padding:10px 18px;border-radius:9px;border:1.5px solid #fca5a5;background:var(--red-light);color:var(--red);font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:6px;font-family:inherit;transition:all .15s;"
        onmouseover="this.style.background='var(--red)';this.style.color='#fff';this.style.border='1.5px solid var(--red)'" 
        onmouseout="this.style.background='var(--red-light)';this.style.color='var(--red)';this.style.border='1.5px solid #fca5a5'">
        <i class="bi bi-book-plus"></i> Add Course
      </button>
    </div>
  </div>

  <!-- Summary stats -->
  <?php
    $totalStudents = array_sum($enrolledByDept);
    $totalCourses  = count($courses);
    $totalAssigned = count(array_filter($deptOrganizers, fn($r) => !empty($r['organizer_name'])));
  ?>
  <div class="stats-row">
    <div class="stat-card">
      <div class="stat-icon" style="background:#eff6ff;"><i class="bi bi-building" style="color:#1d4ed8;"></i></div>
      <div><div class="stat-val"><?= count($deptOrganizers) ?></div><div class="stat-lbl">Departments</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#f0fdf4;"><i class="bi bi-book" style="color:#15803d;"></i></div>
      <div><div class="stat-val"><?= $totalCourses ?></div><div class="stat-lbl">Courses</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#fef2f2;"><i class="bi bi-mortarboard-fill" style="color:var(--red);"></i></div>
      <div><div class="stat-val"><?= number_format($totalStudents) ?></div><div class="stat-lbl">Enrolled Students</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#fff7ed;"><i class="bi bi-person-badge" style="color:#c2410c;"></i></div>
      <div><div class="stat-val"><?= $totalAssigned ?>/<?= count($deptOrganizers) ?></div><div class="stat-lbl">Organizers Assigned</div></div>
    </div>
  </div>

  <!-- Tabs -->
  <div style="display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:24px;">
    <button class="tab-btn active" id="tabDepts" onclick="switchTab('depts')">
      <i class="bi bi-building"></i> Departments
    </button>
    <button class="tab-btn" id="tabOrgs" onclick="switchTab('orgs')">
      <i class="bi bi-gear"></i> Auto-Approve Settings
    </button>
  </div>

  <!-- ══ TAB 1: DEPARTMENTS ══ -->
  <div id="panelDepts">

    <!-- ── Student Filter Bar ── -->
    <div class="student-filter-bar">
      <div style="font-size:12px;font-weight:700;color:var(--text-primary);margin-bottom:12px;display:flex;align-items:center;gap:6px;">
        <i class="bi bi-funnel-fill" style="color:var(--red);"></i> Filter Students by Department &amp; Course
      </div>
      <div class="sfb-row">

        <!-- FILTER 1: Department -->
        <div class="sfb-group">
          <span class="sfb-label"><i class="bi bi-building"></i> Department</span>
          <select id="sfbDept" class="sfb-select" onchange="onDeptChange()">
            <option value="">— Select Department —</option>
            <?php foreach ($deptOrganizers as $row): ?>
            <option value="<?= $row['department_id'] ?>"><?= htmlspecialchars($row['dept_code']) ?> — <?= htmlspecialchars($row['dept_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="sfb-divider"></div>

        <!-- FILTER 2: Course (populated dynamically) -->
        <div class="sfb-group">
          <span class="sfb-label"><i class="bi bi-book"></i> Course</span>
          <select id="sfbCourse" class="sfb-select" onchange="applyStudentFilter()" disabled>
            <option value="">— Select Department First —</option>
          </select>
        </div>

        <div class="sfb-divider"></div>

        <!-- Search -->
        <div class="sfb-group" style="flex:1;">
          <span class="sfb-label"><i class="bi bi-search"></i> Search Student</span>
          <div class="sfb-search-wrap">
            <i class="bi bi-search"></i>
            <input type="text" id="sfbSearch" placeholder="Name or email…" oninput="applyStudentFilter()" disabled>
          </div>
        </div>

        <button class="sfb-clear" onclick="clearStudentFilter()"><i class="bi bi-x-circle"></i> Clear</button>
      </div>
    </div>

    <!-- ── Student Results Panel ── -->
    <div class="student-panel" id="studentPanel">
      <div class="student-panel-header">
        <div class="student-panel-title">
          <i class="bi bi-mortarboard-fill"></i>
          <span id="studentPanelTitle">Students</span>
        </div>
        <span class="student-panel-count" id="studentPanelCount">0 students</span>
      </div>

      <!-- ── Organizer Info Bar ── -->
      <div id="organizerInfoBar" style="
        display:flex;align-items:center;justify-content:space-between;gap:12px;
        padding:12px 20px;border-bottom:1px solid var(--border);
        background:#f8fafc;
      ">
        <div style="display:flex;align-items:center;gap:10px;">
          <div style="font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em;white-space:nowrap;">
            <i class="bi bi-person-badge" style="color:var(--red);margin-right:4px;"></i>Dept. Organizer:
          </div>
          <!-- When organizer exists -->
          <div id="orgBarHasOrg" style="display:none;align-items:center;gap:8px;">
            <div id="orgBarAvatar" style="width:28px;height:28px;border-radius:50%;background:var(--red-light);color:var(--red);font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;"></div>
            <div>
              <div id="orgBarName" style="font-size:13px;font-weight:700;color:var(--text-primary);line-height:1.2;"></div>
              <div id="orgBarEmail" style="font-size:11px;color:var(--text-muted);"></div>
            </div>
            <div id="orgBarStatus" style="margin-left:4px;"></div>
          </div>
          <!-- When no organizer -->
          <div id="orgBarNoOrg" style="display:none;align-items:center;gap:6px;padding:4px 10px;background:#fef2f2;border-radius:8px;">
            <i class="bi bi-exclamation-triangle-fill" style="color:#dc2626;font-size:12px;"></i>
            <span style="font-size:12px;font-weight:600;color:#dc2626;">No organizer assigned</span>
          </div>
        </div>
        <button id="orgBarBtn"
          onclick="triggerAssignFromPanel()"
          style="
            padding:7px 16px;border-radius:8px;font-size:12px;font-weight:700;
            border:1.5px solid var(--red);background:var(--red);color:#fff;
            cursor:pointer;white-space:nowrap;display:flex;align-items:center;gap:6px;
            transition:background .13s,opacity .13s;
          "
          onmouseover="this.style.opacity='.85'" onmouseout="this.style.opacity='1'">
          <i class="bi bi-person-gear"></i>
          <span id="orgBarBtnLabel">Assign Organizer</span>
        </button>
      </div>

      <div class="student-table-wrap">
        <table class="student-table">
          <thead>
            <tr>
              <th style="width:36px;"></th>
              <th>Name</th>
              <th>Email</th>
              <th>Course</th>
              <th>Department</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody id="studentTableBody">
            <tr><td colspan="6" class="no-students"><i class="bi bi-mortarboard"></i><p>Select a department to view students.</p></td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="dept-cards">
      <?php foreach ($deptOrganizers as $row):
        $deptId       = $row['department_id'];
        $deptCourses  = $coursesByDept[$deptId] ?? [];
        $enrolled     = $enrolledByDept[$deptId] ?? 0;
        $courseCount  = count($deptCourses);
        $hasPending   = (int)($row['pending_requests'] ?? 0) > 0;
        $orgInitial   = $row['organizer_name'] ? strtoupper(substr($row['organizer_name'], 0, 1)) : '?';
      ?>
      <div class="dept-card">

        <!-- Header -->
        <div class="dept-card-header">
          <div>
            <div class="dept-code-badge"><?= htmlspecialchars($row['dept_code']) ?></div>
            <div class="dept-card-name"><?= htmlspecialchars($row['dept_name']) ?></div>
            <?php if ($row['description'] ?? ''): ?>
            <div class="dept-card-meta"><?= htmlspecialchars(mb_substr($row['description'], 0, 60)) ?>…</div>
            <?php endif; ?>
          </div>
          <?php if ($hasPending): ?>
          <span style="background:#dc2626;color:#fff;font-size:10px;font-weight:700;padding:3px 9px;border-radius:20px;white-space:nowrap;flex-shrink:0;">
            <i class="bi bi-inbox"></i> <?= (int)$row['pending_requests'] ?> pending
          </span>
          <?php endif; ?>
        </div>

        <!-- Metrics -->
        <div class="dept-metrics">
          <div class="dept-metric">
            <div class="metric-val"><?= $courseCount ?></div>
            <div class="metric-lbl">Courses</div>
          </div>
          <div class="dept-metric">
            <div class="metric-val"><?= number_format($enrolled) ?></div>
            <div class="metric-lbl">Students</div>
          </div>
          <div class="dept-metric">
            <div class="metric-val" style="color:<?= $hasPending ? '#dc2626' : 'var(--text-primary)' ?>;">
              <?= (int)($row['pending_requests'] ?? 0) ?>
            </div>
            <div class="metric-lbl">Pending Req.</div>
          </div>
        </div>

        <!-- Body -->
        <div class="dept-card-body">

          <!-- Organizer -->
          <div style="font-size:10px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:8px;">Department Organizer</div>
          <?php if ($row['organizer_name']): ?>
          <div class="organizer-row">
            <div class="org-avatar"><?= $orgInitial ?></div>
            <div>
              <div class="org-info-name"><?= htmlspecialchars($row['organizer_name']) ?></div>
              <div class="org-info-sub"><?= htmlspecialchars($row['organizer_email']) ?>
                <?php if ($row['organizer_account_status'] === 'suspended'): ?>
                &nbsp;<span style="background:#fef2f2;color:#dc2626;font-size:10px;font-weight:700;padding:1px 7px;border-radius:20px;">Suspended</span>
                <?php else: ?>
                &nbsp;<span style="background:#dcfce7;color:#16a34a;font-size:10px;font-weight:700;padding:1px 7px;border-radius:20px;">Active</span>
                <?php endif; ?>
              </div>
              <?php if ($row['assigned_at']): ?>
              <div style="font-size:10px;color:var(--text-muted);margin-top:2px;">Assigned <?= date('M d, Y', strtotime($row['assigned_at'])) ?></div>
              <?php endif; ?>
            </div>
          </div>
          <?php else: ?>
          <div style="display:flex;align-items:center;gap:8px;padding:10px 12px;background:#fef2f2;border-radius:9px;margin-bottom:10px;">
            <i class="bi bi-exclamation-triangle-fill" style="color:#dc2626;font-size:14px;"></i>
            <span style="font-size:12px;font-weight:600;color:#dc2626;">No organizer assigned</span>
          </div>
          <?php endif; ?>

          <!-- Courses accordion -->
          <?php if ($courseCount > 0): ?>
          <div style="margin-top:12px;">
            <button class="courses-toggle" onclick="toggleCourses(this, 'courses-<?= $deptId ?>')">
              <span><i class="bi bi-book" style="margin-right:5px;color:var(--red);"></i><?= $courseCount ?> Course<?= $courseCount !== 1 ? 's' : '' ?> &mdash; <?= number_format($enrolled) ?> Enrolled Students</span>
              <i class="bi bi-chevron-down toggle-arrow" style="font-size:12px;color:var(--text-muted);"></i>
            </button>
            <div class="courses-list" id="courses-<?= $deptId ?>">
              <?php foreach ($deptCourses as $c): ?>
              <div class="course-row">
                <span class="course-code"><?= htmlspecialchars($c['code']) ?></span>
                <span class="course-name"><?= htmlspecialchars($c['name']) ?></span>
                <span class="course-level"><?= ucfirst($c['level'] ?? 'undergrad') ?></span>
                <span class="course-students"><i class="bi bi-person"></i> <?= number_format((int)$c['enrolled_count']) ?></span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php else: ?>
          <div style="margin-top:12px;padding:10px 12px;background:#f9fafb;border-radius:9px;font-size:12px;color:var(--text-muted);text-align:center;">
            <i class="bi bi-book" style="opacity:.4;"></i> No courses configured
          </div>
          <?php endif; ?>
        </div>

        <!-- Footer actions -->
        <div class="dept-card-footer">
          <button class="btn-assign"
            onclick="openAssignModal(<?= $row['department_id'] ?>, '<?= htmlspecialchars(addslashes($row['dept_name'])) ?>', <?= $row['organizer_id'] ?? 'null' ?>)">
            <i class="bi bi-person-plus"></i>
            <?= $row['organizer_name'] ? 'Reassign Organizer' : 'Assign Organizer' ?>
          </button>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div style="background:#f9fafb;border:1px solid var(--border);border-radius:10px;padding:14px 20px;margin-top:20px;font-size:13px;line-height:1.7;color:var(--text-muted);">
      <strong style="color:var(--text-primary);"><i class="bi bi-info-circle" style="color:#1d4ed8;"></i> How organizers work</strong><br>
      Each department has one organizer who reviews all staff event requests. When reassigned, the old organizer's queue access is revoked automatically and their role is updated to <strong>organizer</strong>.
    </div>
  </div>


  <!-- ══ TAB 3: AUTO-APPROVE SETTINGS ══ -->
  <div id="panelOrgs" style="display:none;">
    <div style="background:#f9fafb;border:1px solid var(--border);border-radius:10px;padding:14px 20px;margin-bottom:20px;font-size:13px;line-height:1.7;">
      <strong><i class="bi bi-lightning-charge" style="color:#d97706;"></i> Auto-Approve Engine</strong><br>
      <span style="color:var(--text-muted);">When an organizer approves a staff event request, the system checks it against the thresholds below. If it passes, the event goes live instantly — no admin action needed.</span>
    </div>

    <?php foreach ($organizations as $org):
      $trustColors = [
        'trusted'    => ['#dcfce7','#16a34a','Trusted'],
        'restricted' => ['#fef2f2','#dc2626','Restricted'],
        'standard'   => ['#dbeafe','#1d4ed8','Standard'],
      ];
      [$trustBg,$trustColor,$trustLabel] = $trustColors[$org['trust_level'] ?? 'standard'];
    ?>
    <div class="card" style="margin-bottom:16px;">
      <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <div>
          <div style="font-size:15px;font-weight:700;"><?= htmlspecialchars($org['name']) ?>
            <?php if ($org['acronym']): ?>
            <span style="font-weight:400;color:var(--text-muted);font-size:13px;">(<?= htmlspecialchars($org['acronym']) ?>)</span>
            <?php endif; ?>
          </div>
          <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">
            <?= $org['dept_name'] ? htmlspecialchars($org['dept_name']) : 'University-wide' ?> &bull; Type: <?= ucfirst($org['type'] ?? '—') ?>
          </div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <span style="background:<?= $trustBg ?>;color:<?= $trustColor ?>;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;"><?= $trustLabel ?></span>
          <?php if ($org['auto_approved_count'] > 0): ?>
          <span style="background:#dcfce7;color:#16a34a;font-size:11px;padding:3px 10px;border-radius:20px;"><i class="bi bi-lightning-charge-fill"></i> <?= (int)$org['auto_approved_count'] ?> auto-approved</span>
          <?php endif; ?>
          <?php if ($org['admin_pending_count'] > 0): ?>
          <span style="background:#fef2f2;color:#dc2626;font-size:11px;padding:3px 10px;border-radius:20px;"><i class="bi bi-hourglass-split"></i> <?= (int)$org['admin_pending_count'] ?> awaiting admin</span>
          <?php endif; ?>
        </div>
      </div>
      <div class="card-body">
        <form method="POST" action="actions/update_org_autoapprove.php">
          <input type="hidden" name="org_id" value="<?= $org['id'] ?>">
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:16px;margin-bottom:16px;">
            <div>
              <label class="detail-label">Trust Level</label>
              <select name="trust_level" class="form-ctrl">
                <option value="standard"   <?= ($org['trust_level']??'standard')==='standard'   ? 'selected':'' ?>>Standard</option>
                <option value="trusted"    <?= ($org['trust_level']??'')==='trusted'             ? 'selected':'' ?>>Trusted (higher limits)</option>
                <option value="restricted" <?= ($org['trust_level']??'')==='restricted'          ? 'selected':'' ?>>Restricted (always to admin)</option>
              </select>
            </div>
            <div>
              <label class="detail-label">Max Attendees (auto-approve)</label>
              <input type="number" name="auto_approve_max_attendees" min="1" max="5000"
                value="<?= (int)($org['auto_approve_max_attendees'] ?? 300) ?>" class="form-ctrl">
            </div>
            <div>
              <label class="detail-label">Min Days in Advance</label>
              <input type="number" name="auto_approve_days_advance" min="0" max="365"
                value="<?= (int)($org['auto_approve_days_advance'] ?? 3) ?>" class="form-ctrl">
            </div>
            <div style="display:flex;flex-direction:column;justify-content:center;">
              <label class="detail-label">Open Events Only</label>
              <label style="display:flex;align-items:center;gap:8px;margin-top:6px;cursor:pointer;font-size:13px;">
                <input type="checkbox" name="auto_approve_open_only" value="1"
                  <?= (int)($org['auto_approve_open_only'] ?? 0) ? 'checked':'' ?> style="width:16px;height:16px;">
                Only auto-approve open-eligibility events
              </label>
            </div>
          </div>
          <button type="submit" class="btn-primary btn-sm"><i class="bi bi-save"></i> Save Settings</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

</main>
</div>

<!-- ASSIGN ORGANIZER MODAL -->
<div class="modal-overlay" id="assignModal" onclick="if(event.target===this)closeModal()">
  <div id="assignModalBox" style="background:#fff;border-radius:18px;max-width:500px;width:94%;position:relative;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,0.18);animation:popIn .2s ease;max-height:92vh;overflow-y:auto;">

    <!-- Banner -->
    <div style="background:linear-gradient(135deg,#1a0a0b,#3a1a1d);height:90px;display:flex;align-items:center;padding:0 28px;gap:14px;flex-shrink:0;">
      <div style="width:44px;height:44px;border-radius:50%;background:var(--red);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0;">
        <i class="bi bi-person-badge-fill" style="color:#fff;"></i>
      </div>
      <div>
        <div style="font-size:16px;font-weight:700;color:#fff;">Assign Organizer</div>
        <div id="assignDeptName" style="font-size:12px;color:rgba(255,255,255,0.6);margin-top:2px;"></div>
      </div>
      <button onclick="closeModal()" style="position:absolute;top:12px;right:14px;background:rgba(255,255,255,0.15);border:none;width:30px;height:30px;border-radius:50%;cursor:pointer;color:#fff;font-size:16px;display:flex;align-items:center;justify-content:center;transition:background .15s;" onmouseover="this.style.background='rgba(255,255,255,0.25)'" onmouseout="this.style.background='rgba(255,255,255,0.15)'">
        <i class="bi bi-x"></i>
      </button>
    </div>

    <!-- Body -->
    <div style="padding:24px 26px 26px;">

      <!-- ASSIGN FORM VIEW -->
      <div id="assignFormView">
        <p style="font-size:13px;color:var(--text-muted);margin-bottom:18px;line-height:1.6;">
          Select an existing organizer to manage event requests for this department. Any previous assignment will be archived automatically.
        </p>

        <form method="POST" action="actions/assign_dept_organizer.php" id="assignForm">
          <input type="hidden" name="department_id" id="assignDeptId">
          <input type="hidden" name="organizer_id"  id="assignOrgIdHidden">

          <!-- Label + Add button row -->
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;">
              Select Organizer <span style="color:#dc2626;">*</span>
            </label>
            <button type="button" onclick="showQuickCreate()" id="showQuickCreateBtn"
              style="display:flex;align-items:center;gap:5px;background:var(--red-light);color:var(--red);border:1.5px solid #fecaca;border-radius:7px;padding:4px 11px;font-size:11px;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s;"
              onmouseover="this.style.background='var(--red)';this.style.color='#fff'"
              onmouseout="this.style.background='var(--red-light)';this.style.color='var(--red)'">
              <i class="bi bi-plus-lg"></i> New Organizer
            </button>
          </div>

          <!-- Custom styled dropdown -->
          <div style="position:relative;" id="assignDropdownWrap">
            <button type="button" id="assignDropdownTrigger"
              onclick="toggleAssignDropdown()"
              style="width:100%;display:flex;align-items:center;gap:10px;padding:11px 14px;border:1.5px solid var(--border);border-radius:10px;background:#fff;cursor:pointer;font-family:inherit;font-size:13px;text-align:left;transition:border-color .15s;position:relative;">
              <div id="assignTriggerAvatar" style="width:30px;height:30px;border-radius:50%;background:var(--red-light);color:var(--red);font-size:12px;font-weight:700;display:none;align-items:center;justify-content:center;flex-shrink:0;"></div>
              <div style="flex:1;min-width:0;">
                <div id="assignTriggerName" style="font-weight:500;color:var(--text-secondary);">— Choose an organizer —</div>
                <div id="assignTriggerSub" style="font-size:11px;color:var(--text-muted);display:none;margin-top:1px;"></div>
              </div>
              <i class="bi bi-chevron-down" id="assignChevron" style="color:var(--text-muted);font-size:12px;flex-shrink:0;transition:transform .2s;"></i>
            </button>

            <!-- Dropdown list -->
            <div id="assignDropdownList"
              style="display:none;position:absolute;top:calc(100% + 5px);left:0;right:0;background:#fff;border:1.5px solid var(--border);border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,0.14);z-index:700;max-height:220px;overflow-y:auto;padding:6px;">

              <div id="assignOptList">
                <?php if (empty($eligibleUsers)): ?>
                <div style="padding:18px;text-align:center;font-size:13px;color:var(--text-muted);">
                  <i class="bi bi-person-x" style="font-size:20px;display:block;margin-bottom:6px;"></i>
                  No organizers yet. Create one with the button above.
                </div>
                <?php else: ?>
                <?php foreach ($eligibleUsers as $u):
                  $initial      = strtoupper(substr($u['full_name'], 0, 1));
                  $assignedDept = $u['assigned_dept_code'] ?? null;
                  $assignedId   = $u['assigned_dept_id']   ?? null;
                  $tagLabel     = $assignedDept ? $assignedDept : 'Unassigned';
                  $tagStyle     = $assignedDept
                    ? 'background:#dbeafe;color:#1d4ed8;'
                    : 'background:#f3f4f6;color:#6b7280;';
                ?>
                <div class="assign-opt"
                  data-id="<?= $u['id'] ?>"
                  data-name="<?= htmlspecialchars($u['full_name']) ?>"
                  data-email="<?= htmlspecialchars($u['email']) ?>"
                  data-assigned-dept="<?= htmlspecialchars($tagLabel) ?>"
                  data-assigned-id="<?= $assignedId ?? '' ?>"
                  data-initial="<?= $initial ?>"
                  onclick="selectAssignOrg(this)"
                  style="display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:8px;cursor:pointer;transition:background .12s;">
                  <div style="width:32px;height:32px;border-radius:50%;background:var(--red-light);color:var(--red);font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <?= $initial ?>
                  </div>
                  <div style="flex:1;min-width:0;">
                    <div style="font-size:13px;font-weight:600;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($u['full_name']) ?></div>
                    <div style="font-size:11px;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($u['email']) ?></div>
                  </div>
                  <span style="font-size:10px;font-weight:700;padding:2px 8px;border-radius:10px;flex-shrink:0;<?= $tagStyle ?>">
                    <?= htmlspecialchars($tagLabel) ?>
                  </span>
                  <i class="bi bi-check2 assign-check" style="color:var(--red);display:none;flex-shrink:0;font-size:15px;"></i>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
              </div>

            </div>
          </div>

          <!-- Reassign warning (shown only when picking someone already assigned) -->
          <div id="reassignWarning" style="display:none;margin-top:10px;padding:10px 14px;background:#fef3c7;border:1.5px solid #fcd34d;border-radius:9px;font-size:12px;color:#92400e;display:none;align-items:flex-start;gap:8px;">
            <i class="bi bi-arrow-repeat" style="flex-shrink:0;margin-top:1px;font-size:14px;"></i>
            <span id="reassignWarningText"></span>
          </div>

          <!-- Info notice -->
          <div style="display:flex;gap:10px;align-items:flex-start;background:#f0f9ff;border:1.5px solid #bae6fd;border-radius:10px;padding:11px 14px;font-size:12px;color:#0369a1;margin-top:14px;">
            <i class="bi bi-info-circle-fill" style="flex-shrink:0;margin-top:1px;"></i>
            <span>The selected organizer will manage all staff event requests for this department. Previous assignments are archived.</span>
          </div>

          <!-- Actions -->
          <div style="display:flex;gap:10px;margin-top:20px;">
            <button type="button" onclick="closeModal()"
              style="flex:1;padding:11px;border-radius:9px;border:1.5px solid var(--border);background:none;color:var(--text-secondary);font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;">
              Cancel
            </button>
            <button type="submit" id="assignSubmitBtn" disabled
              style="flex:2;padding:11px;border-radius:9px;border:none;background:#d1d5db;color:#9ca3af;font-size:13px;font-weight:700;cursor:not-allowed;display:flex;align-items:center;justify-content:center;gap:7px;font-family:inherit;transition:all .2s;">
              <i class="bi bi-check-lg"></i> Confirm Assignment
            </button>
          </div>
        </form>
      </div><!-- /#assignFormView -->

      <!-- QUICK CREATE VIEW -->
      <div id="quickCreateView" style="display:none;">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:18px;">
          <button type="button" onclick="hideQuickCreate()"
            style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:16px;padding:4px;display:flex;align-items:center;">
            <i class="bi bi-arrow-left"></i>
          </button>
          <div>
            <div style="font-size:15px;font-weight:700;color:var(--text-primary);">Create New Organizer</div>
            <div style="font-size:12px;color:var(--text-muted);">They will be added to the list and auto-selected.</div>
          </div>
        </div>

        <div id="quickCreateMsg" style="display:none;margin-bottom:14px;padding:10px 14px;border-radius:9px;font-size:13px;"></div>

        <div style="display:grid;gap:13px;">
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em;display:block;margin-bottom:5px;">Full Name *</label>
            <input id="qcFullName" type="text" placeholder="e.g. Juan dela Cruz"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;transition:border-color .15s;"
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
          </div>
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em;display:block;margin-bottom:5px;">Email Address *</label>
            <input id="qcEmail" type="email" placeholder="organizer@wmsu.edu.ph"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;transition:border-color .15s;"
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div>
              <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em;display:block;margin-bottom:5px;">Password *</label>
              <div style="position:relative;">
                <input id="qcPassword" type="password" placeholder="Min 6 characters"
                  style="width:100%;padding:10px 36px 10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;transition:border-color .15s;"
                  onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
                <button type="button" onclick="toggleQcPw()" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:14px;padding:0;">
                  <i class="bi bi-eye" id="qcPwEye"></i>
                </button>
              </div>
            </div>
            <div>
              <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em;display:block;margin-bottom:5px;">Username</label>
              <input id="qcUsername" type="text" placeholder="Optional"
                style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;transition:border-color .15s;"
                onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
            </div>
          </div>
        </div>

        <div style="display:flex;gap:10px;margin-top:20px;">
          <button type="button" onclick="hideQuickCreate()"
            style="flex:1;padding:11px;border-radius:9px;border:1.5px solid var(--border);background:none;color:var(--text-secondary);font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;">
            Back
          </button>
          <button type="button" onclick="submitQuickCreate()" id="qcSubmitBtn"
            style="flex:2;padding:11px;border-radius:9px;border:none;background:var(--red);color:#fff;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:7px;font-family:inherit;transition:background .15s;">
            <i class="bi bi-person-plus-fill"></i> Create & Select
          </button>
        </div>
      </div><!-- /#quickCreateView -->

    </div><!-- /.body -->
  </div>
</div>

<style>
.assign-opt:hover { background: var(--red-light); }
.assign-opt.selected { background: var(--red-light); }
@keyframes popIn { from{transform:scale(.95);opacity:0} to{transform:scale(1);opacity:1} }
</style>



<script>
function switchTab(tab) {
  ['depts','orgs'].forEach(t => {
    document.getElementById('panel' + t.charAt(0).toUpperCase() + t.slice(1)).style.display = t === tab ? '' : 'none';
    document.getElementById('tab'   + t.charAt(0).toUpperCase() + t.slice(1)).classList.toggle('active', t === tab);
  });
}

// ── Organizer data per department (for organizer info bar) ──
const deptOrganizerMap = <?php
  $jsOrgMap = [];
  foreach ($deptOrganizers as $row) {
    $jsOrgMap[$row['department_id']] = [
      'organizer_id'     => $row['organizer_id'] ?? null,
      'organizer_name'   => $row['organizer_name'] ?? null,
      'organizer_email'  => $row['organizer_email'] ?? null,
      'organizer_status' => $row['organizer_account_status'] ?? null,
      'assigned_at'      => $row['assigned_at'] ?? null,
      'dept_name'        => $row['dept_name'],
    ];
  }
  echo json_encode($jsOrgMap);
?>;

// ── Student filter data ──
const coursesByDept = <?php
  $jsMap = [];
  foreach ($deptOrganizers as $row) {
    $did = $row['department_id'];
    $jsMap[$did] = array_map(fn($c) => ['id'=>$c['id'],'code'=>$c['code'],'name'=>$c['name']], $coursesByDept[$did] ?? []);
  }
  echo json_encode($jsMap);
?>;

const studentsByCourse = <?php
  $jsStudents = [];
  foreach ($studentsByCourse as $cid => $list) {
    $jsStudents[$cid] = array_map(fn($s) => [
      'id'          => $s['id'],
      'full_name'   => $s['full_name'],
      'email'       => $s['email'],
      'course_name' => $s['course_name'] ?? '',
      'course_code' => $s['course_code'] ?? '',
      'dept_name'   => $s['dept_name'] ?? '',
      'dept_code'   => $s['dept_code'] ?? '',
    ], $list);
  }
  echo json_encode($jsStudents);
?>;

// Also flatten students by dept for "All courses in this dept"
const studentsByDept = <?php
  $jsByDept = [];
  foreach ($allStudents as $s) {
    $did = $s['department_id'];
    if (!$did) continue;
    if (!isset($jsByDept[$did])) $jsByDept[$did] = [];
    $jsByDept[$did][] = [
      'id'          => $s['id'],
      'full_name'   => $s['full_name'],
      'email'       => $s['email'],
      'course_name' => $s['course_name'] ?? '',
      'course_code' => $s['course_code'] ?? '',
      'dept_name'   => $s['dept_name'] ?? '',
      'dept_code'   => $s['dept_code'] ?? '',
    ];
  }
  echo json_encode($jsByDept);
?>;

function onDeptChange() {
  const deptId = document.getElementById('sfbDept').value;
  const courseSelect = document.getElementById('sfbCourse');
  const searchInput  = document.getElementById('sfbSearch');

  if (!deptId) {
    courseSelect.innerHTML = '<option value="">— Select Department First —</option>';
    courseSelect.disabled = true;
    searchInput.disabled = true;
    hideStudentPanel();
    return;
  }

  // Populate course dropdown: "All courses" + each course
  const courses = coursesByDept[deptId] || [];
  let opts = `<option value="__all__">All Courses in This Department</option>`;
  courses.forEach(c => {
    opts += `<option value="${c.id}">${c.code} — ${c.name}</option>`;
  });
  courseSelect.innerHTML = opts;
  courseSelect.disabled = false;
  searchInput.disabled = false;
  applyStudentFilter();
}

function applyStudentFilter() {
  const deptId   = document.getElementById('sfbDept').value;
  const courseId = document.getElementById('sfbCourse').value;
  const q        = document.getElementById('sfbSearch').value.toLowerCase().trim();

  if (!deptId) { hideStudentPanel(); return; }

  let students = [];
  if (!courseId || courseId === '__all__') {
    students = studentsByDept[deptId] || [];
  } else {
    students = studentsByCourse[courseId] || [];
  }

  // Apply search
  if (q) {
    students = students.filter(s =>
      s.full_name.toLowerCase().includes(q) ||
      s.email.toLowerCase().includes(q)
    );
  }

  renderStudentPanel(students, deptId, courseId);
}

function renderStudentPanel(students, deptId, courseId) {
  const panel     = document.getElementById('studentPanel');
  const titleEl   = document.getElementById('studentPanelTitle');
  const countEl   = document.getElementById('studentPanelCount');
  const tbody     = document.getElementById('studentTableBody');

  // Compute title
  const deptOpt   = document.getElementById('sfbDept');
  const courseOpt = document.getElementById('sfbCourse');
  const deptLabel = deptOpt.options[deptOpt.selectedIndex]?.text || '';
  const courseLabel = (!courseId || courseId === '__all__') ? 'All Courses' : (courseOpt.options[courseOpt.selectedIndex]?.text || '');

  titleEl.textContent  = `${deptLabel.split('—')[0].trim()} — ${courseLabel}`;
  countEl.textContent  = `${students.length} student${students.length !== 1 ? 's' : ''}`;

  if (students.length === 0) {
    tbody.innerHTML = `<tr><td colspan="6" class="no-students"><i class="bi bi-mortarboard"></i><p>No students found.</p></td></tr>`;
  } else {
    tbody.innerHTML = students.map(s => {
      const initials = s.full_name.split(' ').map(w => w[0]).join('').substring(0,2).toUpperCase();
      return `<tr>
        <td><div class="s-avatar">${initials}</div></td>
        <td style="font-weight:600;">${escHtml(s.full_name)}</td>
        <td style="color:var(--text-muted);font-size:12px;">${escHtml(s.email)}</td>
        <td>${s.course_code ? `<span class="s-course-badge">${escHtml(s.course_code)}</span> <span style="font-size:12px;">${escHtml(s.course_name)}</span>` : '<span style="color:var(--text-muted);font-size:11px;">—</span>'}</td>
        <td>${s.dept_code ? `<span class="s-dept-badge">${escHtml(s.dept_code)}</span>` : '—'}</td>
        <td><span style="background:#dcfce7;color:#16a34a;font-size:10px;font-weight:700;padding:2px 8px;border-radius:20px;">Active</span></td>
      </tr>`;
    }).join('');
  }

  panel.classList.add('visible');

  // Update organizer info bar for selected dept
  updateOrganizerBar(deptId);
}

// ── Organizer info bar ──────────────────────────────────────────────────────
let _currentPanelDeptId   = null;
let _currentPanelDeptName = null;
let _currentPanelOrgId    = null;

function updateOrganizerBar(deptId) {
  _currentPanelDeptId = deptId;
  const info     = deptOrganizerMap[deptId] || {};
  const hasOrg   = !!info.organizer_name;
  _currentPanelDeptName = info.dept_name || '';
  _currentPanelOrgId    = info.organizer_id || null;

  const barHas   = document.getElementById('orgBarHasOrg');
  const barNo    = document.getElementById('orgBarNoOrg');
  const barBtn   = document.getElementById('orgBarBtn');
  const btnLabel = document.getElementById('orgBarBtnLabel');

  if (hasOrg) {
    // Show organizer details
    const initial = info.organizer_name.split(' ').filter(Boolean).map(w=>w[0]).join('').substring(0,2).toUpperCase();
    document.getElementById('orgBarAvatar').textContent = initial;
    document.getElementById('orgBarName').textContent   = info.organizer_name;
    document.getElementById('orgBarEmail').textContent  = info.organizer_email || '';
    const statusEl = document.getElementById('orgBarStatus');
    if (info.organizer_status === 'suspended') {
      statusEl.innerHTML = `<span style="background:#fef2f2;color:#dc2626;font-size:10px;font-weight:700;padding:1px 7px;border-radius:20px;">Suspended</span>`;
    } else {
      statusEl.innerHTML = `<span style="background:#dcfce7;color:#16a34a;font-size:10px;font-weight:700;padding:1px 7px;border-radius:20px;">Active</span>`;
    }
    barHas.style.display = 'flex';
    barNo.style.display  = 'none';
    btnLabel.textContent = 'Change Organizer';
    barBtn.style.background   = '#fff';
    barBtn.style.color        = 'var(--red)';
    barBtn.style.border       = '1.5px solid var(--red)';
  } else {
    barHas.style.display = 'none';
    barNo.style.display  = 'flex';
    btnLabel.textContent = 'Assign Organizer';
    barBtn.style.background   = 'var(--red)';
    barBtn.style.color        = '#fff';
    barBtn.style.border       = '1.5px solid var(--red)';
  }
}

function triggerAssignFromPanel() {
  if (!_currentPanelDeptId) return;
  openAssignModal(parseInt(_currentPanelDeptId), _currentPanelDeptName, _currentPanelOrgId ? parseInt(_currentPanelOrgId) : null);
}

function hideStudentPanel() {
  document.getElementById('studentPanel').classList.remove('visible');
}

function clearStudentFilter() {
  document.getElementById('sfbDept').value   = '';
  document.getElementById('sfbCourse').innerHTML = '<option value="">— Select Department First —</option>';
  document.getElementById('sfbCourse').disabled  = true;
  document.getElementById('sfbSearch').value = '';
  document.getElementById('sfbSearch').disabled  = true;
  hideStudentPanel();
}

function escHtml(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function toggleCourses(btn, id) {
  btn.classList.toggle('open');
  const list = document.getElementById(id);
  list.classList.toggle('open');
}

function openAssignModal(deptId, deptName, currentOrganizerId) {
  document.getElementById('assignDeptId').value = deptId;
  document.getElementById('assignDeptName').textContent = '📁 ' + deptName;
  resetAssignDropdown();

  // Pre-select current organizer if one is already assigned
  if (currentOrganizerId) {
    const opts = document.querySelectorAll('.assign-opt');
    for (const opt of opts) {
      if (parseInt(opt.dataset.id) === currentOrganizerId) {
        selectAssignOrg(opt);
        break;
      }
    }
  }

  hideQuickCreate();
  document.getElementById('assignModal').classList.add('active');
}

function closeModal() {
  document.querySelectorAll('.modal-overlay').forEach(m => m.classList.remove('active'));
  closeAssignDropdown();
}

function toggleAssignDropdown() {
  const list    = document.getElementById('assignDropdownList');
  const chevron = document.getElementById('assignChevron');
  const trigger = document.getElementById('assignDropdownTrigger');
  const isOpen  = list.style.display === 'block';
  list.style.display      = isOpen ? 'none' : 'block';
  chevron.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
  trigger.style.borderColor = isOpen ? 'var(--border)' : 'var(--red)';
}

function closeAssignDropdown() {
  const list    = document.getElementById('assignDropdownList');
  const chevron = document.getElementById('assignChevron');
  const trigger = document.getElementById('assignDropdownTrigger');
  if (!list) return;
  list.style.display = 'none';
  if (chevron) chevron.style.transform = 'rotate(0deg)';
  if (trigger) trigger.style.borderColor = 'var(--border)';
}

function selectAssignOrg(el) {
  const currentDeptId = parseInt(document.getElementById('assignDeptId').value);

  // Clear previous selection
  document.querySelectorAll('.assign-opt').forEach(o => {
    o.classList.remove('selected');
    const chk = o.querySelector('.assign-check');
    if (chk) chk.style.display = 'none';
  });

  // Mark selected
  el.classList.add('selected');
  const chk = el.querySelector('.assign-check');
  if (chk) chk.style.display = '';

  // Update hidden input
  document.getElementById('assignOrgIdHidden').value = el.dataset.id;

  // Update trigger display
  const avatar = document.getElementById('assignTriggerAvatar');
  const name   = document.getElementById('assignTriggerName');
  const sub    = document.getElementById('assignTriggerSub');
  avatar.textContent    = el.dataset.initial;
  avatar.style.display  = 'flex';
  name.textContent      = el.dataset.name;
  name.style.color      = 'var(--text-primary)';
  name.style.fontWeight = '600';
  sub.textContent       = el.dataset.email;
  sub.style.display     = 'block';

  // Show reassign warning if this organizer is currently assigned elsewhere
  const theirDeptId   = parseInt(el.dataset.assignedId);
  const theirDeptName = el.dataset.assignedDept;
  const warning       = document.getElementById('reassignWarning');
  const warningText   = document.getElementById('reassignWarningText');
  if (theirDeptId && theirDeptId !== currentDeptId) {
    warningText.textContent = 'This organizer is currently assigned to ' + theirDeptName + '. Assigning them here will remove them from that department.';
    warning.style.display = 'flex';
  } else {
    warning.style.display = 'none';
  }

  // Enable submit button
  const btn = document.getElementById('assignSubmitBtn');
  if (btn) {
    btn.disabled           = false;
    btn.style.background   = 'var(--red)';
    btn.style.color        = '#fff';
    btn.style.cursor       = 'pointer';
  }

  closeAssignDropdown();
}

function resetAssignDropdown() {
  document.getElementById('assignOrgIdHidden').value = '';
  const avatar = document.getElementById('assignTriggerAvatar');
  const name   = document.getElementById('assignTriggerName');
  const sub    = document.getElementById('assignTriggerSub');
  if (avatar) { avatar.style.display = 'none'; avatar.textContent = ''; }
  if (name)   { name.textContent = '— Choose an organizer —'; name.style.color = 'var(--text-secondary)'; name.style.fontWeight = '500'; }
  if (sub)    { sub.style.display = 'none'; sub.textContent = ''; }
  document.querySelectorAll('.assign-opt').forEach(o => {
    o.classList.remove('selected');
    const chk = o.querySelector('.assign-check');
    if (chk) chk.style.display = 'none';
  });
  const warning = document.getElementById('reassignWarning');
  if (warning) warning.style.display = 'none';
  const btn = document.getElementById('assignSubmitBtn');
  if (btn) { btn.disabled = true; btn.style.background = '#d1d5db'; btn.style.color = '#9ca3af'; btn.style.cursor = 'not-allowed'; }
  closeAssignDropdown();
}

// ══════════════════════════════════════════════════════════════════════════════
// ── ADD DEPARTMENT MODAL ───────────────────────────────────────────────────
// ══════════════════════════════════════════════════════════════════════════════

function openAddDepartmentModal() {
  document.getElementById('addDeptModal').classList.add('active');
  document.getElementById('addDeptForm').reset();
}

function closeAddDeptModal() {
  document.getElementById('addDeptModal').classList.remove('active');
}

// ══════════════════════════════════════════════════════════════════════════════
// ── ADD COURSE MODAL ──────────────────────────────────────────────────────────
// ══════════════════════════════════════════════════════════════════════════════

function openAddCourseModal() {
  document.getElementById('addCourseModal').classList.add('active');
  document.getElementById('addCourseForm').reset();
}

function closeAddCourseModal() {
  document.getElementById('addCourseModal').classList.remove('active');
}

// ── Quick Create Organizer ──────────────────────────────────────────────

function showQuickCreate() {
  document.getElementById('assignFormView').style.display  = 'none';
  document.getElementById('quickCreateView').style.display = 'block';
  closeAssignDropdown();
}

function hideQuickCreate() {
  document.getElementById('quickCreateView').style.display = 'none';
  document.getElementById('assignFormView').style.display  = 'block';
  // Clear form
  ['qcFullName','qcEmail','qcPassword','qcUsername'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  const msg = document.getElementById('quickCreateMsg');
  if (msg) msg.style.display = 'none';
}

function toggleQcPw() {
  const inp  = document.getElementById('qcPassword');
  const icon = document.getElementById('qcPwEye');
  if (inp.type === 'password') { inp.type = 'text';     icon.className = 'bi bi-eye-slash'; }
  else                         { inp.type = 'password'; icon.className = 'bi bi-eye'; }
}

function submitQuickCreate() {
  const name     = document.getElementById('qcFullName').value.trim();
  const email    = document.getElementById('qcEmail').value.trim();
  const password = document.getElementById('qcPassword').value;
  const username = document.getElementById('qcUsername').value.trim();
  const msgEl    = document.getElementById('quickCreateMsg');
  const btn      = document.getElementById('qcSubmitBtn');

  if (!name || !email || !password) {
    showQcMsg('Full name, email, and password are required.', false); return;
  }
  if (password.length < 6) {
    showQcMsg('Password must be at least 6 characters.', false); return;
  }

  btn.disabled = true;
  btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Creating…';

  const fd = new FormData();
  fd.append('full_name', name);
  fd.append('email',     email);
  fd.append('password',  password);
  fd.append('username',  username);

  fetch('actions/create_organizer_quick.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-person-plus-fill"></i> Create & Select';
      if (d.success) {
        // Add new option to the dropdown list
        addOrganizerToDropdown(d.id, d.full_name, d.email);
        showQcMsg('Organizer created! Switching back…', true);
        setTimeout(() => {
          hideQuickCreate();
          // Auto-select the newly created organizer
          const newOpt = document.querySelector('.assign-opt[data-id="' + d.id + '"]');
          if (newOpt) selectAssignOrg(newOpt);
        }, 900);
      } else {
        showQcMsg(d.message || 'Could not create organizer.', false);
      }
    })
    .catch(() => {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-person-plus-fill"></i> Create & Select';
      showQcMsg('Server error. Please try again.', false);
    });
}

function showQcMsg(msg, ok) {
  const el = document.getElementById('quickCreateMsg');
  el.textContent  = msg;
  el.style.display = 'block';
  el.style.background = ok ? '#ecfdf5' : '#fef2f2';
  el.style.color      = ok ? '#065f46' : '#991b1b';
  el.style.border     = ok ? '1px solid #6ee7b7' : '1px solid #fca5a5';
  el.style.borderRadius = '9px';
}

function addOrganizerToDropdown(id, name, email) {
  const initial  = name.charAt(0).toUpperCase();
  const list     = document.getElementById('assignOptList');

  // Remove empty-state message if present
  const empty = list.querySelector('div:not(.assign-opt)');
  if (empty) empty.remove();

  const div = document.createElement('div');
  div.className = 'assign-opt';
  div.dataset.id          = id;
  div.dataset.name        = name;
  div.dataset.email       = email;
  div.dataset.assignedDept = 'Unassigned';
  div.dataset.assignedId  = '';
  div.dataset.initial     = initial;
  div.onclick = function() { selectAssignOrg(this); };
  div.style.cssText = 'display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:8px;cursor:pointer;transition:background .12s;';
  div.innerHTML = `
    <div style="width:32px;height:32px;border-radius:50%;background:var(--red-light);color:var(--red);font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">${initial}</div>
    <div style="flex:1;min-width:0;">
      <div style="font-size:13px;font-weight:600;color:var(--text-primary);">${name}</div>
      <div style="font-size:11px;color:var(--text-muted);">${email}</div>
    </div>
    <span style="font-size:10px;font-weight:700;padding:2px 8px;border-radius:10px;background:#f3f4f6;color:#6b7280;flex-shrink:0;">Unassigned</span>
    <i class="bi bi-check2 assign-check" style="color:var(--red);display:none;flex-shrink:0;font-size:15px;"></i>
  `;
  list.prepend(div);
}

// Close assign dropdown when clicking outside
document.addEventListener('click', function(e) {
  const wrap = document.getElementById('assignDropdownWrap');
  if (wrap && !wrap.contains(e.target)) closeAssignDropdown();
});
</script>

<!-- ════════════════════════════════════════════════════════════════ -->
<!-- ADD DEPARTMENT MODAL -->
<!-- ════════════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="addDeptModal" onclick="if(event.target===this)closeAddDeptModal()">
  <div style="background:#fff;border-radius:18px;max-width:500px;width:94%;position:relative;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,0.18);animation:popIn .2s ease;">
    
    <!-- Header -->
    <div style="background:linear-gradient(135deg,#1a0a0b,#3a1a1d);height:90px;display:flex;align-items:center;padding:0 28px;gap:14px;flex-shrink:0;">
      <div style="width:44px;height:44px;border-radius:50%;background:var(--red);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0;">
        <i class="bi bi-building-add" style="color:#fff;"></i>
      </div>
      <div>
        <div style="font-size:16px;font-weight:700;color:#fff;">Add Department</div>
        <div style="font-size:12px;color:rgba(255,255,255,0.6);margin-top:2px;">Create a new department</div>
      </div>
      <button onclick="closeAddDeptModal()" style="position:absolute;top:12px;right:14px;background:rgba(255,255,255,0.15);border:none;width:30px;height:30px;border-radius:50%;cursor:pointer;color:#fff;font-size:16px;display:flex;align-items:center;justify-content:center;transition:background .15s;" onmouseover="this.style.background='rgba(255,255,255,0.25)'" onmouseout="this.style.background='rgba(255,255,255,0.15)'">
        <i class="bi bi-x"></i>
      </button>
    </div>

    <!-- Body -->
    <div style="padding:24px 26px 26px;">
      <form method="POST" action="actions/add_department.php" id="addDeptForm">
        <div style="display:grid;gap:14px;margin-bottom:20px;">
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;display:block;margin-bottom:6px;">
              Department Code <span style="color:#dc2626;">*</span>
            </label>
            <input type="text" name="dept_code" placeholder="e.g. CCS, CBA, CED" maxlength="10"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;transition:border-color .15s;" required
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
          </div>
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;display:block;margin-bottom:6px;">
              Department Name <span style="color:#dc2626;">*</span>
            </label>
            <input type="text" name="dept_name" placeholder="e.g. College of Computing Studies" maxlength="200"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;transition:border-color .15s;" required
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
          </div>
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;display:block;margin-bottom:6px;">
              Description (Optional)
            </label>
            <textarea name="dept_description" placeholder="Brief description of the department..." rows="3" maxlength="500"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;resize:vertical;transition:border-color .15s;"
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'"></textarea>
          </div>
        </div>

        <div style="display:flex;gap:10px;">
          <button type="button" onclick="closeAddDeptModal()"
            style="flex:1;padding:11px;border-radius:9px;border:1.5px solid var(--border);background:none;color:var(--text-secondary);font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;">
            Cancel
          </button>
          <button type="submit"
            style="flex:2;padding:11px;border-radius:9px;border:none;background:var(--red);color:#fff;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:7px;font-family:inherit;transition:background .15s;"
            onmouseover="this.style.opacity='.85'" onmouseout="this.style.opacity='1'">
            <i class="bi bi-plus-lg"></i> Create Department
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ════════════════════════════════════════════════════════════════ -->
<!-- ADD COURSE MODAL -->
<!-- ════════════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="addCourseModal" onclick="if(event.target===this)closeAddCourseModal()">
  <div style="background:#fff;border-radius:18px;max-width:500px;width:94%;position:relative;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,0.18);animation:popIn .2s ease;">
    
    <!-- Header -->
    <div style="background:linear-gradient(135deg,#1a0a0b,#3a1a1d);height:90px;display:flex;align-items:center;padding:0 28px;gap:14px;flex-shrink:0;">
      <div style="width:44px;height:44px;border-radius:50%;background:var(--red);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0;">
        <i class="bi bi-book-plus" style="color:#fff;"></i>
      </div>
      <div>
        <div style="font-size:16px;font-weight:700;color:#fff;">Add Course</div>
        <div style="font-size:12px;color:rgba(255,255,255,0.6);margin-top:2px;">Create a new course</div>
      </div>
      <button onclick="closeAddCourseModal()" style="position:absolute;top:12px;right:14px;background:rgba(255,255,255,0.15);border:none;width:30px;height:30px;border-radius:50%;cursor:pointer;color:#fff;font-size:16px;display:flex;align-items:center;justify-content:center;transition:background .15s;" onmouseover="this.style.background='rgba(255,255,255,0.25)'" onmouseout="this.style.background='rgba(255,255,255,0.15)'">
        <i class="bi bi-x"></i>
      </button>
    </div>

    <!-- Body -->
    <div style="padding:24px 26px 26px;">
      <form method="POST" action="actions/add_course.php" id="addCourseForm">
        <div style="display:grid;gap:14px;margin-bottom:20px;">
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;display:block;margin-bottom:6px;">
              Department <span style="color:#dc2626;">*</span>
            </label>
            <select name="course_dept_id"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;background:#fff;cursor:pointer;transition:border-color .15s;" required
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
              <option value="">— Select Department —</option>
              <?php foreach ($deptOrganizers as $row): ?>
              <option value="<?= $row['department_id'] ?>"><?= htmlspecialchars($row['dept_code']) ?> — <?= htmlspecialchars($row['dept_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;display:block;margin-bottom:6px;">
              Course Code <span style="color:#dc2626;">*</span>
            </label>
            <input type="text" name="course_code" placeholder="e.g. BSCS, BSIT, MIT" maxlength="30"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;transition:border-color .15s;" required
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
          </div>
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;display:block;margin-bottom:6px;">
              Course Name <span style="color:#dc2626;">*</span>
            </label>
            <input type="text" name="course_name" placeholder="e.g. Bachelor of Science in Computer Science" maxlength="200"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;transition:border-color .15s;" required
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
          </div>
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.07em;display:block;margin-bottom:6px;">
              Level <span style="color:#dc2626;">*</span>
            </label>
            <select name="course_level"
              style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;outline:none;font-family:inherit;background:#fff;cursor:pointer;transition:border-color .15s;" required
              onfocus="this.style.borderColor='var(--red)'" onblur="this.style.borderColor='var(--border)'">
              <option value="undergraduate">Undergraduate (4-year)</option>
              <option value="associate">Associate</option>
              <option value="diploma">Diploma</option>
              <option value="graduate">Graduate</option>
            </select>
          </div>
        </div>

        <div style="display:flex;gap:10px;">
          <button type="button" onclick="closeAddCourseModal()"
            style="flex:1;padding:11px;border-radius:9px;border:1.5px solid var(--border);background:none;color:var(--text-secondary);font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;">
            Cancel
          </button>
          <button type="submit"
            style="flex:2;padding:11px;border-radius:9px;border:none;background:var(--red);color:#fff;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:7px;font-family:inherit;transition:background .15s;"
            onmouseover="this.style.opacity='.85'" onmouseout="this.style.opacity='1'">
            <i class="bi bi-plus-lg"></i> Create Course
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

</script>
</body>
</html>