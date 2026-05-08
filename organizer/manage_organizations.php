<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('organizer');

$user_id     = (int)$_SESSION['user_id'];
$active_page = 'organizations';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Organizer's department
try {
    $os = $pdo->prepare("SELECT u.department_id, d.name AS dept_name, d.code AS dept_code
                          FROM users u LEFT JOIN departments d ON u.department_id = d.id
                          WHERE u.id = ?");
    $os->execute([$user_id]);
    $orgRow   = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id  = (int)($orgRow['department_id'] ?? 0);
    $dept_name = $orgRow['dept_name'] ?? '—';
    $dept_code = $orgRow['dept_code'] ?? '';
} catch (PDOException $e) {
    $dept_id = 0; $dept_name = '—'; $dept_code = '';
}

// Organizations belonging to this department (all statuses)
try {
    $stmt = $pdo->prepare("
        SELECT o.*,
               u.full_name AS requester_name,
               ab.full_name AS approver_name
        FROM organizations o
        LEFT JOIN users u  ON o.requested_by = u.id
        LEFT JOIN users ab ON o.approved_by   = ab.id
        WHERE o.department_id = ?
        ORDER BY FIELD(o.status,'pending','approved','rejected'), o.name ASC
    ");
    $stmt->execute([$dept_id]);
    $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $organizations = [];
}

$pendingCount  = count(array_filter($organizations, fn($o) => $o['status'] === 'pending'));
$approvedCount = count(array_filter($organizations, fn($o) => $o['status'] === 'approved'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Organizations – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/organizer.css?v=<?= time() ?>">
</head>
<body>

<?php include 'header.php'; ?>

<div class="layout">
<?php include 'sidebar.php'; ?>

<main class="main">

  <?php if ($flash): ?>
  <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : ($flash['type'] === 'error' ? 'error' : 'info') ?>" style="margin-bottom:20px;">
    <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <div class="page-title">Manage Organizations</div>
      <div class="page-sub">
        Organizations under <strong><?= htmlspecialchars($dept_name) ?></strong>
        <?php if ($dept_code): ?><span style="font-size:11px;color:var(--text-muted);"> (<?= htmlspecialchars($dept_code) ?>)</span><?php endif; ?>
        — new organizations require admin approval
      </div>
    </div>
    <?php if ($dept_id): ?>
    <button class="btn-primary" onclick="document.getElementById('createOrgModal').classList.add('active')">
      <i class="bi bi-building-add"></i> Create Organization
    </button>
    <?php endif; ?>
  </div>

  <?php if (!$dept_id): ?>
  <div style="padding:48px;text-align:center;color:var(--text-muted);">
    <i class="bi bi-exclamation-triangle" style="font-size:36px;display:block;margin-bottom:12px;color:#f59e0b;"></i>
    <p style="font-size:14px;font-weight:500;">Your account is not assigned to a department.</p>
    <p style="font-size:13px;">Please contact the administrator to assign you to a department.</p>
  </div>
  <?php else: ?>

  <!-- Stats Row -->
  <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:24px;">
    <div class="card card-body" style="padding:18px;display:flex;align-items:center;gap:14px;">
      <div style="background:#fef3c7;border-radius:10px;padding:10px;"><i class="bi bi-hourglass-split" style="font-size:20px;color:#d97706;"></i></div>
      <div>
        <div style="font-size:22px;font-weight:700;color:var(--text-primary);"><?= $pendingCount ?></div>
        <div style="font-size:11px;color:var(--text-muted);font-weight:500;text-transform:uppercase;letter-spacing:.05em;">Pending Approval</div>
      </div>
    </div>
    <div class="card card-body" style="padding:18px;display:flex;align-items:center;gap:14px;">
      <div style="background:#ecfdf5;border-radius:10px;padding:10px;"><i class="bi bi-check-circle" style="font-size:20px;color:#059669;"></i></div>
      <div>
        <div style="font-size:22px;font-weight:700;color:var(--text-primary);"><?= $approvedCount ?></div>
        <div style="font-size:11px;color:var(--text-muted);font-weight:500;text-transform:uppercase;letter-spacing:.05em;">Active Organizations</div>
      </div>
    </div>
    <div class="card card-body" style="padding:18px;display:flex;align-items:center;gap:14px;">
      <div style="background:#fef2f2;border-radius:10px;padding:10px;"><i class="bi bi-building" style="font-size:20px;color:var(--red);"></i></div>
      <div>
        <div style="font-size:22px;font-weight:700;color:var(--text-primary);"><?= count($organizations) ?></div>
        <div style="font-size:11px;color:var(--text-muted);font-weight:500;text-transform:uppercase;letter-spacing:.05em;">Total Organizations</div>
      </div>
    </div>
  </div>

  <!-- Info Banner -->
  <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px 18px;margin-bottom:20px;display:flex;gap:10px;align-items:flex-start;font-size:13px;color:#1d4ed8;">
    <i class="bi bi-info-circle" style="flex-shrink:0;margin-top:1px;"></i>
    <div>
      <strong>How it works:</strong> You can create organizations for your department. Each new organization needs <strong>admin approval</strong> before it becomes active. Once approved, you can create officer accounts inside it.
    </div>
  </div>

  <!-- Organizations Table -->
  <div class="card" style="overflow:visible;">
    <div class="card-header">
      <h4><i class="bi bi-building" style="color:var(--red)"></i>&nbsp; Organizations in <?= htmlspecialchars($dept_code ?: $dept_name) ?></h4>
    </div>

    <?php if (empty($organizations)): ?>
    <div style="padding:48px;text-align:center;color:var(--text-muted);">
      <i class="bi bi-building" style="font-size:36px;display:block;margin-bottom:10px;opacity:.3;"></i>
      <p style="font-size:14px;font-weight:500;">No organizations yet.</p>
      <p style="font-size:13px;">Click "Create Organization" to submit one for admin approval.</p>
    </div>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="data-table" style="min-width:860px;">
      <thead>
        <tr>
          <th style="width:90px;">Banner</th>
          <th>Organization</th>
          <th style="width:110px;">Type</th>
          <th style="width:110px;">Status</th>
          <th style="width:130px;">Submitted By</th>
          <th style="width:150px;">Reviewed By (Admin)</th>
          <th style="width:160px;">Notes</th>
          <th style="width:160px;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($organizations as $org): ?>
        <tr>
          <td style="width:80px;">
            <?php if (!empty($org['banner_path'])): ?>
            <img src="<?= htmlspecialchars($org['banner_path']) ?>" alt=""
                 style="width:70px;height:46px;object-fit:cover;border-radius:6px;border:1px solid var(--border);">
            <?php else: ?>
            <div style="width:70px;height:46px;background:#f3f4f6;border-radius:6px;display:flex;align-items:center;justify-content:center;">
              <i class="bi bi-image" style="color:#d1d5db;font-size:18px;"></i>
            </div>
            <?php endif; ?>
          </td>
          <td>
            <div style="font-weight:600;"><?= htmlspecialchars($org['name']) ?></div>
            <?php if ($org['acronym']): ?>
            <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($org['acronym']) ?></div>
            <?php endif; ?>
            <?php if ($org['description']): ?>
            <div style="font-size:11px;color:var(--text-muted);margin-top:2px;max-width:280px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($org['description']) ?></div>
            <?php endif; ?>
          </td>
          <td style="font-size:12px;text-transform:capitalize;"><?= htmlspecialchars(str_replace('_', ' ', $org['type'])) ?></td>
          <td>
            <?php if ($org['status'] === 'approved'): ?>
              <span style="display:inline-flex;align-items:center;gap:5px;background:#ecfdf5;color:#059669;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;">
                <i class="bi bi-check-circle-fill"></i> Approved
              </span>
            <?php elseif ($org['status'] === 'pending'): ?>
              <span style="display:inline-flex;align-items:center;gap:5px;background:#fef3c7;color:#d97706;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;">
                <i class="bi bi-hourglass-split"></i> Pending
              </span>
            <?php else: ?>
              <span style="display:inline-flex;align-items:center;gap:5px;background:#fef2f2;color:#dc2626;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;">
                <i class="bi bi-x-circle-fill"></i> Rejected
              </span>
            <?php endif; ?>
          </td>
          <td style="font-size:12px;color:var(--text-muted);">
            <?php if (!empty($org['requester_name'])): ?>
              <div style="font-weight:500;color:var(--text-primary);"><?= htmlspecialchars($org['requester_name']) ?></div>
              <div style="font-size:10px;margin-top:2px;">Organizer</div>
              <?php if ($org['created_at']): ?>
              <div style="font-size:10px;"><?= (new DateTime($org['created_at']))->format('M d, Y') ?></div>
              <?php endif; ?>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td style="font-size:12px;color:var(--text-muted);">
            <?php if (!empty($org['approver_name'])): ?>
              <div style="font-weight:500;color:var(--text-primary);"><?= htmlspecialchars($org['approver_name']) ?></div>
              <div style="font-size:10px;margin-top:2px;">
                <?= $org['status'] === 'rejected' ? 'Rejected by Admin' : 'Approved by Admin' ?>
              </div>
              <?php if ($org['approved_at']): ?>
              <div style="font-size:10px;"><?= (new DateTime($org['approved_at']))->format('M d, Y') ?></div>
              <?php endif; ?>
            <?php elseif ($org['status'] === 'pending'): ?>
              <span style="font-size:11px;color:#d97706;"><i class="bi bi-hourglass-split"></i> Awaiting Admin</span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td style="font-size:12px;max-width:180px;">
            <?php if ($org['status'] === 'rejected' && $org['reject_reason']): ?>
              <span style="color:#dc2626;"><?= htmlspecialchars($org['reject_reason']) ?></span>
            <?php elseif ($org['status'] === 'pending'): ?>
              <span style="color:#d97706;font-size:11px;"><i class="bi bi-clock"></i> Awaiting admin review</span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td style="white-space:nowrap;">
            <?php if ($org['status'] === 'approved'): ?>
            <button class="btn-delete-org"
              onclick="openDeleteOrgModal(<?= $org['id'] ?>, '<?= htmlspecialchars(addslashes($org['name'])) ?>')">
              <i class="bi bi-trash3"></i> Request Deletion
            </button>
            <?php else: ?>
            <span style="font-size:12px;color:var(--text-muted);">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div><!-- /overflow-x:auto -->
    <?php endif; ?>
  </div>

  <?php endif; ?>

</main>
</div>

<!-- CREATE ORGANIZATION MODAL -->
<div class="modal-overlay" id="createOrgModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:520px;width:92%;position:relative;">
    <button onclick="document.getElementById('createOrgModal').classList.remove('active')"
      style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:4px;"><i class="bi bi-building-add" style="color:var(--red);margin-right:6px;"></i>Create Organization</h3>
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">This will be submitted to the <strong>admin for approval</strong>.</p>
    <div style="background:#fef3c7;border:1px solid #fde68a;border-radius:8px;padding:10px 14px;margin-bottom:18px;font-size:12px;color:#92400e;display:flex;gap:8px;align-items:center;">
      <i class="bi bi-shield-lock"></i>
      Organization will be linked to your department: <strong><?= htmlspecialchars($dept_name) ?></strong>
    </div>
    <form method="POST" action="actions/create_organization.php" enctype="multipart/form-data">
      <div style="margin-bottom:14px;">
        <label class="modal-label">Organization Name <span style="color:#dc2626;">*</span></label>
        <input type="text" name="name" required placeholder="e.g. Computer Science Society" class="modal-input">
      </div>
      <div style="margin-bottom:14px;">
        <label class="modal-label">Acronym / Short Name</label>
        <input type="text" name="acronym" placeholder="e.g. CSS" class="modal-input">
      </div>
      <div style="margin-bottom:14px;">
        <label class="modal-label">Type <span style="color:#dc2626;">*</span></label>
        <select name="type" class="modal-input">
          <option value="academic">Academic</option>
          <option value="cultural">Cultural</option>
          <option value="religious">Religious</option>
          <option value="sports">Sports</option>
          <option value="civic">Civic</option>
          <option value="student_gov">Student Government</option>
        </select>
      </div>
      <div style="margin-bottom:14px;">
        <label class="modal-label">Description</label>
        <textarea name="description" rows="3" class="modal-input" placeholder="Brief description of the organization's purpose and activities..."></textarea>
      </div>
      <div style="margin-bottom:20px;">
        <label class="modal-label"><i class="bi bi-card-image" style="margin-right:4px;"></i>Organization Banner <small style="font-weight:400;">(optional — JPG/PNG/WEBP, max 5 MB)</small></label>
        <div class="org-banner-drop" id="orgBannerZone" onclick="document.getElementById('orgBannerInput').click()" style="border:2px dashed #d1d5db;border-radius:8px;padding:16px;text-align:center;cursor:pointer;display:flex;flex-direction:column;align-items:center;transition:border-color .2s;">
          <i class="bi bi-cloud-upload" style="font-size:1.5rem;color:#9ca3af;"></i>
          <span id="orgBannerLabel" style="font-size:.82rem;color:#6b7280;margin-top:4px;">Click to upload banner</span>
          <img id="orgBannerPreview" src="" alt="" style="display:none;max-height:120px;width:100%;object-fit:cover;border-radius:6px;margin-top:8px;">
        </div>
        <input type="file" id="orgBannerInput" name="org_banner" accept="image/*" style="display:none" onchange="previewOrgBanner(this)">
      </div>
      <button type="submit" class="btn-primary" style="width:100%;justify-content:center;">
        <i class="bi bi-send"></i> Submit for Admin Approval
      </button>
    </form>
  </div>
</div>

<style>
.modal-overlay { position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:500;display:none;align-items:center;justify-content:center; }
.modal-overlay.active { display:flex; }
.alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px; }
.alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
.alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
.alert-info    { background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af; }
.modal-label { font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px; }
.modal-input { width:100%;border:1px solid var(--border);border-radius:8px;padding:9px 12px;font-size:13px;font-family:inherit;outline:none;box-sizing:border-box; }
.modal-input:focus { border-color:#dc2626; }
.org-banner-drop:hover { border-color:#dc2626 !important; background:rgba(220,38,38,.04); }
/* Tighter table cells so Actions column has room */
.data-table th, .data-table td { padding:12px 14px; }
.btn-delete-org {
  display:inline-flex;align-items:center;gap:6px;
  padding:7px 14px;border-radius:8px;font-size:12px;font-weight:700;
  background:#dc2626;color:#fff;border:none;cursor:pointer;
  font-family:inherit;white-space:nowrap;
  transition:background .15s,transform .15s,box-shadow .15s;
  box-shadow:0 2px 8px rgba(220,38,38,0.25);
}
.btn-delete-org:hover {
  background:#b91c1c;transform:translateY(-1px);
  box-shadow:0 4px 12px rgba(220,38,38,0.35);
}
</style>

<!-- REQUEST ORG DELETION MODAL -->
<div class="modal-overlay" id="deleteOrgModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:480px;width:92%;position:relative;">
    <button onclick="document.getElementById('deleteOrgModal').classList.remove('active')"
      style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:4px;color:#dc2626;">
      <i class="bi bi-trash3" style="margin-right:6px;"></i>Request Organization Deletion
    </h3>
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:16px;">
      This will send a deletion request to the <strong>admin</strong> for final approval.
      The organization will remain active until admin approves.
    </p>
    <div style="background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;padding:10px 14px;margin-bottom:18px;font-size:12px;color:#991b1b;display:flex;gap:8px;align-items:center;">
      <i class="bi bi-exclamation-triangle-fill"></i>
      <strong id="deleteOrgName"></strong> — all officers and events linked to this organization may be affected.
    </div>
    <form method="POST" action="actions/request_org_deletion.php">
      <input type="hidden" name="org_id" id="deleteOrgId">
      <div style="margin-bottom:14px;">
        <label class="modal-label">Reason for Deletion <span style="color:#dc2626;">*</span></label>
        <textarea name="reason" rows="3" required class="modal-input" placeholder="Explain why this organization should be deleted…"></textarea>
      </div>
      <div style="margin-bottom:20px;">
        <label class="modal-label">Additional Notes <span style="color:var(--text-muted);font-weight:400;">(optional)</span></label>
        <textarea name="note" rows="2" class="modal-input" placeholder="Any extra context for the admin…"></textarea>
      </div>
      <button type="submit" style="width:100%;padding:11px;background:#dc2626;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;display:flex;align-items:center;justify-content:center;gap:8px;">
        <i class="bi bi-send"></i> Submit Deletion Request to Admin
      </button>
    </form>
  </div>
</div>

<script>
function openDeleteOrgModal(orgId, orgName) {
  document.getElementById('deleteOrgId').value = orgId;
  document.getElementById('deleteOrgName').textContent = orgName;
  document.getElementById('deleteOrgModal').classList.add('active');
}
function previewOrgBanner(input) {
  const file = input.files[0];
  if (!file) return;
  document.getElementById('orgBannerLabel').textContent = file.name;
  const preview = document.getElementById('orgBannerPreview');
  preview.src = URL.createObjectURL(file);
  preview.style.display = 'block';
}
</script>

<?php include 'footer.php'; ?>
</body>
</html>
