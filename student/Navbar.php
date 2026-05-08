<?php
/**
 * Navbar.php — CampusConnect Student Top Navigation + Tab Bar
 * NEW LAYOUT: No sidebar. Professional top nav + horizontal tab bar.
 */
$studentName    = $studentName    ?? 'Juan dela Cruz';
$studentInitial = $studentInitial ?? 'J';
$studentYear    = $studentYear    ?? '3rd Year · BSCS';
$activePage     = $activePage     ?? 'dashboard';
?>

<!-- ══ PRIMARY TOP NAV ══ -->
<header class="topnav">

  <!-- Brand -->
  <a href="student.php" class="brand">
    <div class="brand-icon">C</div>
    <div class="brand-text">
      <div class="brand-name">CampusConnect</div>
      <div class="brand-tag">Student Portal</div>
    </div>
  </a>

  <!-- Search -->
  <div class="nav-search" style="flex:1;max-width:360px;">
    <i class="bi bi-search"></i>
    <input
      type="text"
      placeholder="Search events, organizations..."
      id="searchInput"
      oninput="handleSearch(this.value)"
      autocomplete="off"
    >
    <button id="searchClearBtn" onclick="clearSearch()" title="Clear"
      style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:14px;padding:0;display:none;">
      <i class="bi bi-x-circle-fill"></i>
    </button>
  </div>

  <!-- Right actions -->
  <div class="nav-right">

    <!-- Notification bell -->
    <button class="nav-icon-btn" onclick="toggleNotif()" title="Notifications" id="notifBtn">
      <i class="bi bi-bell"></i>
      <span class="notif-dot" id="notifDot"></span>
    </button>

    <!-- User dropdown -->
    <div class="dropdown">
      <button class="user-pill" onclick="toggleStudentDropdown(this)">
        <div class="user-avatar"><?= htmlspecialchars($studentInitial) ?></div>
        <div class="user-info">
          <div class="user-name"><?= htmlspecialchars($studentName) ?></div>
          <div class="user-role"><?= htmlspecialchars($studentYear) ?></div>
        </div>
        <i class="bi bi-chevron-down" style="font-size:11px;color:var(--text-muted);margin-left:4px;"></i>
      </button>
      <div class="dropdown-menu" id="studentDropdown">
        <a href="#" class="dropdown-item" onclick="openProfile(); closeStudentDropdown(); return false;">
          <i class="bi bi-person-circle"></i> My Profile
        </a>
        <a href="#" class="dropdown-item" onclick="openSettings(); closeStudentDropdown(); return false;">
          <i class="bi bi-gear"></i> Settings
        </a>
        <div class="dropdown-divider"></div>
        <a href="../logout.php" class="dropdown-item text-danger logout-link" onclick="return confirmLogout()">
          <i class="bi bi-box-arrow-right"></i> Sign Out
        </a>
      </div>
    </div>

  </div>
</header>

<!-- ══ SECONDARY TAB BAR ══ -->
<nav class="subnav">
  <a href="student.php"
     class="subnav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>"
     id="nav-dashboard">
    <i class="bi bi-house-door"></i> Home
  </a>

  <a href="Calendar.php"
     class="subnav-link <?= $activePage === 'calendar' ? 'active' : '' ?>"
     id="nav-calendar">
    <i class="bi bi-calendar3"></i> Calendar
  </a>

  <a href="my_events.php"
     class="subnav-link <?= $activePage === 'myEvents' ? 'active' : '' ?>"
     id="nav-myEvents">
    <i class="bi bi-bookmark-heart"></i> My Events
    <span class="subnav-badge" id="myEventsCount" style="display:none;"></span>
  </a>


</nav>

<script>
function toggleStudentDropdown(btn) {
  const menu = document.getElementById('studentDropdown');
  const isOpen = menu.classList.contains('show');
  document.querySelectorAll('.dropdown-menu').forEach(m => m.classList.remove('show'));
  if (!isOpen) {
    menu.classList.add('show');
    setTimeout(() => document.addEventListener('click', closeDropdownOutside, {once: true}), 10);
  }
}
function closeStudentDropdown() {
  document.getElementById('studentDropdown').classList.remove('show');
}
function closeDropdownOutside(e) {
  if (!e.target.closest('.dropdown')) {
    document.querySelectorAll('.dropdown-menu').forEach(m => m.classList.remove('show'));
  }
}

document.addEventListener('DOMContentLoaded', function() {
  /* Clear button */
  var si = document.getElementById('searchInput');
  var cb = document.getElementById('searchClearBtn');
  if (si && cb) {
    si.addEventListener('input', function() { cb.style.display = this.value ? 'block' : 'none'; });
  }
  /* My Events badge */
  fetch('actions/get_my_events.php?tab=saved')
    .then(r => r.json())
    .then(data => {
      var badge = document.getElementById('myEventsCount');
      if (badge && data.success && data.events.length) {
        badge.textContent = data.events.length;
        badge.style.display = 'inline-block';
      }
    }).catch(() => {});
});
</script>


<!-- ══ NOTIFICATION PANEL ══ -->
<div class="notif-panel" id="notifPanel">
  <div class="notif-panel-header">
    <span class="notif-panel-title">
      <i class="bi bi-bell me-2" style="color:var(--red)"></i>Notifications
    </span>
    <div class="notif-panel-actions">
      <button class="notif-mark-all" onclick="markAllRead()" id="markAllBtn" style="display:none;">
        <i class="bi bi-check-all me-1"></i>Mark all read
      </button>
      <button class="notif-close" onclick="toggleNotif()" title="Close"><i class="bi bi-x"></i></button>
    </div>
  </div>
  <div class="notif-list" id="notifList">
    <div style="padding:32px;text-align:center;color:var(--text-muted);">
      <i class="bi bi-arrow-repeat" style="font-size:24px;display:block;margin-bottom:8px;animation:spin 1s linear infinite;"></i>
      <div style="font-size:13px;">Loading...</div>
    </div>
  </div>
  <div style="padding:12px 18px;border-top:1px solid var(--border);text-align:center;">
    <a href="Calendar.php" style="font-size:12px;color:var(--red);text-decoration:none;font-weight:600;">
      <i class="bi bi-calendar3 me-1"></i>View Full Calendar
    </a>
  </div>
</div>

<script>
/* ── Notification System ── */
(function() {
  const BASE = 'actions/';
  let _open = false;

  window.toggleNotif = function() {
    const panel = document.getElementById('notifPanel');
    const btn   = document.getElementById('notifBtn');
    _open = !_open;
    panel.classList.toggle('open', _open);
    if (_open) {
      loadNotifications();
      btn.style.color = 'var(--red)';
      setTimeout(() => document.addEventListener('click', _outsideClose, {once: true, capture: true}), 100);
    } else {
      btn.style.color = '';
    }
  };

  function _outsideClose(e) {
    const panel = document.getElementById('notifPanel');
    const btn   = document.getElementById('notifBtn');
    if (!panel.contains(e.target) && !btn.contains(e.target)) {
      _open = false;
      panel.classList.remove('open');
      btn.style.color = '';
    } else if (_open) {
      setTimeout(() => document.addEventListener('click', _outsideClose, {once: true, capture: true}), 100);
    }
  }

  function timeAgo(dateStr) {
    const diff = Math.floor((Date.now() - new Date(dateStr).getTime()) / 1000);
    if (diff < 60)   return 'Just now';
    if (diff < 3600) return Math.floor(diff/60) + 'm ago';
    if (diff < 86400) return Math.floor(diff/3600) + 'h ago';
    if (diff < 604800) return Math.floor(diff/86400) + 'd ago';
    return new Date(dateStr).toLocaleDateString('en-US',{month:'short',day:'numeric'});
  }

  function typeIcon(type, msg) {
    msg = msg || '';
    if (msg.includes('cancelled') || msg.includes('Cancelled') || msg.includes('⚠️') || msg.includes('cancelled')) return ['bi-calendar-x','red'];
    if (type==='event'|| msg.includes('event')||msg.includes('Event')) return ['bi-calendar-event','red'];
    if (type==='announcement') return ['bi-megaphone','blue'];
    if (msg.includes('approved')||msg.includes('✅')) return ['bi-check-circle','green'];
    if (msg.includes('rejected')||msg.includes('❌')) return ['bi-x-circle','red'];
    return ['bi-bell','blue'];
  }

  function loadNotifications() {
    const list = document.getElementById('notifList');
    fetch(BASE + 'get_notifications.php')
      .then(r => r.json())
      .then(data => {
        const notifs = data.notifications || [];
        const markAllBtn = document.getElementById('markAllBtn');
        const hasUnread = notifs.some(n => !n.is_read);
        if (markAllBtn) markAllBtn.style.display = hasUnread ? 'inline-flex' : 'none';

        if (!notifs.length) {
          list.innerHTML = `<div style="padding:40px 18px;text-align:center;color:var(--text-muted);">
            <i class="bi bi-bell-slash" style="font-size:32px;display:block;margin-bottom:10px;"></i>
            <div style="font-size:13px;font-weight:500;">No notifications yet</div>
          </div>`;
          return;
        }

        list.innerHTML = notifs.map(n => {
          const [icon, color] = typeIcon(n.type, n.message||'');
          const readCls = n.is_read ? '' : 'unread';
          const msg = n.message || '';
          const isCancelled = msg.includes('cancelled') || msg.includes('Cancelled') || msg.includes('⚠️');
          const cancelStyle = isCancelled ? 'border-left:3px solid #D91636;background:#fff5f5;' : '';
          const clickHandler = n.event_id
            ? `onclick="window.location.href='../event_detail.php?id=${n.event_id}'"`
            : (n.db_id ? `onclick="markOneRead(${n.db_id},this)"` : '');
          return `<div class="notif-item ${readCls}" style="align-items:flex-start;${cancelStyle}" ${clickHandler}>
            <div class="notif-item-icon ${color}"><i class="bi ${icon}"></i></div>
            <div style="flex:1;min-width:0;">
              <div class="notif-item-text">${msg}</div>
              <div class="notif-item-time"><i class="bi bi-clock" style="font-size:10px;"></i> ${timeAgo(n.time)}</div>
            </div>
            ${!n.is_read ? '<div class="notif-unread-dot" style="margin-top:6px;flex-shrink:0;"></div>' : ''}
          </div>`;
        }).join('');
      })
      .catch(() => {
        list.innerHTML = `<div style="padding:32px;text-align:center;color:var(--text-muted);font-size:13px;">
          <i class="bi bi-wifi-off" style="font-size:24px;display:block;margin-bottom:8px;"></i>
          Could not load notifications
        </div>`;
      });
  }

  window.markOneRead = function(dbId, el) {
    if (!dbId) return;
    fetch(BASE + 'mark_notification_read.php?id=' + dbId, {method:'POST'});
    const item = el ? el.closest('.notif-item') : null;
    if (item) {
      item.classList.remove('unread');
      const dot = item.querySelector('.notif-unread-dot');
      if (dot) dot.remove();
    }
    updateNotifBadge();
  };

  window.markAllRead = function() {
    fetch(BASE + 'mark_all_notifications_read.php', {method:'POST'})
      .then(() => {
        document.querySelectorAll('#notifList .notif-item').forEach(el => {
          el.classList.remove('unread');
          const dot = el.querySelector('.notif-unread-dot');
          if (dot) dot.remove();
        });
        const btn = document.getElementById('markAllBtn');
        if (btn) btn.style.display = 'none';
        updateNotifBadge(0);
      });
  };

  window.updateNotifBadge = function(forcedCount) {
    if (forcedCount !== undefined) {
      setBadge(forcedCount);
      return;
    }
    fetch(BASE + 'get_notifications_count.php')
      .then(r => r.json())
      .then(d => setBadge(d.unread || 0))
      .catch(() => {});
  };

  function setBadge(count) {
    const dot = document.getElementById('notifDot');
    if (!dot) return;
    if (count > 0) {
      dot.style.display = 'block';
      dot.style.width = count > 9 ? '18px' : '8px';
      dot.style.height = count > 9 ? '18px' : '8px';
      dot.style.fontSize = '9px';
      dot.style.display = 'flex';
      dot.style.alignItems = 'center';
      dot.style.justifyContent = 'center';
      dot.style.fontWeight = '700';
      dot.style.color = '#fff';
      dot.textContent = count > 99 ? '99+' : (count > 9 ? String(count) : '');
    } else {
      dot.style.display = 'none';
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    updateNotifBadge();
    setInterval(updateNotifBadge, 60000);
  });

  // Add spin keyframe if not present
  if (!document.getElementById('_notif_spin_style')) {
    const s = document.createElement('style');
    s.id = '_notif_spin_style';
    s.textContent = '@keyframes spin{to{transform:rotate(360deg)}}';
    document.head.appendChild(s);
  }
})();
</script>
