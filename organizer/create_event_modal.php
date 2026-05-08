<?php
/**
 * create_event_modal.php — Organizer Create Event Modal
 *
 * Include ONCE per page (before </body>).
 * Requires: $pdo, session active, organizer logged in.
 * Provides: openCreateModal() JS function + full modal HTML.
 */

// Fetch all departments for the eligibility picker
if (!isset($_ceModal_allDepts)) {
    try {
        $_ds = $pdo->query("SELECT id, code, name FROM departments ORDER BY code ASC");
        $_ceModal_allDepts = $_ds->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $_ceModal_allDepts = []; }
}
$_ce_depts = $_ceModal_allDepts;
?>

<!-- ══════════════════════════════════════════
     CREATE NEW EVENT MODAL OVERLAY
     openCreateModal() → opens it
════════════════════════════════════════════ -->
<div class="ce-overlay" id="createModal" onclick="if(event.target===this)closeCreateModal()">
  <div class="ce-modal" id="ceModal" role="dialog" aria-modal="true" aria-labelledby="ceModalTitle">

    <div class="ce-modal-header">
      <div class="ce-modal-title" id="ceModalTitle">Create New Event</div>
      <button class="ce-close" onclick="closeCreateModal()" title="Close" aria-label="Close modal">&times;</button>
    </div>

    <div class="ce-modal-body">
      <form method="POST" action="actions/create_event.php" enctype="multipart/form-data" id="ceForm" onsubmit="return ceValidateForm()">

        <!-- Title -->
        <div class="ce-field">
          <label class="ce-label">Event Title <span class="ce-req">*</span></label>
          <input type="text" name="title" required placeholder="e.g. Engineering Summit 2027" class="ce-control">
        </div>

        <!-- Description -->
        <div class="ce-field">
          <label class="ce-label">Description</label>
          <textarea name="description" rows="3" placeholder="Describe the event, its goals, and activities…" class="ce-control"></textarea>
        </div>

        <!-- Date + Time row -->
        <div class="ce-row ce-field">
          <div class="ce-col">
            <label class="ce-label">Event Date <span class="ce-req">*</span></label>
            <input type="date" name="event_date" id="ce_event_date" required class="ce-control">
          </div>
          <div class="ce-col ce-col-sm">
            <label class="ce-label">Start Time</label>
            <input type="time" name="event_time" class="ce-control">
          </div>
        </div>

        <!-- End Date + End Time row -->
        <div class="ce-row ce-field">
          <div class="ce-col">
            <label class="ce-label">End Date <span class="ce-req">*</span></label>
            <input type="date" name="end_date" id="ce_end_date" required class="ce-control">
          </div>
          <div class="ce-col ce-col-sm">
            <label class="ce-label">End Time</label>
            <input type="time" name="end_time" value="23:59" class="ce-control">
          </div>
        </div>

        <!-- Location + Max Participants row -->
        <div class="ce-row ce-field">
          <div class="ce-col" style="flex:2;min-width:180px;">
            <label class="ce-label">Location / Venue <span class="ce-req">*</span></label>
            <input type="text" name="location" required placeholder="e.g. COE Auditorium" class="ce-control">
          </div>
          <div class="ce-col ce-col-sm">
            <label class="ce-label">Max Participants</label>
            <input type="number" name="max_attendees" value="100" min="1" class="ce-control">
            <span class="ce-hint">Registration closes when full</span>
          </div>
        </div>

        <!-- Category + Registration Deadline row -->
        <div class="ce-row ce-field">
          <div class="ce-col ce-col-sm">
            <label class="ce-label">Category</label>
            <select name="category" class="ce-control">
              <option value="general">General</option>
              <option value="academic">Academic</option>
              <option value="social">Social</option>
              <option value="sports">Sports</option>
              <option value="org">Organization</option>
            </select>
          </div>
          <div class="ce-col">
            <label class="ce-label">Registration Deadline</label>
            <input type="date" name="registration_deadline" class="ce-control">
            <span class="ce-hint">Optional — cuts off sign-ups on this date</span>
          </div>
        </div>

        <!-- Eligibility section divider -->
        <div class="ce-section-divider ce-field">
          <span class="ce-section-label">Eligibility — Who Can Register?</span>
        </div>

        <div class="ce-field">
          <label class="ce-label">Event Open To <span class="ce-req">*</span></label>
          <select name="eligibility_type" id="ce_eligibility" onchange="ceHandleEligibility()" class="ce-control">
            <option value="open">Open to All Students (University-wide)</option>
            <option value="department">Specific Department (select courses below)</option>
          </select>
        </div>

        <!-- Hidden eligibility fields -->
        <input type="hidden" name="allowed_department_id"   id="ce_hiddenDeptId"    value="">
        <input type="hidden" name="allowed_course_ids_json" id="ce_hiddenCourseIds" value="">

        <!-- Department block -->
        <div id="ce_deptBlock" style="display:none;">
          <div class="ce-info-box ce-field">
            Choose the department, then optionally select specific courses (multiple selection allowed).
            Leave all courses unchecked to allow <strong>all courses</strong> in that department.
          </div>

          <div class="ce-field">
            <label class="ce-label">Select Department <span class="ce-req">*</span></label>
            <select id="ce_deptPicker" class="ce-control" onchange="ceLoadCoursesForDept()">
              <option value="">— Choose a Department —</option>
              <?php foreach ($_ce_depts as $d): ?>
              <option value="<?= $d['id'] ?>"
                      data-code="<?= htmlspecialchars($d['code']) ?>"
                      data-name="<?= htmlspecialchars($d['name']) ?>">
                <?= htmlspecialchars($d['code']) ?> — <?= htmlspecialchars($d['name']) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Course checkboxes -->
          <div id="ce_courseBlock" style="display:none;margin-bottom:12px;">
            <label class="ce-label">
              Narrow to Specific Course(s)
              <span class="ce-hint-inline"> — leave all unchecked for all courses</span>
            </label>
            <div id="ce_courseList" class="ce-course-list"></div>
          </div>

          <!-- Year Level -->
          <div id="ce_yearBlock" style="display:none;margin-bottom:12px;">
            <label class="ce-label">
              Year Level
              <span class="ce-hint-inline"> — optional, blank = all year levels</span>
            </label>
            <select id="ce_yearSel" name="allowed_year_level" onchange="ceUpdateSummary()" class="ce-control">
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

        <!-- Eligibility summary -->
        <div id="ce_eligSummary" class="ce-summary-box" style="display:none;">
          <span id="ce_eligText"></span>
        </div>

        <!-- Banner section divider -->
        <div class="ce-section-divider ce-field">
          <span class="ce-section-label">Event Banner</span>
        </div>

        <div class="ce-field">
          <label class="ce-label">Upload Banner <span class="ce-hint-inline">(JPG/PNG/WEBP, max 5 MB)</span></label>
          <div class="ce-drop-zone" id="ceBannerZone" onclick="document.getElementById('ceBannerInput').click()">
            <span id="ceBannerLabel" class="ce-drop-label">Click to upload banner</span>
            <img id="ceBannerPreview" src="" alt="" style="display:none;max-height:150px;border-radius:8px;margin-top:8px;object-fit:cover;width:100%;">
          </div>
          <input type="file" id="ceBannerInput" name="banner" accept="image/*" style="display:none" onchange="cePreviewBanner(this)">
        </div>

        <!-- Actions -->
        <div class="ce-actions">
          <button type="button" onclick="closeCreateModal()" class="ce-cancel-btn">Cancel</button>
          <button type="submit" class="ce-submit-btn">Save Event</button>
        </div>

      </form>
    </div>
  </div>
</div>

<style>
/* ── Overlay ─────────────────────────────────────────────── */
.ce-overlay {
  position:fixed;inset:0;z-index:900;
  background:rgba(15,15,15,.5);
  backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);
  display:flex;align-items:center;justify-content:center;
  opacity:0;pointer-events:none;
  transition:opacity .22s ease;
}
.ce-overlay.open { opacity:1;pointer-events:all; }
.ce-modal {
  background:#fff;border-radius:16px;
  width:min(680px,95vw);
  max-height:92vh;overflow-y:auto;
  box-shadow:0 28px 80px rgba(0,0,0,.2);
  transform:translateY(20px) scale(.975);
  transition:transform .26s cubic-bezier(.34,1.4,.64,1);
  position:relative;
}
.ce-overlay.open .ce-modal { transform:translateY(0) scale(1); }

/* ── Header ──────────────────────────────────────────────── */
.ce-modal-header {
  display:flex;align-items:center;justify-content:space-between;
  padding:18px 24px 16px;
  border-bottom:1px solid var(--border,#e5e7eb);
  position:sticky;top:0;background:#fff;z-index:10;
  border-radius:16px 16px 0 0;
}
.ce-modal-title { font-size:15px;font-weight:700;color:var(--text,#111); }
.ce-modal-body  { padding:22px 24px 24px; }
.ce-close {
  width:32px;height:32px;border-radius:50%;border:none;
  background:#f3f4f6;cursor:pointer;
  display:flex;align-items:center;justify-content:center;
  font-size:18px;color:var(--text-muted,#6b7280);transition:.15s;line-height:1;
}
.ce-close:hover { background:#e5e7eb;color:#111; }

/* ── Form ────────────────────────────────────────────────── */
.ce-field  { margin-bottom:14px; }
.ce-label  { font-size:12px;font-weight:600;color:var(--text-muted,#6b7280);display:block;margin-bottom:5px; }
.ce-req    { color:#dc2626; }
.ce-hint   { font-size:11px;color:var(--text-muted,#9ca3af);display:block;margin-top:3px; }
.ce-hint-inline { font-size:11px;color:var(--text-muted,#9ca3af);font-weight:400; }
.ce-control {
  width:100%;border:1px solid var(--border,#e5e7eb);border-radius:8px;
  padding:9px 12px;font-size:13px;font-family:inherit;
  background:#fff;color:var(--text,#111);outline:none;
  transition:border-color .15s;box-sizing:border-box;
}
.ce-control:focus { border-color:#dc2626; }
textarea.ce-control { resize:vertical; }
.ce-row     { display:flex;gap:14px;flex-wrap:wrap; }
.ce-col     { flex:1;min-width:160px; }
.ce-col-sm  { min-width:120px;flex:1; }

/* ── Section divider ─────────────────────────────────────── */
.ce-section-divider {
  border-top:1px solid var(--border,#e5e7eb);
  padding-top:16px;margin-top:4px;
}
.ce-section-label {
  font-size:11px;font-weight:700;text-transform:uppercase;
  letter-spacing:.06em;color:var(--text-muted,#6b7280);
}

/* ── Info / summary boxes ────────────────────────────────── */
.ce-info-box {
  background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;
  padding:10px 14px;font-size:12px;color:#1e40af;
}
.ce-summary-box {
  background:#f0fdf4;border:1px solid #86efac;border-radius:8px;
  padding:10px 14px;font-size:12px;color:#166534;margin-bottom:8px;
}

/* ── Course list ─────────────────────────────────────────── */
.ce-course-list {
  border:1px solid var(--border,#e5e7eb);border-radius:8px;
  padding:12px;background:var(--bg,#f9fafb);
  max-height:200px;overflow-y:auto;
}
.ce-check-row {
  display:flex;align-items:center;gap:10px;
  padding:7px 10px;border-radius:6px;cursor:pointer;
  transition:background .12s;margin-bottom:3px;
}
.ce-check-row:hover { background:rgba(220,38,38,.05); }
.ce-check-row:has(input:checked) { background:rgba(220,38,38,.07); }

/* ── Banner drop zone ────────────────────────────────────── */
.ce-drop-zone {
  border:2px dashed var(--border,#d1d5db);border-radius:8px;
  padding:18px 14px;text-align:center;cursor:pointer;
  display:flex;flex-direction:column;align-items:center;
  transition:border-color .2s,background .2s;
}
.ce-drop-zone:hover { border-color:#dc2626;background:rgba(220,38,38,.03); }
.ce-drop-label { font-size:13px;color:var(--text-muted,#9ca3af); }

/* ── Actions ─────────────────────────────────────────────── */
.ce-actions {
  display:flex;gap:10px;justify-content:flex-end;
  margin-top:20px;
}
.ce-cancel-btn {
  padding:9px 20px;border-radius:8px;border:1px solid var(--border,#e5e7eb);
  background:#fff;cursor:pointer;font-size:13px;font-weight:600;
  font-family:inherit;color:var(--text,#111);transition:.15s;
}
.ce-cancel-btn:hover { background:#f9fafb; }
.ce-submit-btn {
  padding:9px 22px;border-radius:8px;border:none;
  background:#dc2626;color:#fff;cursor:pointer;
  font-size:13px;font-weight:600;font-family:inherit;
  transition:background .15s;
}
.ce-submit-btn:hover { background:#b91c1c; }
</style>

<script>
(function () {
  // ── Open / Close ──────────────────────────────────────
  window.openCreateModal = function () {
    document.getElementById('createModal').classList.add('open');
    document.body.style.overflow = 'hidden';
    const f = document.getElementById('ceForm');
    if (f) f.reset();
    document.getElementById('ceBannerPreview').style.display = 'none';
    document.getElementById('ceBannerLabel').textContent = 'Click to upload banner';
    ceHandleEligibility();
  };
  window.closeCreateModal = function () {
    document.getElementById('createModal').classList.remove('open');
    document.body.style.overflow = '';
  };
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeCreateModal();
  });

  // ── Eligibility type switch ───────────────────────────
  window.ceHandleEligibility = function () {
    const val       = document.getElementById('ce_eligibility').value;
    const deptBlock = document.getElementById('ce_deptBlock');
    const hDept     = document.getElementById('ce_hiddenDeptId');
    const hCrs      = document.getElementById('ce_hiddenCourseIds');

    if (val === 'department') {
      deptBlock.style.display = 'block';
    } else {
      deptBlock.style.display = 'none';
      document.getElementById('ce_deptPicker').value = '';
      document.getElementById('ce_courseBlock').style.display = 'none';
      document.getElementById('ce_courseList').innerHTML = '';
      document.getElementById('ce_yearBlock').style.display = 'none';
      hDept.value = '';
      hCrs.value  = '';
    }
    ceUpdateSummary();
  };

  // ── Load courses when department is picked ────────────
  window.ceLoadCoursesForDept = function () {
    const sel         = document.getElementById('ce_deptPicker');
    const deptId      = sel.value;
    const courseBlock = document.getElementById('ce_courseBlock');
    const list        = document.getElementById('ce_courseList');
    const yearBlock   = document.getElementById('ce_yearBlock');
    const hDept       = document.getElementById('ce_hiddenDeptId');
    const hCrs        = document.getElementById('ce_hiddenCourseIds');

    hDept.value = deptId || '';
    hCrs.value  = '';
    list.innerHTML = '';
    courseBlock.style.display = 'none';
    yearBlock.style.display   = 'none';

    if (!deptId) { ceUpdateSummary(); return; }

    list.innerHTML = '<div style="font-size:12px;color:var(--text-muted,#9ca3af);padding:6px 0;">Loading courses…</div>';

    fetch('../get_courses_by_dept.php?dept_id=' + deptId)
      .then(r => r.json())
      .then(courses => {
        list.innerHTML = '';
        if (!courses.length) {
          list.innerHTML = '<div style="font-size:12px;color:var(--text-muted,#9ca3af);padding:4px 0;">No courses found for this department.</div>';
          courseBlock.style.display = 'block';
          ceUpdateSummary(); return;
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
            lbl.className = 'ce-check-row';
            lbl.innerHTML = `
              <input type="checkbox" value="${c.id}"
                     onchange="ceSyncCourseIds(); ceShowYearIfNeeded(); ceUpdateSummary();"
                     style="accent-color:#dc2626;width:16px;height:16px;flex-shrink:0;">
              <div>
                <span style="font-weight:600;font-size:13px;">${c.code}</span>
                <span style="color:var(--text-muted,#6b7280);font-size:12px;"> — ${c.name}</span>
              </div>`;
            g.appendChild(lbl);
          });
          list.appendChild(g);
        });

        courseBlock.style.display = 'block';
        ceUpdateSummary();
      })
      .catch(() => {
        list.innerHTML = '<div style="font-size:12px;color:#dc2626;">Failed to load courses.</div>';
        ceUpdateSummary();
      });
  };

  window.ceSyncCourseIds = function () {
    const checked = [...document.querySelectorAll('#ce_courseList input[type="checkbox"]:checked')];
    document.getElementById('ce_hiddenCourseIds').value = JSON.stringify(checked.map(cb => parseInt(cb.value)));
  };

  window.ceShowYearIfNeeded = function () {
    const anyChecked = document.querySelectorAll('#ce_courseList input[type="checkbox"]:checked').length > 0;
    document.getElementById('ce_yearBlock').style.display = anyChecked ? 'block' : 'none';
    if (!anyChecked) document.getElementById('ce_yearSel').value = '';
  };

  // ── Summary text ──────────────────────────────────────
  window.ceUpdateSummary = function () {
    const val     = document.getElementById('ce_eligibility').value;
    const summary = document.getElementById('ce_eligSummary');
    const text    = document.getElementById('ce_eligText');
    let msg = '';

    if (val === 'open') {
      msg = 'Any WMSU student (any department, any course) can register for this event.';
    } else if (val === 'department') {
      const sel     = document.getElementById('ce_deptPicker');
      if (!sel.value) { summary.style.display = 'none'; return; }
      const code    = sel.options[sel.selectedIndex].dataset.code;
      const name    = sel.options[sel.selectedIndex].dataset.name;
      const checked = [...document.querySelectorAll('#ce_courseList input[type="checkbox"]:checked')];
      const yearSel = document.getElementById('ce_yearSel');
      const year    = yearSel ? yearSel.value : '';
      const yearTxt = year ? ` · ${year}` : '';

      if (!checked.length) {
        msg = `Open to all students in ${code} — ${name} (all courses${yearTxt}).`;
      } else {
        const codes = checked.map(cb => cb.closest('label').querySelector('span').textContent.trim());
        msg = `Restricted to ${code} students in: ${codes.join(', ')}${yearTxt}.`;
      }
    }

    if (msg) { summary.style.display = 'block'; text.textContent = msg; }
    else      { summary.style.display = 'none'; }
  };

  // ── Form validation ───────────────────────────────────
  window.ceValidateForm = function () {
    const val = document.getElementById('ce_eligibility').value;
    if (val === 'department') {
      const deptSel = document.getElementById('ce_deptPicker');
      if (!deptSel.value) {
        deptSel.style.borderColor = '#dc2626';
        deptSel.focus();
        alert('Please select a department for the eligibility restriction.');
        return false;
      }
      deptSel.style.borderColor = '';
    }
    ceSyncCourseIds();
    const startDate = document.getElementById('ce_event_date')?.value;
    const endDate   = document.getElementById('ce_end_date')?.value;
    if (startDate && endDate && endDate < startDate) {
      alert('End date must be on or after the event start date.');
      document.getElementById('ce_end_date').focus();
      return false;
    }
    return true;
  };

  // ── Init ──────────────────────────────────────────────
  document.addEventListener('DOMContentLoaded', function () {
    ceHandleEligibility();
    const startInput = document.getElementById('ce_event_date');
    const endInput   = document.getElementById('ce_end_date');
    if (startInput && endInput) {
      startInput.addEventListener('change', function () {
        endInput.min = this.value;
        if (endInput.value && endInput.value < this.value) endInput.value = this.value;
      });
    }
  });

  // ── Banner preview ────────────────────────────────────
  window.cePreviewBanner = function (input) {
    const file = input.files[0];
    if (!file) return;
    document.getElementById('ceBannerLabel').textContent = file.name;
    const preview = document.getElementById('ceBannerPreview');
    preview.src = URL.createObjectURL(file);
    preview.style.display = 'block';
  };
})();
</script>
