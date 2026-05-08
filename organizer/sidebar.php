<?php
// sidebar.php — Shared sidebar for all officer pages
// Set $active_page = 'dashboard' | 'events' | 'registrations' | 'org_profile' | 'settings' | 'staff' | 'event_requests' | 'deletion_requests'
if (!isset($active_page)) $active_page = 'dashboard';
// Badge: pending requests count for this organizer's dept
if (!isset($_sidebar_pending_req)) {
    $_org_dept = 0;
    if (isset($pdo) && isset($_SESSION['user_id'])) {
        try {
            $__ds = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
            $__ds->execute([$_SESSION['user_id']]);
            $_org_dept = (int)($__ds->fetchColumn() ?: 0);
            $_sidebar_pending_req = function_exists('count_pending_requests_for_dept')
                ? count_pending_requests_for_dept($pdo, $_org_dept) : 0;
        } catch (Exception $__e) { $_sidebar_pending_req = 0; }
    } else { $_sidebar_pending_req = 0; }
}
// Badge: pending officer deletion requests for this organizer's dept
$_sidebar_pending_deletions = 0;
if (isset($pdo) && isset($_SESSION['user_id'])) {
    try {
        $__dd = $pdo->prepare("
            SELECT COUNT(*) FROM deletion_requests dr
            JOIN events e ON dr.event_id = e.id
            WHERE e.department_id = (SELECT department_id FROM users WHERE id = ?)
              AND dr.requested_by_role = 'officer'
              AND dr.status = 'pending'
              AND (dr.organizer_status = 'pending' OR dr.organizer_status IS NULL)
        ");
        $__dd->execute([$_SESSION['user_id']]);
        $_sidebar_pending_deletions = (int)$__dd->fetchColumn();
    } catch (Exception $__e) { $_sidebar_pending_deletions = 0; }
}
?>
<aside class="sidebar">
  <div class="sidebar-section-label">Main</div>

  <a href="dashboard.php" class="nav-link-item <?= $active_page === 'dashboard' ? 'active' : '' ?>">
    <i class="bi bi-grid-1x2"></i> Dashboard
  </a>

  <a href="my_events.php" class="nav-link-item <?= $active_page === 'events' ? 'active' : '' ?>">
    <i class="bi bi-calendar-event"></i> My Events
  </a>

  <a href="event_requests.php" class="nav-link-item <?= $active_page === 'event_requests' ? 'active' : '' ?>"
     style="display:flex;align-items:center;gap:8px;">
    <i class="bi bi-inbox"></i> Event Requests
    <?php if (!empty($_sidebar_pending_req) && $_sidebar_pending_req > 0): ?>
    <span style="background:#dc2626;color:#fff;font-size:10px;padding:1px 6px;border-radius:20px;margin-left:auto;"><?= $_sidebar_pending_req ?></span>
    <?php endif; ?>
  </a>

  <a href="deletion_requests.php" class="nav-link-item <?= $active_page === 'deletion_requests' ? 'active' : '' ?>"
     style="display:flex;align-items:center;gap:8px;">
    <i class="bi bi-trash3"></i> Deletion Requests
    <?php if ($_sidebar_pending_deletions > 0): ?>
    <span style="background:#dc2626;color:#fff;font-size:10px;padding:1px 6px;border-radius:20px;margin-left:auto;"><?= $_sidebar_pending_deletions ?></span>
    <?php endif; ?>
  </a>

  <a href="registrations.php" class="nav-link-item <?= $active_page === 'registrations' ? 'active' : '' ?>">
    <i class="bi bi-people"></i> Registrations
  </a>

  <a href="manage_organizations.php" class="nav-link-item <?= $active_page === 'organizations' ? 'active' : '' ?>">
    <i class="bi bi-building"></i> Organizations
  </a>

  <a href="manage_officers.php" class="nav-link-item <?= $active_page === 'officers' ? 'active' : '' ?>">
    <i class="bi bi-person-badge"></i> Manage Officers
  </a>

  <a href="event_analytics.php" class="nav-link-item <?= $active_page === 'analytics' ? 'active' : '' ?>">
    <i class="bi bi-bar-chart-line"></i> Analytics
  </a>

  <div class="sidebar-footer">
    <button class="logout-btn" onclick="window.location.href='../logout.php'">
      <i class="bi bi-box-arrow-right" style="font-size:15px"></i> Sign Out
    </button>
  </div>
</aside>

