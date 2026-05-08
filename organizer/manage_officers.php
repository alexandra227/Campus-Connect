<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('organizer');

$user_id     = (int)$_SESSION['user_id'];
$active_page = 'officers';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Organizer's department
try {
    $os = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $os->execute([$user_id]);
    $orgRow  = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id = (int)($orgRow['department_id'] ?? 0);
} catch (PDOException $e) {
    $dept_id = 0;
}

// Officer accounts in this department, with org name
try {
    $stmt = $pdo->prepare("
        SELECT u.id, u.full_name, u.email, u.username, u.department_id, u.org_id, u.status,
               o.name AS org_name, o.acronym AS org_acronym
        FROM users u
        LEFT JOIN organizations o ON u.org_id = o.id
        WHERE u.role = 'officer' AND u.department_id = ?
        ORDER BY u.full_name ASC
    ");
    $stmt->execute([$dept_id]);
    $officers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $officers = [];
}

// Staff accounts in this department
try {
    $staff_stmt = $pdo->prepare("
        SELECT u.id, u.full_name, u.email, u.username, u.department_id, u.status
        FROM users u
        WHERE u.role = 'staff' AND u.department_id = ?
        ORDER BY u.full_name ASC
    ");
    $staff_stmt->execute([$dept_id]);
    $staff_members = $staff_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $staff_members = [];
}

// Organizations approved for this department (for dropdowns)
try {
    $orgStmt2 = $pdo->prepare("SELECT id, name, acronym FROM organizations WHERE department_id = ? AND (status = 'approved' OR status IS NULL) ORDER BY name ASC");
    $orgStmt2->execute([$dept_id]);
    $deptOrgs = $orgStmt2->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $deptOrgs = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Officers – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/organizer.css?v=<?= time() ?>">
  <style>
    .modal-overlay { position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:500;display:none;align-items:center;justify-content:center; }
    .modal-overlay.active { display:flex; }
    .alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px; }
    .alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
    .alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
    .modal-label { font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px; }
    .modal-input { width:100%;border:1px solid var(--border);border-radius:8px;padding:9px 12px;font-size:13px;font-family:inherit;outline:none; }
    .modal-input:focus { border-color:#dc2626; }
    .action-btn { background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px 8px;border-radius:4px; font-size: 14px; }
    .action-btn:hover { background:var(--bg-page);color:var(--text-primary); }
    .status-badge { padding: 4px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; }
    .status-active { background: #dcfce7; color: #16a34a; }
    .status-suspended { background: #fee2e2; color: #dc2626; }
  </style>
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
      <div class="page-title">Manage Officers</div>
      <div class="page-sub">Create and manage officer accounts for organizations in your department</div>
    </div>
    <button class="btn-primary" onclick="document.getElementById('createOfficerModal').classList.add('active')">
      <i class="bi bi-person-plus"></i> Create Officer Account
    </button>
  </div>

  <!-- OFFICER LIST -->
  <div class="card" style="margin-bottom:24px;">
    <div class="card-header">
      <h4><i class="bi bi-person-badge" style="color:var(--red)"></i>&nbsp; Officers in Your Department</h4>
    </div>
    <?php if (empty($officers)): ?>
    <div style="padding:40px;text-align:center;color:var(--text-muted);">
      <i class="bi bi-person-badge" style="font-size:32px;display:block;margin-bottom:8px;opacity:.3;"></i>
      <p style="font-size:13px;">No officer accounts yet. Use the button above to create one.</p>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr><th>Officer</th><th>Organization</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($officers as $o): ?>
        <tr style="<?= $o['status'] !== 'active' ? 'opacity: 0.7;' : '' ?>">
          <td>
            <div style="font-weight:500;"><?= htmlspecialchars($o['full_name']) ?></div>
            <div style="font-size:12px;color:var(--text-muted);"><?= htmlspecialchars($o['email']) ?></div>
          </td>
          <td>
            <?php if ($o['org_name']): ?>
              <?= htmlspecialchars($o['org_name']) ?>
              <?php if ($o['org_acronym']): ?>
              <span style="font-size:11px;color:var(--text-muted);"> (<?= htmlspecialchars($o['org_acronym']) ?>)</span>
              <?php endif; ?>
            <?php else: ?>
              <span style="font-size:12px;color:#dc2626;"><i class="bi bi-exclamation-circle"></i> No org assigned</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="status-badge <?= $o['status'] === 'active' ? 'status-active' : 'status-suspended' ?>">
              <?= ucfirst($o['status'] ?? 'active') ?>
            </span>
          </td>
          <td>
            <button class="action-btn" title="Edit" onclick="openEditModal(<?= $o['id'] ?>, '<?= htmlspecialchars(addslashes($o['full_name'])) ?>', '<?= htmlspecialchars(addslashes($o['email'])) ?>', '<?= htmlspecialchars(addslashes($o['username'])) ?>', <?= $o['org_id'] ?: 'null' ?>)">
              <i class="bi bi-pencil"></i>
            </button>
            <button class="action-btn" title="<?= $o['status'] === 'active' ? 'Suspend' : 'Activate' ?>" onclick="toggleStatus(<?= $o['id'] ?>, '<?= $o['status'] === 'active' ? 'suspend' : 'activate' ?>')">
              <i class="bi <?= $o['status'] === 'active' ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
            </button>
            <button class="action-btn" title="Reset Password" onclick="resetPassword(<?= $o['id'] ?>)">
              <i class="bi bi-key"></i>
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- STAFF LIST -->
  <div class="card" style="margin-bottom:24px;">
    <div class="card-header">
      <h4><i class="bi bi-person-lines-fill" style="color:var(--red)"></i>&nbsp; Staff in Your Department</h4>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;padding:20px 24px;border-bottom:1px solid var(--border);">
      <p style="font-size:12px;color:var(--text-muted);margin:0;">Manage staff accounts for department-level activities</p>
      <button class="btn-primary" onclick="document.getElementById('createStaffModal').classList.add('active')" style="margin:0;">
        <i class="bi bi-person-plus"></i> Create Staff Account
      </button>
    </div>
    <?php if (empty($staff_members)): ?>
    <div style="padding:40px;text-align:center;color:var(--text-muted);">
      <i class="bi bi-person-lines-fill" style="font-size:32px;display:block;margin-bottom:8px;opacity:.3;"></i>
      <p style="font-size:13px;">No staff accounts yet. Use the button above to create one.</p>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr><th>Staff Name</th><th>Email</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($staff_members as $s): ?>
        <tr style="<?= $s['status'] !== 'active' ? 'opacity: 0.7;' : '' ?>">
          <td>
            <div style="font-weight:500;"><?= htmlspecialchars($s['full_name']) ?></div>
            <div style="font-size:12px;color:var(--text-muted);">@<?= htmlspecialchars($s['username'] ?? $s['email']) ?></div>
          </td>
          <td style="font-size:13px;"><?= htmlspecialchars($s['email']) ?></td>
          <td>
            <span class="status-badge <?= $s['status'] === 'active' ? 'status-active' : 'status-suspended' ?>">
              <?= ucfirst($s['status'] ?? 'active') ?>
            </span>
          </td>
          <td>
            <button class="action-btn" title="<?= $s['status'] === 'active' ? 'Suspend' : 'Activate' ?>" onclick="toggleStaffStatus(<?= $s['id'] ?>, '<?= $s['status'] === 'active' ? 'suspend' : 'activate' ?>')">
              <i class="bi <?= $s['status'] === 'active' ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
            </button>
            <button class="action-btn" title="Reset Password" onclick="resetStaffPassword(<?= $s['id'] ?>)">
              <i class="bi bi-key"></i>
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <?php if (empty($deptOrgs)): ?>
  <div style="background:#fef3c7;border:1px solid #fde68a;border-radius:10px;padding:14px 18px;margin-bottom:20px;display:flex;gap:10px;align-items:center;font-size:13px;color:#92400e;">
    <i class="bi bi-exclamation-triangle" style="flex-shrink:0;font-size:16px;"></i>
    <div>No approved organizations found for your department.
      <a href="manage_organizations.php" style="color:#dc2626;font-weight:600;text-decoration:none;">Create an organization</a>
      and wait for admin approval before adding officers.
    </div>
  </div>
  <?php endif; ?>

</main>
</div>

<!-- CREATE OFFICER MODAL -->
<div class="modal-overlay" id="createOfficerModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:480px;width:92%;position:relative;">
    <button onclick="document.getElementById('createOfficerModal').classList.remove('active')"
      style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:4px;">Create Officer Account</h3>
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:20px;">Login credentials will be emailed to the new officer.</p>
    <form method="POST" action="actions/create_officer_account.php">
      <div style="margin-bottom:14px;">
        <label class="modal-label">Full Name <span style="color:#dc2626;">*</span></label>
        <input type="text" name="full_name" required placeholder="e.g. Mark A. Villanueva" class="modal-input">
      </div>
      <div style="margin-bottom:14px;">
        <label class="modal-label">Email Address <span style="color:#dc2626;">*</span></label>
        <input type="email" name="email" required placeholder="officer@wmsu.edu.ph" class="modal-input">
      </div>
      <div style="margin-bottom:14px;">
        <label class="modal-label">Username <span style="color:#dc2626;">*</span></label>
        <input type="text" name="username" required placeholder="e.g. m.villanueva" class="modal-input">
      </div>
      <div style="margin-bottom:20px;">
        <label class="modal-label">Organization <span style="color:#dc2626;">*</span></label>
        <?php if (empty($deptOrgs)): ?>
        <div style="font-size:12px;color:#dc2626;padding:10px;background:#fef2f2;border-radius:8px;border:1px solid #fca5a5;">
          <i class="bi bi-exclamation-triangle"></i> No approved organizations found for your department.
          <a href="manage_organizations.php" style="color:#dc2626;font-weight:600;">Create one</a> and wait for admin approval first.
        </div>
        <?php else: ?>
        <select name="org_id" required class="modal-input">
          <option value="">— Select Organization —</option>
          <?php foreach ($deptOrgs as $o): ?>
          <option value="<?= $o['id'] ?>">
            <?= htmlspecialchars($o['name']) ?><?php if ($o['acronym']): ?> (<?= htmlspecialchars($o['acronym']) ?>)<?php endif; ?>
          </option>
          <?php endforeach; ?>
        </select>
        <?php endif; ?>
      </div>
      <button type="submit" class="btn-primary" style="width:100%;justify-content:center;" <?= empty($deptOrgs) ? 'disabled' : '' ?>>
        <i class="bi bi-person-plus"></i> Create Account &amp; Send Credentials
      </button>
    </form>
  </div>
</div>

<!-- EDIT OFFICER MODAL -->
<div class="modal-overlay" id="editOfficerModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:480px;width:92%;position:relative;">
    <button onclick="document.getElementById('editOfficerModal').classList.remove('active')"
      style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:20px;">Edit Officer Account</h3>
    <form method="POST" action="actions/edit_officer.php">
      <input type="hidden" name="officer_id" id="editOfficerId">
      <div style="margin-bottom:14px;">
        <label class="modal-label">Full Name <span style="color:#dc2626;">*</span></label>
        <input type="text" name="full_name" id="editFullName" required class="modal-input">
      </div>
      <div style="margin-bottom:14px;">
        <label class="modal-label">Email Address <span style="color:#dc2626;">*</span></label>
        <input type="email" name="email" id="editEmail" required class="modal-input">
      </div>
      <div style="margin-bottom:14px;">
        <label class="modal-label">Username <span style="color:#dc2626;">*</span></label>
        <input type="text" name="username" id="editUsername" required class="modal-input">
      </div>
      <div style="margin-bottom:20px;">
        <label class="modal-label">Organization <span style="color:#dc2626;">*</span></label>
        <select name="org_id" id="editOrgId" required class="modal-input">
          <option value="">— Select Organization —</option>
          <?php foreach ($deptOrgs as $o): ?>
          <option value="<?= $o['id'] ?>">
            <?= htmlspecialchars($o['name']) ?><?php if ($o['acronym']): ?> (<?= htmlspecialchars($o['acronym']) ?>)<?php endif; ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn-primary" style="width:100%;justify-content:center;">
        <i class="bi bi-save"></i> Save Changes
      </button>
    </form>
  </div>
</div>

<!-- CREATE STAFF MODAL -->
<div class="modal-overlay" id="createStaffModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:480px;width:92%;position:relative;">
    <button onclick="document.getElementById('createStaffModal').classList.remove('active')"
      style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:4px;">Create Staff Account</h3>
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:20px;">Login credentials will be emailed to the new staff member.</p>
    <form method="POST" action="actions/create_staff_account.php">
      <div style="margin-bottom:14px;">
        <label class="modal-label">Full Name <span style="color:#dc2626;">*</span></label>
        <input type="text" name="full_name" required placeholder="e.g. Patricia Delos Reyes" class="modal-input">
      </div>
      <div style="margin-bottom:14px;">
        <label class="modal-label">Email Address <span style="color:#dc2626;">*</span></label>
        <input type="email" name="email" required placeholder="staff@wmsu.edu.ph" class="modal-input">
      </div>
      <div style="margin-bottom:20px;">
        <label class="modal-label">Username <span style="color:#dc2626;">*</span></label>
        <input type="text" name="username" required placeholder="e.g. p.delos" class="modal-input">
      </div>
      <button type="submit" class="btn-primary" style="width:100%;justify-content:center;">
        <i class="bi bi-person-plus"></i> Create Account &amp; Send Credentials
      </button>
    </form>
  </div>
</div>

<script>
function openEditModal(id, fullName, email, username, orgId) {
    document.getElementById('editOfficerId').value = id;
    document.getElementById('editFullName').value = fullName;
    document.getElementById('editEmail').value = email;
    document.getElementById('editUsername').value = username;
    document.getElementById('editOrgId').value = orgId || '';
    document.getElementById('editOfficerModal').classList.add('active');
}

function toggleStatus(id, action) {
    if(confirm('Are you sure you want to ' + action + ' this officer?')) {
        window.location.href = 'actions/toggle_officer_status.php?id=' + id + '&action=' + action;
    }
}

function resetPassword(id) {
    if(confirm('Reset password to "officer123"?')) {
        window.location.href = 'actions/reset_officer_password.php?id=' + id;
    }
}

function toggleStaffStatus(id, action) {
    if(confirm('Are you sure you want to ' + action + ' this staff member?')) {
        window.location.href = 'actions/toggle_staff_status.php?id=' + id + '&action=' + action;
    }
}

function resetStaffPassword(id) {
    if(confirm('Reset password to "staff123"?')) {
        window.location.href = 'actions/reset_staff_password.php?id=' + id;
    }
}
</script>

</body>
</html>
