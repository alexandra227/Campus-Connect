<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('organizer');

$user_id     = $_SESSION['user_id'];
$active_page = 'org_profile';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$officer = $stmt->fetch(PDO::FETCH_ASSOC);

// Fetch organizer's organization (if linked to an org_id)
$org = null;
if (!empty($officer['org_id'])) {
    $orgStmt = $pdo->prepare("SELECT * FROM organizations WHERE id = ?");
    $orgStmt->execute([$officer['org_id']]);
    $org = $orgStmt->fetch(PDO::FETCH_ASSOC);
}

// Also try to find org by department they manage
if (!$org && !empty($officer['department_id'])) {
    $orgStmt = $pdo->prepare("SELECT * FROM organizations WHERE department_id = ? AND requested_by = ? ORDER BY id DESC LIMIT 1");
    $orgStmt->execute([$officer['department_id'], $user_id]);
    $org = $orgStmt->fetch(PDO::FETCH_ASSOC);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Count events
$stmt2 = $pdo->prepare("SELECT COUNT(*) FROM events WHERE organizer_id = ?");
$stmt2->execute([$user_id]);
$eventCount = (int)$stmt2->fetchColumn();

$stmt3 = $pdo->prepare("SELECT COUNT(*) FROM registrations r JOIN events e ON r.event_id = e.id WHERE e.organizer_id = ?");
$stmt3->execute([$user_id]);
$regCount = (int)$stmt3->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Org Profile – CampusConnect</title>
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
  <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : ($flash['type'] === 'error' ? 'error' : 'info') ?>">
    <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <div class="page-title">Org Profile</div>
      <div class="page-sub">Manage your organization information</div>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1fr 280px;gap:20px;align-items:start;">

    <!-- Profile Form -->
    <div class="profile-card">
      <div class="profile-avatar-big">
        <?= strtoupper(substr($officer['full_name'] ?? 'O', 0, 1)) ?>
      </div>
      <h3><?= htmlspecialchars($officer['full_name'] ?? 'Organization Name') ?></h3>
      <div class="sub"><?= htmlspecialchars($officer['email'] ?? '') ?> &bull; Organizer</div>

      <form method="POST" action="actions/update_profile.php">
        <div class="form-group">
          <label>Organization / Officer Name *</label>
          <input type="text" name="org_name"
                 value="<?= htmlspecialchars($officer['full_name'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label>Email Address</label>
          <input type="email" value="<?= htmlspecialchars($officer['email'] ?? '') ?>" disabled
                 style="background:#fafafa;cursor:not-allowed;">
          <small style="font-size:11px;color:var(--text-muted);">Email cannot be changed here.</small>
        </div>
        <div class="form-group">
          <label>Description / Bio</label>
          <textarea name="description" rows="4"
                    placeholder="Tell students about your organization..."><?= htmlspecialchars($officer['bio'] ?? '') ?></textarea>
        </div>
        <div class="form-group">
          <label>Contact / Facebook / Website</label>
          <input type="text" name="contact"
                 value="<?= htmlspecialchars($officer['contact'] ?? '') ?>"
                 placeholder="e.g. fb.com/csssociety or email@school.edu">
        </div>
        <button type="submit" class="btn-primary">
          <i class="bi bi-check-lg"></i> Save Changes
        </button>
      </form>

      <!-- Organization Banner Upload -->
      <?php if ($org): ?>
      <div style="margin-top:28px;border-top:1px solid var(--border);padding-top:22px;">
        <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:14px;">
          <i class="bi bi-card-image" style="color:var(--red);margin-right:6px;"></i>Organization Banner
        </div>
        <?php if (!empty($org['banner_path'])): ?>
        <div style="margin-bottom:12px;">
          <img src="<?= htmlspecialchars($org['banner_path']) ?>" alt="Org Banner"
               style="width:100%;max-height:160px;object-fit:cover;border-radius:10px;border:1px solid var(--border);">
          <div style="font-size:11px;color:var(--text-muted);margin-top:5px;">Current organization banner</div>
        </div>
        <?php else: ?>
        <div style="background:#f9fafb;border:1px dashed #d1d5db;border-radius:8px;padding:16px;text-align:center;color:var(--text-muted);font-size:13px;margin-bottom:12px;">
          <i class="bi bi-image" style="font-size:24px;display:block;margin-bottom:6px;opacity:.4;"></i>
          No banner uploaded yet
        </div>
        <?php endif; ?>
        <form method="POST" action="actions/update_org_banner.php" enctype="multipart/form-data">
          <input type="hidden" name="org_id" value="<?= (int)$org['id'] ?>">
          <div class="org-banner-drop" id="profileBannerZone"
               onclick="document.getElementById('profileBannerInput').click()"
               style="border:2px dashed #d1d5db;border-radius:8px;padding:16px;text-align:center;cursor:pointer;display:flex;flex-direction:column;align-items:center;transition:border-color .2s,background .2s;margin-bottom:10px;">
            <i class="bi bi-cloud-upload" style="font-size:1.4rem;color:#9ca3af;"></i>
            <span id="profileBannerLabel" style="font-size:.82rem;color:#6b7280;margin-top:4px;">
              <?= !empty($org['banner_path']) ? 'Click to replace banner' : 'Click to upload banner' ?>
            </span>
            <img id="profileBannerPreview" src="" alt="" style="display:none;max-height:120px;width:100%;object-fit:cover;border-radius:6px;margin-top:8px;">
          </div>
          <input type="file" id="profileBannerInput" name="org_banner" accept="image/*" style="display:none" onchange="previewProfileBanner(this)">
          <button type="submit" class="btn-primary" style="width:100%;justify-content:center;">
            <i class="bi bi-cloud-upload"></i> Upload Banner
          </button>
        </form>
      </div>
      <?php endif; ?>
    </div>

    <!-- Right: Stats -->
    <div style="display:flex;flex-direction:column;gap:16px;">
      <div class="card card-body" style="padding:20px;">
        <div style="font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.07em;color:var(--text-muted);margin-bottom:16px;">Organization Stats</div>
        <div style="display:flex;flex-direction:column;gap:14px;">
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <div style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--text-secondary);">
              <i class="bi bi-calendar3" style="color:var(--red);"></i> Total Events
            </div>
            <strong style="font-size:16px;color:var(--text-primary);"><?= $eventCount ?></strong>
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <div style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--text-secondary);">
              <i class="bi bi-people" style="color:#3b82f6;"></i> Total Registrations
            </div>
            <strong style="font-size:16px;color:var(--text-primary);"><?= $regCount ?></strong>
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <div style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--text-secondary);">
              <i class="bi bi-shield-check" style="color:#059669;"></i> Account Role
            </div>
            <span class="badge badge-blue">Organizer</span>
          </div>
        </div>
      </div>

      <div class="card card-body" style="padding:20px;">
        <div style="font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.07em;color:var(--text-muted);margin-bottom:14px;">Quick Links</div>
        <div style="display:flex;flex-direction:column;gap:8px;">
          <a href="my_events.php" style="font-size:13px;color:var(--red);text-decoration:none;display:flex;align-items:center;gap:8px;">
            <i class="bi bi-arrow-right-circle"></i> Manage Events
          </a>
          <a href="registrations.php" style="font-size:13px;color:var(--red);text-decoration:none;display:flex;align-items:center;gap:8px;">
            <i class="bi bi-arrow-right-circle"></i> View Registrations
          </a>
          <a href="settings.php" style="font-size:13px;color:var(--red);text-decoration:none;display:flex;align-items:center;gap:8px;">
            <i class="bi bi-arrow-right-circle"></i> Account Settings
          </a>
        </div>
      </div>
    </div>

  </div>
</main>
</div>

<?php include 'footer.php'; ?>
<script>
function previewProfileBanner(input) {
  const file = input.files[0];
  if (!file) return;
  document.getElementById('profileBannerLabel').textContent = file.name;
  const preview = document.getElementById('profileBannerPreview');
  preview.src = URL.createObjectURL(file);
  preview.style.display = 'block';
}
</script>
<style>
.org-banner-drop:hover { border-color: var(--red, #dc2626) !important; background: rgba(220,38,38,.04); }
</style>
</body>
</html>
