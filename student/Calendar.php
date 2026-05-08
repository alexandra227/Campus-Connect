<?php
/**
 * Calendar.php — CampusConnect Calendar Page
 * Real DB events + custom calendar with easy month/year navigation
 */

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once '../config.php';
require_once '../db_functions.php';
require_login('student');

$user_id = $_SESSION['user_id'];
$student = get_user($pdo, $user_id);

if (!$student) {
    session_destroy();
    header('Location: ../login.php');
    exit;
}

$studentName      = $student['full_name'] ?? 'Student';
$studentFirstName = explode(' ', $studentName)[0] ?? 'Student';
$studentInitial   = strtoupper(substr($studentFirstName, 0, 1));

// Build year display
$deptCode  = $student['dept_code'] ?? '';
$yearLevel = $student['year_level'] ?? '';
$course    = $student['course'] ?? '';

// Remap CICT -> CCS per user's request
if ($deptCode === 'CICT') $deptCode = 'CCS';

$courseMap = [
    'information technology' => 'BSIT',
    'computer science'       => 'BSCS',
    'information systems'    => 'BSIS',
    'nursing'                => 'BSN',
    'education'              => 'BSED',
    'criminology'            => 'BSCrim',
    'engineering'            => 'BSENG',
    'social work'            => 'BSSW',
    'medicine'               => 'MD',
    'law'                    => 'JD',
];
$courseLabel = '';
if ($course) {
    $courseLower = strtolower($course);
    foreach ($courseMap as $keyword => $abbr) {
        if (strpos($courseLower, $keyword) !== false) { $courseLabel = $abbr; break; }
    }
    if (!$courseLabel) {
        preg_match_all('/\b[A-Z]/', $course, $m);
        $courseLabel = implode('', $m[0]) ?: $deptCode ?: 'WMSU';
    }
} else {
    $courseLabel = $deptCode ?: 'WMSU';
}

$studentYear = trim($yearLevel . ($yearLevel && $courseLabel ? ' · ' : '') . $courseLabel, ' · ');
$activePage  = 'calendar';

// ── Fetch ALL approved events from DB (past + future for full calendar) ──
$stmtCal = $pdo->prepare("
    SELECT
        e.id,
        e.title,
        e.event_date,
        e.location,
        e.category,
        e.description,
        e.max_attendees,
        e.registration_deadline,
        e.banner_path,
        e.eligibility_type,
        e.allowed_department_id,
        e.allowed_course_id,
        e.allowed_year_level,
        o.name    AS org_name,
        o.acronym AS org_acronym,
        ad.code   AS allowed_dept_code,
        ad.name   AS allowed_dept_name,
        ac.code   AS allowed_course_code,
        ac.name   AS allowed_course_name,
        (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS attendee_count,
        EXISTS(SELECT 1 FROM registrations r WHERE r.event_id = e.id AND r.user_id = ?) AS is_joined,
        EXISTS(SELECT 1 FROM saved_events  s WHERE s.event_id = e.id AND s.user_id = ?) AS is_saved
    FROM events e
    LEFT JOIN organizations o  ON e.org_id               = o.id
    LEFT JOIN departments   ad ON e.allowed_department_id = ad.id
    LEFT JOIN courses       ac ON e.allowed_course_id     = ac.id
    WHERE e.status = 'approved'
    ORDER BY e.event_date ASC
");
$stmtCal->execute([$user_id, $user_id]);
$dbEvents = $stmtCal->fetchAll(PDO::FETCH_ASSOC);

// Fetch media for calendar events
$calEventIds = array_column($dbEvents, 'id');
$calGalleryMap = []; $calAttMap = [];
if (!empty($calEventIds)) {
  $in2 = implode(',', array_map('intval', $calEventIds));
  try {
    $gr = $pdo->query("SELECT event_id, file_path FROM event_gallery WHERE event_id IN ($in2) ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($gr as $g) $calGalleryMap[$g['event_id']][] = $g['file_path'];
    $ar = $pdo->query("SELECT event_id, file_path, original_name, file_size FROM event_attachments WHERE event_id IN ($in2) ORDER BY uploaded_at ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($ar as $a) $calAttMap[$a['event_id']][] = ['path'=>$a['file_path'],'name'=>$a['original_name'],'size'=>$a['file_size']];
  } catch (Exception $e) { /* run add_event_media.sql first */ }
}

function media_url($path) {
    if (!$path) return null;
    if ($path[0] === '/') return $path;
    $docRoot  = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
    $appDir   = rtrim(dirname(__DIR__), '/\\');
    $relative = str_replace('\\', '/', str_replace($docRoot, '', $appDir));
    return $relative . '/' . ltrim($path, '/');
}

function calCategoryColor($cat) {
    $c = strtolower($cat ?? '');
    if (strpos($c,'academic')!==false||strpos($c,'seminar')!==false||strpos($c,'research')!==false||strpos($c,'workshop')!==false) return '#3b82f6';
    if (strpos($c,'social')!==false||strpos($c,'cultural')!==false||strpos($c,'music')!==false||strpos($c,'night')!==false) return '#9333ea';
    if (strpos($c,'sport')!==false||strpos($c,'intramural')!==false||strpos($c,'game')!==false) return '#C0272D';
    return '#ca8a04';
}
function calCategoryKey($cat) {
    $c = strtolower($cat ?? '');
    if (strpos($c,'academic')!==false||strpos($c,'seminar')!==false||strpos($c,'research')!==false||strpos($c,'workshop')!==false) return 'academic';
    if (strpos($c,'social')!==false||strpos($c,'cultural')!==false||strpos($c,'music')!==false||strpos($c,'night')!==false) return 'social';
    if (strpos($c,'sport')!==false||strpos($c,'intramural')!==false||strpos($c,'game')!==false) return 'sports';
    return 'org';
}

$studentDeptId   = (int)($student['department_id'] ?? 0);
$studentCourseId = (int)($student['course_id'] ?? 0);
$studentYearLevel= $student['year_level'] ?? '';

$calEvents = [];
foreach ($dbEvents as $ev) {
    // ── Eligibility check (mirrors Dashboard.php logic) ──────────
    $eligType      = $ev['eligibility_type'] ?? 'open';
    $eligible      = true;
    $restrictLabel = '';

    if ($eligType === 'department') {
        $eligible      = ((int)$ev['allowed_department_id'] === $studentDeptId);
        $restrictLabel = htmlspecialchars($ev['allowed_dept_code'] ?? $ev['allowed_dept_name'] ?? 'specific dept');
    } elseif ($eligType === 'course') {
        $eligible      = ((int)$ev['allowed_course_id'] === $studentCourseId);
        $restrictLabel = htmlspecialchars($ev['allowed_course_code'] ?? 'specific course');
    } elseif ($eligType === 'dept_course') {
        $dOk           = ((int)$ev['allowed_department_id'] === $studentDeptId);
        $cOk           = ((int)$ev['allowed_course_id']     === $studentCourseId);
        $eligible      = $dOk && $cOk;
        $restrictLabel = htmlspecialchars(
            ($ev['allowed_dept_code'] ?? '?') . ' – ' . ($ev['allowed_course_code'] ?? '?')
        );
    } elseif ($eligType === 'specific') {
        $cOk           = ((int)$ev['allowed_course_id'] === $studentCourseId);
        $yOk           = ($ev['allowed_year_level']     === $studentYearLevel);
        $eligible      = $cOk && $yOk;
        $restrictLabel = htmlspecialchars(
            ($ev['allowed_course_code'] ?? '?') . ' ' . ($ev['allowed_year_level'] ?? '')
        );
    }

    $deadlinePassed = !empty($ev['registration_deadline'])
        && strtotime($ev['registration_deadline'] . ' 23:59:59') < time();
    $isFull = (int)$ev['attendee_count'] >= max(1, (int)($ev['max_attendees'] ?? 100));

    $calEvents[] = [
        'id'          => (int)$ev['id'],
        'title'       => $ev['title'],
        'date'        => date('Y-m-d', strtotime($ev['event_date'])),
        'time'        => date('g:i A', strtotime($ev['event_date'])),
        'location'    => $ev['location'] ?? '',
        'color'       => calCategoryColor($ev['category']),
        'catKey'      => calCategoryKey($ev['category']),
        'catLabel'    => $ev['category'] ?? 'General',
        'org'         => $ev['org_acronym'] ?? $ev['org_name'] ?? 'WMSU',
        'desc'        => $ev['description'] ?? '',
        'attendees'   => (int)$ev['attendee_count'],
        'maxSlots'    => (int)$ev['max_attendees'],
        'isJoined'    => (bool)$ev['is_joined'],
        'isSaved'     => (bool)$ev['is_saved'],
        'canRegister'  => $eligible && !$deadlinePassed && !$isFull,
        'isRestricted' => !$eligible,
        'restrictLabel'=> $restrictLabel,
        'deadlinePassed'=> $deadlinePassed,
        'isFull'       => $isFull,
        'eligType'     => $eligType,
        'regDeadline'  => $ev['registration_deadline'] ?? null,
        'bannerPath'  => media_url($ev['banner_path'] ?? null),
        'gallery'     => array_map('media_url', $calGalleryMap[(int)$ev['id']] ?? []),
        'attachments' => array_map(function($a) {
            $a['path'] = media_url($a['path']);
            return $a;
        }, $calAttMap[(int)$ev['id']] ?? []),
    ];
}
?>
<?php include 'Header.php'; ?>
<body>

<div class="toast-container" id="toastContainer"></div>
<?php include 'Modals.php'; ?>
<?php include 'Navbar.php'; ?>
<?php include 'Notification.php'; ?>


  

  <div class="student-layout"><main class="student-main">
    <div class="section active">

      <div class="section-header" style="margin-bottom:24px;">
        <h2 style="font-size:22px;font-weight:700;color:var(--text-primary);">
          <i class="bi bi-calendar3 me-2" style="color:var(--red)"></i>Event Calendar
        </h2>
        <p style="font-size:13px;color:var(--text-muted);margin-top:4px;">
          Browse all campus events — click any event or date for details
        </p>
      </div>

      <div style="background:var(--bg-card);border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:0 1px 8px rgba(0,0,0,0.06);">

        <!-- ─── Custom toolbar ─────────────────────── -->
        <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-bottom:1px solid var(--border);flex-wrap:wrap;gap:10px;">

          <!-- Prev / Today / Next -->
          <div style="display:flex;align-items:center;gap:6px;">
            <button onclick="calMove(-1)" title="Previous"
              class="cal-nav-btn"><i class="bi bi-chevron-left"></i></button>
            <button onclick="goToday()"
              class="cal-today-btn">Today</button>
            <button onclick="calMove(1)" title="Next"
              class="cal-nav-btn"><i class="bi bi-chevron-right"></i></button>
          </div>

          <!-- Month + Year selectors -->
          <div style="display:flex;align-items:center;gap:8px;">
            <select id="calMonthSel" onchange="calJump()" class="cal-sel">
              <?php
              $months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
              foreach ($months as $mi => $mn) echo "<option value=\"$mi\">$mn</option>";
              ?>
            </select>
            <select id="calYearSel" onchange="calJump()" class="cal-sel">
              <?php
              $cy = (int)date('Y');
              for ($y = $cy - 2; $y <= $cy + 4; $y++) echo "<option value=\"$y\">$y</option>";
              ?>
            </select>
          </div>

          <!-- View toggles -->
          <div style="display:flex;gap:4px;">
            <button onclick="setCalView('month',this)" id="vBtnMonth" class="cal-view-btn active-view">Month</button>
            <button onclick="setCalView('week',this)"  id="vBtnWeek"  class="cal-view-btn">Week</button>
            <button onclick="setCalView('list',this)"  id="vBtnList"  class="cal-view-btn">List</button>
          </div>
        </div>

        <!-- FullCalendar -->
        <div id="calendarEl" style="padding:12px 16px 20px;"></div>

      </div><!-- /card -->
    </div>
  </main></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
<script src="js/logout.js"></script>
<script src="js/app.js"></script>

<script>
/* ── Inject CC_EVENTS so App.js openModal() works on Calendar page ── */
window.CC_EVENTS = <?= json_encode(array_map(function($e) {
    $catMap   = ['academic'=>'badge-academic','social'=>'badge-social','sports'=>'badge-sports','org'=>'badge-org'];
    $bannerMap= ['academic'=>'academic','social'=>'social','sports'=>'sports','org'=>'org'];
    $iconMap  = ['academic'=>'bi-mortarboard','social'=>'bi-music-note','sports'=>'bi-trophy','org'=>'bi-people'];
    $emojiMap = ['academic'=>'🎓','social'=>'🎵','sports'=>'🏆','org'=>'🏛️'];
    $ck = $e['catKey'] ?? 'org';
    return [
        'id'           => (int)$e['id'],
        'title'        => $e['title'],
        'category'     => $e['catLabel'],
        'catKey'       => $ck,
        'date'         => date('F j, Y', strtotime($e['date'])),
        'dateRaw'      => $e['date'],
        'time'         => $e['time'],
        'venue'        => $e['location'] ?: '—',
        'attendees'    => $e['attendees'] . ' attending',
        'desc'         => $e['desc'] ?: 'No description provided.',
        'org'          => $e['org'],
        'orgId'        => 0,
        'isJoined'     => (bool)$e['isJoined'],
        'isSaved'      => (bool)$e['isSaved'],
        'maxSlots'     => (int)$e['maxSlots'],
        'canRegister'  => (bool)$e['canRegister'],
        'isRestricted' => (bool)$e['isRestricted'],
        'restrictLabel'=> $e['restrictLabel'],
        'deadlinePassed'=> (bool)$e['deadlinePassed'],
        'isFull'       => (int)$e['attendees'] >= (int)$e['maxSlots'],
        'regDeadline'  => $e['regDeadline'] ?? null,
        'bannerPath'   => $e['bannerPath'] ?? null,
        'gallery'      => $e['gallery'] ?? [],
        'attachments'  => $e['attachments'] ?? [],
    ];
}, $calEvents)) ?>;

/* ── Events for FullCalendar ── */
const calendarEvents = <?= json_encode(array_map(function($e) {
    return [
        'id'            => (string)$e['id'],
        'title'         => $e['title'],
        'start'         => $e['date'],
        'color'         => $e['color'],
        'extendedProps' => [
            'eventId'   => $e['id'],
            'time'      => $e['time'],
            'location'  => $e['location'],
            'catKey'    => $e['catKey'],
            'catLabel'  => $e['catLabel'],
            'org'       => $e['org'],
            'desc'      => $e['desc'],
            'attendees' => $e['attendees'],
            'maxSlots'  => $e['maxSlots'],
            'isJoined'  => $e['isJoined'],
            'isSaved'   => $e['isSaved'],
        ],
    ];
}, $calEvents)) ?>;

/* ── Init FullCalendar ── */
var cal;
document.addEventListener('DOMContentLoaded', function() {
    cal = new FullCalendar.Calendar(document.getElementById('calendarEl'), {
        initialView  : 'dayGridMonth',
        height       : 620,
        headerToolbar: false,
        eventDisplay : 'block',
        dayMaxEvents : 3,
        events       : calendarEvents,

        datesSet: function(info) {
            // Sync dropdowns when calendar navigates
            var d = info.view.currentStart;
            // For month view currentStart = 1st of that month; for week it's the week start
            // Use the date in the center of the view for week
            var mid = new Date((info.view.currentStart.getTime() + info.view.currentEnd.getTime()) / 2);
            document.getElementById('calMonthSel').value = mid.getMonth();
            document.getElementById('calYearSel').value  = mid.getFullYear();
        },

        eventClick: function(info) {
            info.jsEvent.stopPropagation();
            if (window.openModal) openModal(info.event.extendedProps.eventId);
        },

        dayCellDidMount: function(arg) {
            var ds = arg.date.toISOString().slice(0,10);
            var has = calendarEvents.some(function(e){ return e.start === ds; });
            if (has) {
                var n = arg.el.querySelector('.fc-daygrid-day-number');
                if (n) {
                    var dot = document.createElement('span');
                    dot.style.cssText = 'display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--red);margin-left:4px;vertical-align:middle;margin-bottom:2px;';
                    n.appendChild(dot);
                }
            }
        },

        dateClick: function(info) {
            var ds  = info.dateStr;
            var evs = calendarEvents.filter(function(e){ return e.start === ds; });
            if (!evs.length) return;
            if (evs.length === 1) { showDayCard(info.dayEl, evs[0]); return; }
            showDayPopup(info.dayEl, ds, evs);
        }
    });

    cal.render();

    // Seed dropdowns
    var now = new Date();
    document.getElementById('calMonthSel').value = now.getMonth();
    document.getElementById('calYearSel').value  = now.getFullYear();

    document.addEventListener('click', function(e) {
        var p = document.getElementById('dayPopup');
        if (p && !p.contains(e.target)) p.remove();
        var c = document.getElementById('calDayCard');
        if (c && !c.contains(e.target)) c.remove();
    });
});

function calMove(dir) { if(cal) dir < 0 ? cal.prev() : cal.next(); }

function goToday() {
    if(!cal) return;
    cal.today();
    var n = new Date();
    document.getElementById('calMonthSel').value = n.getMonth();
    document.getElementById('calYearSel').value  = n.getFullYear();
}

function calJump() {
    if(!cal) return;
    var m = parseInt(document.getElementById('calMonthSel').value);
    var y = parseInt(document.getElementById('calYearSel').value);
    cal.gotoDate(new Date(y, m, 1));
}

function setCalView(v, btn) {
    if(!cal) return;
    var map = {month:'dayGridMonth', week:'timeGridWeek', list:'listMonth'};
    cal.changeView(map[v] || 'dayGridMonth');
    document.querySelectorAll('.cal-view-btn').forEach(function(b){
        b.classList.remove('active-view');
        b.style.background  = '#fff';
        b.style.color       = 'var(--text-secondary)';
        b.style.borderColor = 'var(--border)';
    });
    btn.classList.add('active-view');
    btn.style.background  = 'var(--red)';
    btn.style.color       = '#fff';
    btn.style.borderColor = 'var(--red)';
}

/* ── COMPACT EVENT CARD (single event on date click) ── */
function showDayCard(dayEl, ev) {
    var old = document.getElementById('calDayCard');
    if (old) old.remove();

    var ep   = ev.extendedProps;
    var rect = dayEl.getBoundingClientRect();

    // Category color accent
    var accent = ev.color || 'var(--red)';

    // Slots info
    var slotsLeft = ep.maxSlots > 0 ? (ep.maxSlots - ep.attendees) : null;
    var isFull    = slotsLeft !== null && slotsLeft <= 0;

    // Join button label
    var joinLabel, joinStyle;
    if (ep.isJoined) {
        joinLabel = '<i class="bi bi-check2-circle"></i> Registered';
        joinStyle = 'background:#059669;color:#fff;border:none;padding:8px 16px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;';
    } else if (isFull) {
        joinLabel = '<i class="bi bi-person-x"></i> Full';
        joinStyle = 'background:#e5e7eb;color:#6b7280;border:none;padding:8px 16px;border-radius:8px;font-size:12px;font-weight:600;cursor:not-allowed;display:flex;align-items:center;gap:6px;';
    } else {
        joinLabel = '<i class="bi bi-calendar-check"></i> Register';
        joinStyle = 'background:var(--red);color:#fff;border:none;padding:8px 16px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;';
    }

    var card = document.createElement('div');
    card.id  = 'calDayCard';
    card.style.cssText = [
        'position:fixed',
        'z-index:700',
        'background:#fff',
        'border:1px solid var(--border)',
        'border-radius:14px',
        'box-shadow:0 8px 32px rgba(0,0,0,0.14)',
        'width:280px',
        'overflow:hidden',
        'animation:cardFadeIn .15s ease'
    ].join(';');

    // Position the card
    var top  = Math.min(rect.bottom + 8, window.innerHeight - 340);
    var left = Math.min(rect.left + 4,   window.innerWidth  - 292);
    card.style.top  = top  + 'px';
    card.style.left = left + 'px';

    var slotsHtml = '';
    if (slotsLeft !== null) {
        slotsHtml = '<span style="font-size:11px;color:' + (isFull ? '#c0272d' : '#059669') + ';font-weight:600;">'
            + (isFull ? 'Full' : slotsLeft + ' slots left') + '</span>';
    }

    card.innerHTML =
        '<div style="height:5px;background:' + accent + ';"></div>' +
        '<div style="padding:14px 16px 16px;">' +

          // Header row
          '<div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:10px;">' +
            '<span style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:' + accent + ';background:' + accent + '18;padding:3px 8px;border-radius:20px;">' +
              (ep.catLabel || 'General') +
            '</span>' +
            '<button onclick="document.getElementById(\'calDayCard\').remove()" style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:16px;line-height:1;padding:0 2px;">&times;</button>' +
          '</div>' +

          // Title
          '<div style="font-size:14px;font-weight:700;color:var(--text-primary);margin-bottom:10px;line-height:1.3;">' +
            escHtml(ev.title) +
          '</div>' +

          // Meta
          '<div style="display:flex;flex-direction:column;gap:6px;margin-bottom:12px;">' +
            '<div style="display:flex;align-items:center;gap:7px;font-size:12px;color:var(--text-secondary);">' +
              '<i class="bi bi-clock" style="color:' + accent + ';width:14px;flex-shrink:0;"></i>' +
              escHtml(ep.time || '—') +
            '</div>' +
            (ep.location ? '<div style="display:flex;align-items:center;gap:7px;font-size:12px;color:var(--text-secondary);">' +
              '<i class="bi bi-geo-alt" style="color:' + accent + ';width:14px;flex-shrink:0;"></i>' +
              escHtml(ep.location) +
            '</div>' : '') +
            '<div style="display:flex;align-items:center;justify-content:space-between;">' +
              '<div style="display:flex;align-items:center;gap:7px;font-size:12px;color:var(--text-secondary);">' +
                '<i class="bi bi-people" style="color:' + accent + ';width:14px;flex-shrink:0;"></i>' +
                ep.attendees + ' attending' +
              '</div>' +
              slotsHtml +
            '</div>' +
          '</div>' +

          // Action buttons
          '<div style="display:flex;gap:8px;">' +
            '<button onclick="document.getElementById(\'calDayCard\').remove();openModal(' + ep.eventId + ')" style="flex:1;background:var(--bg-page);color:var(--text-primary);border:1px solid var(--border);padding:8px 12px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;">Details</button>' +
            '<button id="calCardJoinBtn_' + ep.eventId + '" onclick="calCardJoin(' + ep.eventId + ',this)" ' +
              (ep.isJoined || isFull ? 'disabled' : '') +
              ' style="flex:2;' + joinStyle + '">' + joinLabel + '</button>' +
          '</div>' +

        '</div>';

    document.body.appendChild(card);
}

function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function calCardJoin(eventId, btn) {
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Joining...';
    fetch('actions/toggle_join.php', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'event_id=' + eventId + '&action=join'
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            btn.innerHTML = '<i class="bi bi-check2-circle"></i> Registered';
            btn.style.background = '#059669';
            // Update the global events object so re-opening modal shows updated state
            var ev = calendarEvents.find(function(e){ return parseInt(e.id) === eventId; });
            if (ev) {
                ev.extendedProps.isJoined = true;
                ev.extendedProps.attendees++;
            }
            if (window.showToast) showToast('✅ Registered successfully!');
        } else {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-calendar-check"></i> Register';
            if (window.showToast) showToast('❌ ' + (data.msg || 'Could not register'), true);
        }
    })
    .catch(function() {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-calendar-check"></i> Register';
    });
}

/* ── DAY POPUP (multiple events on same date) ── */
function showDayPopup(dayEl, dateStr, evs) {
    var old = document.getElementById('dayPopup');
    if(old) old.remove();
    var rect = dayEl.getBoundingClientRect();
    var div  = document.createElement('div');
    div.id   = 'dayPopup';
    div.style.cssText = 'position:fixed;z-index:600;background:#fff;border:1px solid var(--border);border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,0.14);padding:14px 16px;width:240px;';
    div.style.top  = Math.min(rect.bottom + 6, window.innerHeight - 260) + 'px';
    div.style.left = Math.min(rect.left + 4, window.innerWidth - 250) + 'px';

    var d = new Date(dateStr + 'T00:00:00');
    var label = d.toLocaleDateString('en-PH',{weekday:'long',month:'long',day:'numeric'});
    div.innerHTML = '<div style="font-size:11px;font-weight:700;color:var(--red);margin-bottom:10px;text-transform:uppercase;letter-spacing:.05em;">' + label + '</div>';

    evs.forEach(function(ev) {
        var row = document.createElement('div');
        row.style.cssText = 'display:flex;align-items:center;gap:8px;padding:7px 8px;border-radius:8px;cursor:pointer;transition:background .15s;';
        row.onmouseover = function(){ this.style.background='var(--bg-page)'; };
        row.onmouseout  = function(){ this.style.background='transparent'; };
        row.onclick = function(){ div.remove(); openModal(ev.extendedProps.eventId); };
        row.innerHTML =
            '<span style="width:9px;height:9px;border-radius:50%;background:'+ev.color+';flex-shrink:0;display:inline-block;"></span>' +
            '<div style="flex:1;min-width:0;">' +
              '<div style="font-size:12px;font-weight:600;color:var(--text-primary);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + ev.title + '</div>' +
              '<div style="font-size:10px;color:var(--text-muted);">' + (ev.extendedProps.time||'') + (ev.extendedProps.location ? ' · '+ev.extendedProps.location : '') + '</div>' +
            '</div>';
        div.appendChild(row);
    });
    document.body.appendChild(div);
}
</script>

<style>
/* Toolbar buttons */
@keyframes cardFadeIn {
    from { opacity:0; transform:translateY(-6px) scale(.97); }
    to   { opacity:1; transform:translateY(0)     scale(1); }
}
.cal-nav-btn {
    width:34px;height:34px;border-radius:8px;border:1.5px solid var(--border);
    background:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;
    font-size:15px;color:var(--text-secondary);transition:all .15s;
}
.cal-nav-btn:hover { border-color:var(--red);color:var(--red);background:var(--red-light); }

.cal-today-btn {
    height:34px;padding:0 16px;border-radius:8px;border:1.5px solid var(--border);
    background:#fff;cursor:pointer;font-size:13px;font-weight:600;color:var(--text-secondary);transition:all .15s;
}
.cal-today-btn:hover { background:var(--red);color:#fff;border-color:var(--red); }

.cal-sel {
    height:34px;padding:0 10px;border-radius:8px;border:1.5px solid var(--border);
    font-size:14px;font-weight:600;color:var(--text-primary);background:#fff;
    cursor:pointer;outline:none;transition:border-color .15s;
}
.cal-sel:focus { border-color:var(--red); }

.cal-view-btn {
    height:34px;padding:0 16px;border-radius:8px;border:1.5px solid var(--border);
    background:#fff;color:var(--text-secondary);font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;
}
.cal-view-btn:hover:not(.active-view) { border-color:var(--red);color:var(--red); }
.cal-view-btn.active-view { background:var(--red);color:#fff;border-color:var(--red); }

/* FullCalendar overrides */
#calendarEl .fc-button-primary          { background:var(--red)!important;border-color:var(--red)!important; }
#calendarEl .fc-daygrid-event           { border-radius:5px!important;font-size:11px!important;font-weight:600!important;padding:2px 6px!important;cursor:pointer!important;transition:transform .15s,box-shadow .15s!important; }
#calendarEl .fc-daygrid-event:hover     { transform:translateY(-1px)!important;box-shadow:0 3px 8px rgba(0,0,0,0.15)!important; }
#calendarEl .fc-col-header-cell         { background:var(--bg-page);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);padding:10px 0; }
#calendarEl .fc-daygrid-day-number      { font-size:13px;font-weight:600;color:var(--text-primary);padding:6px 8px; }
#calendarEl .fc-day-today               { background:rgba(192,39,45,0.04)!important; }
#calendarEl .fc-day-today .fc-daygrid-day-number { color:var(--red);font-weight:800; }
#calendarEl .fc-more-link               { font-size:11px;font-weight:600;color:var(--red); }
#calendarEl .fc-list-event:hover td     { background:var(--red-light)!important;cursor:pointer; }
#calendarEl .fc-list-event-dot          { border-color:var(--red)!important; }
#calendarEl .fc-list-day-cushion        { background:var(--bg-page)!important;font-size:12px;font-weight:700; }
#calendarEl .fc-timegrid-event          { border-radius:6px!important;font-size:11px!important;font-weight:600!important; }
</style>

</body>
</html>
