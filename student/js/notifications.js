/**
 * Notification button functionality for student portal
 */

// Toggle notification panel
function toggleNotif() {
  const panel = document.getElementById('notifPanel');
  const btn = document.getElementById('notifBtn');
  if (!panel || !btn) return;
  
  panel.classList.toggle('open');
  btn.classList.toggle('active');
  
  // Close on outside click or Esc
  if (panel.classList.contains('open')) {
    document.addEventListener('click', closeNotifOutside);
    document.addEventListener('keydown', closeNotifEsc);
  } else {
    document.removeEventListener('click', closeNotifOutside);
    document.removeEventListener('keydown', closeNotifEsc);
  }
  
  updateNotifDot();
}

// Close on outside click
function closeNotifOutside(e) {
  const panel = document.getElementById('notifPanel');
  const btn = document.getElementById('notifBtn');
  if (panel && btn && !panel.contains(e.target) && !btn.contains(e.target)) {
    toggleNotif();
  }
}

// Close on Esc
function closeNotifEsc(e) {
  if (e.key === 'Escape') {
    toggleNotif();
  }
}

// Update notification dot (badge)
function updateNotifDot() {
  const dot = document.getElementById('notifDot');
  if (!dot) return;
  
  // Check for unread notifications or upcoming events
  fetchUnreadCount().then(count => {
    dot.style.display = count > 0 ? 'block' : 'none';
    dot.textContent = count > 99 ? '99+' : count;
  });
}

// Fetch unread notifications count from server
async function fetchUnreadCount() {
  try {
    const res = await fetch('actions/get_notifications_count.php');
    const data = await res.json();
    return data.unread || 0;
  } catch {
    return 1; // Show dot if error (assume notifications exist)
  }
}

// Mark single notification read
function markOneRead(notifId) {
  fetch(`actions/mark_notification_read.php?id=${notifId}`, { method: 'POST' });
}

// Mark all read
function markAllRead() {
  fetch('actions/mark_all_notifications_read.php', { method: 'POST' })
    .then(() => updateNotifDot());
}

// Open event from notification
function openNotifEvent(eventId) {
  window.location.href = `event_detail.php?id=${eventId}`;
}

// Dismiss specific notification
function dismissNotif(notifId, e) {
  e.stopPropagation();
  const item = document.getElementById(`notif${notifId}`);
  if (item) item.style.display = 'none';
  fetch(`actions/dismiss_notification.php?id=${notifId}`, { method: 'POST' });
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
  updateNotifDot();
  
  // Listen for updates (new notifications)
  const channel = new BroadcastChannel('notifications');
  channel.onmessage = (e) => {
    if (e.data.type === 'new_notif') updateNotifDot();
  };
});

