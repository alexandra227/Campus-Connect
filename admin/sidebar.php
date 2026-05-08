<?php
// sidebar.php — Admin sidebar, matching student/officer dark theme
// Set $active_page = 'dashboard' | 'events' | 'event_requests' | 'announcements' | 'users' | 'departments' | 'analytics' | 'audit'
if (!isset($active_page)) $active_page = '';
?>
<?php
// Sidebar badge counts — use helpers from db_functions.php
$_sidebar_pending_req = function_exists('count_pending_requests_for_admin')
    ? count_pending_requests_for_admin($pdo) : 0;
?>
<aside class="sidebar">
  <div class="sidebar-section-label">Main</div>

  <a href="dashboard.php" class="nav-link-item <?= $active_page === 'dashboard' ? 'active' : '' ?>">
    <i class="bi bi-grid-1x2"></i> Dashboard
    <?php if ($_sidebar_pending_req > 0): ?>
    <span style="background:#dc2626;color:#fff;font-size:10px;padding:1px 6px;border-radius:20px;margin-left:auto;"><?= $_sidebar_pending_req ?></span>
    <?php endif; ?>
  </a>

  <a href="analytics.php" class="nav-link-item <?= $active_page === 'analytics' ? 'active' : '' ?>">
    <i class="bi bi-bar-chart-line"></i> Analytics
  </a>

  <a href="event_management.php" class="nav-link-item <?= $active_page === 'events' ? 'active' : '' ?>">
    <i class="bi bi-calendar-event"></i> Events
  </a>

  <a href="all_requests.php" class="nav-link-item <?= $active_page === 'event_requests' ? 'active' : '' ?>">
    <i class="bi bi-inbox"></i> All Requests
    <?php if ($_sidebar_pending_req > 0): ?>
    <span style="background:#dc2626;color:#fff;font-size:10px;padding:1px 6px;border-radius:20px;margin-left:auto;"><?= $_sidebar_pending_req ?></span>
    <?php endif; ?>
  </a>

  <a href="announcements.php" class="nav-link-item <?= $active_page === 'announcements' ? 'active' : '' ?>">
    <i class="bi bi-megaphone"></i> Announcements
  </a>

  <div class="sidebar-section-label">Manage</div>

  <a href="user_management.php" class="nav-link-item <?= $active_page === 'users' ? 'active' : '' ?>">
    <i class="bi bi-people"></i> Users
  </a>

  <a href="departments.php" class="nav-link-item <?= $active_page === 'departments' ? 'active' : '' ?>">
    <i class="bi bi-building"></i> Departments
  </a>

  <a href="manage_organizations.php" class="nav-link-item <?= $active_page === 'manage_organizations' ? 'active' : '' ?>">
    <i class="bi bi-diagram-3"></i> Organizations
  </a>

  <a href="audit_log.php" class="nav-link-item <?= $active_page === 'audit' ? 'active' : '' ?>">
    <i class="bi bi-journal-text"></i> Audit Log
  </a>

  <div class="sidebar-footer">
    <button class="logout-btn" onclick="window.location.href='../logout.php'">
      <i class="bi bi-box-arrow-right" style="font-size:15px"></i> Sign Out
    </button>
  </div>
</aside>
