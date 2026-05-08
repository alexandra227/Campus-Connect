<?php
/**
 * header.php — Admin topbar with Profile & Settings modals
 * Matches organizer/header.php design exactly.
 */
$admin_name    = $_SESSION['full_name'] ?? 'Administrator';
$admin_initial = strtoupper(substr($admin_name, 0, 1));
$admin_email   = $_SESSION['email'] ?? '';

// Fetch fresh data for modal pre-fill
$_admin_row = null;
try {
  $s = $pdo->prepare("SELECT * FROM users WHERE id = ?");
  $s->execute([$_SESSION['user_id'] ?? 0]);
  $_admin_row = $s->fetch(PDO::FETCH_ASSOC);
  if ($_admin_row) {
    $admin_name    = $_admin_row['full_name'] ?? $admin_name;
    $admin_initial = strtoupper(substr($admin_name, 0, 1));
    $admin_email   = $_admin_row['email'] ?? $admin_email;
  }
} catch (Exception $e) {}
?>

<header class="topbar">
  <div class="topbar-left">
    <div class="logo-wrap">
      <div class="logo-circle">C</div>
      <div>
        <div class="logo-text">CampusConnect</div>
        <div class="logo-sub">Admin Portal</div>
      </div>
    </div>
    <div class="topbar-search">
      <i class="bi bi-search"></i>
      <input type="text" placeholder="Search events, users...">
    </div>
  </div>
  <div class="topbar-right">
    <button class="icon-btn" title="Notifications" onclick="toggleAdminNotifPanel()" id="adminNotifBtn" style="position:relative;">
      <i class="bi bi-bell"></i>
      <span id="adminNotifDot" style="display:none;position:absolute;top:7px;right:7px;min-width:8px;height:8px;border-radius:50%;background:#D91636;border:2px solid #fff;font-size:9px;font-weight:700;color:#fff;align-items:center;justify-content:center;"></span>
    </button>
    <div class="dropdown">
      <button class="avatar-btn" onclick="toggleAdminDropdown(this)">
        <div class="avatar"><?= $admin_initial ?></div>
        <div>
          <div class="avatar-name"><?= htmlspecialchars($admin_name) ?></div>
          <div class="avatar-role">Administrator</div>
        </div>
        <i class="bi bi-chevron-down" style="font-size:11px;color:var(--text-muted);margin-left:4px;"></i>
      </button>
      <div class="dropdown-menu" id="adminDropdown">
        <a href="#" class="dropdown-item" onclick="openAdminProfile();closeAdminDropdown();return false;">
          <i class="bi bi-person"></i> My Profile
        </a>
        <a href="#" class="dropdown-item" onclick="openAdminSettings();closeAdminDropdown();return false;">
          <i class="bi bi-gear"></i> Settings
        </a>
        <div class="dropdown-divider"></div>
        <a href="../logout.php" class="dropdown-item danger">
          <i class="bi bi-box-arrow-right"></i> Sign Out
        </a>
      </div>
    </div>
  </div>
</header>


<!-- ADMIN PROFILE MODAL -->
<div class="modal-overlay" id="adminProfileModal" onclick="if(event.target===this)closeAdminProfile()">
  <div class="modal-box" style="max-width:520px;">
    <div class="modal-banner-wrap">
      <div class="modal-banner" style="background:linear-gradient(135deg,#1a0a0b,#3a1a1d);">
        <div style="width:72px;height:72px;border-radius:50%;background:var(--red);color:#fff;font-size:30px;font-weight:700;display:flex;align-items:center;justify-content:center;" id="adminModalAvatar">
          <?= $admin_initial ?>
        </div>
      </div>
      <button class="btn-modal-close" onclick="closeAdminProfile()"><i class="bi bi-x"></i></button>
    </div>
    <div class="modal-body">
      <div class="modal-title" style="margin-bottom:4px;">Admin Profile</div>
      <div style="font-size:12px;color:var(--text-muted);margin-bottom:20px;">Update your administrator details</div>

      <div style="display:grid;gap:14px;">
        <div>
          <label class="modal-field-label">Full Name *</label>
          <input id="adminFullName" type="text" class="modal-input"
            placeholder="Your full name"
            value="<?= htmlspecialchars($_admin_row['full_name'] ?? '') ?>">
        </div>
        <div>
          <label class="modal-field-label">Email Address</label>
          <input type="email" class="modal-input"
            value="<?= htmlspecialchars($_admin_row['email'] ?? '') ?>"
            disabled style="background:#fafafa;cursor:not-allowed;color:var(--text-muted);">
          <div style="font-size:11px;color:var(--text-muted);margin-top:4px;"><i class="bi bi-info-circle"></i> Email cannot be changed here.</div>
        </div>
      </div>

      <div class="modal-footer" style="margin-top:22px;">
        <button type="button" class="btn-join" onclick="saveAdminProfile()">
          <i class="bi bi-person-check me-1"></i>Save Profile
        </button>
        <button type="button" class="btn-modal-save" onclick="closeAdminProfile()">Cancel</button>
      </div>
    </div>
  </div>
</div>


<!-- ADMIN SETTINGS MODAL -->
<div class="modal-overlay" id="adminSettingsModal" onclick="if(event.target===this)closeAdminSettings()">
  <div class="modal-box" style="max-width:460px;">
    <div class="modal-banner-wrap">
      <div class="modal-banner" style="background:linear-gradient(135deg,#1a0a0b,#3a1a1d);font-size:44px;">&#9881;&#65039;</div>
      <button class="btn-modal-close" onclick="closeAdminSettings()"><i class="bi bi-x"></i></button>
    </div>
    <div class="modal-body">
      <div class="modal-title" style="margin-bottom:4px;">Settings</div>
      <div style="font-size:12px;color:var(--text-muted);margin-bottom:20px;">Manage your account and security</div>

      <!-- Change Password -->
      <div style="margin-bottom:22px;">
        <div class="modal-section-label"><i class="bi bi-lock me-1"></i>Change Password</div>
        <div style="display:grid;gap:10px;">
          <div>
            <label class="modal-field-label">Current Password</label>
            <div style="position:relative;">
              <input type="password" id="adminCurPw" class="modal-input" placeholder="Current password" style="padding-right:40px;">
              <button type="button" class="pw-eye-btn" onclick="togglePwVisAdmin('adminCurPw',this)"><i class="bi bi-eye"></i></button>
            </div>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div>
              <label class="modal-field-label">New Password</label>
              <div style="position:relative;">
                <input type="password" id="adminNewPw" class="modal-input" placeholder="Min 6 characters" style="padding-right:40px;">
                <button type="button" class="pw-eye-btn" onclick="togglePwVisAdmin('adminNewPw',this)"><i class="bi bi-eye"></i></button>
              </div>
            </div>
            <div>
              <label class="modal-field-label">Confirm Password</label>
              <div style="position:relative;">
                <input type="password" id="adminConfPw" class="modal-input" placeholder="Repeat password" style="padding-right:40px;">
                <button type="button" class="pw-eye-btn" onclick="togglePwVisAdmin('adminConfPw',this)"><i class="bi bi-eye"></i></button>
              </div>
            </div>
          </div>
          <div id="adminPwMismatch" style="display:none;font-size:12px;color:#dc2626;padding:8px 12px;background:#fee2e2;border-radius:7px;">
            <i class="bi bi-exclamation-circle me-1"></i>Passwords do not match.
          </div>
          <button type="button" class="btn-primary-admin" onclick="saveAdminPassword()">
            <i class="bi bi-check-lg"></i> Update Password
          </button>
        </div>
      </div>

      <!-- Account Info (read-only) -->
      <div style="margin-bottom:20px;">
        <div class="modal-section-label"><i class="bi bi-person-circle me-1"></i>Account Information</div>
        <div style="padding:12px 14px;background:#fafafa;border:1px solid var(--border);border-radius:9px;font-size:13px;">
          <div style="margin-bottom:6px;"><span style="color:var(--text-muted);font-size:11px;">Name</span><br><?= htmlspecialchars($admin_name) ?></div>
          <div style="margin-bottom:6px;"><span style="color:var(--text-muted);font-size:11px;">Email</span><br><?= htmlspecialchars($admin_email) ?></div>
          <div><span style="color:var(--text-muted);font-size:11px;">Role</span><br>Administrator</div>
        </div>
      </div>

      <!-- Sign Out -->
      <div style="background:#fef2f2;border:1.5px solid #fecaca;border-radius:10px;padding:14px;display:flex;align-items:center;justify-content:space-between;">
        <div>
          <div style="font-size:13px;font-weight:600;color:#b91c1c;">Sign Out</div>
          <div style="font-size:12px;color:var(--text-muted);">End your current session</div>
        </div>
        <a href="../logout.php" style="background:#ef4444;color:#fff;border:none;padding:8px 16px;border-radius:8px;font-size:13px;font-weight:500;text-decoration:none;display:flex;align-items:center;gap:6px;">
          <i class="bi bi-box-arrow-right"></i> Sign Out
        </a>
      </div>

    </div>
  </div>
</div>


<style>
/* Admin modal styles — identical to organizer */
.modal-overlay {
  position:fixed;inset:0;background:rgba(0,0,0,0.45);
  z-index:300;display:none;align-items:center;justify-content:center;
}
.modal-overlay.open { display:flex; }
.modal-box {
  background:#fff;border-radius:16px;width:100%;max-width:500px;
  max-height:90vh;overflow-y:auto;margin:20px;
  animation:popIn .2s ease;
}
@keyframes popIn { from{transform:scale(.95);opacity:0} to{transform:scale(1);opacity:1} }
.modal-banner-wrap { position:relative; }
.modal-banner {
  height:120px;display:flex;align-items:center;justify-content:center;
  border-radius:16px 16px 0 0;
}
.modal-body { padding:22px 24px 28px; }
.modal-title { font-size:20px;font-weight:700;color:var(--text-primary); }
.modal-footer { display:flex;gap:10px;margin-top:20px; }
.btn-join {
  flex:1;padding:11px;border-radius:9px;background:var(--red);color:#fff;
  border:none;font-size:14px;font-weight:600;cursor:pointer;transition:background .15s;
}
.btn-join:hover { background:var(--red-dark); }
.btn-modal-save {
  padding:11px 18px;border-radius:9px;border:1.5px solid var(--border);
  background:none;color:var(--text-secondary);font-size:14px;font-weight:500;
  cursor:pointer;transition:all .15s;
}
.btn-modal-save:hover { border-color:var(--red);color:var(--red); }
.btn-modal-close {
  position:absolute;top:12px;right:12px;width:32px;height:32px;border-radius:50%;
  background:rgba(0,0,0,0.35);border:none;color:#fff;font-size:16px;cursor:pointer;
  display:flex;align-items:center;justify-content:center;
}
.modal-field-label {
  font-size:12px;font-weight:600;color:var(--text-secondary);
  display:block;margin-bottom:5px;
}
.modal-input {
  width:100%;padding:9px 12px;border:1.5px solid var(--border);
  border-radius:8px;font-size:13px;outline:none;
  font-family:inherit;background:#fff;
  transition:border-color .15s;
}
.modal-input:focus { border-color:var(--red); }
.modal-section-label {
  font-size:11px;font-weight:700;color:var(--text-muted);
  text-transform:uppercase;letter-spacing:.08em;margin-bottom:12px;
}
.pw-eye-btn {
  position:absolute;right:10px;top:50%;transform:translateY(-50%);
  background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:15px;padding:0;
}
.pw-eye-btn:hover { color:var(--text-primary); }
.btn-primary-admin {
  width:100%;padding:10px;border-radius:9px;background:var(--red);color:#fff;
  border:none;font-size:13px;font-weight:600;cursor:pointer;display:flex;
  align-items:center;justify-content:center;gap:6px;transition:background .15s;
}
.btn-primary-admin:hover { background:var(--red-dark); }
</style>

<script>
/* Dropdown */
function toggleAdminDropdown(btn) {
  const menu = document.getElementById('adminDropdown');
  const open = menu.classList.contains('show');
  document.querySelectorAll('.dropdown-menu.show').forEach(m => m.classList.remove('show'));
  if (!open) menu.classList.add('show');
}
function closeAdminDropdown() {
  document.querySelectorAll('.dropdown-menu.show').forEach(m => m.classList.remove('show'));
}
document.addEventListener('click', function(e) {
  if (!e.target.closest('.dropdown')) closeAdminDropdown();
});

/* Admin Profile Modal */
function openAdminProfile()  { document.getElementById('adminProfileModal').classList.add('open'); }
function closeAdminProfile() { document.getElementById('adminProfileModal').classList.remove('open'); }

function saveAdminProfile() {
  const name = document.getElementById('adminFullName').value.trim();
  if (!name) { showAdminFlash('Name is required.', false); return; }
  const fd = new FormData();
  fd.append('action', 'update_profile');
  fd.append('full_name', name);
  fetch('actions/update_admin_profile.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        document.querySelectorAll('.avatar-name').forEach(el => el.textContent = d.full_name || name);
        document.querySelectorAll('.avatar').forEach(el => el.textContent = (d.full_name || name).charAt(0).toUpperCase());
        document.getElementById('adminModalAvatar').textContent = (d.full_name || name).charAt(0).toUpperCase();
        closeAdminProfile();
        showAdminFlash('Profile updated successfully!', true);
      } else {
        showAdminFlash(d.message || 'Could not save profile.', false);
      }
    }).catch(() => showAdminFlash('Server error.', false));
}

/* Admin Settings Modal */
function openAdminSettings()  { document.getElementById('adminSettingsModal').classList.add('open'); }
function closeAdminSettings() {
  document.getElementById('adminSettingsModal').classList.remove('open');
  ['adminCurPw','adminNewPw','adminConfPw'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('adminPwMismatch').style.display = 'none';
}

function saveAdminPassword() {
  const cur  = document.getElementById('adminCurPw').value;
  const np   = document.getElementById('adminNewPw').value;
  const conf = document.getElementById('adminConfPw').value;
  const mismatch = document.getElementById('adminPwMismatch');
  if (!cur || !np || !conf) { showAdminFlash('Fill all password fields.', false); return; }
  if (np !== conf) { mismatch.style.display = 'block'; return; }
  mismatch.style.display = 'none';
  if (np.length < 6) { showAdminFlash('Password must be at least 6 characters.', false); return; }

  const fd = new FormData();
  fd.append('action', 'change_password');
  fd.append('current_password', cur);
  fd.append('new_password', np);
  fetch('actions/update_admin_profile.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        ['adminCurPw','adminNewPw','adminConfPw'].forEach(id => document.getElementById(id).value = '');
        showAdminFlash('Password updated!', true);
      } else {
        showAdminFlash(d.message || 'Failed to update password.', false);
      }
    }).catch(() => showAdminFlash('Server error.', false));
}

function togglePwVisAdmin(id, btn) {
  const input = document.getElementById(id);
  const icon  = btn.querySelector('i');
  if (input.type === 'password') {
    input.type = 'text'; icon.className = 'bi bi-eye-slash';
  } else {
    input.type = 'password'; icon.className = 'bi bi-eye';
  }
}

/* Flash toast */
function showAdminFlash(msg, ok) {
  const el = document.createElement('div');
  el.style.cssText = 'position:fixed;top:70px;right:20px;z-index:9999;padding:12px 18px;border-radius:10px;font-size:13px;font-weight:500;box-shadow:0 4px 16px rgba(0,0,0,.15);display:flex;align-items:center;gap:8px;min-width:200px;';
  if (ok) { el.style.background='#ecfdf5';el.style.color='#065f46';el.style.border='1px solid #6ee7b7'; }
  else    { el.style.background='#fef2f2';el.style.color='#991b1b';el.style.border='1px solid #fca5a5'; }
  el.innerHTML = '<i class="bi bi-' + (ok ? 'check-circle' : 'exclamation-circle') + '"></i> ' + msg;
  document.body.appendChild(el);
  setTimeout(() => el.remove(), 3500);
}
</script>

<!-- ══ ADMIN NOTIFICATION PANEL ══ -->
<div id="adminNotifPanel" style="display:none;position:fixed;top:64px;right:16px;width:360px;max-height:520px;background:#fff;border:1.5px solid #E2E8F0;border-radius:16px;box-shadow:0 16px 40px rgba(15,23,42,0.14);z-index:500;flex-direction:column;overflow:hidden;">
  <div style="padding:14px 18px;border-bottom:1px solid #E2E8F0;display:flex;align-items:center;justify-content:space-between;">
    <span style="font-size:14px;font-weight:800;color:#0F172A;"><i class="bi bi-bell me-2" style="color:#D91636;"></i>Admin Notifications</span>
    <div style="display:flex;gap:8px;align-items:center;">
      <button id="adminMarkAllBtn" onclick="adminMarkAllRead()" style="display:none;font-size:12px;color:#D91636;cursor:pointer;border:none;background:none;font-weight:600;padding:0;"><i class="bi bi-check-all me-1"></i>Mark all read</button>
      <button onclick="toggleAdminNotifPanel()" style="background:none;border:none;cursor:pointer;font-size:18px;color:#94A3B8;line-height:1;padding:0;"><i class="bi bi-x"></i></button>
    </div>
  </div>
  <div id="adminNotifList" style="overflow-y:auto;flex:1;max-height:420px;">
    <div style="padding:32px;text-align:center;color:#94A3B8;"><i class="bi bi-arrow-repeat" style="font-size:24px;display:block;margin-bottom:8px;animation:adminSpin 1s linear infinite;"></i><div style="font-size:13px;">Loading...</div></div>
  </div>
  <div style="padding:10px 16px;border-top:1px solid #E2E8F0;display:flex;gap:12px;justify-content:center;">
    <a href="event_requests.php" style="font-size:12px;color:#D91636;text-decoration:none;font-weight:600;"><i class="bi bi-file-earmark-check me-1"></i>Event Requests</a>
    <span style="color:#E2E8F0;">|</span>
    <a href="all_requests.php" style="font-size:12px;color:#D91636;text-decoration:none;font-weight:600;"><i class="bi bi-list me-1"></i>All Requests</a>
  </div>
</div>

<style>
@keyframes adminSpin{to{transform:rotate(360deg)}}
.adm-ni{display:flex;gap:10px;padding:12px 16px;border-bottom:1px solid #F1F5F9;cursor:pointer;transition:background .15s;align-items:flex-start;}
.adm-ni:hover{background:#F8FAFC;}
.adm-ni.unread{background:#FFFBFB;}
.adm-ni-ic{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0;}
.adm-ni-ic.red{background:#FEECEF;color:#D91636;}
.adm-ni-ic.blue{background:#EFF6FF;color:#3B82F6;}
.adm-ni-ic.green{background:#ECFDF5;color:#059669;}
.adm-ni-ic.orange{background:#FFF7ED;color:#EA580C;}
.adm-ni-ic.purple{background:#F5F3FF;color:#9333EA;}
</style>

<script>
(function(){
  const BADM='actions/';
  let _admOpen=false;

  window.toggleAdminNotifPanel=function(){
    const panel=document.getElementById('adminNotifPanel');
    _admOpen=!_admOpen;
    panel.style.display=_admOpen?'flex':'none';
    if(_admOpen){
      panel.style.flexDirection='column';
      loadAdmNotifs();
      setTimeout(()=>document.addEventListener('click',_admOut,{once:true,capture:true}),100);
    }
  };
  function _admOut(e){
    const panel=document.getElementById('adminNotifPanel');
    const btn=document.getElementById('adminNotifBtn');
    if(!panel.contains(e.target)&&(!btn||!btn.contains(e.target))){
      _admOpen=false;panel.style.display='none';
    } else if(_admOpen){
      setTimeout(()=>document.addEventListener('click',_admOut,{once:true,capture:true}),100);
    }
  }
  function _ago(d){
    const s=Math.floor((Date.now()-new Date(d).getTime())/1000);
    if(s<60)return'Just now';if(s<3600)return Math.floor(s/60)+'m ago';
    if(s<86400)return Math.floor(s/3600)+'h ago';if(s<604800)return Math.floor(s/86400)+'d ago';
    return new Date(d).toLocaleDateString('en-US',{month:'short',day:'numeric'});
  }
  function _ic(type,msg){
    msg=msg||'';
    if(msg.includes('📋')||msg.includes('request')||msg.includes('review'))return['bi-clipboard-check','blue'];
    if(msg.includes('🏛️')||msg.includes('organization')||msg.includes('org'))return['bi-building','purple'];
    if(msg.includes('🗑️')||msg.includes('Deletion')||msg.includes('deletion'))return['bi-trash','orange'];
    if(msg.includes('✅')||msg.includes('approved'))return['bi-check-circle','green'];
    if(msg.includes('❌')||msg.includes('rejected'))return['bi-x-circle','red'];
    return['bi-bell','blue'];
  }
  function loadAdmNotifs(){
    const list=document.getElementById('adminNotifList');
    fetch(BADM+'get_admin_notifications.php').then(r=>r.json()).then(data=>{
      const notifs=data.notifications||[];
      const hasUnread=notifs.some(n=>!n.is_read);
      const mb=document.getElementById('adminMarkAllBtn');
      if(mb)mb.style.display=hasUnread?'inline-block':'none';
      if(!notifs.length){
        list.innerHTML='<div style="padding:40px;text-align:center;color:#94A3B8;"><i class="bi bi-bell-slash" style="font-size:32px;display:block;margin-bottom:10px;"></i><div style="font-size:13px;font-weight:500;">No pending notifications</div><div style="font-size:12px;margin-top:4px;">All requests are up to date</div></div>';
        return;
      }
      list.innerHTML=notifs.map(n=>{
        const[ic,col]=_ic(n.type,n.message);
        const linkAttr=n.link?`onclick="window.location.href='${n.link}';toggleAdminNotifPanel()"`:'';
        return`<div class="adm-ni ${n.is_read?'':'unread'}" ${linkAttr}> 
          <div class="adm-ni-ic ${col}"><i class="bi ${ic}"></i></div>
          <div style="flex:1;min-width:0;">
            <div style="font-size:13px;color:#0F172A;line-height:1.45;">${n.message}</div>
            <div style="font-size:11px;color:#94A3B8;margin-top:3px;"><i class="bi bi-clock" style="font-size:10px;"></i> ${_ago(n.time)}</div>
          </div>
          ${!n.is_read?'<div style="width:8px;height:8px;border-radius:50%;background:#D91636;margin-top:4px;flex-shrink:0;"></div>':''}
        </div>`;
      }).join('');
    }).catch(()=>{
      list.innerHTML='<div style="padding:32px;text-align:center;color:#94A3B8;font-size:13px;"><i class="bi bi-wifi-off" style="font-size:24px;display:block;margin-bottom:8px;"></i>Could not load notifications</div>';
    });
  }
  window.adminMarkAllRead=function(){
    fetch(BADM+'mark_all_notifications_read.php',{method:'POST'}).then(()=>{
      document.querySelectorAll('#adminNotifList .adm-ni').forEach(el=>{
        el.classList.remove('unread');
        const d=el.querySelector('[style*="background:#D91636"]');if(d)d.remove();
      });
      const mb=document.getElementById('adminMarkAllBtn');if(mb)mb.style.display='none';
      setAdminNotifDot(0);
    });
  };
  function _admSetDot(){
    fetch(BADM+'get_notifications_count.php').then(r=>r.json()).then(d=>setAdminNotifDot(d.unread||0)).catch(()=>{});
  }
  window.setAdminNotifDot=function(count){
    const dot=document.getElementById('adminNotifDot');
    if(!dot)return;
    if(count>0){
      dot.style.display='flex';
      dot.textContent=count>9?(count>99?'99+':String(count)):'';
      dot.style.width=count>9?'18px':'8px';
      dot.style.height=count>9?'18px':'8px';
    } else {
      dot.style.display='none';
    }
  };
  document.addEventListener('DOMContentLoaded',function(){
    _admSetDot();
    setInterval(_admSetDot,60000);
  });
})();
</script>
