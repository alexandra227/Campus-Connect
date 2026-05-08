<?php
$current_page = basename($_SERVER['PHP_SELF'], '.php');
?>
<aside class="staff-sidebar" id="staffSidebar">
    <nav class="sidebar-nav">
        <div class="nav-section">
            <a href="dashboard.php" class="nav-link <?= $current_page === 'dashboard' ? 'active' : '' ?>">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </a>
        </div>
        
        <div class="nav-section">
            <div class="nav-label">Department</div>
            <a href="department_overview.php" class="nav-link <?= $current_page === 'department_overview' ? 'active' : '' ?>">
                <i class="bi bi-building"></i>
                <span>Department Overview</span>
            </a>
            <a href="manage_events.php" class="nav-link <?= $current_page === 'manage_events' ? 'active' : '' ?>">
                <i class="bi bi-calendar-event"></i>
                <span>Manage Events</span>
            </a>
        </div>

        <div class="nav-section">
            <div class="nav-label">Account</div>
            <a href="profile.php" class="nav-link <?= $current_page === 'profile' ? 'active' : '' ?>">
                <i class="bi bi-person"></i>
                <span>Profile</span>
            </a>
        </div>
    </nav>
</aside>
