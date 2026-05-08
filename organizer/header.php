<?php
/**
 * header.php — Officer topbar with Profile & Settings as modals (same design as student)
 * Requires: session started, $pdo available
 */
$officer_name    = $_SESSION['full_name'] ?? 'Officer';
$officer_initial = strtoupper(substr($officer_name, 0, 1));
$officer_email   = $_SESSION['email']    ?? '';
$officer_role    = 'Organizer';

// Fetch fresh data for modal pre-fill
$_officer_row = null;
try {
  $s = $pdo->prepare("SELECT u.*, d.name AS department_name, d.code AS dept_code, d.id AS cid FROM users u LEFT JOIN departments d ON u.department_id=d.id WHERE u.id=?");
  $s->execute([$_SESSION['user_id'] ?? 0]);
  $_officer_row = $s->fetch(PDO::FETCH_ASSOC);
  if ($_officer_row) {
    $officer_name    = $_officer_row['full_name'] ?? $officer_name;
    $officer_initial = strtoupper(substr($officer_name,0,1));
    $officer_email   = $_officer_row['email'] ?? $officer_email;
  }
} catch (Exception $e) {}

// Pre-load departments for modal
$_modal_depts = [];
try {
  $sc = $pdo->query("SELECT id, name FROM departments ORDER BY name ASC");
  $_modal_depts = $sc->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}
?>

<header class="topbar">
  <div class="topbar-left">
    <div class="logo-wrap">
      <div class="logo-circle">C</div>
      <div>
        <div class="logo-text">CampusConnect</div>
        <div class="logo-sub">Organizer Portal</div>
      </div>
    </div>
    <div class="topbar-search">
      <i class="bi bi-search"></i>
      <input type="text" placeholder="Search events, registrations...">
    </div>
  </div>
  <div class="topbar-right">
    <button class="icon-btn" title="Notifications" onclick="toggleOrgNotif()" id="orgNotifBtn" style="position:relative;">
      <i class="bi bi-bell"></i>
      <span id="orgNotifDot" style="display:none;position:absolute;top:7px;right:7px;min-width:8px;height:8px;border-radius:50%;background:#D91636;border:2px solid #fff;font-size:9px;font-weight:700;color:#fff;align-items:center;justify-content:center;"></span>
    </button>
    <div class="dropdown">
      <button class="avatar-btn" onclick="toggleDropdown(this)">
        <div class="avatar"><?= $officer_initial ?></div>
        <div>
          <div class="avatar-name"><?= htmlspecialchars($officer_name) ?></div>
          <div class="avatar-role">Organizer</div>
        </div>
        <i class="bi bi-chevron-down" style="font-size:11px;color:var(--text-muted);margin-left:4px;"></i>
      </button>
      <div class="dropdown-menu" id="avatarDropdown">
        <a href="#" class="dropdown-item" onclick="openOfficerProfile();closeDropdown();return false;">
          <i class="bi bi-person"></i> My Profile
        </a>
        <a href="#" class="dropdown-item" onclick="openOfficerSettings();closeDropdown();return false;">
          <i class="bi bi-gear"></i> Settings
        </a>
        <div class="dropdown-divider"></div>
        <a href="../logout.php" class="dropdown-item danger"><i class="bi bi-box-arrow-right"></i> Sign Out</a>
      </div>
    </div>
  </div>
</header>


<!-- ══ OFFICER PROFILE MODAL ══ -->
<div class="modal-overlay" id="officerProfileModal" onclick="if(event.target===this)closeOfficerProfile()">
  <div class="modal-box" style="max-width:520px;">
    <div class="modal-banner-wrap">
      <div class="modal-banner" style="background:linear-gradient(135deg,#1a0a0b,#3a1a1d);">
        <div style="width:72px;height:72px;border-radius:50%;background:var(--red);color:#fff;font-size:30px;font-weight:700;display:flex;align-items:center;justify-content:center;" id="officerModalAvatar">
          <?= $officer_initial ?>
        </div>
      </div>
      <button class="btn-modal-close" onclick="closeOfficerProfile()"><i class="bi bi-x"></i></button>
    </div>
    <div class="modal-body">
      <div class="modal-title" style="margin-bottom:4px;">Officer Profile</div>
      <div style="font-size:12px;color:var(--text-muted);margin-bottom:20px;">Update your organization and personal details</div>

      <div style="display:grid;gap:14px;">

        <div>
          <label class="modal-field-label">Organization / Officer Name *</label>
          <input id="officerName" type="text" class="modal-input" placeholder="e.g. CSS Society – Juan dela Cruz"
            value="<?= htmlspecialchars($_officer_row['full_name'] ?? '') ?>">
        </div>

        <div>
          <label class="modal-field-label">Email Address</label>
          <input type="email" class="modal-input" value="<?= htmlspecialchars($_officer_row['email'] ?? '') ?>"
            disabled style="background:#fafafa;cursor:not-allowed;color:var(--text-muted);">
          <div style="font-size:11px;color:var(--text-muted);margin-top:4px;"><i class="bi bi-info-circle"></i> Email cannot be changed here.</div>
        </div>

        <div>
          <label class="modal-field-label">Department</label>
          <select id="officerCollege" class="modal-input">
            <option value="">— Select Department —</option>
            <?php foreach ($_modal_depts as $col): ?>
            <option value="<?= $col['id'] ?>" <?= (($_officer_row['department_id'] ?? null) == $col['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($col['name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label class="modal-field-label">Description / Bio</label>
          <textarea id="officerBio" class="modal-input" rows="3" placeholder="Tell students about your organization..."
            style="resize:vertical;"><?= htmlspecialchars($_officer_row['bio'] ?? '') ?></textarea>
        </div>

        <div>
          <label class="modal-field-label">Contact / Facebook / Website</label>
          <input id="officerContact" type="text" class="modal-input"
            value="<?= htmlspecialchars($_officer_row['contact'] ?? '') ?>"
            placeholder="e.g. fb.com/csssociety or email@wmsu.edu.ph">
        </div>

      </div>

      <div class="modal-footer" style="margin-top:22px;">
        <button type="button" class="btn-join" onclick="saveOfficerProfile()">
          <i class="bi bi-person-check me-1"></i>Save Profile
        </button>
        <button type="button" class="btn-modal-save" onclick="closeOfficerProfile()">Cancel</button>
      </div>
    </div>
  </div>
</div>


<!-- ══ OFFICER SETTINGS MODAL ══ -->
<div class="modal-overlay" id="officerSettingsModal" onclick="if(event.target===this)closeOfficerSettings()">
  <div class="modal-box" style="max-width:460px;">
    <div class="modal-banner-wrap">
      <div class="modal-banner" style="background:linear-gradient(135deg,#1a0a0b,#3a1a1d);font-size:44px;">⚙️</div>
      <button class="btn-modal-close" onclick="closeOfficerSettings()"><i class="bi bi-x"></i></button>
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
              <input type="password" id="offCurPw" class="modal-input" placeholder="Current password" style="padding-right:40px;">
              <button type="button" class="pw-eye-btn" onclick="togglePwVisOff('offCurPw',this)"><i class="bi bi-eye"></i></button>
            </div>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div>
              <label class="modal-field-label">New Password</label>
              <div style="position:relative;">
                <input type="password" id="offNewPw" class="modal-input" placeholder="Min 6 characters" style="padding-right:40px;">
                <button type="button" class="pw-eye-btn" onclick="togglePwVisOff('offNewPw',this)"><i class="bi bi-eye"></i></button>
              </div>
            </div>
            <div>
              <label class="modal-field-label">Confirm Password</label>
              <div style="position:relative;">
                <input type="password" id="offConfPw" class="modal-input" placeholder="Repeat password" style="padding-right:40px;">
                <button type="button" class="pw-eye-btn" onclick="togglePwVisOff('offConfPw',this)"><i class="bi bi-eye"></i></button>
              </div>
            </div>
          </div>
          <div id="offPwMismatch" style="display:none;font-size:12px;color:#dc2626;padding:8px 12px;background:#fee2e2;border-radius:7px;">
            <i class="bi bi-exclamation-circle me-1"></i>Passwords do not match.
          </div>
          <button type="button" class="btn-primary" onclick="saveOfficerPassword()">
            <i class="bi bi-check-lg"></i> Update Password
          </button>
        </div>
      </div>

      <!-- Account Info (read-only) -->
      <div style="margin-bottom:20px;">
        <div class="modal-section-label"><i class="bi bi-person-circle me-1"></i>Account Information</div>
        <div style="padding:12px 14px;background:#fafafa;border:1px solid var(--border);border-radius:9px;font-size:13px;">
          <div style="margin-bottom:6px;"><span style="color:var(--text-muted);font-size:11px;">Name</span><br><?= htmlspecialchars($officer_name) ?></div>
          <div style="margin-bottom:6px;"><span style="color:var(--text-muted);font-size:11px;">Email</span><br><?= htmlspecialchars($officer_email) ?></div>
          <div><span style="color:var(--text-muted);font-size:11px;">Role</span><br>Organizer</div>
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
/* ── Shared modal field styles (officer) ── */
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
  font-family:Poppins,sans-serif;background:#fff;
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
</style>

<script>
/* ── Dropdown ── */
function toggleDropdown(btn) {
  var menu = document.getElementById('avatarDropdown');
  var open = menu.classList.contains('show');
  document.querySelectorAll('.dropdown-menu.show').forEach(m => m.classList.remove('show'));
  if (!open) menu.classList.add('show');
}
function closeDropdown() {
  document.querySelectorAll('.dropdown-menu.show').forEach(m => m.classList.remove('show'));
}
document.addEventListener('click', function(e) {
  if (!e.target.closest('.dropdown')) closeDropdown();
});

/* ── Officer Profile Modal ── */
function openOfficerProfile()  { document.getElementById('officerProfileModal').classList.add('open'); }
function closeOfficerProfile() { document.getElementById('officerProfileModal').classList.remove('open'); }

function saveOfficerProfile() {
  var name    = document.getElementById('officerName').value.trim();
  var college = document.getElementById('officerCollege').value;
  var bio     = document.getElementById('officerBio').value.trim();
  var contact = document.getElementById('officerContact').value.trim();
  if (!name) { alert('Name is required'); return; }

  var fd = new FormData();
  fd.append('org_name',   name);
  fd.append('department_id', college);
  fd.append('bio',        bio);
  fd.append('contact',    contact);

  fetch('actions/update_profile.php', { method:'POST', body:fd })
    .then(r => r.json()).then(res => {
      if (res.success) {
        document.querySelectorAll('.avatar-name').forEach(el => el.textContent = res.full_name || name);
        document.querySelectorAll('.avatar').forEach(el => el.textContent = (res.full_name||name).charAt(0).toUpperCase());
        document.getElementById('officerModalAvatar').textContent = (res.full_name||name).charAt(0).toUpperCase();
        closeOfficerProfile();
        showFlash('Profile updated successfully!', 'success');
      } else {
        showFlash(res.msg || 'Update failed', 'error');
      }
    }).catch(() => showFlash('Network error','error'));
}

/* ── Officer Settings Modal ── */
function openOfficerSettings()  { document.getElementById('officerSettingsModal').classList.add('open'); }
function closeOfficerSettings() { document.getElementById('officerSettingsModal').classList.remove('open'); }

function saveOfficerPassword() {
  var cur   = document.getElementById('offCurPw').value;
  var np    = document.getElementById('offNewPw').value;
  var conf  = document.getElementById('offConfPw').value;
  var alert = document.getElementById('offPwMismatch');
  if (!cur || !np || !conf) { showFlash('Fill all password fields','error'); return; }
  if (np !== conf) { alert.style.display='block'; return; }
  alert.style.display = 'none';
  if (np.length < 6) { showFlash('Password must be at least 6 characters','error'); return; }

  var fd = new FormData();
  fd.append('current_password', cur);
  fd.append('new_password', np);
  fd.append('confirm_password', conf);

  fetch('actions/update_settings.php', { method:'POST', body:fd })
    .then(r => r.json()).then(res => {
      if (res && res.success) {
        document.getElementById('offCurPw').value = '';
        document.getElementById('offNewPw').value = '';
        document.getElementById('offConfPw').value = '';
        showFlash('Password updated!','success');
      } else {
        showFlash((res&&res.msg) || 'Failed to update password','error');
      }
    }).catch(() => { showFlash('Network error','error'); });
}

function togglePwVisOff(id, btn) {
  var input = document.getElementById(id);
  var icon  = btn.querySelector('i');
  if (input.type === 'password') {
    input.type = 'text'; icon.className = 'bi bi-eye-slash';
  } else {
    input.type = 'password'; icon.className = 'bi bi-eye';
  }
}

/* ── Flash message (officer uses simple alert-style) ── */
function showFlash(msg, type) {
  var el = document.createElement('div');
  el.className = 'alert alert-' + (type==='success'?'success':'error');
  el.innerHTML = '<i class="bi bi-' + (type==='success'?'check-circle':'exclamation-circle') + '"></i> ' + msg;
  el.style.cssText = 'position:fixed;top:70px;right:20px;z-index:9999;padding:12px 18px;border-radius:10px;font-size:13px;font-weight:500;box-shadow:0 4px 16px rgba(0,0,0,.15);display:flex;align-items:center;gap:8px;min-width:200px;';
  if (type==='success') { el.style.background='#ecfdf5';el.style.color='#065f46';el.style.border='1px solid #6ee7b7'; }
  else { el.style.background='#fef2f2';el.style.color='#991b1b';el.style.border='1px solid #fca5a5'; }
  document.body.appendChild(el);
  setTimeout(function(){ el.remove(); }, 3500);
}
</script>

<!-- ══ ORGANIZER NOTIFICATION PANEL ══ -->
<div id="orgNotifPanel" style="display:none;position:fixed;top:64px;right:16px;width:340px;max-height:480px;background:#fff;border:1.5px solid #E2E8F0;border-radius:16px;box-shadow:0 16px 40px rgba(15,23,42,0.14);z-index:500;flex-direction:column;overflow:hidden;">
  <div style="padding:14px 18px;border-bottom:1px solid #E2E8F0;display:flex;align-items:center;justify-content:space-between;">
    <span style="font-size:14px;font-weight:800;color:#0F172A;"><i class="bi bi-bell me-2" style="color:#D91636;"></i>Notifications</span>
    <div style="display:flex;gap:8px;align-items:center;">
      <button id="orgMarkAllBtn" onclick="orgMarkAllRead()" style="display:none;font-size:12px;color:#D91636;cursor:pointer;border:none;background:none;font-weight:600;padding:0;"><i class="bi bi-check-all me-1"></i>Mark all read</button>
      <button onclick="toggleOrgNotif()" style="background:none;border:none;cursor:pointer;font-size:18px;color:#94A3B8;line-height:1;padding:0;"><i class="bi bi-x"></i></button>
    </div>
  </div>
  <div id="orgNotifList" style="overflow-y:auto;flex:1;max-height:380px;">
    <div style="padding:32px;text-align:center;color:#94A3B8;"><i class="bi bi-arrow-repeat" style="font-size:24px;display:block;margin-bottom:8px;animation:orgSpin 1s linear infinite;"></i><div style="font-size:13px;">Loading...</div></div>
  </div>
  <div style="padding:10px 16px;border-top:1px solid #E2E8F0;text-align:center;">
    <a href="event_requests.php" style="font-size:12px;color:#D91636;text-decoration:none;font-weight:600;"><i class="bi bi-list-check me-1"></i>View Event Requests</a>
  </div>
</div>

<style>
@keyframes orgSpin{to{transform:rotate(360deg)}}
.org-ni{display:flex;gap:10px;padding:12px 16px;border-bottom:1px solid #F1F5F9;cursor:pointer;transition:background .15s;align-items:flex-start;}
.org-ni:hover{background:#F8FAFC;}
.org-ni.unread{background:#FFFBFB;}
.org-ni-ic{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0;}
.org-ni-ic.red{background:#FEECEF;color:#D91636;}
.org-ni-ic.blue{background:#EFF6FF;color:#3B82F6;}
.org-ni-ic.green{background:#ECFDF5;color:#059669;}
.org-ni-ic.purple{background:#F5F3FF;color:#9333EA;}
</style>

<script>
(function(){
  const BORG='actions/';
  let _orgOpen=false;

  window.toggleOrgNotif=function(){
    const panel=document.getElementById('orgNotifPanel');
    _orgOpen=!_orgOpen;
    panel.style.display=_orgOpen?'flex':'none';
    if(_orgOpen){
      panel.style.flexDirection='column';
      loadOrgNotifs();
      setTimeout(()=>document.addEventListener('click',_orgOut,{once:true,capture:true}),100);
    }
  };
  function _orgOut(e){
    const panel=document.getElementById('orgNotifPanel');
    const btn=document.getElementById('orgNotifBtn');
    if(!panel.contains(e.target)&&(!btn||!btn.contains(e.target))){
      _orgOpen=false;panel.style.display='none';
    } else if(_orgOpen){
      setTimeout(()=>document.addEventListener('click',_orgOut,{once:true,capture:true}),100);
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
    if(msg.includes('📋')||msg.includes('request'))return['bi-clipboard-check','blue'];
    if(msg.includes('✅')||msg.includes('approved'))return['bi-check-circle','green'];
    if(msg.includes('❌')||msg.includes('rejected'))return['bi-x-circle','red'];
    if(type==='announcement')return['bi-megaphone','purple'];
    return['bi-bell','blue'];
  }
  function loadOrgNotifs(){
    const list=document.getElementById('orgNotifList');
    fetch(BORG+'get_notifications.php').then(r=>r.json()).then(data=>{
      const notifs=data.notifications||[];
      const hasUnread=notifs.some(n=>!n.is_read);
      const mb=document.getElementById('orgMarkAllBtn');
      if(mb)mb.style.display=hasUnread?'inline-block':'none';
      if(!notifs.length){
        list.innerHTML='<div style="padding:40px;text-align:center;color:#94A3B8;"><i class="bi bi-bell-slash" style="font-size:32px;display:block;margin-bottom:10px;"></i><div style="font-size:13px;font-weight:500;">No notifications yet</div></div>';
        return;
      }
      list.innerHTML=notifs.map(n=>{
        const[ic,col]=_ic(n.type,n.message);
        return`<div class="org-ni ${n.is_read?'':'unread'}" ${n.db_id?`onclick="orgMarkOne(${n.db_id},this)"`:''}> 
          <div class="org-ni-ic ${col}"><i class="bi ${ic}"></i></div>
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
  window.orgMarkOne=function(id,el){
    fetch(BORG+'mark_notification_read.php?id='+id,{method:'POST'});
    const item=el.closest('.org-ni');
    if(item){item.classList.remove('unread');const d=item.querySelector('[style*="background:#D91636"]');if(d)d.remove();}
    _orgSetDot();
  };
  window.orgMarkAllRead=function(){
    fetch(BORG+'mark_all_notifications_read.php',{method:'POST'}).then(()=>{
      document.querySelectorAll('#orgNotifList .org-ni').forEach(el=>{
        el.classList.remove('unread');
        const d=el.querySelector('[style*="background:#D91636"]');if(d)d.remove();
      });
      const mb=document.getElementById('orgMarkAllBtn');if(mb)mb.style.display='none';
      setOrgNotifDot(0);
    });
  };
  function _orgSetDot(){
    fetch(BORG+'get_notifications.php').then(r=>r.json()).then(d=>setOrgNotifDot(d.unread||0)).catch(()=>{});
  }
  window.setOrgNotifDot=function(count){
    const dot=document.getElementById('orgNotifDot');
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
    _orgSetDot();
    setInterval(_orgSetDot,60000);
  });
})();
</script>
