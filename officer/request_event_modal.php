<?php
/**
 * request_event_modal.php — Shared modal include
 *
 * Include ONCE per page (before </body>) on any staff page that needs
 * a "Request New Event" modal overlay.
 *
 * Requires: $pdo, session active, user logged in as staff.
 * Provides: openRequestModal() JS function + full modal HTML.
 */

if (!isset($_rModal_staffInfo)) {
    $_rModal_uid = (int)$_SESSION['user_id'];
    try {
        $_s = $pdo->prepare("
            SELECT u.org_id, u.department_id,
                   o.name AS org_name, o.acronym AS org_acronym,
                   d.name AS dept_name, d.code AS dept_code, d.id AS dept_id
            FROM users u
            LEFT JOIN organizations o ON u.org_id = o.id
            LEFT JOIN departments   d ON u.department_id = d.id
            WHERE u.id = ?
        ");
        $_s->execute([$_rModal_uid]);
        $_rModal_staffInfo = $_s->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) { $_rModal_staffInfo = []; }
}

if (!isset($_rModal_allDepts)) {
    try {
        $_ds = $pdo->query("SELECT id, code, name FROM departments ORDER BY code ASC");
        $_rModal_allDepts = $_ds->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $_rModal_allDepts = []; }
}

$_rm      = $_rModal_staffInfo;
$_rm_depts = $_rModal_allDepts;
?>

<!-- ══════════════════════════════════════════
     REQUEST NEW EVENT MODAL OVERLAY
     openRequestModal() → opens it
════════════════════════════════════════════ -->
<div class="req-overlay" id="reqOverlay" onclick="if(event.target===this)closeRequestModal()">
  <div class="req-modal" id="reqModal" role="dialog" aria-modal="true" aria-labelledby="reqModalTitle">

    <div class="req-modal-header">
      <div class="req-modal-title" id="reqModalTitle">Request New Event</div>
      <button class="req-close" onclick="closeRequestModal()" title="Close" aria-label="Close modal">&times;</button>
    </div>

    <div class="req-modal-body">

      <!-- Org badge -->
      <div class="req-org-badge">
        <div>
          <div class="req-org-label">Submitting for Organization</div>
          <div class="req-org-name">
            <?= htmlspecialchars($_rm['org_name'] ?? '—') ?>
            <?php if (!empty($_rm['org_acronym'])): ?>
              <span class="req-org-acronym">(<?= htmlspecialchars($_rm['org_acronym']) ?>)</span>
            <?php endif; ?>
          </div>
          <div class="req-org-dept">
            <?= htmlspecialchars($_rm['dept_code'] ?? '') ?> — <?= htmlspecialchars($_rm['dept_name'] ?? '') ?>
          </div>
        </div>
      </div>

      <form method="POST" action="actions/submit_event_request.php" id="reqEventForm" enctype="multipart/form-data" onsubmit="return reqValidateForm()">

        <!-- Title -->
        <div class="req-field">
          <label class="req-label">Event Title <span class="req-req">*</span></label>
          <input type="text" name="title" required placeholder="e.g. Engineering Summit 2027" class="req-control">
        </div>

        <!-- Description -->
        <div class="req-field">
          <label class="req-label">Description</label>
          <textarea name="description" rows="3" placeholder="Describe the event, its goals, and activities…" class="req-control"></textarea>
        </div>

        <!-- Date + Time -->
        <div class="req-row req-field">
          <div class="req-col">
            <label class="req-label">Event Date <span class="req-req">*</span></label>
            <input type="date" name="event_date" id="officer_event_date" required class="req-control">
          </div>
          <div class="req-col req-col-sm">
            <label class="req-label">Start Time <span class="req-req">*</span></label>
            <input type="time" name="event_time" required class="req-control">
          </div>
        </div>

        <!-- End Date + End Time -->
        <div class="req-row req-field">
          <div class="req-col">
            <label class="req-label">End Date <span class="req-req">*</span></label>
            <input type="date" name="end_date" id="officer_end_date" required class="req-control">
          </div>
          <div class="req-col req-col-sm">
            <label class="req-label">End Time <span class="req-req">*</span></label>
            <input type="time" name="end_time" value="17:00" required class="req-control">
          </div>
        </div>

        <!-- Location + Max -->
        <div class="req-row req-field">
          <div class="req-col" style="flex:2;min-width:180px;">
            <label class="req-label">Location / Venue <span class="req-req">*</span></label>
            <input type="text" name="location" required placeholder="e.g. COE Auditorium" class="req-control">
          </div>
          <div class="req-col req-col-sm">
            <label class="req-label">Max Attendees</label>
            <input type="number" name="max_attendees" value="100" min="1" class="req-control">
          </div>
        </div>

        <!-- Eligibility section -->
        <div class="req-section-divider req-field">
          <span class="req-section-label">Eligibility — Who Can Register?</span>
        </div>

        <div class="req-field">
          <label class="req-label">Event Open To <span class="req-req">*</span></label>
          <select name="eligibility_type" id="re_eligibility" onchange="reHandleEligibility()" class="req-control">
            <option value="open">Open to All Students (University-wide)</option>
            <option value="department">Specific Department (select courses below)</option>
          </select>
        </div>

        <input type="hidden" name="allowed_department_id"   id="re_hiddenDeptId"      value="">
        <input type="hidden" name="allowed_course_id"       id="re_hiddenCourseId"    value="">
        <input type="hidden" name="allowed_course_ids_json" id="re_hiddenCourseJson"  value="">
        <input type="hidden" name="own_dept_mode"           id="re_hiddenOwnDeptMode" value="">

        <!-- Department block -->
        <div id="re_allDeptBlock" style="display:none;">
          <div class="req-info-box req-field">
            Choose a department, then choose <strong>All Courses</strong> or select
            <strong>specific courses</strong> (multiple allowed). Optionally narrow by year level.
          </div>

          <div class="req-field">
            <label class="req-label">Select Department <span class="req-req">*</span></label>
            <select id="re_deptPicker" class="req-control" onchange="reLoadCoursesForDept()">
              <option value="">— Choose a Department —</option>
              <?php foreach ($_rm_depts as $d): ?>
              <option value="<?= $d['id'] ?>"
                      data-code="<?= htmlspecialchars($d['code']) ?>"
                      data-name="<?= htmlspecialchars($d['name']) ?>">
                <?= htmlspecialchars($d['code']) ?> — <?= htmlspecialchars($d['name']) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Course mode (shown after dept picked) -->
          <div id="re_courseModeBlock" style="display:none;margin-bottom:12px;">
            <label class="req-label">Course Restriction</label>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
              <label class="req-mode-btn" id="re_modeAllLabel">
                <input type="radio" name="re_course_mode" value="all" checked onchange="reCourseMode()" style="accent-color:#dc2626;">
                All Courses
              </label>
              <label class="req-mode-btn" id="re_modeSpecificLabel">
                <input type="radio" name="re_course_mode" value="specific" onchange="reCourseMode()" style="accent-color:#dc2626;">
                Specific Course(s)
              </label>
            </div>

            <!-- Specific course checkboxes -->
            <div id="re_allDeptCourseBlock" style="display:none;margin-bottom:10px;">
              <label class="req-label">
                Select Course(s) <span class="req-req">*</span>
                <span style="font-size:11px;color:var(--text-muted,#9ca3af);font-weight:400;"> — check one or more</span>
              </label>
              <div style="margin-bottom:6px;">
                <label style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:#dc2626;cursor:pointer;padding:4px 0;">
                  <input type="checkbox" id="re_selectAll" onchange="reToggleAllCourses(this)" style="accent-color:#dc2626;width:15px;height:15px;">
                  Select / Deselect All
                </label>
              </div>
              <div id="re_allDeptCourseList" class="req-course-list"></div>
            </div>

            <!-- Year Level -->
            <div id="re_yearBlock" style="display:none;margin-top:10px;">
              <label class="req-label">
                Year Level
                <span style="font-size:11px;color:var(--text-muted,#9ca3af);font-weight:400;"> — optional, blank = all year levels</span>
              </label>
              <select id="re_yearSel" name="allowed_year_level" class="req-control" onchange="reUpdateSummary()">
                <option value="">— All Year Levels —</option>
                <option value="1st Year">1st Year</option>
                <option value="2nd Year">2nd Year</option>
                <option value="3rd Year">3rd Year</option>
                <option value="4th Year">4th Year</option>
                <option value="5th Year">5th Year</option>
                <option value="Graduate">Graduate</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Summary -->
        <div id="re_eligSummary" class="req-summary-box" style="display:none;">
          <span id="re_eligText"></span>
        </div>

        <!-- Banner Upload -->
        <div class="req-group">
          <label class="req-label">Event Banner <span style="font-weight:400;color:#9ca3af;">(optional, JPG/PNG/WEBP, max 5 MB)</span></label>
          <input type="file" name="banner" accept="image/jpeg,image/png,image/gif,image/webp" class="req-control"
                 style="padding:6px;" onchange="reqPreviewBanner(this)">
          <div id="reqBannerPreview" style="margin-top:8px;display:none;">
            <img id="reqBannerImg" src="" alt="Banner preview"
                 style="max-width:100%;max-height:160px;border-radius:8px;object-fit:cover;border:1px solid var(--border,#e5e7eb);">
          </div>
        </div>

        <!-- Actions -->
        <div class="req-actions">
          <button type="button" onclick="closeRequestModal()" class="req-cancel-btn">Cancel</button>
          <button type="submit" class="req-submit-btn">Submit Request</button>
        </div>

      </form>
    </div>
  </div>
</div>

<style>
/* ── Overlay ─────────────────────────────────────────────── */
.req-overlay {
  position:fixed;inset:0;z-index:900;
  background:rgba(15,15,15,.5);
  backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);
  display:flex;align-items:center;justify-content:center;
  opacity:0;pointer-events:none;
  transition:opacity .22s ease;
}
.req-overlay.open { opacity:1;pointer-events:all; }
.req-modal {
  background:#fff;border-radius:16px;
  width:min(680px,95vw);
  max-height:92vh;overflow-y:auto;
  box-shadow:0 28px 80px rgba(0,0,0,.2);
  transform:translateY(20px) scale(.975);
  transition:transform .26s cubic-bezier(.34,1.4,.64,1);
  position:relative;
}
.req-overlay.open .req-modal { transform:translateY(0) scale(1); }

/* ── Header ──────────────────────────────────────────────── */
.req-modal-header {
  display:flex;align-items:center;justify-content:space-between;
  padding:18px 24px 16px;
  border-bottom:1px solid var(--border,#e5e7eb);
  position:sticky;top:0;background:#fff;z-index:10;
  border-radius:16px 16px 0 0;
}
.req-modal-title { font-size:15px;font-weight:700;color:var(--text,#111); }
.req-modal-body  { padding:22px 24px 24px; }
.req-close {
  width:32px;height:32px;border-radius:50%;border:none;
  background:#f3f4f6;cursor:pointer;
  display:flex;align-items:center;justify-content:center;
  font-size:18px;color:var(--text-muted,#6b7280);transition:.15s;line-height:1;
}
.req-close:hover { background:#e5e7eb;color:#111; }

/* ── Org badge ───────────────────────────────────────────── */
.req-org-badge {
  background:var(--bg,#f9fafb);border:1px solid var(--border,#e5e7eb);border-radius:10px;
  padding:12px 16px;margin-bottom:18px;
}
.req-org-label  { font-size:11px;color:var(--text-muted,#9ca3af);font-weight:500; }
.req-org-name   { font-size:14px;font-weight:600;margin-top:2px; }
.req-org-acronym { color:var(--text-muted,#9ca3af);font-weight:400; }
.req-org-dept   { font-size:11px;color:var(--text-muted,#9ca3af);margin-top:1px; }

/* ── Form ────────────────────────────────────────────────── */
.req-field  { margin-bottom:14px; }
.req-label  { font-size:12px;font-weight:600;color:var(--text-muted,#6b7280);display:block;margin-bottom:5px; }
.req-req    { color:#dc2626; }
.req-control {
  width:100%;border:1px solid var(--border,#e5e7eb);border-radius:8px;
  padding:9px 12px;font-size:13px;font-family:inherit;
  background:#fff;color:var(--text,#111);outline:none;
  transition:border-color .15s;box-sizing:border-box;
}
.req-control:focus { border-color:#dc2626; }
textarea.req-control { resize:vertical; }
.req-row    { display:flex;gap:14px;flex-wrap:wrap; }
.req-col    { flex:1;min-width:160px; }
.req-col-sm { min-width:120px;flex:1; }

/* ── Section divider ─────────────────────────────────────── */
.req-section-divider {
  border-top:1px solid var(--border,#e5e7eb);
  padding-top:16px;margin-top:4px;
}
.req-section-label {
  font-size:11px;font-weight:700;text-transform:uppercase;
  letter-spacing:.06em;color:var(--text-muted,#6b7280);
}

/* ── Info / summary boxes ────────────────────────────────── */
.req-info-box {
  background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;
  padding:10px 14px;font-size:12px;color:#1e40af;
}
.req-summary-box {
  background:#f0fdf4;border:1px solid #86efac;border-radius:8px;
  padding:10px 14px;font-size:12px;color:#166534;margin-bottom:8px;
}

/* ── Course list ─────────────────────────────────────────── */
.req-course-list {
  border:1px solid var(--border,#e5e7eb);border-radius:8px;
  padding:12px;background:var(--bg,#f9fafb);
  max-height:220px;overflow-y:auto;
}
.req-check-row {
  display:flex;align-items:center;gap:10px;
  padding:7px 10px;border-radius:6px;cursor:pointer;
  transition:background .12s;margin-bottom:3px;
}
.req-check-row:hover { background:rgba(220,38,38,.05); }
.req-check-row:has(input:checked) { background:rgba(220,38,38,.07); }
.req-mode-btn {
  display:flex;align-items:center;gap:6px;
  padding:7px 14px;border:1px solid var(--border,#e5e7eb);border-radius:8px;
  cursor:pointer;font-size:13px;font-weight:600;transition:.15s;
  user-select:none;
}
.req-mode-btn:has(input:checked) {
  border-color:#dc2626;background:rgba(220,38,38,.06);color:#dc2626;
}

/* ── Actions ─────────────────────────────────────────────── */
.req-actions {
  display:flex;gap:10px;justify-content:flex-end;
  margin-top:20px;
}
.req-cancel-btn {
  padding:9px 20px;border-radius:8px;border:1px solid var(--border,#e5e7eb);
  background:#fff;cursor:pointer;font-size:13px;font-weight:600;
  font-family:inherit;color:var(--text,#111);transition:.15s;
}
.req-cancel-btn:hover { background:#f9fafb; }
.req-submit-btn {
  padding:9px 22px;border-radius:8px;border:none;
  background:#dc2626;color:#fff;cursor:pointer;
  font-size:13px;font-weight:600;font-family:inherit;
  transition:background .15s;
}
.req-submit-btn:hover { background:#b91c1c; }
</style>

<script>
(function() {
  // ── Open / Close ──────────────────────────────────────
  window.openRequestModal = function() {
    document.getElementById('reqOverlay').classList.add('open');
    document.body.style.overflow = 'hidden';
    const f = document.getElementById('reqEventForm');
    if (f) f.reset();
    const allRadio = document.querySelector('input[name="re_course_mode"][value="all"]');
    if (allRadio) allRadio.checked = true;
    reHandleEligibility();
  };
  window.closeRequestModal = function() {
    document.getElementById('reqOverlay').classList.remove('open');
    document.body.style.overflow = '';
  };
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeRequestModal();
  });

  // ── Eligibility type switch ───────────────────────────
  window.reHandleEligibility = function() {
    const val   = document.getElementById('re_eligibility').value;
    const blk   = document.getElementById('re_allDeptBlock');
    const hDept = document.getElementById('re_hiddenDeptId');
    const hCrs  = document.getElementById('re_hiddenCourseId');
    const hJson = document.getElementById('re_hiddenCourseJson');

    blk.style.display = 'none';
    hDept.value = ''; hCrs.value = ''; hJson.value = '';

    if (val === 'department') {
      blk.style.display = 'block';
      document.getElementById('re_deptPicker').value = '';
      document.getElementById('re_courseModeBlock').style.display = 'none';
      document.getElementById('re_allDeptCourseBlock').style.display = 'none';
      document.getElementById('re_allDeptCourseList').innerHTML = '';
      document.getElementById('re_yearBlock').style.display = 'none';
      const allRadio = document.querySelector('input[name="re_course_mode"][value="all"]');
      if (allRadio) allRadio.checked = true;
    }
    reUpdateSummary();
  };

  // ── Load courses when department is picked ────────────
  window.reLoadCoursesForDept = function() {
    const sel     = document.getElementById('re_deptPicker');
    const deptId  = sel.value;
    const hDept   = document.getElementById('re_hiddenDeptId');
    const hCrs    = document.getElementById('re_hiddenCourseId');
    const hJson   = document.getElementById('re_hiddenCourseJson');
    const modeBlk = document.getElementById('re_courseModeBlock');
    const crseBlk = document.getElementById('re_allDeptCourseBlock');
    const list    = document.getElementById('re_allDeptCourseList');
    const yrBlk   = document.getElementById('re_yearBlock');

    hDept.value = deptId || ''; hCrs.value = ''; hJson.value = '';
    list.innerHTML = '';
    modeBlk.style.display = 'none';
    crseBlk.style.display = 'none';
    yrBlk.style.display   = 'none';

    if (!deptId) { reUpdateSummary(); return; }

    list.innerHTML = '<div style="font-size:12px;color:var(--text-muted,#9ca3af);padding:6px 0;">Loading courses…</div>';

    const base = window.location.pathname.includes('/officer/') ? '../' : './';
    fetch(base + 'get_courses_by_dept.php?dept_id=' + deptId)
      .then(r => r.json())
      .then(courses => {
        list.innerHTML = '';
        const allRadio = document.querySelector('input[name="re_course_mode"][value="all"]');
        if (allRadio) allRadio.checked = true;

        modeBlk.style.display = 'block';
        yrBlk.style.display   = 'block';

        if (!courses.length) {
          list.innerHTML = '<div style="font-size:12px;color:var(--text-muted,#9ca3af);padding:4px 0;">No courses found for this department.</div>';
          reUpdateSummary(); return;
        }

        const levels = {
          undergraduate: 'Undergraduate',
          associate:     'Associate / Short-term',
          diploma:       'Diploma',
          graduate:      'Graduate'
        };
        const byLvl = {};
        courses.forEach(c => { (byLvl[c.level] = byLvl[c.level] || []).push(c); });

        Object.entries(levels).forEach(([lvl, label]) => {
          if (!byLvl[lvl]) return;
          const g = document.createElement('div');
          g.style.cssText = 'margin-bottom:10px;';
          g.innerHTML = `<div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--text-muted,#9ca3af);margin-bottom:6px;padding-bottom:4px;border-bottom:1px solid var(--border,#e5e7eb);">${label}</div>`;
          byLvl[lvl].forEach(c => {
            const lbl = document.createElement('label');
            lbl.className = 'req-check-row';
            lbl.innerHTML = `
              <input type="checkbox" name="allowed_course_ids[]" value="${c.id}"
                     onchange="reOnCourseChange()" style="accent-color:#dc2626;width:16px;height:16px;flex-shrink:0;">
              <div>
                <span style="font-weight:600;font-size:13px;">${c.code}</span>
                <span style="color:var(--text-muted,#6b7280);font-size:12px;"> — ${c.name}</span>
              </div>`;
            g.appendChild(lbl);
          });
          list.appendChild(g);
        });
        reUpdateSummary();
      })
      .catch(() => {
        list.innerHTML = '<div style="font-size:12px;color:#dc2626;">Failed to load courses.</div>';
        reUpdateSummary();
      });
  };

  // ── Course mode switch ────────────────────────────────
  window.reCourseMode = function() {
    const mode    = document.querySelector('input[name="re_course_mode"]:checked')?.value;
    const crseBlk = document.getElementById('re_allDeptCourseBlock');
    const hCrs    = document.getElementById('re_hiddenCourseId');
    const hJson   = document.getElementById('re_hiddenCourseJson');
    const selAll  = document.getElementById('re_selectAll');

    if (mode === 'all') {
      crseBlk.style.display = 'none';
      document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]').forEach(cb => cb.checked = false);
      if (selAll) selAll.checked = false;
      hCrs.value = ''; hJson.value = '';
    } else {
      crseBlk.style.display = 'block';
    }
    reUpdateSummary();
  };

  // ── Select/Deselect all ───────────────────────────────
  window.reToggleAllCourses = function(masterCb) {
    document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]').forEach(cb => {
      cb.checked = masterCb.checked;
    });
    reOnCourseChange();
  };

  // ── Individual course checkbox change ─────────────────
  window.reOnCourseChange = function() {
    const checked = [...document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]:checked')];
    const all     = [...document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]')];
    const hJson   = document.getElementById('re_hiddenCourseJson');
    const hCrs    = document.getElementById('re_hiddenCourseId');
    const selAll  = document.getElementById('re_selectAll');

    if (selAll) {
      selAll.checked = checked.length === all.length && all.length > 0;
      selAll.indeterminate = checked.length > 0 && checked.length < all.length;
    }

    if (checked.length > 0) {
      const ids = checked.map(cb => parseInt(cb.value));
      hCrs.value  = ids[0];
      hJson.value = JSON.stringify(ids);
    } else {
      hCrs.value = ''; hJson.value = '';
    }
    reUpdateSummary();
  };

  // ── Summary text ──────────────────────────────────────
  window.reUpdateSummary = function() {
    const val     = document.getElementById('re_eligibility').value;
    const summary = document.getElementById('re_eligSummary');
    const text    = document.getElementById('re_eligText');
    let msg = '';

    if (val === 'open') {
      msg = 'Any WMSU student (any department, any course) can register for this event.';
    } else if (val === 'department') {
      const sel = document.getElementById('re_deptPicker');
      const opt = sel.options[sel.selectedIndex];
      if (!sel.value) { summary.style.display = 'none'; return; }

      const deptCode = opt.dataset.code;
      const deptName = opt.dataset.name;
      const mode     = document.querySelector('input[name="re_course_mode"]:checked')?.value;
      const checked  = [...document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]:checked')];
      const yrSel    = document.getElementById('re_yearSel');
      const year     = yrSel ? yrSel.value : '';
      const yearTxt  = year ? ` · ${year}` : '';

      if (mode === 'all' || !checked.length) {
        msg = `Open to ALL courses in ${deptCode} — ${deptName}${yearTxt}.`;
      } else {
        const codes = checked.map(cb => cb.closest('label').querySelector('span').textContent.trim());
        msg = `Restricted to ${deptCode} students in: ${codes.join(', ')}${yearTxt}.`;
      }
    }

    if (msg) { summary.style.display = 'block'; text.textContent = msg; }
    else      { summary.style.display = 'none'; }
  };

  // ── Form validation ───────────────────────────────────
  window.reqValidateForm = function() {
    const val = document.getElementById('re_eligibility').value;
    if (val === 'department') {
      const deptSel = document.getElementById('re_deptPicker');
      if (!deptSel.value) {
        deptSel.style.borderColor = '#dc2626';
        deptSel.focus();
        alert('Please select a department.');
        return false;
      }
      deptSel.style.borderColor = '';

      const mode = document.querySelector('input[name="re_course_mode"]:checked')?.value;
      if (mode === 'specific') {
        const checked = document.querySelectorAll('#reqModal input[name="allowed_course_ids[]"]:checked');
        if (!checked.length) {
          alert('Please select at least one course, or switch to "All Courses".');
          return false;
        }
      }
    }

    const startDate = document.getElementById('officer_event_date')?.value;
    const endDate   = document.getElementById('officer_end_date')?.value;
    if (startDate && endDate && endDate < startDate) {
      alert('End date must be on or after the event start date.');
      document.getElementById('officer_end_date').focus();
      return false;
    }
    return true;
  };

  // ── Init ──────────────────────────────────────────────
  document.addEventListener('DOMContentLoaded', function() {
    reHandleEligibility();
    const startInput = document.getElementById('officer_event_date');
    const endInput   = document.getElementById('officer_end_date');
    if (startInput && endInput) {
      startInput.addEventListener('change', function() {
        endInput.min = this.value;
        if (endInput.value && endInput.value < this.value) endInput.value = this.value;
      });
    }
  });
})();

function reqPreviewBanner(input) {
  const preview = document.getElementById('reqBannerPreview');
  const img     = document.getElementById('reqBannerImg');
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = e => { img.src = e.target.result; preview.style.display = 'block'; };
    reader.readAsDataURL(input.files[0]);
  } else {
    preview.style.display = 'none';
  }
}
</script>
