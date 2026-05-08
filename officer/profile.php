<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('officer');

$user_id = (int)$_SESSION['user_id'];
$active_page = 'profile';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$stmt = $pdo->prepare("
    SELECT u.*, d.name AS dept_name, o.name AS org_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN organizations o ON u.org_id = o.id
    WHERE u.id = ?
");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    die("User not found.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Profile – Officer Portal</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/officer.css?v=<?= time() ?>">
  <style>
    .form-group { margin-bottom: 16px; }
    .form-label { display: block; font-size: 13px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; }
    .form-input { width: 100%; border: 1px solid var(--border); border-radius: 8px; padding: 10px 14px; font-size: 14px; font-family: inherit; }
    .form-input:focus { border-color: var(--red); outline: none; }
    .form-input:disabled { background: var(--bg-page); color: var(--text-muted); cursor: not-allowed; }
    .card-title { font-size: 16px; font-weight: 600; margin-bottom: 20px; border-bottom: 1px solid var(--border); padding-bottom: 12px; }
    .alert { padding: 12px 16px; border-radius: 8px; font-size: 13px; display: flex; align-items: center; gap: 8px; margin-bottom: 20px; }
    .alert-success { background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; }
    .alert-error { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; }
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
      <div class="page-title">Profile & Settings</div>
      <div class="page-sub">Manage your account details and security</div>
    </div>
  </div>

  <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
    <!-- Profile Info -->
    <div class="card">
      <div class="card-title">Personal Information</div>
      <form method="POST" action="actions/update_profile.php">
        <div class="form-group">
          <label class="form-label">Full Name</label>
          <input type="text" name="full_name" class="form-input" value="<?= htmlspecialchars($user['full_name']) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-input" value="<?= htmlspecialchars($user['email']) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Username</label>
          <input type="text" name="username" class="form-input" value="<?= htmlspecialchars($user['username']) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Department</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($user['dept_name'] ?: 'Not assigned') ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">Organization</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($user['org_name'] ?: 'Not assigned') ?>" disabled>
        </div>
        <button type="submit" class="btn-primary" style="margin-top: 10px;">Save Profile</button>
      </form>
    </div>

    <!-- Security Settings -->
    <div class="card">
      <div class="card-title">Change Password</div>
      <form method="POST" action="actions/update_password.php">
        <div class="form-group">
          <label class="form-label">Current Password</label>
          <input type="password" name="current_password" class="form-input" required>
        </div>
        <div class="form-group">
          <label class="form-label">New Password</label>
          <input type="password" name="new_password" class="form-input" minlength="6" required>
        </div>
        <div class="form-group">
          <label class="form-label">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-input" minlength="6" required>
        </div>
        <button type="submit" class="btn-primary" style="margin-top: 10px;">Update Password</button>
      </form>
    </div>
  </div>

</main>
</div>

</body>
</html>
