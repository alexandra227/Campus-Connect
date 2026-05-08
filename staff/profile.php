<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('staff');

$staff_id = (int)$_SESSION['user_id'];

// Get staff user info
$stmt = $pdo->prepare("SELECT id, full_name, email, department_id, contact, bio FROM users WHERE id = ? AND role = 'staff'");
$stmt->execute([$staff_id]);
$staff = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$staff) {
    header('Location: /CAMPUS_CONNECT/login.php');
    exit;
}

$success_msg = '';
$error_msg = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

        if ($full_name) {
            try {
                $update_stmt = $pdo->prepare("UPDATE users SET full_name = ?, contact = ?, bio = ? WHERE id = ?");
                $update_stmt->execute([$full_name, $contact ?: null, $bio ?: null, $staff_id]);
                $success_msg = 'Profile updated successfully.';
                $_SESSION['user_name'] = $full_name;
                $staff['full_name'] = $full_name;
                $staff['contact'] = $contact;
                $staff['bio'] = $bio;
            } catch (PDOException $e) {
                $error_msg = 'Error updating profile.';
            }
        } else {
            $error_msg = 'Full name is required.';
        }
    }
}

// Get department info
$dept_stmt = $pdo->prepare("SELECT id, name, code FROM departments WHERE id = ?");
$dept_stmt->execute([$staff['department_id']]);
$department = $dept_stmt->fetch(PDO::FETCH_ASSOC);
?>
<?php include 'header.php'; ?>

<div class="layout">
<?php include 'sidebar.php'; ?>

<main class="main">
    <div class="page-header">
        <div>
            <div class="page-title">My Profile</div>
        </div>
    </div>

    <?php if ($success_msg): ?>
        <div class="alert" style="background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; margin-bottom: 20px;">
            <i class="bi bi-check-circle"></i> <?= htmlspecialchars($success_msg) ?>
        </div>
    <?php endif; ?>

    <?php if ($error_msg): ?>
        <div class="alert" style="background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; margin-bottom: 20px;">
            <i class="bi bi-exclamation-circle"></i> <?= htmlspecialchars($error_msg) ?>
        </div>
    <?php endif; ?>

    <div class="card" style="max-width: 600px;">
        <div class="card-header">
            <h4><i class="bi bi-person" style="color: var(--red)"></i>&nbsp; Staff Information</h4>
        </div>
        
        <form method="POST" style="padding: 24px;">
            <input type="hidden" name="action" value="update_profile">

            <div class="mb-3">
                <label class="form-label">Full Name</label>
                <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($staff['full_name']) ?>" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" class="form-control" value="<?= htmlspecialchars($staff['email']) ?>" disabled>
                <small class="text-muted">Email cannot be changed</small>
            </div>

            <div class="mb-3">
                <label class="form-label">Department</label>
                <input type="text" class="form-control" value="<?= htmlspecialchars($department['name'] ?? 'N/A') ?>" disabled>
            </div>

            <div class="mb-3">
                <label class="form-label">Contact</label>
                <input type="text" name="contact" class="form-control" value="<?= htmlspecialchars($staff['contact'] ?? '') ?>" placeholder="Phone or contact info">
            </div>

            <div class="mb-3">
                <label class="form-label">Bio</label>
                <textarea name="bio" class="form-control" rows="4" placeholder="Tell us about yourself"><?= htmlspecialchars($staff['bio'] ?? '') ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Save Changes</button>
        </form>
    </div>
</main>

</div>

<?php include 'footer.php'; ?>
