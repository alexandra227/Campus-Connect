<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('staff');

$staff_id = (int)$_SESSION['user_id'];

// Get staff user info
$stmt = $pdo->prepare("SELECT id, full_name, email, department_id FROM users WHERE id = ? AND role = 'staff'");
$stmt->execute([$staff_id]);
$staff = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$staff) {
    header('Location: /CAMPUS_CONNECT/login.php');
    exit;
}

// Get department info
$dept_stmt = $pdo->prepare("SELECT id, name, code FROM departments WHERE id = ?");
$dept_stmt->execute([$staff['department_id']]);
$department = $dept_stmt->fetch(PDO::FETCH_ASSOC);

// Count department events
$event_count_stmt = $pdo->prepare("SELECT COUNT(*) FROM events WHERE department_id = ? AND status IN ('pending','approved','ongoing')");
$event_count_stmt->execute([$staff['department_id']]);
$event_count = (int)$event_count_stmt->fetchColumn();

// Get recent events
$recent_events_stmt = $pdo->prepare("
    SELECT e.id, e.title, e.event_date, e.status, o.name AS org_name
    FROM events e
    LEFT JOIN organizations o ON e.org_id = o.id
    WHERE e.department_id = ?
    ORDER BY e.event_date DESC
    LIMIT 5
");
$recent_events_stmt->execute([$staff['department_id']]);
$recent_events = $recent_events_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php include 'header.php'; ?>

<div class="layout">
<?php include 'sidebar.php'; ?>

<main class="main">
    <div class="page-header">
        <div>
            <div class="page-title">Dashboard</div>
            <div class="page-sub">Department: <?= htmlspecialchars($department['name'] ?? 'N/A') ?></div>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="stats-grid" style="margin-bottom: 24px;">
        <div class="stat-card">
            <div class="stat-icon" style="background: #fef2f2; color: #dc2626;">
                <i class="bi bi-calendar-event"></i>
            </div>
            <div>
                <div class="stat-label">Department Events</div>
                <div class="stat-value"><?= $event_count ?></div>
            </div>
        </div>
    </div>

    <!-- Recent Events -->
    <div class="card">
        <div class="card-header">
            <h4><i class="bi bi-calendar-check" style="color: var(--red)"></i>&nbsp; Recent Events</h4>
        </div>
        <?php if (empty($recent_events)): ?>
            <div style="padding: 40px; text-align: center; color: var(--text-muted);">
                <i class="bi bi-calendar-x" style="font-size: 32px; display: block; margin-bottom: 8px; opacity: 0.3;"></i>
                <p style="font-size: 13px;">No recent events</p>
            </div>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Event Title</th><th>Organization</th><th>Date</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_events as $event): ?>
                    <tr>
                        <td>
                            <a href="event_detail.php?id=<?= $event['id'] ?>" style="text-decoration: none; color: var(--text-primary); font-weight: 500;">
                                <?= htmlspecialchars($event['title']) ?>
                            </a>
                        </td>
                        <td><?= htmlspecialchars($event['org_name'] ?? 'N/A') ?></td>
                        <td><?= date('M d, Y', strtotime($event['event_date'])) ?></td>
                        <td>
                            <span style="background: #f3f4f6; padding: 4px 8px; border-radius: 4px; font-size: 12px;">
                                <?= ucfirst($event['status']) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</main>

</div>

<?php include 'footer.php'; ?>
