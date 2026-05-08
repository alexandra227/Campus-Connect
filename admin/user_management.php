<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_once '../audit_helper.php';
require_login('admin');

$active_page = 'users';
$admin_id    = (int)$_SESSION['user_id'];

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$success_msg = ($flash['type'] ?? '') === 'success' ? ($flash['msg'] ?? '') : '';
$error_msg   = ($flash['type'] ?? '') === 'error'   ? ($flash['msg'] ?? '') : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'create') {
    $full_name     = trim($_POST['full_name'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $username      = trim($_POST['username'] ?? '');
    $password      = $_POST['password'] ?? '';
    $role          = $_POST['role'] ?? 'student';
    $department_id = (int)($_POST['department_id'] ?? 0) ?: null;
    if ($full_name && $email && $password) {
      // Guard: check the authoritative map table for existing assignment
      if ($role === 'organizer' && $department_id) {
        $existingOrg = $pdo->prepare("SELECT dom.organizer_id FROM dept_organizer_map dom WHERE dom.department_id = ? AND dom.is_active = 1");
        $existingOrg->execute([$department_id]);
        if ($existingOrg->fetch()) {
          $error_msg = 'This department already has an organizer assigned. Use Assign Organizer on the Departments page to reassign.';
          goto end_create_block;
        }
      }
      $hashed = password_hash($password, PASSWORD_DEFAULT);
      try {
        $pdo->prepare("INSERT INTO users (full_name, username, email, password, role, department_id, created_at) VALUES (?,?,?,?,?,?,NOW())")
            ->execute([$full_name, $username ?: null, $email, $hashed, $role, $department_id]);
        $new_id = (int)$pdo->lastInsertId();
        audit_log($pdo, $admin_id, 'user.create', 'user', $new_id, $full_name, "Role: $role | Email: $email");

        // Auto-register in dept_organizer_map so assignment is active immediately
        if ($role === 'organizer' && $department_id) {
          assign_dept_organizer($pdo, $department_id, $new_id, $admin_id);
        }

        $success_msg = "Account created for $full_name.";
      } catch (PDOException $e) {
        $error_msg = 'Email or username already exists.';
      }
    } else { $error_msg = 'Full name, email, and password are required.'; }
    end_create_block:

  } elseif ($action === 'delete') {
    $id = (int)($_POST['user_id'] ?? 0);
    if (!$id || $id === $admin_id) {
      $error_msg = 'Cannot delete your own account.';
    } else {
      $s = $pdo->prepare("SELECT full_name, role FROM users WHERE id=?"); $s->execute([$id]);
      $target = $s->fetch(PDO::FETCH_ASSOC);
      if (!$target) {
        $error_msg = 'User not found.';
      } else {
        $name = $target['full_name'];
        $can_delete = true;
        // Guard 1: last admin?
        if ($target['role'] === 'admin') {
$admin_count = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
          if ($admin_count <= 1) { $error_msg = "Cannot delete \"$name\" — they are the only admin."; $can_delete = false; }
        }
        // Guard 2: organizer with active events?
        if ($can_delete && $target['role'] === 'organizer') {
$ev = $pdo->prepare("SELECT COUNT(*) FROM events WHERE organizer_id=? AND status IN ('pending','approved','ongoing')");
          $ev->execute([$id]);
          $active_count = (int)$ev->fetchColumn();
          if ($active_count > 0) { $error_msg = "Cannot delete \"$name\" — they own $active_count active event(s). Close or reassign first."; $can_delete = false; }
        }
        if ($can_delete) {
          $att = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE user_id=?"); $att->execute([$id]);
          $att_count = (int)$att->fetchColumn();
audit_log($pdo, $admin_id, 'user.delete', 'user', $id, $name, "Hard delete. Had $att_count attendance record(s). Role: {$target['role']}.");
          $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
$success_msg = "User \"$name\" deleted." . ($att_count ? " ($att_count attendance record(s) also removed.)" : '');
        }
      }
    }

  } elseif ($action === 'change_role') {
    $id      = (int)($_POST['user_id'] ?? 0);
    $newRole = $_POST['new_role'] ?? '';
    if ($id > 0 && in_array($newRole, ['student','organizer','officer','admin'])) {
      $pdo->prepare("UPDATE users SET role=? WHERE id=?")->execute([$newRole, $id]);
      $s = $pdo->prepare("SELECT full_name FROM users WHERE id=?"); $s->execute([$id]);
      $name = $s->fetchColumn();
      audit_log($pdo, $admin_id, 'user.role_change', 'user', $id, $name, "New role: $newRole");
      $success_msg = "Role updated to $newRole.";
    }
  }
}

$departments   = get_departments($pdo);
$filter_role   = $_GET['role']   ?? 'all';
$filter_status = $_GET['status'] ?? 'all';
$search        = trim($_GET['q'] ?? '');

$where  = [];
$params = [];
if ($filter_role !== 'all')   { $where[] = "u.role = ?";   $params[] = $filter_role; }
if ($filter_status !== 'all') { $where[] = "u.status = ?"; $params[] = $filter_status; }
if ($search !== '') {
  $where[]  = "(u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?)";
  $like = "%$search%"; $params[] = $like; $params[] = $like; $params[] = $like;
}
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT u.*,
           d.name    AS department_name,
           d.code    AS dept_code,
           c.code    AS course_code,
           c.name    AS course_name,
           o.name    AS org_name,
           o.acronym AS org_acronym
    FROM users u
    LEFT JOIN departments   d ON u.department_id = d.id
    LEFT JOIN courses       c ON u.course_id     = c.id
    LEFT JOIN organizations o ON u.org_id        = o.id
    $whereSQL
    ORDER BY u.created_at DESC
");
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$cnt_students  = $pdo->query("SELECT COUNT(*) FROM users WHERE role='student' AND status='active'")->fetchColumn();
$cnt_organizers= $pdo->query("SELECT COUNT(*) FROM users WHERE role='organizer' AND status='active'")->fetchColumn();
$cnt_officers  = $pdo->query("SELECT COUNT(*) FROM users WHERE role='officer' AND status='active'")->fetchColumn();
$cnt_admins    = $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND status='active'")->fetchColumn();
$cnt_suspended = $pdo->query("SELECT COUNT(*) FROM users WHERE status='suspended'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>User Management – CampusConnect Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
  <style>
    .search-bar{display:flex;align-items:center;gap:10px;margin-bottom:16px;flex-wrap:wrap}
    .search-bar input{flex:1;min-width:200px;padding:9px 14px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;outline:none;font-family:inherit}
    .search-bar input:focus{border-color:var(--red)}
    .filter-select{padding:8px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;background:#fff;cursor:pointer}
    .filter-select:focus{outline:none;border-color:var(--red)}
    .badge-suspended{background:#fee2e2;color:#b91c1c;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600}
    .badge-active{background:#dcfce7;color:#15803d;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600}
    .badge-admin{background:#fef3c7;color:#92400e;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600}
    .badge-organizer{background:#ede9fe;color:#6d28d9;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600}
    .badge-student{background:#dbeafe;color:#1d4ed8;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600}
    .badge-officer{background:#d1fae5;color:#065f46;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600}
    .bulk-bar{display:none;align-items:center;gap:10px;padding:10px 16px;background:#fff3cd;border:1.5px solid #fbbf24;border-radius:10px;margin-bottom:12px;font-size:13px;font-weight:500}
    .bulk-bar.visible{display:flex}
    .btn-bulk-apply{padding:6px 14px;background:var(--red);color:#fff;border:none;border-radius:7px;font-size:13px;font-weight:600;cursor:pointer}
    .btn-bulk-apply:hover{background:var(--red-dark)}
    .action-btn{width:30px;height:30px;border:none;border-radius:7px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;font-size:14px}
    .action-btn.danger{background:#fee2e2;color:#b91c1c}
    .action-btn.warning{background:#fef3c7;color:#92400e}
    .action-btn.info{background:#ede9fe;color:#6d28d9}
    .action-btn.success{background:#dcfce7;color:#15803d}
    .action-btn:hover{opacity:.8}
    .modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:900;align-items:center;justify-content:center}
    .modal-overlay.open{display:flex}
    .modal-box{background:#fff;border-radius:16px;width:100%;max-width:460px;padding:28px;position:relative;max-height:90vh;overflow-y:auto}
    .modal-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px}
    .modal-header h4{font-size:15px;font-weight:600}
    .modal-close{background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted)}
    .modal-actions{display:flex;gap:10px;margin-top:20px}
    .btn-save{padding:9px 20px;background:var(--red);color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer}
    .btn-save:hover{background:var(--red-dark)}
    .btn-cancel-modal{padding:9px 20px;background:var(--bg-page);color:var(--text-secondary);border:1.5px solid var(--border);border-radius:8px;font-size:13px;cursor:pointer}
    .form-group{margin-bottom:14px}
    .form-group label{display:block;font-size:12px;font-weight:600;color:var(--text-secondary);margin-bottom:5px}
    .form-group input,.form-group select,.form-group textarea{width:100%;padding:9px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;outline:none}
    .form-group input:focus,.form-group select:focus{border-color:var(--red)}
    .form-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    @media(max-width:500px){.form-row{grid-template-columns:1fr}}
    .stat-mini{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px}
    .stat-mini-card{flex:1;min-width:100px;background:#fff;border:1.5px solid var(--border);border-radius:12px;padding:14px 16px;text-align:center;text-decoration:none;display:block;transition:border-color .15s}
    .stat-mini-card:hover{border-color:var(--red)}
    .stat-mini-card.active{border-color:var(--red);background:var(--red-light)}
    .stat-mini-num{font-size:22px;font-weight:700;color:var(--text-primary)}
    .stat-mini-lbl{font-size:11px;color:var(--text-muted);margin-top:2px}
    .log-drawer{position:fixed;right:0;top:0;bottom:0;width:400px;background:#fff;border-left:1.5px solid var(--border);box-shadow:-4px 0 24px rgba(0,0,0,.08);z-index:800;transform:translateX(100%);transition:transform .25s ease;display:flex;flex-direction:column}
    .log-drawer.open{transform:translateX(0)}
    .log-drawer-header{padding:20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-shrink:0}
    .log-entries{flex:1;overflow-y:auto;padding:0}
    .log-entry{display:flex;gap:12px;padding:12px 16px;border-bottom:1px solid var(--border)}
    .log-icon{width:32px;height:32px;border-radius:50%;background:var(--bg-page);display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0}
    .log-body{flex:1;min-width:0}
    .log-action{font-size:12px;font-weight:600;color:var(--text-primary)}
    .log-detail{font-size:11px;color:var(--text-muted);margin-top:2px;word-break:break-word}
    .log-time{font-size:10px;color:var(--text-muted);margin-top:3px}
    .alert-success{background:#dcfce7;color:#15803d;border:1px solid #bbf7d0;border-radius:8px;padding:10px 14px;margin-bottom:14px;font-size:13px}
    .alert-error{background:#fee2e2;color:#b91c1c;border:1px solid #fecaca;border-radius:8px;padding:10px 14px;margin-bottom:14px;font-size:13px}
    input[type=checkbox]{width:15px;height:15px;accent-color:var(--red);cursor:pointer}
    tr.suspended-row{opacity:.7;background:#fef9f9}
    .login-history-table{width:100%;border-collapse:collapse;font-size:12px}
    .login-history-table th{padding:8px 12px;text-align:left;background:var(--bg-page);font-weight:600;font-size:11px;color:var(--text-secondary)}
    .login-history-table td{padding:8px 12px;border-bottom:1px solid var(--border)}
  </style>
</head>
<body>

<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>
<div class="main">

  <div class="page-header">
    <div>
      <div class="page-title">User Management</div>
      <div class="page-sub">Manage accounts · suspend · reset passwords · view activity</div>
    </div>
    <div style="display:flex;gap:8px;">
      <button onclick="openDrawer()" style="padding:9px 16px;background:#6b7280;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;">
        <i class="bi bi-clock-history"></i> Audit Log
      </button>
      <button class="btn-primary" onclick="openCreateUser()">
        <i class="bi bi-person-plus"></i> Add User
      </button>
    </div>
  </div>

  <?php if ($success_msg): ?><div class="alert alert-success"><i class="bi bi-check-circle"></i> <?= htmlspecialchars($success_msg) ?></div><?php endif; ?>
  <?php if ($error_msg):   ?><div class="alert alert-error"><i class="bi bi-exclamation-circle"></i> <?= htmlspecialchars($error_msg) ?></div><?php endif; ?>

  <!-- Stat Cards -->
  <div class="stat-mini">
    <a href="user_management.php" class="stat-mini-card <?= ($filter_role==='all'&&$filter_status==='all'&&!$search)?'active':'' ?>">
      <div class="stat-mini-num"><?= $cnt_students+$cnt_organizers+$cnt_officers+$cnt_admins ?></div>
      <div class="stat-mini-lbl">All Users</div>
    </a>
    <a href="user_management.php?role=student" class="stat-mini-card <?= $filter_role==='student'?'active':'' ?>">
      <div class="stat-mini-num"><?= $cnt_students ?></div>
      <div class="stat-mini-lbl">Students</div>
    </a>
    <a href="user_management.php?role=organizer" class="stat-mini-card <?= $filter_role==='organizer'?'active':'' ?>">
      <div class="stat-mini-num"><?= $cnt_organizers ?></div>
      <div class="stat-mini-lbl">Organizers</div>
    </a>
    <a href="user_management.php?role=officer" class="stat-mini-card <?= $filter_role==='officer'?'active':'' ?>">
      <div class="stat-mini-num"><?= $cnt_officers ?></div>
      <div class="stat-mini-lbl">Officers</div>
    </a>
    <a href="user_management.php?role=admin" class="stat-mini-card <?= $filter_role==='admin'?'active':'' ?>">
      <div class="stat-mini-num"><?= $cnt_admins ?></div>
      <div class="stat-mini-lbl">Admins</div>
    </a>
    <a href="user_management.php?status=suspended" class="stat-mini-card <?= $filter_status==='suspended'?'active':'' ?>">
      <div class="stat-mini-num" style="color:#b91c1c;"><?= $cnt_suspended ?></div>
      <div class="stat-mini-lbl">Suspended</div>
    </a>
  </div>

  <!-- Search & Filters -->
  <form method="GET" class="search-bar">
    <i class="bi bi-search" style="color:var(--text-muted);font-size:15px;"></i>
    <input type="text" name="q" placeholder="Search by name, email or username…" value="<?= htmlspecialchars($search) ?>">
    <select name="role" class="filter-select" onchange="this.form.submit()">
      <option value="all"       <?= $filter_role==='all'       ?'selected':'' ?>>All Roles</option>
      <option value="student"   <?= $filter_role==='student'   ?'selected':'' ?>>Students</option>
      <option value="organizer" <?= $filter_role==='organizer' ?'selected':'' ?>>Organizers</option>
      <option value="officer"   <?= $filter_role==='officer'   ?'selected':'' ?>>Officers</option>
      <option value="admin"     <?= $filter_role==='admin'     ?'selected':'' ?>>Admins</option>
    </select>
    <select name="status" class="filter-select" onchange="this.form.submit()">
      <option value="all"       <?= $filter_status==='all'       ?'selected':'' ?>>All Status</option>
      <option value="active"    <?= $filter_status==='active'    ?'selected':'' ?>>Active</option>
      <option value="suspended" <?= $filter_status==='suspended' ?'selected':'' ?>>Suspended</option>
    </select>
    <button type="submit" class="btn-save" style="padding:9px 16px;"><i class="bi bi-search"></i> Search</button>
    <?php if ($search||$filter_role!=='all'||$filter_status!=='all'): ?>
      <a href="user_management.php" style="font-size:12px;color:var(--text-muted);text-decoration:none;white-space:nowrap;">✕ Clear</a>
    <?php endif; ?>
  </form>

  <!-- Bulk Actions -->
  <form method="POST" action="actions/bulk_user_action.php" id="bulkForm">
    <div class="bulk-bar" id="bulkBar">
      <i class="bi bi-check2-square"></i>
      <span id="bulkCount">0</span> user(s) selected
      <select name="bulk_action" class="filter-select" style="padding:6px 10px;">
        <option value="">— Choose action —</option>
        <option value="suspend">Suspend selected</option>
        <option value="activate">Reactivate selected</option>
        <option value="delete">Delete selected</option>
      </select>
      <button type="submit" class="btn-bulk-apply" onclick="return confirmBulk()">Apply</button>
      <button type="button" style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:18px;line-height:1;" onclick="clearSelection()">✕</button>
    </div>

    <div class="card">
      <div class="card-header">
        <h4>Users <span style="font-weight:400;color:var(--text-muted);font-size:13px;">(<?= count($users) ?>)</span></h4>
      </div>
      <?php if (empty($users)): ?>
      <div class="empty-state"><i class="bi bi-people"></i><p>No users match your filters.</p></div>
      <?php else: ?>
      <div style="overflow-x:auto;">
      <table class="data-table">
        <thead>
          <tr>
            <th style="width:36px;"><input type="checkbox" id="selectAll" onchange="toggleAll(this)" title="Select all"></th>
            <th>User</th><th>Role</th><th>Status</th><th>Department</th><th>Joined</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u):
            $isSelf      = ((int)$u['id'] === $admin_id);
            $isSuspended = (($u['status'] ?? 'active') === 'suspended');
            $roleBadge   = match($u['role']) { 'admin'=>'badge-admin','organizer'=>'badge-organizer','officer'=>'badge-officer', default=>'badge-student' };
            $roleLabel   = match($u['role']) { 'organizer'=>'Organizer','admin'=>'Admin','officer'=>'Officer', default=>'Student' };
          ?>
          <tr class="<?= $isSuspended?'suspended-row':'' ?>">
            <td>
              <?php if (!$isSelf): ?>
              <input type="checkbox" name="user_ids[]" value="<?= $u['id'] ?>" class="row-check" onchange="updateBulkBar()">
              <?php endif; ?>
            </td>
            <td>
              <div class="user-cell">
                <div class="user-avatar" style="<?= $isSuspended?'opacity:.5':'' ?>"><?= strtoupper(substr($u['full_name']??'?',0,1)) ?></div>
                <div>
                  <div class="user-name"><?= htmlspecialchars($u['full_name']??'') ?><?= $isSelf?' <span style="font-size:10px;color:var(--text-muted);">(you)</span>':'' ?></div>
                  <div class="user-email"><?= htmlspecialchars($u['email']??'') ?></div>
                </div>
              </div>
            </td>
            <td><span class="badge <?= $roleBadge ?>"><?= $roleLabel ?></span></td>
            <td>
              <?php if ($isSuspended): ?>
                <span class="badge badge-suspended"><i class="bi bi-slash-circle" style="font-size:10px;"></i> Suspended</span>
              <?php else: ?>
                <span class="badge badge-active"><i class="bi bi-check-circle" style="font-size:10px;"></i> Active</span>
              <?php endif; ?>
            </td>
            <td style="font-size:12px;color:var(--text-secondary);">
              <?php if ($u['role'] === 'student'): ?>
                <?php if ($u['student_id'] ?? ''): ?>
                <div style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($u['student_id']) ?></div>
                <?php endif; ?>
                <div><?= htmlspecialchars($u['department_name'] ?? '—') ?></div>
                <div style="color:var(--text-muted);"><?= htmlspecialchars($u['course_code'] ?? $u['course'] ?? '—') ?> &bull; <?= htmlspecialchars($u['year_level'] ?? '—') ?></div>
              <?php elseif ($u['role'] === 'organizer'): ?>
                <?php if ($u['department_name'] ?? ''): ?>
                <div><?= htmlspecialchars($u['department_name']) ?></div>
                <?php else: ?>
                <span style="color:#dc2626;"><i class="bi bi-exclamation-circle"></i> No dept assigned</span>
                <?php endif; ?>
              <?php elseif ($u['role'] === 'officer'): ?>
                <div><?= htmlspecialchars($u['org_name'] ?? '—') ?><?php if ($u['org_acronym'] ?? ''): ?> <span style="color:var(--text-muted);">(<?= htmlspecialchars($u['org_acronym']) ?>)</span><?php endif; ?></div>
                <div style="color:var(--text-muted);"><?= htmlspecialchars($u['department_name'] ?? '—') ?></div>
              <?php else: ?>
                <?= htmlspecialchars($u['department_name'] ?? '—') ?>
              <?php endif; ?>
            </td>
            <td style="color:var(--text-muted);font-size:12px;white-space:nowrap;"><?= $u['created_at'] ? date('M j, Y',strtotime($u['created_at'])) : '—' ?></td>
            <td>
              <div class="table-actions" style="gap:4px;flex-wrap:nowrap;">
                <?php if (!$isSelf): ?>
                <!-- Role change -->
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="action" value="change_role">
                  <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                  <select name="new_role" class="filter-select" style="padding:4px 6px;font-size:11px;" onchange="this.form.submit()" title="Change role">
                    <option value="student"   <?= $u['role']==='student'   ?'selected':'' ?>>Student</option>
                    <option value="organizer" <?= $u['role']==='organizer' ?'selected':'' ?>>Organizer</option>
                    <option value="officer"   <?= $u['role']==='officer'   ?'selected':'' ?>>Officer</option>
                    <option value="admin"     <?= $u['role']==='admin'     ?'selected':'' ?>>Admin</option>
                  </select>
                </form>
                <!-- Reset password -->
                <button type="button" class="action-btn info" title="Reset Password"
                  onclick="openResetPw(<?= $u['id'] ?>, '<?= addslashes(htmlspecialchars($u['full_name'])) ?>')">
                  <i class="bi bi-key"></i>
                </button>
                <!-- Suspend / Reactivate -->
                <?php if ($isSuspended): ?>
                <button type="button" class="action-btn success" title="Reactivate Account"
                  onclick="openSuspend(<?= $u['id'] ?>,'<?= addslashes(htmlspecialchars($u['full_name'])) ?>','activate')">
                  <i class="bi bi-person-check"></i>
                </button>
                <?php else: ?>
                <button type="button" class="action-btn warning" title="Suspend Account"
                  onclick="openSuspend(<?= $u['id'] ?>,'<?= addslashes(htmlspecialchars($u['full_name'])) ?>','suspend')">
                  <i class="bi bi-slash-circle"></i>
                </button>
                <?php endif; ?>
                <!-- Login history -->
                <button type="button" class="action-btn info" title="Login History"
                  onclick="viewLoginHistory(<?= $u['id'] ?>,'<?= addslashes(htmlspecialchars($u['full_name'])) ?>')">
                  <i class="bi bi-clock-history"></i>
                </button>
                <!-- Delete -->
                <form method="POST" style="display:inline;" onsubmit="return confirm('Permanently delete this user? This cannot be undone.')">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                  <button type="submit" class="action-btn danger" title="Delete user"><i class="bi bi-trash"></i></button>
                </form>
                <?php else: ?>
                <span style="font-size:11px;color:var(--text-muted);">—</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php endif; ?>
    </div>
  </form><!-- /bulkForm -->

</div><!-- /main -->
</div><!-- /layout -->

<!-- ══════════════════════════════════════════════════════════════
     MODALS
══════════════════════════════════════════════════════════════ -->

<!-- Create User -->
<div class="modal-overlay" id="createUserModal" onclick="if(event.target===this)closeCreateUser()">
  <div class="modal-box">
    <div class="modal-header">
      <h4><i class="bi bi-person-plus"></i> Add New User</h4>
      <button class="modal-close" onclick="closeCreateUser()"><i class="bi bi-x"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="create">
      <div class="form-row">
        <div class="form-group"><label>Full Name *</label><input type="text" name="full_name" required placeholder="e.g. Juan dela Cruz"></div>
        <div class="form-group"><label>Username</label><input type="text" name="username" placeholder="e.g. jdelacruz"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Email *</label><input type="email" name="email" required placeholder="email@wmsu.edu.ph"></div>
        <div class="form-group"><label>Password *</label><input type="password" name="password" required placeholder="Min. 6 characters" minlength="6"></div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Role</label>
          <select name="role" id="createUserRole" onchange="handleRoleChange()">
            <option value="student">Student</option>
            <option value="organizer">Organizer (one per dept)</option>
            <option value="officer">Officer</option>
            <option value="admin">Admin</option>
          </select>
          <div id="organizerWarning" style="display:none;margin-top:6px;font-size:11px;color:#d97706;background:#fef9c3;padding:6px 10px;border-radius:6px;border:1px solid #fbbf24;">
            <i class="bi bi-exclamation-triangle"></i> Only one organizer allowed per department. The system will block creation if the selected department already has one.
          </div>
        </div>
        <div class="form-group">
          <label id="deptFieldLabel">Department <span id="deptRequired" style="color:#dc2626;">*</span><span id="deptOptional" style="display:none;font-size:11px;font-weight:400;color:var(--text-muted);"> (optional — assign later in Departments)</span></label>
          <select name="department_id" id="createUserDept">
            <option value="">— Select —</option>
            <?php foreach ($departments as $d): ?>
            <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-actions">
        <button type="submit" class="btn-save"><i class="bi bi-person-check"></i> Create Account</button>
        <button type="button" class="btn-cancel-modal" onclick="closeCreateUser()">Cancel</button>
      </div>
    </form>
  </div>
</div>

<!-- Suspend / Reactivate -->
<div class="modal-overlay" id="suspendModal" onclick="if(event.target===this)closeSuspend()">
  <div class="modal-box" style="max-width:400px;">
    <div class="modal-header">
      <h4 id="suspendTitle">Suspend User</h4>
      <button class="modal-close" onclick="closeSuspend()"><i class="bi bi-x"></i></button>
    </div>
    <p id="suspendDesc" style="font-size:13px;color:var(--text-secondary);margin-bottom:14px;"></p>
    <form method="POST" action="actions/suspend_user.php">
      <input type="hidden" name="user_id"    id="suspendUserId">
      <input type="hidden" name="new_status" id="suspendNewStatus">
      <div class="form-group" id="suspendReasonGroup">
        <label>Reason (optional)</label>
        <textarea name="reason" rows="3" placeholder="Describe the reason for suspension…" style="resize:vertical;width:100%;padding:9px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;"></textarea>
      </div>
      <div class="modal-actions">
        <button type="submit" class="btn-save" id="suspendBtn">Confirm</button>
        <button type="button" class="btn-cancel-modal" onclick="closeSuspend()">Cancel</button>
      </div>
    </form>
  </div>
</div>

<!-- Reset Password -->
<div class="modal-overlay" id="resetPwModal" onclick="if(event.target===this)closeResetPw()">
  <div class="modal-box" style="max-width:380px;">
    <div class="modal-header">
      <h4><i class="bi bi-key"></i> Reset Password</h4>
      <button class="modal-close" onclick="closeResetPw()"><i class="bi bi-x"></i></button>
    </div>
    <p id="resetPwDesc" style="font-size:13px;color:var(--text-secondary);margin-bottom:14px;"></p>
    <form method="POST" action="actions/reset_password.php">
      <input type="hidden" name="user_id" id="resetPwUserId">
      <div class="form-group">
        <label>New Password *</label>
        <input type="text" name="new_password" required placeholder="Min. 6 characters" minlength="6" autocomplete="new-password">
      </div>
      <div class="modal-actions">
        <button type="submit" class="btn-save"><i class="bi bi-check-lg"></i> Set Password</button>
        <button type="button" class="btn-cancel-modal" onclick="closeResetPw()">Cancel</button>
      </div>
    </form>
  </div>
</div>

<!-- Login History Modal -->
<div class="modal-overlay" id="loginHistoryModal" onclick="if(event.target===this)closeLoginHistory()" style="z-index:950;">
  <div class="modal-box" style="max-width:540px;max-height:80vh;display:flex;flex-direction:column;overflow:hidden;">
    <div class="modal-header" style="flex-shrink:0;">
      <h4 id="loginHistoryTitle"><i class="bi bi-shield-lock"></i> Login History</h4>
      <button class="modal-close" onclick="closeLoginHistory()"><i class="bi bi-x"></i></button>
    </div>
    <div id="loginHistoryContent" style="overflow-y:auto;flex:1;padding:4px 0;"></div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
     AUDIT LOG DRAWER (right side-panel)
══════════════════════════════════════════════════════════════ -->
<div class="log-drawer" id="logDrawer">
  <div class="log-drawer-header">
    <h4 style="font-size:15px;font-weight:600;"><i class="bi bi-clock-history"></i> Audit Log</h4>
    <button onclick="closeDrawer()" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">✕</button>
  </div>
  <div style="padding:10px 16px;border-bottom:1px solid var(--border);display:flex;gap:8px;">
    <select id="logFilter" class="filter-select" style="flex:1;" onchange="loadLogs()">
      <option value="">All actions</option>
      <option value="user">User actions</option>
      <option value="event">Event actions</option>
      <option value="login">Login history</option>
    </select>
  </div>
  <div class="log-entries" id="logEntries">
    <div style="text-align:center;padding:40px;color:var(--text-muted);font-size:13px;">Click "Audit Log" to load entries.</div>
  </div>
</div>

<script>
/* ── Create modal ── */
function openCreateUser()  { document.getElementById('createUserModal').classList.add('open'); }
function closeCreateUser() { document.getElementById('createUserModal').classList.remove('open'); }

/* ── Suspend modal ── */
function openSuspend(uid, name, type) {
  document.getElementById('suspendUserId').value    = uid;
  document.getElementById('suspendNewStatus').value = (type === 'suspend') ? 'suspended' : 'active';
  document.getElementById('suspendTitle').textContent = (type === 'suspend') ? '⚠ Suspend User' : '✅ Reactivate User';
  document.getElementById('suspendDesc').textContent  = (type === 'suspend')
    ? 'You are about to suspend "' + name + '". They will not be able to log in until reactivated.'
    : 'You are about to reactivate "' + name + '". They will regain full access.';
  document.getElementById('suspendReasonGroup').style.display = (type === 'suspend') ? 'block' : 'none';
  document.getElementById('suspendBtn').textContent = (type === 'suspend') ? 'Suspend Account' : 'Reactivate Account';
  document.getElementById('suspendModal').classList.add('open');
}
function closeSuspend() { document.getElementById('suspendModal').classList.remove('open'); }

/* ── Reset password modal ── */
function openResetPw(uid, name) {
  document.getElementById('resetPwUserId').value = uid;
  document.getElementById('resetPwDesc').textContent = 'Set a new password for "' + name + '".';
  document.getElementById('resetPwModal').classList.add('open');
}
function closeResetPw() { document.getElementById('resetPwModal').classList.remove('open'); }

/* ── Bulk selection ── */
function toggleAll(cb) {
  document.querySelectorAll('.row-check').forEach(c => c.checked = cb.checked);
  updateBulkBar();
}
function updateBulkBar() {
  const n = document.querySelectorAll('.row-check:checked').length;
  document.getElementById('bulkCount').textContent = n;
  document.getElementById('bulkBar').classList.toggle('visible', n > 0);
}
function clearSelection() {
  document.querySelectorAll('.row-check,#selectAll').forEach(c => c.checked = false);
  updateBulkBar();
}
function confirmBulk() {
  const act = document.querySelector('[name=bulk_action]').value;
  if (!act)            { alert('Please choose a bulk action first.'); return false; }
  if (act === 'delete')  return confirm('Permanently delete the selected users? This cannot be undone.');
  if (act === 'suspend') return confirm('Suspend the selected users?');
  return true;
}

/* ── Audit log drawer ── */
function openDrawer()  { document.getElementById('logDrawer').classList.add('open'); loadLogs(); }
function closeDrawer() { document.getElementById('logDrawer').classList.remove('open'); }

async function loadLogs() {
  const filter = document.getElementById('logFilter').value;
  const el = document.getElementById('logEntries');
  el.innerHTML = '<div style="text-align:center;padding:40px;color:var(--text-muted);font-size:13px;">Loading…</div>';
  try {
    const res  = await fetch('actions/get_audit_log.php?filter=' + encodeURIComponent(filter));
    const data = await res.json();
    if (!data.length) {
      el.innerHTML = '<div style="text-align:center;padding:40px;color:var(--text-muted);font-size:13px;">No log entries found.</div>';
      return;
    }
    el.innerHTML = data.map(row => {
      const icon = actionIcon(row.action);
      return `<div class="log-entry">
        <div class="log-icon">${icon}</div>
        <div class="log-body">
          <div class="log-action">${esc(row.actor_name||'System')} &mdash; <span style="color:var(--red);">${esc(row.action)}</span></div>
          ${row.target_label ? `<div class="log-detail">🎯 ${esc(row.target_label)}</div>` : ''}
          ${row.detail       ? `<div class="log-detail">${esc(row.detail)}</div>` : ''}
          <div class="log-time">${esc(row.created_at)} &nbsp;·&nbsp; IP: ${esc(row.ip_address||'—')}</div>
        </div>
      </div>`;
    }).join('');
  } catch(e) {
    el.innerHTML = '<div style="text-align:center;padding:40px;color:#b91c1c;font-size:13px;">Failed to load logs.</div>';
  }
}

/* ── Login history modal ── */
async function viewLoginHistory(uid, name) {
  document.getElementById('loginHistoryTitle').innerHTML = '<i class="bi bi-shield-lock"></i> Login History — ' + esc(name);
  document.getElementById('loginHistoryContent').innerHTML = '<div style="padding:30px;text-align:center;color:var(--text-muted);">Loading…</div>';
  document.getElementById('loginHistoryModal').classList.add('open');
  try {
    const res  = await fetch('actions/get_login_history.php?user_id=' + uid);
    const data = await res.json();
    if (!data.length) {
      document.getElementById('loginHistoryContent').innerHTML = '<div style="padding:30px;text-align:center;color:var(--text-muted);font-size:13px;">No login records found.</div>';
      return;
    }
    let html = '<table class="login-history-table"><thead><tr><th>Date &amp; Time</th><th>Result</th><th>IP Address</th></tr></thead><tbody>';
    html += data.map(r => `
      <tr>
        <td>${esc(r.logged_at)}</td>
        <td>${r.status==='success'
          ? '<span class="badge badge-active">✓ Success</span>'
          : '<span class="badge badge-suspended">✗ Failed</span>'}</td>
        <td style="color:var(--text-muted);">${esc(r.ip_address||'—')}</td>
      </tr>`).join('');
    html += '</tbody></table>';
    document.getElementById('loginHistoryContent').innerHTML = html;
  } catch(e) {
    document.getElementById('loginHistoryContent').innerHTML = '<div style="padding:30px;text-align:center;color:#b91c1c;">Failed to load login history.</div>';
  }
}
function closeLoginHistory() { document.getElementById('loginHistoryModal').classList.remove('open'); }

function actionIcon(a) {
  if (a.includes('delete'))    return '🗑️';
  if (a.includes('suspend'))   return '🚫';
  if (a.includes('unsuspend')||a.includes('activate')||a.includes('reactivate')) return '✅';
  if (a.includes('create'))    return '➕';
  if (a.includes('login'))     return '🔑';
  if (a.includes('role'))      return '🔄';
  if (a.includes('password'))  return '🔐';
  if (a.includes('event'))     return '📅';
  return '📋';
}
function esc(s) {
  if (!s) return '';
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function handleRoleChange() {
  const role      = document.getElementById('createUserRole').value;
  const warn      = document.getElementById('organizerWarning');
  const deptSel   = document.getElementById('createUserDept');
  const required  = document.getElementById('deptRequired');
  const optional  = document.getElementById('deptOptional');

  warn.style.display = role === 'organizer' ? 'block' : 'none';

  if (role === 'organizer') {
    // Department is optional — can assign later via Departments page
    deptSel.removeAttribute('required');
    required.style.display = 'none';
    optional.style.display = 'inline';
    deptSel.style.borderColor  = 'var(--border)';
    deptSel.style.borderStyle  = 'dashed';
  } else {
    deptSel.setAttribute('required', 'required');
    required.style.display = 'inline';
    optional.style.display = 'none';
    deptSel.style.borderColor = 'var(--border)';
    deptSel.style.borderStyle = 'solid';
  }
}
</script>
</body>
</html>
