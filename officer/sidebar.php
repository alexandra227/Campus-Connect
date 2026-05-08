<?php
// sidebar.php — Officer portal sidebar
if (!isset($active_page)) $active_page = 'dashboard';

// Fetch org name for display
$_officer_org_name = '';
$_officer_pending_deletions = 0;
if (isset($pdo) && isset($_SESSION['user_id'])) {
    try {
        $__s = $pdo->prepare("SELECT o.name, o.acronym, u.org_id FROM users u LEFT JOIN organizations o ON u.org_id = o.id WHERE u.id = ?");
        $__s->execute([(int)$_SESSION['user_id']]);
        $__r = $__s->fetch(PDO::FETCH_ASSOC);
        $_officer_org_name = $__r['acronym'] ?: $__r['name'] ?: '';

        if (!empty($__r['org_id'])) {
            $__pd = $pdo->prepare("
                SELECT COUNT(*) FROM deletion_requests dr
                JOIN events e ON dr.event_id = e.id
                WHERE dr.officer_id = ? AND dr.status = 'pending'
            ");
            $__pd->execute([(int)$_SESSION['user_id']]);
            $_officer_pending_deletions = (int)$__pd->fetchColumn();
        }
    } catch (PDOException $e) {}
}
?>
<aside class="sidebar">
  <div class="sidebar-section-label">Officer Menu</div>

  <a href="dashboard.php" class="nav-link-item <?= $active_page === 'dashboard' ? 'active' : '' ?>">
    <i class="bi bi-grid-1x2"></i> Dashboard
  </a>

  <a href="org.php" class="nav-link-item <?= $active_page === 'org' ? 'active' : '' ?>">
    <i class="bi bi-building"></i> My Organization
    <?php if ($_officer_org_name): ?>
    <span style="margin-left:auto;font-size:10px;background:#fef2f2;color:var(--red);padding:1px 7px;border-radius:20px;font-weight:700;"><?= htmlspecialchars($_officer_org_name) ?></span>
    <?php endif; ?>
  </a>

  <a href="my_events.php" class="nav-link-item <?= $active_page === 'my_events' ? 'active' : '' ?>">
    <i class="bi bi-calendar-week"></i> Our Events
  </a>

  <a href="my_deletion_requests.php" class="nav-link-item <?= $active_page === 'my_deletion_requests' ? 'active' : '' ?>"
     style="display:flex;align-items:center;gap:8px;">
    <i class="bi bi-trash3"></i> My Deletions
    <?php if ($_officer_pending_deletions > 0): ?>
    <span style="background:#d97706;color:#fff;font-size:10px;padding:1px 6px;border-radius:20px;margin-left:auto;"><?= $_officer_pending_deletions ?></span>
    <?php endif; ?>
  </a>

  <a href="registrations.php" class="nav-link-item <?= $active_page === 'registrations' ? 'active' : '' ?>">
    <i class="bi bi-people"></i> Registrations
  </a>

  <a href="attendance.php" class="nav-link-item <?= $active_page === 'attendance' ? 'active' : '' ?>">
    <i class="bi bi-clipboard2-check"></i> Attendance
  </a>

  <a href="analytics.php" class="nav-link-item <?= $active_page === 'analytics' ? 'active' : '' ?>">
    <i class="bi bi-bar-chart-line"></i> Analytics
  </a>

  <div class="sidebar-footer">
    <button class="logout-btn" onclick="window.location.href='../logout.php'">
      <i class="bi bi-box-arrow-right" style="font-size:15px"></i> Sign Out
    </button>
  </div>
</aside>
