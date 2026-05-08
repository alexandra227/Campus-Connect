/**
 * student/js/app.js — CampusConnect Student Dashboard Core
 * FIXED: modal event ID tracking, Set.toggle, mini calendar, showSection, toggleSaveModal
 */

let currentCat = 'all';
let currentView = 'list'; // 'list' or 'grid'
let joined = new Set();
let saved  = new Set();
let filterDate = '';
let filterOrg  = '';

// ── Track which event is open in the modal ──────────────────
let _openModalEventId = null;

/* ══════════════════════════════════════════════
   FILTERING & VIEW
══════════════════════════════════════════════ */

function filterCat(button, cat) {
  currentCat = cat;

  document.querySelectorAll('.cat-pill').forEach(pill => pill.classList.remove('active'));
  if (button) button.classList.add('active');
  const pill = document.getElementById('pill-' + cat);
  if (pill) pill.classList.add('active');

  // Update header
  const header = document.getElementById('catHeader');
  const label  = document.getElementById('catLabel');
  const count  = document.getElementById('catCount');
  if (header && label && count) {
    if (cat === 'all') {
      header.style.display = 'none';
    } else {
      header.style.display = 'block';
      label.textContent = cat.charAt(0).toUpperCase() + cat.slice(1);
      // will be recalculated in applyFilters
    }
  }

  applyFilters();
}

function applyFilters() {
  filterDate = document.getElementById('filterDate')?.value || '';
  filterOrg  = document.getElementById('filterOrg')?.value  || '';
  filterEvents();
}

function resetFilters() {
  const fd = document.getElementById('filterDate');
  const fo = document.getElementById('filterOrg');
  if (fd) fd.value = '';
  if (fo) fo.value = '';
  currentCat = 'all';
  document.querySelectorAll('.cat-pill').forEach(p => p.classList.remove('active'));
  document.getElementById('pill-all')?.classList.add('active');
  const header = document.getElementById('catHeader');
  if (header) header.style.display = 'none';
  filterEvents();
}

function filterEvents() {
  const cards = document.querySelectorAll('.event-card');
  let visibleCount = 0;

  cards.forEach(card => {
    const catMatch  = currentCat === 'all' || card.dataset.cat === currentCat;
    const orgMatch  = !filterOrg  || card.dataset.org == filterOrg;
    const dateMatch = !filterDate || checkDateFilter(card.dataset.date, filterDate);

    if (catMatch && orgMatch && dateMatch) {
      card.style.display = '';
      visibleCount++;
    } else {
      card.style.display = 'none';
    }
  });

  // Update count in cat header
  const count = document.getElementById('catCount');
  if (count) count.textContent = visibleCount;

  // Show/hide empty state
  const feed = document.getElementById('eventsFeed');
  let emptyState = document.getElementById('dynamicEmptyState');
  if (feed) {
    if (visibleCount === 0 && cards.length > 0) {
      if (!emptyState) {
        emptyState = document.createElement('div');
        emptyState.id = 'dynamicEmptyState';
        emptyState.className = 'empty-state';
        emptyState.innerHTML = '<i class="bi bi-search"></i><h3>No events found</h3><p>Try adjusting your filters.</p>';
        feed.appendChild(emptyState);
      }
      emptyState.style.display = 'flex';
    } else if (emptyState) {
      emptyState.style.display = 'none';
    }
  }
}

function checkDateFilter(eventDate, filter) {
  const event = new Date(eventDate);
  const now   = new Date();
  now.setHours(0, 0, 0, 0);

  switch (filter) {
    case 'today':
      return event.toDateString() === now.toDateString();
    case 'week':
      return event >= now && event <= new Date(now.getTime() + 7 * 24 * 60 * 60 * 1000);
    case 'month':
      return event.getMonth() === now.getMonth() && event.getFullYear() === now.getFullYear();
    case 'next_month': {
      const nm  = new Date(now.getFullYear(), now.getMonth() + 1, 1);
      const enm = new Date(now.getFullYear(), now.getMonth() + 2, 0);
      return event >= nm && event <= enm;
    }
    default:
      return true;
  }
}

function setView(view, button) {
  currentView = view;
  document.querySelectorAll('.view-btn').forEach(btn => btn.classList.remove('active'));
  button.classList.add('active');

  const feed = document.getElementById('eventsFeed');
  if (view === 'grid') {
    feed.classList.add('grid-view');
  } else {
    feed.classList.remove('grid-view');
  }

  // Reset inline display styles so CSS class takes over
  const cards = document.querySelectorAll('.event-card');
  cards.forEach(card => {
    if (card.style.display !== 'none') {
      card.style.display = '';
    }
  });
}

/* ══════════════════════════════════════════════
   EVENT MODALS & ACTIONS
══════════════════════════════════════════════ */

function openModal(eventId) {
  const event = (window.CC_EVENTS || []).find(e => e.id == eventId);
  if (!event) { showToast('Event not found', 'warning'); return; }

  // ✅ FIX: track which event is open so toggleJoin/toggleSaveModal know the ID
  _openModalEventId = event.id;

  document.getElementById('modalTitle').textContent     = event.title;
  document.getElementById('modalDate').textContent      = event.date;
  document.getElementById('modalTime').textContent      = event.time;
  document.getElementById('modalVenue').textContent     = event.venue;
  document.getElementById('modalAttendees').textContent = event.attendees;
  document.getElementById('modalDesc').textContent      = event.desc;
  document.getElementById('modalOrg').textContent       = event.org;

  const badgeEl = document.getElementById('modalBadge');
  badgeEl.textContent = event.category;
  badgeEl.className   = 'event-cat-badge badge-' + event.catKey;

  const banner = document.getElementById('modalBanner');
  banner.style.backgroundImage = 'none';
  banner.style.padding = '0';
  if (event.bannerPath) {
    const catEmoji = getCatEmoji(event.catKey);
    banner.innerHTML = '<img src="' + event.bannerPath + '" alt="Event banner" '
      + 'style="width:100%;height:100%;object-fit:cover;border-radius:22px 22px 0 0;display:block;" '
      + 'onerror="this.parentElement.style.padding=\'\';this.parentElement.style.backgroundImage=\'none\';this.parentElement.innerHTML=\'' + catEmoji + '\';">';
  } else {
    banner.style.padding = '';
    banner.innerHTML = getCatEmoji(event.catKey);
  }

  // Gallery
  const gallery     = document.getElementById('modalGallery');
  const galleryWrap = document.getElementById('modalGalleryWrap');
  if (event.gallery && event.gallery.length) {
    gallery.innerHTML = event.gallery.map(img =>
      `<img src="${img}" style="width:100%;height:80px;object-fit:cover;border-radius:6px;cursor:zoom-in;" onclick="openLightbox('${img}')">`
    ).join('');
    galleryWrap.style.display = 'block';
  } else {
    galleryWrap.style.display = 'none';
  }

  // Attachments
  const attsWrap = document.getElementById('modalAttachmentsWrap');
  const attsEl   = document.getElementById('modalAttachments');
  if (event.attachments && event.attachments.length) {
    attsEl.innerHTML = event.attachments.map(att =>
      `<a href="${att.path}" target="_blank" class="modal-att-item" download>
        <i class="bi bi-file-earmark-${getFileIcon(att.name)}"></i>
        <span class="modal-att-name">${att.name}</span>
        <span class="modal-att-size">${formatBytes(att.size)}</span>
      </a>`
    ).join('');
    attsWrap.style.display = 'block';
  } else {
    attsWrap.style.display = 'none';
  }

  // Join button
  const joinBtn = document.getElementById('modalJoinBtn');
  if (!event.canRegister) {
    joinBtn.disabled = true;
    if (event.isRestricted)     joinBtn.textContent = '🔒 Not Eligible';
    else if (event.deadlinePassed) joinBtn.textContent = 'Deadline Passed';
    else if (event.isFull)      joinBtn.textContent = 'Event Full';
    else                         joinBtn.textContent = 'Registration Closed';
    joinBtn.style.background = '#f1f5f9';
    joinBtn.style.color      = '#94a3b8';
    joinBtn.style.cursor     = 'not-allowed';
  } else {
    joinBtn.disabled         = false;
    joinBtn.textContent      = joined.has(event.id) ? '✓ Registered' : 'Register & Join';
    joinBtn.style.background = joined.has(event.id) ? '#059669' : 'var(--red)';
    joinBtn.style.color      = '#fff';
    joinBtn.style.cursor     = 'pointer';
  }

  // Save button
  const saveBtn = document.getElementById('modalSaveBtn');
  const isSaved = saved.has(event.id);
  saveBtn.classList.toggle('saved', isSaved);
  saveBtn.innerHTML = `<i class="bi bi-${isSaved ? 'bookmark-fill' : 'bookmark'}"></i> ${isSaved ? 'Saved' : 'Save'}`;

  // Deadline notice
  const deadlineEl = document.getElementById('modalDeadline');
  if (event.regDeadline) {
    const dlDate = new Date(event.regDeadline);
    deadlineEl.querySelector('span').textContent = `Registration closes ${dlDate.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'})}`;
    deadlineEl.style.display = 'flex';
  } else {
    deadlineEl.style.display = 'none';
  }

  // Restriction notice
  const restrictEl = document.getElementById('modalRestrictionNotice');
  if (event.isRestricted && event.ineligibleReason) {
    restrictEl.innerHTML = `<i class="bi bi-info-circle"></i> ${event.ineligibleReason}`;
    restrictEl.style.display = 'flex';
  } else {
    restrictEl.style.display = 'none';
  }

  document.getElementById('eventModal').classList.add('open');
}

function closeModal() {
  document.getElementById('eventModal').classList.remove('open');
  _openModalEventId = null;
}

function closeModalOutside(e) {
  if (e.target.classList.contains('modal-overlay')) closeModal();
}

/* ══════════════════════════════════════════════
   SAVE / JOIN TOGGLE
══════════════════════════════════════════════ */

// ✅ FIX: Set has no .toggle() — use add/delete
function _setToggle(set, value) {
  if (set.has(value)) { set.delete(value); return false; }
  set.add(value); return true;
}

function toggleSave(eventId, button) {
  const wasSaved = saved.has(eventId);
  const fd = new FormData();
  fd.append('event_id', eventId);

  fetch('actions/toggle_save.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        const nowSaved = _setToggle(saved, eventId);
        if (button) {
          button.classList.toggle('saved', nowSaved);
          button.innerHTML = `<i class="bi bi-${nowSaved ? 'bookmark-fill' : 'bookmark'}"></i> ${nowSaved ? 'Saved' : 'Save'}`;
        }
        showToast(nowSaved ? 'Saved to My Events' : 'Removed from saved', 'success');

        // Sync stat counter
        const statSaved = document.getElementById('statSaved');
        if (statSaved) statSaved.textContent = Math.max(0, parseInt(statSaved.textContent || '0') + (nowSaved ? 1 : -1));

        // Sync modal if the same event is open
        if (_openModalEventId == eventId) {
          const modalSaveBtn = document.getElementById('modalSaveBtn');
          if (modalSaveBtn) {
            modalSaveBtn.classList.toggle('saved', nowSaved);
            modalSaveBtn.innerHTML = `<i class="bi bi-${nowSaved ? 'bookmark-fill' : 'bookmark'}"></i> ${nowSaved ? 'Saved' : 'Save'}`;
          }
        }
      } else {
        showToast(data.msg || 'Save failed', 'warning');
      }
    })
    .catch(() => showToast('Network error', 'warning'));
}

// ✅ FIX: modal save button uses _openModalEventId
function toggleSaveModal(button) {
  if (!_openModalEventId) return;
  const eventId = _openModalEventId;
  const wasSaved = saved.has(eventId);
  const fd = new FormData();
  fd.append('event_id', eventId);

  fetch('actions/toggle_save.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        const nowSaved = _setToggle(saved, eventId);
        button.classList.toggle('saved', nowSaved);
        button.innerHTML = `<i class="bi bi-${nowSaved ? 'bookmark-fill' : 'bookmark'}"></i> ${nowSaved ? 'Saved' : 'Save'}`;
        showToast(nowSaved ? 'Saved to My Events' : 'Removed from saved', 'success');

        // Sync card save button
        const cardBtn = document.getElementById('save-' + eventId);
        if (cardBtn) {
          cardBtn.classList.toggle('saved', nowSaved);
          cardBtn.innerHTML = `<i class="bi bi-${nowSaved ? 'bookmark-fill' : 'bookmark'}"></i> ${nowSaved ? 'Saved' : 'Save'}`;
        }

        const statSaved = document.getElementById('statSaved');
        if (statSaved) statSaved.textContent = Math.max(0, parseInt(statSaved.textContent || '0') + (nowSaved ? 1 : -1));
      } else {
        showToast(data.msg || 'Save failed', 'warning');
      }
    })
    .catch(() => showToast('Network error', 'warning'));
}

// ✅ FIX: toggleJoin now reads _openModalEventId instead of hardcoded 1
function toggleJoin(button) {
  const eventId = _openModalEventId;
  if (!eventId) { showToast('No event selected', 'warning'); return; }

  const event = (window.CC_EVENTS || []).find(e => e.id == eventId);
  if (!event || !event.canRegister) { showToast('You cannot register for this event', 'warning'); return; }

  const isJoined = joined.has(eventId);
  const fd = new FormData();
  fd.append('event_id', eventId);
  fd.append('action',   isJoined ? 'leave' : 'join');

  button.disabled    = true;
  button.textContent = 'Please wait…';

  fetch('actions/toggle_join.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        const nowJoined = _setToggle(joined, eventId);
        button.disabled         = false;
        button.textContent      = nowJoined ? '✓ Registered' : 'Register & Join';
        button.style.background = nowJoined ? '#059669' : 'var(--red)';

        // Update in-memory event data
        if (event) event.isJoined = nowJoined;

        showToast(nowJoined ? 'Registered successfully! 🎉' : 'Registration cancelled', nowJoined ? 'success' : 'info');

        // Sync stat counter
        const statJoined = document.getElementById('statJoined');
        if (statJoined) statJoined.textContent = Math.max(0, parseInt(statJoined.textContent || '0') + (nowJoined ? 1 : -1));

        // Update attendee count display
        if (event) {
          const delta = nowJoined ? 1 : -1;
          event.attendees = (parseInt(event.attendees) + delta) + ' attending';
          document.getElementById('modalAttendees').textContent = event.attendees;
          const card = document.querySelector(`.event-card[data-id="${eventId}"]`);
          if (card) {
            const attEl = card.querySelector('.event-meta-row span:nth-child(4)');
            if (attEl) attEl.innerHTML = `<i class="bi bi-people"></i> ${event.attendees}`;
          }
        }
      } else {
        button.disabled         = false;
        button.textContent      = 'Register & Join';
        button.style.background = 'var(--red)';
        showToast(data.msg || 'Registration failed', 'warning');
      }
    })
    .catch(() => {
      button.disabled    = false;
      button.textContent = 'Register & Join';
      showToast('Network error — please try again', 'warning');
    });
}

/* ══════════════════════════════════════════════
   MINI CALENDAR  (✅ NEW — was missing entirely)
══════════════════════════════════════════════ */

let _calYear  = new Date().getFullYear();
let _calMonth = new Date().getMonth(); // 0-indexed

function renderMiniCal() {
  const grid  = document.getElementById('miniCalGrid');
  const title = document.getElementById('miniCalMonth');
  if (!grid || !title) return;

  const months = ['January','February','March','April','May','June',
                  'July','August','September','October','November','December'];
  title.textContent = months[_calMonth] + ' ' + _calYear;

  // Collect event dates from CC_EVENTS
  const eventDates = new Set();
  (window.CC_EVENTS || []).forEach(ev => {
    if (ev.dateRaw) {
      const [y, m] = ev.dateRaw.split('-').map(Number);
      if (y === _calYear && m - 1 === _calMonth) {
        eventDates.add(parseInt(ev.dateRaw.split('-')[2]));
      }
    }
  });

  const today = new Date();
  const firstDay = new Date(_calYear, _calMonth, 1).getDay(); // 0=Sun
  const daysInMonth = new Date(_calYear, _calMonth + 1, 0).getDate();

  let html = '';
  // Day-of-week headers
  ['Su','Mo','Tu','We','Th','Fr','Sa'].forEach(d => {
    html += `<div style="text-align:center;font-size:10px;font-weight:700;color:var(--text-muted);padding:3px 0;">${d}</div>`;
  });

  // Empty leading cells
  for (let i = 0; i < firstDay; i++) {
    html += '<div></div>';
  }

  for (let d = 1; d <= daysInMonth; d++) {
    const isToday   = (d === today.getDate() && _calMonth === today.getMonth() && _calYear === today.getFullYear());
    const hasEvent  = eventDates.has(d);
    let style = 'text-align:center;font-size:12px;padding:5px 2px;border-radius:6px;cursor:default;position:relative;';
    if (isToday)  style += 'background:var(--red);color:#fff;font-weight:700;';
    else          style += 'color:var(--text-primary);';
    const dot = hasEvent && !isToday
      ? `<span style="display:block;width:5px;height:5px;border-radius:50%;background:var(--red);margin:2px auto 0;"></span>`
      : '';
    html += `<div style="${style}" title="${hasEvent ? 'Event(s) this day' : ''}">${d}${dot}</div>`;
  }

  grid.innerHTML = html;
}

function calPrev() {
  _calMonth--;
  if (_calMonth < 0) { _calMonth = 11; _calYear--; }
  renderMiniCal();
}

function calNext() {
  _calMonth++;
  if (_calMonth > 11) { _calMonth = 0; _calYear++; }
  renderMiniCal();
}

/* ══════════════════════════════════════════════
   showSection  (✅ FIX — referenced but missing)
══════════════════════════════════════════════ */
function showSection(section) {
  // In this single-page layout, sections are navigated via sidebar links.
  // This stub prevents JS errors when called from inline onclick handlers.
  if (section === 'dashboard') {
    window.location.href = 'student.php';
  }
}

/* ══════════════════════════════════════════════
   LIGHTBOX
══════════════════════════════════════════════ */

let _lightboxImages = [];
let _lightboxIdx    = 0;

function openLightbox(imgSrc) {
  const lb = document.getElementById('modalLightbox');
  const img = document.getElementById('modalLightboxImg');
  if (!lb || !img) return;

  // Build gallery list from open event
  const event = _openModalEventId ? (window.CC_EVENTS || []).find(e => e.id == _openModalEventId) : null;
  _lightboxImages = (event && event.gallery && event.gallery.length) ? event.gallery : [imgSrc];
  _lightboxIdx    = _lightboxImages.indexOf(imgSrc);
  if (_lightboxIdx < 0) _lightboxIdx = 0;

  img.src = _lightboxImages[_lightboxIdx];
  lb.style.display = 'flex';
}

function closeLightboxModal() {
  const lb = document.getElementById('modalLightbox');
  if (lb) lb.style.display = 'none';
}

function shiftLightboxModal(dir) {
  if (!_lightboxImages.length) return;
  _lightboxIdx = (_lightboxIdx + dir + _lightboxImages.length) % _lightboxImages.length;
  const img = document.getElementById('modalLightboxImg');
  if (img) img.src = _lightboxImages[_lightboxIdx];
}

/* ══════════════════════════════════════════════
   ORG MODAL
══════════════════════════════════════════════ */

function openOrgModal(acronym, dept, emoji, desc, orgId, fullName, orgType) {
  const modal = document.getElementById('orgModal');
  if (!modal) return;

  // Populate header
  document.getElementById('orgModalName').textContent = fullName || acronym;
  document.getElementById('orgModalDept').querySelector('span').textContent = dept || '—';
  document.getElementById('orgModalIconWrap').innerHTML = emoji || '🏛️';

  // Org type badge
  const typeEl = document.getElementById('orgModalType');
  const typeLabels = {academic:'📚 Academic',religious:'🙏 Religious',cultural:'🎨 Cultural',sports:'🏆 Sports',civic:'🏳 Civic',student_gov:'🏛 Student Gov'};
  if (orgType && typeLabels[orgType]) {
    typeEl.innerHTML = `<span style="font-size:11px;background:rgba(255,255,255,0.2);color:#fff;padding:3px 10px;border-radius:99px;font-weight:600;">${typeLabels[orgType]}</span>`;
  } else {
    typeEl.innerHTML = '';
  }

  // Description
  document.getElementById('orgModalDesc').textContent = desc || 'No description available.';

  // Filter events by this org from the global CC_EVENTS array
  const allEvents = window.CC_EVENTS || [];
  const orgEvents = orgId ? allEvents.filter(ev => ev.orgId === orgId) : [];

  const eventsContainer = document.getElementById('orgModalEvents');
  const countEl = document.getElementById('orgEventCount');
  countEl.textContent = orgEvents.length + ' event' + (orgEvents.length !== 1 ? 's' : '');

  if (orgEvents.length === 0) {
    eventsContainer.innerHTML = `
      <div style="text-align:center;padding:28px 0;color:var(--text-muted);">
        <i class="bi bi-calendar-x" style="font-size:28px;display:block;margin-bottom:10px;opacity:0.4;"></i>
        <div style="font-size:13px;font-weight:500;">No upcoming events from this organization.</div>
      </div>`;
  } else {
    const catColors = {academic:'#3b82f6',social:'#8b5cf6',sports:'#f59e0b',org:'#10b981'};
    const catBg     = {academic:'#eff6ff',social:'#f5f3ff',sports:'#fffbeb',org:'#ecfdf5'};
    eventsContainer.innerHTML = orgEvents.map(ev => {
      const color  = catColors[ev.catKey] || '#64748b';
      const joined = ev.isJoined;
      const canReg = ev.canRegister;
      return `
        <div style="display:flex;gap:0;border-radius:12px;overflow:hidden;border:1.5px solid #eef0f5;background:#fff;cursor:pointer;transition:box-shadow .18s,transform .15s;"
             onclick="closeOrgModal();openModal(${ev.id})"
             onmouseover="this.style.boxShadow='0 4px 18px rgba(0,0,0,0.09)';this.style.transform='translateY(-1px)'"
             onmouseout="this.style.boxShadow='none';this.style.transform='none'">
          <div style="width:5px;background:${color};flex-shrink:0;"></div>
          <div style="flex:1;padding:12px 14px 10px;">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;margin-bottom:6px;">
              <div style="font-size:13.5px;font-weight:700;color:#1e293b;line-height:1.3;flex:1;">${ev.title}</div>
              ${joined ? `<span style="font-size:10px;font-weight:700;background:#dcfce7;color:#16a34a;padding:2px 8px;border-radius:99px;white-space:nowrap;flex-shrink:0;"><i class="bi bi-check-circle-fill"></i> Registered</span>` :
                canReg  ? `<span style="font-size:10px;font-weight:700;background:#fff0f0;color:#c0392b;padding:2px 8px;border-radius:99px;white-space:nowrap;flex-shrink:0;">Open</span>` :
                          `<span style="font-size:10px;font-weight:600;background:#f1f5f9;color:#94a3b8;padding:2px 8px;border-radius:99px;white-space:nowrap;flex-shrink:0;">Restricted</span>`}
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:8px 14px;font-size:11.5px;color:#64748b;">
              <span><i class="bi bi-calendar3" style="color:${color};"></i> ${ev.date}</span>
              <span><i class="bi bi-clock" style="color:${color};"></i> ${ev.time}</span>
              <span><i class="bi bi-geo-alt" style="color:${color};"></i> ${ev.venue || '—'}</span>
              <span><i class="bi bi-people" style="color:${color};"></i> ${ev.attendees}</span>
            </div>
          </div>
        </div>`;
    }).join('');
  }

  modal.classList.add('open');
}

function closeOrgModal() {
  document.getElementById('orgModal')?.classList.remove('open');
}

function closeOrgModalOutside(e) {
  if (e.target.classList.contains('modal-overlay')) closeOrgModal();
}

function toggleOrgJoin(button) {
  showToast('Organization membership feature coming soon!', 'info');
}

/* ══════════════════════════════════════════════
   PROFILE / SETTINGS MODALS
══════════════════════════════════════════════ */

function closeProfile() {
  document.getElementById('profileModal')?.classList.remove('open');
}

function closeProfileOutside(e) {
  if (e.target.classList.contains('modal-overlay')) closeProfile();
}

/* ══════════════════════════════════════════════
   SHARE
══════════════════════════════════════════════ */

function shareEvent(button) {
  const event = _openModalEventId ? (window.CC_EVENTS || []).find(e => e.id == _openModalEventId) : null;
  const title = event ? event.title : 'Campus Event';
  const url   = window.location.href;

  if (navigator.share) {
    navigator.share({ title, url }).catch(() => {});
  } else {
    navigator.clipboard?.writeText(url).then(() => {
      showToast('Link copied to clipboard!', 'success');
    }).catch(() => showToast('Share not available on this browser', 'info'));
  }
}

/* ══════════════════════════════════════════════
   TOAST NOTIFICATIONS
══════════════════════════════════════════════ */

function showToast(message, type = 'success') {
  const container = document.getElementById('toastContainer');
  if (!container) return;

  const iconMap = { success: 'bi-check-circle-fill', warning: 'bi-exclamation-triangle-fill', info: 'bi-info-circle-fill', error: 'bi-x-circle-fill' };
  const toast   = document.createElement('div');
  toast.className = `toast toast-${type}`;
  toast.innerHTML = `<i class="bi ${iconMap[type] || 'bi-bell'}"></i> ${message}`;
  container.appendChild(toast);

  // Animate in
  requestAnimationFrame(() => toast.classList.add('show'));
  setTimeout(() => { toast.classList.remove('show'); setTimeout(() => toast.remove(), 300); }, 4000);
}

/* ══════════════════════════════════════════════
   UTILITY
══════════════════════════════════════════════ */

function getFileIcon(filename) {
  const ext   = (filename || '').split('.').pop().toLowerCase();
  const icons = { pdf:'pdf', doc:'word', docx:'word', xls:'excel', xlsx:'excel', ppt:'powerpoint', pptx:'powerpoint', zip:'zip', rar:'zip' };
  return icons[ext] || 'text';
}

function formatBytes(bytes) {
  if (!bytes) return '';
  if (bytes < 1024)       return bytes + ' B';
  if (bytes < 1024*1024)  return (bytes/1024).toFixed(1) + ' KB';
  return (bytes/(1024*1024)).toFixed(1) + ' MB';
}

function getCatEmoji(catKey) {
  const emojis = { academic:'🎓', social:'🎵', sports:'🏆', org:'🏛️' };
  return emojis[catKey] || '📅';
}

/* ══════════════════════════════════════════════
   INIT
══════════════════════════════════════════════ */

document.addEventListener('DOMContentLoaded', function () {

  // Seed Sets from server-rendered CC_EVENTS
  if (window.CC_EVENTS) {
    window.CC_EVENTS.forEach(e => {
      if (e.isJoined) joined.add(e.id);
      if (e.isSaved)  saved.add(e.id);
    });
  }

  // Render mini calendar
  renderMiniCal();

  // Fetch live badge count for "My Events" sidebar link
  fetch('actions/get_my_events.php?tab=registered')
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        const badge = document.getElementById('myEventsCount');
        if (badge) badge.textContent = data.registered_count || 0;
      }
    })
    .catch(() => {});

  // Profile modal open handler
  window.openProfile = function () {
    const modal = document.getElementById('profileModal');
    if (modal) modal.classList.add('open');
  };

  // Settings modal open handler
  window.openSettings = function () {
    const modal = document.getElementById('settingsModal');
    if (modal) modal.classList.add('open');
  };

  // Generic close buttons inside modals
  document.querySelectorAll('.btn-modal-close').forEach(btn => {
    btn.addEventListener('click', function () {
      const overlay = btn.closest('.modal-overlay');
      if (overlay) overlay.classList.remove('open');
      if (overlay && overlay.id === 'eventModal') _openModalEventId = null;
    });
  });

  // Outside-click close for profile / settings
  ['profileModal', 'settingsModal'].forEach(id => {
    const modal = document.getElementById(id);
    if (modal) {
      modal.addEventListener('click', e => {
        if (e.target === modal) modal.classList.remove('open');
      });
    }
  });

  console.log('✅ CampusConnect Student App loaded — all fixes applied');
});
