<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_once '../media_helper.php';
require_login('officer');

$officer_id    = (int)$_SESSION['user_id'];
$active_page = 'org';
$page_title  = 'My Organization';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Fetch staff info with org + dept
try {
    $stmt = $pdo->prepare("
        SELECT u.*, o.id AS o_id, o.name AS org_name, o.acronym, o.description AS org_desc,
               o.type AS org_type, o.banner_path, o.status AS org_status,
               d.name AS dept_name, d.code AS dept_code
        FROM users u
        LEFT JOIN organizations o ON u.org_id = o.id
        LEFT JOIN departments   d ON u.department_id = d.id
        WHERE u.id = ?
    ");
    $stmt->execute([$officer_id]);
    $info = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $info = null; }

$org_id   = (int)($info['o_id'] ?? 0);
$dept_id  = (int)($info['department_id'] ?? 0);

// Events for this org
$orgEvents = [];
if ($org_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT e.*,
                   (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS reg_count
            FROM events e
            WHERE e.org_id = ?
            ORDER BY e.event_date DESC
            LIMIT 10
        ");
        $stmt->execute([$org_id]);
        $orgEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $orgEvents = []; }
}

// Stats
$totalEvents    = count($orgEvents);
$upcomingEvents = count(array_filter($orgEvents, fn($e) => in_array($e['status'],['approved','pending']) && strtotime($e['event_date']) > time()));
$totalRegs      = array_sum(array_column($orgEvents, 'reg_count'));

// Handle banner upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_banner'])) {
    if (!$org_id) {
        $_SESSION['flash'] = ['type'=>'error','msg'=>'No organization linked to your account.'];
        header('Location: org.php'); exit;
    }
    if (!empty($_FILES['org_banner']['name'])) {
        // Save to uploads/orgs/
        $uploadDir = __DIR__ . '/../uploads/orgs/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $allowed = ['image/jpeg','image/png','image/gif','image/webp'];
        $ftype   = mime_content_type($_FILES['org_banner']['tmp_name']);
        if (!in_array($ftype, $allowed)) {
            $_SESSION['flash'] = ['type'=>'error','msg'=>'Only JPG, PNG, GIF, WEBP images allowed.'];
            header('Location: org.php'); exit;
        }
        if ($_FILES['org_banner']['size'] > 5 * 1024 * 1024) {
            $_SESSION['flash'] = ['type'=>'error','msg'=>'Banner must be under 5 MB.'];
            header('Location: org.php'); exit;
        }
        $ext      = pathinfo($_FILES['org_banner']['name'], PATHINFO_EXTENSION);
        $filename = 'org_' . $org_id . '_' . time() . '.' . $ext;
        $dest     = $uploadDir . $filename;
        if (move_uploaded_file($_FILES['org_banner']['tmp_name'], $dest)) {
            $relPath = 'uploads/orgs/' . $filename;
            $pdo->prepare("UPDATE organizations SET banner_path = ? WHERE id = ?")->execute([$relPath, $org_id]);
            $_SESSION['flash'] = ['type'=>'success','msg'=>'Organization banner updated.'];
        } else {
            $_SESSION['flash'] = ['type'=>'error','msg'=>'Upload failed. Please try again.'];
        }
    } else {
        $_SESSION['flash'] = ['type'=>'error','msg'=>'No file selected.'];
    }
    header('Location: org.php'); exit;
}

// Handle org description update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_org_desc'])) {
    if (!$org_id) { header('Location: org.php'); exit; }
    $desc    = trim($_POST['org_desc'] ?? '');
    $contact = trim($_POST['org_contact'] ?? '');
    $pdo->prepare("UPDATE organizations SET description = ? WHERE id = ?")->execute([$desc, $org_id]);
    $_SESSION['flash'] = ['type'=>'success','msg'=>'Organization info updated.'];
    header('Location: org.php'); exit;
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
    .org-banner-wrap { position:relative; width:100%; height:200px; border-radius:14px 14px 0 0; overflow:hidden; background:linear-gradient(135deg,#1a0a0b 60%,#c0272d); }
    .org-banner-wrap img { width:100%;height:100%;object-fit:cover; }
    .org-banner-overlay { position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.6) 0%,transparent 60%); }
    .org-banner-actions { position:absolute;top:12px;right:12px;display:flex;gap:8px; }
    .org-banner-btn { background:rgba(255,255,255,.85);border:none;border-radius:8px;padding:6px 14px;font-size:12px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:5px;backdrop-filter:blur(4px); }
    .org-banner-btn:hover { background:#fff; }
    .org-avatar { width:80px;height:80px;border-radius:50%;background:var(--red);color:#fff;font-size:28px;font-weight:700;display:flex;align-items:center;justify-content:center;border:4px solid #fff;position:absolute;bottom:-28px;left:28px;box-shadow:0 4px 14px rgba(0,0,0,.18); }
    .org-card { background:#fff;border:1px solid var(--border);border-radius:14px;overflow:hidden;margin-bottom:20px; }
    .org-card-body { padding:48px 28px 24px; }
    .org-type-badge { display:inline-block;background:#fef2f2;color:var(--red);font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;padding:3px 10px;border-radius:20px;margin-bottom:6px; }
    .stat-mini { text-align:center; }
    .stat-mini .val { font-size:22px;font-weight:700;color:var(--text-primary); }
    .stat-mini .lbl { font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em; }
    .event-row { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;border-bottom:1px solid #f3f4f6; }
    .event-row:last-child { border-bottom:none; }
    .status-dot { width:8px;height:8px;border-radius:50%;flex-shrink:0; }
    .modal-overlay { position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:500;display:none;align-items:center;justify-content:center; }
    .modal-overlay.active { display:flex; }
    .modal-box { background:#fff;border-radius:14px;padding:28px;max-width:460px;width:92%;position:relative; }
    .form-label { font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px; }
    .form-control { width:100%;border:1px solid var(--border);border-radius:8px;padding:9px 12px;font-size:13px;font-family:inherit;outline:none;box-sizing:border-box; }
    .form-control:focus { border-color:var(--red); }
    .alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px;margin-bottom:16px; }
    .alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
    .alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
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
      <div class="page-title">My Organization</div>
      <div class="page-sub">Manage your organization profile and info</div>
    </div>
    <?php if ($org_id): ?>
    <button class="btn-primary" onclick="document.getElementById('editOrgModal').classList.add('active')">
      <i class="bi bi-pencil"></i> Edit Info
    </button>
    <?php endif; ?>
  </div>

  <?php if (!$org_id): ?>
  <!-- No org linked -->
  <div style="padding:60px;text-align:center;background:#fff;border-radius:14px;border:1px solid var(--border);">
    <i class="bi bi-building" style="font-size:48px;color:var(--text-muted);opacity:.3;display:block;margin-bottom:14px;"></i>
    <p style="font-size:15px;font-weight:600;color:var(--text-primary);">Not linked to an organization</p>
    <p style="font-size:13px;color:var(--text-muted);margin-top:6px;">Your account hasn't been assigned to an organization yet.<br>Contact your organizer to get linked.</p>
  </div>

  <?php else: ?>

  <div style="display:grid;grid-template-columns:1fr 300px;gap:20px;align-items:start;">

    <!-- LEFT: Org Card -->
    <div>
      <div class="org-card">
        <!-- Banner -->
        <div class="org-banner-wrap" style="position:relative;">
          <?php if (!empty($info['banner_path'])): ?>
            <img src="../<?= htmlspecialchars($info['banner_path']) ?>" alt="Org Banner">
          <?php else: ?>
            <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;">
              <div style="text-align:center;color:rgba(255,255,255,.4);">
                <i class="bi bi-image" style="font-size:32px;display:block;margin-bottom:8px;"></i>
                <span style="font-size:12px;">No banner yet</span>
              </div>
            </div>
          <?php endif; ?>
          <div class="org-banner-overlay"></div>
          <div class="org-banner-actions">
            <button class="org-banner-btn" onclick="document.getElementById('bannerModal').classList.add('active')">
              <i class="bi bi-camera"></i> <?= empty($info['banner_path']) ? 'Add Banner' : 'Change Banner' ?>
            </button>
          </div>
          <div class="org-avatar">
            <?= strtoupper(substr($info['org_name'] ?? 'O', 0, 1)) ?>
          </div>
        </div>

        <!-- Org Info -->
        <div class="org-card-body">
          <div class="org-type-badge"><?= htmlspecialchars(str_replace('_',' ', $info['org_type'] ?? 'academic')) ?></div>
          <h2 style="font-size:20px;font-weight:700;margin-bottom:4px;"><?= htmlspecialchars($info['org_name'] ?? '—') ?></h2>
          <?php if ($info['acronym']): ?>
          <div style="font-size:13px;color:var(--text-muted);margin-bottom:8px;"><?= htmlspecialchars($info['acronym']) ?></div>
          <?php endif; ?>
          <div style="font-size:12px;color:var(--text-muted);display:flex;align-items:center;gap:6px;margin-bottom:12px;">
            <i class="bi bi-building"></i>
            <?= htmlspecialchars($info['dept_name'] ?? '—') ?>
            <?php if ($info['dept_code']): ?>
            <span style="background:#fef2f2;color:var(--red);padding:1px 8px;border-radius:12px;font-size:10px;font-weight:700;"><?= htmlspecialchars($info['dept_code']) ?></span>
            <?php endif; ?>
          </div>
          <?php if ($info['org_desc']): ?>
          <p style="font-size:13px;color:var(--text-secondary);line-height:1.6;"><?= nl2br(htmlspecialchars($info['org_desc'])) ?></p>
          <?php else: ?>
          <p style="font-size:13px;color:var(--text-muted);font-style:italic;">No description yet. Click "Edit Info" to add one.</p>
          <?php endif; ?>

          <!-- Stats Row -->
          <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-top:24px;padding-top:20px;border-top:1px solid var(--border);">
            <div class="stat-mini">
              <div class="val"><?= $totalEvents ?></div>
              <div class="lbl">Total Events</div>
            </div>
            <div class="stat-mini">
              <div class="val"><?= $upcomingEvents ?></div>
              <div class="lbl">Upcoming</div>
            </div>
            <div class="stat-mini">
              <div class="val"><?= $totalRegs ?></div>
              <div class="lbl">Registrations</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Recent Events -->
      <div class="card">
        <div class="card-header">
          <h4><i class="bi bi-calendar-event" style="color:var(--red);"></i>&nbsp; Recent Events</h4>
          <a href="my_events.php" style="font-size:13px;color:var(--red);text-decoration:none;">View all →</a>
        </div>
        <?php if (empty($orgEvents)): ?>
        <div style="padding:40px;text-align:center;color:var(--text-muted);">
          <i class="bi bi-calendar-x" style="font-size:32px;display:block;margin-bottom:10px;opacity:.3;"></i>
          <p style="font-size:13px;">No events yet. <a href="#" onclick="openRequestModal();return false;" style="color:var(--red);">Request one →</a></p>
        </div>
        <?php else: ?>
        <div style="padding:4px 20px;">
          <?php foreach ($orgEvents as $ev):
            $statusColors = [
              'approved'  => '#059669',
              'pending'   => '#d97706',
              'rejected'  => '#dc2626',
              'completed' => '#6b7280',
              'ongoing'   => '#2563eb',
              'draft'     => '#9ca3af',
            ];
            $dot = $statusColors[$ev['status']] ?? '#9ca3af';
          ?>
          <div class="event-row">
            <div style="display:flex;align-items:center;gap:10px;min-width:0;">
              <div class="status-dot" style="background:<?= $dot ?>;"></div>
              <div style="min-width:0;">
                <div style="font-size:13px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($ev['title']) ?></div>
                <div style="font-size:11px;color:var(--text-muted);"><?= (new DateTime($ev['event_date']))->format('M d, Y · g:i A') ?></div>
              </div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
              <span style="font-size:11px;color:var(--text-muted);"><i class="bi bi-people"></i> <?= $ev['reg_count'] ?></span>
              <span style="background:<?= $dot ?>18;color:<?= $dot ?>;font-size:10px;font-weight:700;padding:2px 8px;border-radius:20px;text-transform:capitalize;"><?= $ev['status'] ?></span>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- RIGHT: Quick Actions + My Info -->
    <div style="display:flex;flex-direction:column;gap:16px;">

      <div class="card card-body" style="padding:20px;">
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--text-muted);margin-bottom:14px;">Quick Actions</div>
        <div style="display:flex;flex-direction:column;gap:8px;">
          <button onclick="openRequestModal()" class="btn-primary" style="justify-content:center;width:100%;">
            <i class="bi bi-calendar-plus"></i> Request New Event
          </button>
          <a href="my_events.php" class="btn-outline" style="justify-content:center;">
            <i class="bi bi-calendar-week"></i> View All Events
          </a>
          <a href="registrations.php" class="btn-outline" style="justify-content:center;">
            <i class="bi bi-people"></i> View Registrations
          </a>
          <a href="attendance.php" class="btn-outline" style="justify-content:center;">
            <i class="bi bi-clipboard2-check"></i> Mark Attendance
          </a>
        </div>
      </div>

      <div class="card card-body" style="padding:20px;">
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--text-muted);margin-bottom:14px;">My Account</div>
        <div style="display:flex;flex-direction:column;gap:10px;font-size:13px;">
          <div style="display:flex;justify-content:space-between;">
            <span style="color:var(--text-muted);">Name</span>
            <span style="font-weight:500;"><?= htmlspecialchars($info['full_name'] ?? '—') ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;">
            <span style="color:var(--text-muted);">Role</span>
            <span style="background:#fef2f2;color:var(--red);padding:1px 10px;border-radius:20px;font-size:11px;font-weight:700;">Staff</span>
          </div>
          <div style="display:flex;justify-content:space-between;">
            <span style="color:var(--text-muted);">Department</span>
            <span style="font-weight:500;"><?= htmlspecialchars($info['dept_code'] ?? '—') ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;">
            <span style="color:var(--text-muted);">Email</span>
            <span style="font-size:12px;"><?= htmlspecialchars($info['email'] ?? '—') ?></span>
          </div>
        </div>
      </div>

    </div>
  </div>
  <?php endif; ?>

</main>
</div>

<!-- BANNER UPLOAD MODAL -->
<div class="modal-overlay" id="bannerModal">
  <div class="modal-box">
    <button onclick="document.getElementById('bannerModal').classList.remove('active')" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:16px;font-weight:700;margin-bottom:4px;"><i class="bi bi-camera" style="color:var(--red);margin-right:6px;"></i>Upload Organization Banner</h3>
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:18px;">Recommended: 1200×300px · Max 5 MB · JPG, PNG, WEBP</p>
    <form method="POST" enctype="multipart/form-data" action="org.php">
      <input type="hidden" name="upload_banner" value="1">
      <div id="bannerPreviewWrap" style="display:none;margin-bottom:14px;border-radius:10px;overflow:hidden;height:140px;">
        <img id="bannerPreview" style="width:100%;height:100%;object-fit:cover;" src="" alt="Preview">
      </div>
      <div style="border:2px dashed var(--border);border-radius:10px;padding:28px;text-align:center;cursor:pointer;transition:border-color .2s;margin-bottom:16px;" onclick="document.getElementById('bannerFileInput').click()" id="dropZone">
        <i class="bi bi-cloud-arrow-up" style="font-size:28px;color:var(--text-muted);display:block;margin-bottom:8px;"></i>
        <p style="font-size:13px;color:var(--text-muted);" id="dropLabel">Click to choose a banner image</p>
        <input type="file" name="org_banner" id="bannerFileInput" accept="image/*" style="display:none;" onchange="previewBanner(this)">
      </div>
      <div style="display:flex;gap:10px;">
        <button type="button" onclick="document.getElementById('bannerModal').classList.remove('active')" class="req-cancel-btn" style="flex:1;justify-content:center;">Cancel</button>
        <button type="submit" class="req-submit-btn" style="flex:1;justify-content:center;"><i class="bi bi-upload"></i> Upload</button>
      </div>
    </form>
  </div>
</div>

<!-- EDIT ORG INFO MODAL -->
<div class="modal-overlay" id="editOrgModal">
  <div class="modal-box">
    <button onclick="document.getElementById('editOrgModal').classList.remove('active')" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:16px;font-weight:700;margin-bottom:18px;"><i class="bi bi-pencil-square" style="color:var(--red);margin-right:6px;"></i>Edit Organization Info</h3>
    <form method="POST" action="org.php">
      <input type="hidden" name="update_org_desc" value="1">
      <div style="margin-bottom:14px;">
        <label class="form-label">Organization Name</label>
        <input type="text" class="form-control" value="<?= htmlspecialchars($info['org_name'] ?? '') ?>" disabled style="background:#f9fafb;cursor:not-allowed;">
        <small style="font-size:11px;color:var(--text-muted);">Name can only be changed by the admin.</small>
      </div>
      <div style="margin-bottom:14px;">
        <label class="form-label">Description</label>
        <textarea name="org_desc" rows="4" class="form-control" placeholder="Describe your organization..."><?= htmlspecialchars($info['org_desc'] ?? '') ?></textarea>
      </div>
      <div style="display:flex;gap:10px;margin-top:4px;">
        <button type="button" onclick="document.getElementById('editOrgModal').classList.remove('active')" class="req-cancel-btn" style="flex:1;justify-content:center;">Cancel</button>
        <button type="submit" class="req-submit-btn" style="flex:1;justify-content:center;"><i class="bi bi-check-lg"></i> Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function previewBanner(input) {
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = e => {
      document.getElementById('bannerPreview').src = e.target.result;
      document.getElementById('bannerPreviewWrap').style.display = 'block';
      document.getElementById('dropLabel').textContent = input.files[0].name;
      document.getElementById('dropZone').style.borderColor = 'var(--red)';
    };
    reader.readAsDataURL(input.files[0]);
  }
}
</script>
<?php include 'footer.php'; ?>
<?php include 'request_event_modal.php'; ?>
</body>
</html>
