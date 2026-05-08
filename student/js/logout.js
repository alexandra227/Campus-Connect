/**
 * student/js/logout.js — Shared Sign Out Handler
 * Universal confirm dialog + fallback for ALL student pages
 */

// Primary logout with confirmation
function confirmLogout() {
  if (confirm("Are you sure you want to sign out? All unsaved changes will be lost.")) {
    window.location.href = '../logout.php';
  }
}

// Fallback for browsers without JS (direct navigation)
window.addEventListener('DOMContentLoaded', function() {
  // Enhance all logout buttons/links with fallback if needed
  document.querySelectorAll('.logout-btn, .logout-link').forEach(function(el) {
    if (!el.href) {
      el.href = '../logout.php';
      el.setAttribute('onclick', 'return confirmLogout() || true;');
    }
  });
});

