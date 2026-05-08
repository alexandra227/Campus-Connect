<?php
/**
 * admin/event_requests.php (v5)
 *
 * Admin only sees requests that were FLAGGED by the auto-approve engine.
 * Auto-approved requests never appear here — they're already live.
 * This dramatically reduces admin workload.
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('admin');

$admin_id    = (int)$_SESSION['user_id'];
$active_page = 'event_requests';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Flagged requests awaiting admin (organizer approved, auto_approved = 0, admin pending)
try {
    $stmtPending = $pdo->prepare("
        SELECT er.*,
               o.name  AS org_name, o.acronym AS org_acronym,
               su.full_name AS staff_name,
               ou.full_name AS organizer_name,
               d.name  AS dept_name, d.code AS dept_code,
               cd.name AS allowed_dept_name, cd.code AS allowed_dept_code,
               c.code  AS allowed_course_code, c.name AS allowed_course_name
        FROM event_requests er
        JOIN organizations o  ON er.org_id        = o.id
        JOIN users        su  ON er.officer_id       = su.id
        JOIN departments   d  ON er.department_id  = d.id
        LEFT JOIN users   ou  ON er.organizer_id   = ou.id
        LEFT JOIN departments cd ON er.allowed_department_id = cd.id
        LEFT JOIN courses      c ON er.allowed_course_id     = c.id
        WHERE er.organizer_status = 'approved'
          AND er.admin_status     = 'pending'
          AND (er.auto_approved   = 0 OR er.auto_approved IS NULL)
        ORDER BY er.organizer_reviewed_at ASC
    ");
    $stmtPending->execute();
    $pendingRequests = $stmtPending->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $pendingRequests = []; }

// History — all completed requests (auto-approved + manual)
try {
    $stmtHistory = $pdo->prepare("
        SELECT er.*,
               o.name  AS org_name,
               su.full_name AS staff_name,
               ou.full_name AS organizer_name,
               d.name  AS dept_name, d.code AS dept_code,
               cd.code AS allowed_dept_code,
               c.code  AS allowed_course_code,
               e.id    AS live_event_id,
               e.title AS live_event_title
        FROM event_requests er
        JOIN organizations o  ON er.org_id        = o.id
        JOIN users        su  ON er.officer_id       = su.id
        JOIN departments   d  ON er.department_id  = d.id
        LEFT JOIN users   ou  ON er.organizer_id   = ou.id
        LEFT JOIN departments cd ON er.allowed_department_id = cd.id
        LEFT JOIN courses      c ON er.allowed_course_id     = c.id
        LEFT JOIN events       e ON er.converted_event_id    = e.id
        WHERE er.admin_status != 'pending'
           OR er.organizer_status = 'rejected'
           OR er.auto_approved = 1
        ORDER BY COALESCE(er.admin_reviewed_at, er.organizer_reviewed_at) DESC
        LIMIT 80
    ");
    $stmtHistory->execute();
    $historyRequests = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $historyRequests = []; }

// Stats for header
$autoApprovedCount = 0;
try {
    $autoApprovedCount = (int)$pdo->query("SELECT COUNT(*) FROM event_requests WHERE auto_approved = 1")->fetchColumn();
} catch (PDOException $e) {}

function eligibilityBadge($r) {
    switch ($r['eligibility_type'] ?? 'open') {
        case 'department': return '<span class="elig-badge dept">Dept: ' . htmlspecialchars($r['allowed_dept_code'] ?? '—') . '</span>';
        case 'course':     return '<span class="elig-badge course">Course: ' . htmlspecialchars($r['allowed_course_code'] ?? '—') . '</span>';
        case 'specific':   return '<span class="elig-badge specific">' . htmlspecialchars($r['allowed_course_code'] ?? '—') . ' ' . htmlspecialchars($r['allowed_year_level'] ?? '') . '</span>';
        default:           return '<span class="elig-badge open">Open to All</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Event Requests – Admin – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
</head>
<body>

<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>

<main class="main">

  <?php if ($flash): ?>
  <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>" style="margin-bottom:20px;">
    <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <div class="page-title">Event Requests — Admin Review</div>
      <div class="page-sub">Only flagged requests appear here. Routine events are auto-approved by the system.</div>
    </div>
  </div>

  <!-- Auto-approve savings banner -->
  <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;margin-bottom:24px;flex-wrap:wrap;">
    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:14px 18px;display:flex;align-items:center;gap:12px;">
      <i class="bi bi-lightning-charge-fill" style="font-size:24px;color:#16a34a;"></i>
      <div>
        <div style="font-size:20px;font-weight:700;color:#16a34a;"><?= $autoApprovedCount ?></div>
        <div style="font-size:12px;color:#166534;">Events auto-approved (no action needed)</div>
      </div>
    </div>
    <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:14px 18px;display:flex;align-items:center;gap:12px;">
      <i class="bi bi-inbox" style="font-size:24px;color:#dc2626;"></i>
      <div>
        <div style="font-size:20px;font-weight:700;color:#dc2626;"><?= count($pendingRequests) ?></div>
        <div style="font-size:12px;color:#991b1b;">Flagged — need your review</div>
      </div>
    </div>
    <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px 18px;display:flex;align-items:center;gap:12px;">
      <i class="bi bi-info-circle" style="font-size:24px;color:#1d4ed8;"></i>
      <div style="font-size:12px;color:#1e40af;line-height:1.5;">
        Requests are flagged when they exceed size, timing, or eligibility thresholds.
        Adjust thresholds in <a href="departments.php" style="color:#1d4ed8;font-weight:600;">Departments → Auto-Approve Settings</a>.
      </div>
    </div>
  </div>

  <!-- Tabs -->
  <div style="display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:24px;">
    <button class="tab-btn active" id="tabPending" onclick="switchTab('pending')">
      <i class="bi bi-hourglass-split"></i> Awaiting Review
      <?php if (count($pendingRequests) > 0): ?>
      <span style="background:#dc2626;color:#fff;font-size:10px;padding:1px 7px;border-radius:20px;margin-left:4px;"><?= count($pendingRequests) ?></span>
      <?php endif; ?>
    </button>
    <button class="tab-btn" id="tabHistory" onclick="switchTab('history')">
      <i class="bi bi-clock-history"></i> Full History
    </button>
  </div>

  <!-- PENDING -->
  <div id="panelPending">
    <?php if (empty($pendingRequests)): ?>
    <div class="card" style="text-align:center;padding:70px 24px;">
      <i class="bi bi-check-circle" style="font-size:52px;color:#16a34a;display:block;margin-bottom:14px;"></i>
      <div style="font-size:16px;font-weight:700;color:var(--text-muted);">Nothing to review!</div>
      <p style="font-size:13px;color:var(--text-muted);margin-top:6px;">
        All routine requests are being handled automatically. Only flagged requests appear here.
      </p>
    </div>
    <?php else: ?>

    <?php foreach ($pendingRequests as $r): ?>
    <div class="card" style="margin-bottom:20px;">
      <div class="card-header" style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;">
        <div>
          <div style="font-size:16px;font-weight:700;"><?= htmlspecialchars($r['title']) ?></div>
          <div style="font-size:12px;color:var(--text-muted);margin-top:3px;">
            <?= htmlspecialchars($r['org_name']) ?>
            <?php if ($r['org_acronym']): ?>(<?= htmlspecialchars($r['org_acronym']) ?>)<?php endif; ?>
            &bull; <?= htmlspecialchars($r['dept_name']) ?>
          </div>
        </div>
        <div style="display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap;">
          <?= eligibilityBadge($r) ?>
          <!-- Flag reason chip -->
          <?php if ($r['flag_reason']): ?>
          <span style="background:#fef9c3;color:#92400e;font-size:11px;font-weight:600;padding:4px 10px;border-radius:20px;max-width:260px;text-align:left;">
            <i class="bi bi-flag-fill"></i> <?= htmlspecialchars($r['flag_reason']) ?>
          </span>
          <?php endif; ?>
        </div>
      </div>

      <div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px;margin-bottom:16px;">
          <div>
            <div class="detail-label">Event Date</div>
            <div class="detail-val"><?= (new DateTime($r['event_date']))->format('M d, Y g:i A') ?></div>
          </div>
          <div>
            <div class="detail-label">Location</div>
            <div class="detail-val"><?= htmlspecialchars($r['location'] ?? '—') ?></div>
          </div>
          <div>
            <div class="detail-label">Max Attendees</div>
            <div class="detail-val"><?= (int)$r['max_attendees'] ?></div>
          </div>
          <div>
            <div class="detail-label">Category</div>
            <div class="detail-val"><?= htmlspecialchars($r['category'] ?? 'General') ?></div>
          </div>
          <div>
            <div class="detail-label">Submitted By (Staff)</div>
            <div class="detail-val"><?= htmlspecialchars($r['staff_name']) ?></div>
          </div>
          <div>
            <div class="detail-label">Organizer Approved By</div>
            <div class="detail-val" style="color:#16a34a;"><?= htmlspecialchars($r['organizer_name'] ?? '—') ?></div>
          </div>
          <?php if ($r['organizer_note']): ?>
          <div>
            <div class="detail-label">Organizer Note</div>
            <div class="detail-val" style="color:#1d4ed8;font-size:12px;"><?= htmlspecialchars($r['organizer_note']) ?></div>
          </div>
          <?php endif; ?>
          <div>
            <div class="detail-label">Submitted</div>
            <div class="detail-val" style="font-size:12px;"><?= date('M d, Y', strtotime($r['created_at'])) ?></div>
          </div>
        </div>

        <?php if ($r['description']): ?>
        <div style="background:var(--bg);border-radius:8px;padding:12px;font-size:13px;color:var(--text);margin-bottom:16px;line-height:1.6;">
          <?= nl2br(htmlspecialchars($r['description'])) ?>
        </div>
        <?php endif; ?>

        <div style="display:flex;gap:10px;flex-wrap:wrap;">
          <button class="btn-primary"
            onclick="openApproveModal(<?= $r['id'] ?>, '<?= htmlspecialchars(addslashes($r['title'])) ?>')">
            <i class="bi bi-check-lg"></i> Approve &amp; Create Event
          </button>
          <button class="btn-outline" style="color:#dc2626;border-color:#dc2626;"
            onclick="openRejectModal(<?= $r['id'] ?>, '<?= htmlspecialchars(addslashes($r['title'])) ?>')">
            <i class="bi bi-x-lg"></i> Reject
          </button>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- HISTORY -->
  <div id="panelHistory" style="display:none;">
    <?php if (empty($historyRequests)): ?>
    <div class="card" style="text-align:center;padding:60px 24px;">
      <i class="bi bi-archive" style="font-size:48px;color:var(--border);display:block;margin-bottom:12px;"></i>
      <div style="font-size:15px;font-weight:600;color:var(--text-muted);">No history yet</div>
    </div>
    <?php else: ?>
    <div class="card">
      <table class="data-table">
        <thead>
          <tr>
            <th>Event</th>
            <th>Org / Dept</th>
            <th>Staff</th>
            <th>Organizer</th>
            <th>Outcome</th>
            <th>Note</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($historyRequests as $r): ?>
          <tr>
            <td>
              <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($r['title']) ?></div>
              <div style="font-size:11px;color:var(--text-muted);"><?= (new DateTime($r['event_date']))->format('M d, Y') ?></div>
            </td>
            <td style="font-size:12px;">
              <?= htmlspecialchars($r['org_name']) ?><br>
              <span style="color:var(--text-muted);"><?= htmlspecialchars($r['dept_code']) ?></span>
            </td>
            <td style="font-size:13px;"><?= htmlspecialchars($r['staff_name']) ?></td>
            <td style="font-size:12px;color:#16a34a;"><?= htmlspecialchars($r['organizer_name'] ?? '—') ?></td>
            <td>
              <?php if ($r['organizer_status'] === 'rejected'): ?>
              <span style="background:#fef2f2;color:#dc2626;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">Organizer Rejected</span>
              <?php elseif ($r['auto_approved']): ?>
              <span style="background:#dcfce7;color:#16a34a;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">
                <i class="bi bi-lightning-charge-fill"></i> Auto-Approved
              </span>
              <?php elseif ($r['admin_status'] === 'approved'): ?>
              <span style="background:#dcfce7;color:#16a34a;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">Admin Approved</span>
              <?php elseif ($r['admin_status'] === 'rejected'): ?>
              <span style="background:#fef2f2;color:#dc2626;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">Admin Rejected</span>
              <?php else: ?>
              <span style="background:#f3f4f6;color:#6b7280;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">Pending</span>
              <?php endif; ?>
              <?php if ($r['live_event_id']): ?>
              <br><a href="event_management.php" style="font-size:11px;color:#16a34a;"><i class="bi bi-box-arrow-up-right"></i> View Live</a>
              <?php endif; ?>
            </td>
            <td style="font-size:12px;color:var(--text-muted);max-width:200px;">
              <?= htmlspecialchars($r['admin_note'] ?? $r['flag_reason'] ?? $r['organizer_note'] ?? '—') ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

</main>
</div>

<!-- APPROVE MODAL -->
<div class="modal-overlay" id="approveModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:500px;width:92%;position:relative;">
    <button onclick="closeModals()" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:4px;"><i class="bi bi-check-circle" style="color:#16a34a;"></i> Final Approval</h3>
    <p style="font-size:13px;color:var(--text-muted);margin-bottom:8px;">
      Approving will create a live event and auto-assign the requesting staff member.
    </p>
    <p id="approveEventName" style="font-size:14px;font-weight:700;margin-bottom:16px;"></p>
    <form method="POST" action="actions/admin_review_request.php">
      <input type="hidden" name="request_id" id="approveRequestId">
      <input type="hidden" name="decision" value="approve">
      <div style="margin-bottom:16px;">
        <label style="font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px;">Note (optional)</label>
        <textarea name="note" rows="3" placeholder="Add an optional note..."
          style="width:100%;border:1px solid var(--border);border-radius:8px;padding:9px 12px;font-size:13px;resize:vertical;font-family:inherit;"></textarea>
      </div>
      <button type="submit" class="btn-primary" style="width:100%;justify-content:center;">
        <i class="bi bi-check-lg"></i> Approve &amp; Create Live Event
      </button>
    </form>
  </div>
</div>

<!-- REJECT MODAL -->
<div class="modal-overlay" id="rejectModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:500px;width:92%;position:relative;">
    <button onclick="closeModals()" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:4px;"><i class="bi bi-x-circle" style="color:#dc2626;"></i> Reject Request</h3>
    <p id="rejectEventName" style="font-size:14px;font-weight:700;margin-bottom:16px;"></p>
    <form method="POST" action="actions/admin_review_request.php">
      <input type="hidden" name="request_id" id="rejectRequestId">
      <input type="hidden" name="decision" value="reject">
      <div style="margin-bottom:16px;">
        <label style="font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px;">Rejection Reason <span style="color:#dc2626;">*</span></label>
        <textarea name="note" rows="4" required placeholder="Explain why this event is being rejected..."
          style="width:100%;border:1px solid var(--border);border-radius:8px;padding:9px 12px;font-size:13px;resize:vertical;font-family:inherit;"></textarea>
      </div>
      <button type="submit" class="btn-primary" style="width:100%;justify-content:center;background:#dc2626;">
        <i class="bi bi-x-lg"></i> Confirm Rejection
      </button>
    </form>
  </div>
</div>

<style>
.modal-overlay { position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:500;display:none;align-items:center;justify-content:center; }
.modal-overlay.active { display:flex; }
.alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px; }
.alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
.alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
.tab-btn { background:none;border:none;padding:10px 20px;font-size:13px;font-weight:600;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;transition:.15s; }
.tab-btn.active { color:var(--red);border-bottom-color:var(--red); }
.detail-label { font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:2px;display:block; }
.detail-val   { font-size:13px;font-weight:500; }
.elig-badge { font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;display:inline-block; }
.elig-badge.open     { background:#dcfce7;color:#16a34a; }
.elig-badge.dept     { background:#dbeafe;color:#1d4ed8; }
.elig-badge.course   { background:#dbeafe;color:#1d4ed8; }
.elig-badge.specific { background:#ede9fe;color:#6d28d9; }
</style>

<script>
function switchTab(tab) {
  document.getElementById('panelPending').style.display = tab === 'pending' ? '' : 'none';
  document.getElementById('panelHistory').style.display = tab === 'history' ? '' : 'none';
  document.getElementById('tabPending').classList.toggle('active', tab === 'pending');
  document.getElementById('tabHistory').classList.toggle('active', tab === 'history');
}
function openApproveModal(id, title) {
  document.getElementById('approveRequestId').value = id;
  document.getElementById('approveEventName').textContent = title;
  document.getElementById('approveModal').classList.add('active');
}
function openRejectModal(id, title) {
  document.getElementById('rejectRequestId').value = id;
  document.getElementById('rejectEventName').textContent = title;
  document.getElementById('rejectModal').classList.add('active');
}
function closeModals() {
  document.querySelectorAll('.modal-overlay').forEach(m => m.classList.remove('active'));
}
</script>

</body>
</html>
