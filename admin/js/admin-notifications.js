/**
 * Admin notification button functionality
 */

function toggleAdminNotif() {
  const panel = document.getElementById('adminNotifPanel');
  const btn = document.querySelector('.admin-notif-btn');
  if (!panel || !btn) return;
  
  panel.classList.toggle('open');
  btn.classList.toggle('active');
  
  if (panel.classList.contains('open')) {
    document.addEventListener('click', closeAdminNotifOutside);
    document.addEventListener('keydown', closeAdminNotifEsc);
  } else {
    document.removeEventListener('click', closeAdminNotifOutside);
    document.removeEventListener('keydown', closeAdminNotifEsc);
  }
  
  updateAdminNotifDot();
}

function closeAdminNotifOutside(e) {
  const panel = document.getElementById('adminNotifPanel');
  const btn = document.querySelector('.admin-notif-btn');
  if (panel && btn && !panel.contains(e.target) && !btn.contains(e.target)) {
    toggleAdminNotif();
  }
}

function closeAdminNotifEsc(e) {
  if (e.key === 'Escape') toggleAdminNotif();
}

function updateAdminNotifDot() {
  const dot = document.querySelector('.admin-notif-dot');
  fetchAdminUnreadCount().then(count => {
    dot.style.display = count > 0 ? 'block' : 'none';
    dot.textContent = count > 99 ? '99+' : count;
  });
}

async function fetchAdminUnreadCount() {
  try {
    const res = await fetch('admin/actions/get_notifications_count.php');
    const data = await res.json();
    return data.unread || 0;
  } catch {
    return 1;
  }
}

document.addEventListener('DOMContentLoaded', updateAdminNotifDot);

