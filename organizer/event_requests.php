<?php
/**
 * officer/event_requests.php (v5)
 *
 * Shows pending officer event requests for the organizer's department.
 * Displays auto-approve eligibility preview so the organizer knows
 * before approving whether it will go straight to live or to admin.
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];
$active_page  = 'event_requests';

// Fetch organizer's department_id
try {
    $os = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $os->execute([$organizer_id]);
    $orgRow  = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id = (int)($orgRow['department_id'] ?? 0);
} catch (PDOException $e) { $dept_id = 0; }

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if (!$dept_id) {
    $pendingRequests = [];
    $historyRequests = [];
    $noDepWarning    = true;
} else {
    $noDepWarning = false;

    // Pending requests for this department
    try {
        $stmtPending = $pdo->prepare("
            SELECT er.*,
                   o.name  AS org_name, o.acronym AS org_acronym,
                   o.auto_approve_max_attendees, o.auto_approve_days_advance,
                   o.auto_approve_open_only, o.trust_level,
                   su.full_name AS officer_name,
                   d.name  AS dept_name,
                   cd.code AS allowed_dept_code, cd.name AS allowed_dept_name,
                   c.code  AS allowed_course_code,
                   (SELECT COUNT(*) FROM event_request_course_eligibility rce WHERE rce.request_id = er.id) AS course_count
            FROM event_requests er
            JOIN organizations o ON er.org_id      = o.id
            JOIN users        su ON er.officer_id     = su.id
            JOIN departments   d ON er.department_id = d.id
            LEFT JOIN departments cd ON er.allowed_department_id = cd.id
            LEFT JOIN courses      c ON er.allowed_course_id     = c.id
            WHERE er.department_id = ? AND er.organizer_status = 'pending'
            ORDER BY er.created_at ASC
        ");
        $stmtPending->execute([$dept_id]);
        $pendingRequests = $stmtPending->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $pendingRequests = []; }

    // History
    try {
        $stmtHistory = $pdo->prepare("
            SELECT er.*,
                   o.name  AS org_name,
                   su.full_name AS officer_name,
                   d.name  AS dept_name,
                   e.id    AS live_event_id,
                   e.title AS live_event_title
            FROM event_requests er
            JOIN organizations o ON er.org_id       = o.id
            JOIN users        su ON er.officer_id      = su.id
            JOIN departments   d ON er.department_id = d.id
            LEFT JOIN events   e ON er.converted_event_id = e.id
            WHERE er.department_id = ? AND er.organizer_status != 'pending'
            ORDER BY er.organizer_reviewed_at DESC
            LIMIT 60
        ");
        $stmtHistory->execute([$dept_id]);
        $historyRequests = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $historyRequests = []; }
}

function eligibilityLabel($r) {
    $type       = $r['eligibility_type'] ?? 'open';
    $deptCode   = htmlspecialchars($r['allowed_dept_code']   ?? '');
    $courseCode = htmlspecialchars($r['allowed_course_code'] ?? '');
    // allowed_year_level is now stored as a plain string (e.g. "1st Year")
    $year       = htmlspecialchars($r['allowed_year_level']  ?? '');
    $yearSuffix = $year ? " · {$year}" : '';

    switch ($type) {
        case 'open':
            return '🌐 Open to All Students';

        case 'department':
            if ($deptCode) {
                return "🏛️ All courses in {$deptCode}{$yearSuffix}";
            }
            return "🏛️ Specific Dept (all courses){$yearSuffix}";

        case 'dept_course':
            // Use junction table count if available
            $courseCount = (int)($r['course_count'] ?? 0);
            if ($courseCount > 1) {
                $label = $courseCode ? "{$courseCode} +".($courseCount - 1)." more" : "{$courseCount} courses";
                $out   = $deptCode ? "🎯 {$deptCode}: {$label}" : "🎯 {$label}";
            } elseif ($courseCode) {
                $out = $deptCode ? "🎯 {$deptCode} — {$courseCode}" : "🎯 Course: {$courseCode}";
            } else {
                $out = $deptCode ? "🎯 {$deptCode} — specific course" : '🎯 Specific Course';
            }
            return $out . $yearSuffix;

        case 'course':
            return $courseCode ? "🎯 Course: {$courseCode}{$yearSuffix}" : "🎯 Specific Course{$yearSuffix}";

        case 'specific':
            return $courseCode ? "🎯 {$courseCode} {$year}" : '🎯 Specific';

        default:
            return '🌐 Open to All';
    }
}

/**
 * Preview auto-approve status for display purposes.
 * Mirrors the logic in evaluate_auto_approve() without a DB call.
 */
function preview_auto_approve($req) {
    // Rule 0: cross-department or university-wide → always admin
    $elig           = $req['eligibility_type'] ?? 'open';
    $orgDeptId      = (int)($req['department_id']         ?? 0);
    $allowedDeptId  = (int)($req['allowed_department_id'] ?? 0);

    if ($elig === 'open') {
        return ['pass' => false, 'reason' => 'Open to all students (university-wide) — organizer reviews, then goes to admin for final approval.'];
    }
    if (in_array($elig, ['department', 'dept_course']) && $allowedDeptId && $allowedDeptId !== $orgDeptId) {
        return ['pass' => false, 'reason' => 'Targets a different department — organizer reviews, then goes to admin for final approval.'];
    }

    if (($req['trust_level'] ?? '') === 'restricted') {
        return ['pass' => false, 'reason' => 'Org is restricted — goes to admin.'];
    }
    $maxAllowed = (int)($req['auto_approve_max_attendees'] ?? 300);
    if ((int)$req['max_attendees'] > $maxAllowed) {
        return ['pass' => false, 'reason' => "{$req['max_attendees']} attendees (limit {$maxAllowed}) — goes to admin."];
    }
    $daysRequired = (int)($req['auto_approve_days_advance'] ?? 3);
    $daysUntil    = (strtotime($req['event_date']) - time()) / 86400;
    if ($daysUntil < $daysRequired) {
        return ['pass' => false, 'reason' => 'Event too soon — goes to admin.'];
    }
    if ((int)($req['auto_approve_open_only'] ?? 0) && $elig !== 'open') {
        return ['pass' => false, 'reason' => 'Restricted eligibility — goes to admin.'];
    }
    return ['pass' => true, 'reason' => 'Will go live immediately on your approval — no admin step needed.'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Event Requests – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/organizer.css?v=<?= time() ?>">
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
      <div class="page-title">Event Requests</div>
      <div class="page-sub">Review event proposals from officer in your department</div>
    </div>
  </div>

  <?php if ($noDepWarning): ?>
  <div class="card" style="text-align:center;padding:60px 24px;">
    <i class="bi bi-exclamation-triangle" style="font-size:48px;color:#d97706;display:block;margin-bottom:12px;"></i>
    <div style="font-size:15px;font-weight:600;color:var(--text-muted);">No Department Linked</div>
    <p style="font-size:13px;color:var(--text-muted);margin-top:6px;">
      Your organizer account is not linked to a department. Contact admin to assign you to a department.
    </p>
  </div>
  <?php else: ?>

  <!-- Auto-approve info banner -->
  <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:12px 16px;margin-bottom:20px;font-size:13px;color:#1e40af;display:flex;align-items:flex-start;gap:10px;">
    <i class="bi bi-lightning-charge-fill" style="font-size:18px;margin-top:1px;"></i>
    <div>
      <strong>Smart Approval Routing is active.</strong>
      Events scoped to <strong>your own department</strong> that meet size and timing thresholds go <strong>live immediately</strong> when you approve — no admin step needed.
      Events open to <strong>other departments or university-wide</strong> require your review first, then are <strong>automatically forwarded to admin</strong> for final approval.
      Each card below shows a preview of which path applies.
    </div>
  </div>

  <!-- Tabs -->
  <div style="display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:24px;">
    <button class="tab-btn active" id="tabPending" onclick="switchTab('pending')">
      <i class="bi bi-hourglass-split"></i> Pending
      <?php if (count($pendingRequests) > 0): ?>
      <span style="background:#dc2626;color:#fff;font-size:10px;padding:1px 7px;border-radius:20px;margin-left:4px;"><?= count($pendingRequests) ?></span>
      <?php endif; ?>
    </button>
    <button class="tab-btn" id="tabHistory" onclick="switchTab('history')">
      <i class="bi bi-clock-history"></i> Review History
    </button>
  </div>

  <!-- PENDING TAB -->
  <div id="panelPending">
    <?php if (empty($pendingRequests)): ?>
    <div class="card" style="text-align:center;padding:60px 24px;">
      <i class="bi bi-inbox" style="font-size:48px;color:var(--border);display:block;margin-bottom:12px;"></i>
      <div style="font-size:15px;font-weight:600;color:var(--text-muted);">All clear! No pending requests.</div>
      <p style="font-size:13px;color:var(--text-muted);margin-top:6px;">officer haven't submitted any new event proposals.</p>
    </div>
    <?php else: ?>

    <?php foreach ($pendingRequests as $r):
      $preview = preview_auto_approve($r);
      $daysUntil = max(0, round((strtotime($r['event_date']) - time()) / 86400));
    ?>
    <div class="card" style="margin-bottom:18px;">
      <div class="card-header" style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;">
        <div>
          <div style="font-size:15px;font-weight:700;"><?= htmlspecialchars($r['title']) ?></div>
          <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">
            <?= htmlspecialchars($r['org_name']) ?>
            <?php if ($r['org_acronym']): ?>(<?= htmlspecialchars($r['org_acronym']) ?>)<?php endif; ?>
            &bull; Submitted by <strong><?= htmlspecialchars($r['officer_name']) ?></strong>
            &bull; <?= date('M d, Y', strtotime($r['created_at'])) ?>
          </div>
        </div>
        <!-- Auto-approve preview badge -->
        <?php if ($preview['pass']): ?>
        <span style="background:#dcfce7;color:#16a34a;font-size:11px;font-weight:600;padding:4px 12px;border-radius:20px;white-space:nowrap;">
          <i class="bi bi-lightning-charge-fill"></i> Auto-approve eligible
        </span>
        <?php else: ?>
        <span style="background:#fef9c3;color:#92400e;font-size:11px;font-weight:600;padding:4px 12px;border-radius:20px;white-space:nowrap;">
          <i class="bi bi-arrow-up-right-circle"></i> Will go to admin
        </span>
        <?php endif; ?>
      </div>

      <div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-bottom:14px;">
          <div>
            <div class="detail-label">Event Date</div>
            <div class="detail-val"><?= (new DateTime($r['event_date']))->format('M d, Y g:i A') ?></div>
            <div style="font-size:10px;color:var(--text-muted);"><?= $daysUntil ?> day<?= $daysUntil !== 1 ? 's' : '' ?> away</div>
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
            <div class="detail-label">Eligibility</div>
            <div class="detail-val" style="font-size:12px;"><?= eligibilityLabel($r) ?></div>
            <?php
            // Show all course codes from junction table for dept_course events
            if ($r['eligibility_type'] === 'dept_course' && (int)($r['course_count'] ?? 0) > 0) {
                try {
                    $cs2 = $pdo->prepare(
                        "SELECT c.code FROM event_request_course_eligibility rce
                         JOIN courses c ON rce.course_id = c.id
                         WHERE rce.request_id = ? ORDER BY c.code ASC"
                    );
                    $cs2->execute([$r['id']]);
                    $codes = $cs2->fetchAll(PDO::FETCH_COLUMN);
                    if (count($codes) > 1) {
                        echo '<div style="font-size:10px;color:var(--text-muted);margin-top:2px;">'
                           . htmlspecialchars(implode(', ', $codes)) . '</div>';
                    }
                } catch (PDOException $e) { /* non-fatal */ }
            }
            ?>
          </div>
        </div>

        <?php if ($r['description']): ?>
        <div style="background:var(--bg);border-radius:8px;padding:10px 14px;font-size:13px;color:var(--text);line-height:1.6;margin-bottom:14px;">
          <?= nl2br(htmlspecialchars(mb_strimwidth($r['description'], 0, 300, '…'))) ?>
        </div>
        <?php endif; ?>

        <!-- Auto-approve explanation -->
        <div style="background:<?= $preview['pass'] ? '#f0fdf4' : '#fffbeb' ?>;border:1px solid <?= $preview['pass'] ? '#bbf7d0' : '#fde68a' ?>;border-radius:8px;padding:8px 14px;font-size:12px;color:<?= $preview['pass'] ? '#166534' : '#92400e' ?>;margin-bottom:14px;">
          <i class="bi bi-<?= $preview['pass'] ? 'lightning-charge-fill' : 'info-circle' ?>"></i>
          <?= htmlspecialchars($preview['reason']) ?>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button class="btn-primary btn-sm"
            onclick="openApproveModal(<?= $r['id'] ?>, '<?= htmlspecialchars(addslashes($r['title'])) ?>', <?= $preview['pass'] ? 'true' : 'false' ?>)">
            <i class="bi bi-check-lg"></i> Approve
          </button>
          <button class="btn-outline btn-sm" style="color:#dc2626;border-color:#dc2626;"
            onclick="openRejectModal(<?= $r['id'] ?>, '<?= htmlspecialchars(addslashes($r['title'])) ?>')">
            <i class="bi bi-x-lg"></i> Reject
          </button>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- HISTORY TAB -->
  <div id="panelHistory" style="display:none;">
    <?php if (empty($historyRequests)): ?>
    <div class="card" style="text-align:center;padding:60px 24px;">
      <i class="bi bi-archive" style="font-size:48px;color:var(--border);display:block;margin-bottom:12px;"></i>
      <div style="font-size:15px;font-weight:600;color:var(--text-muted);">No reviewed requests yet</div>
    </div>
    <?php else: ?>
    <div class="card">
      <table class="data-table">
        <thead>
          <tr>
            <th>Event</th>
            <th>Submitted By</th>
            <th>Event Date</th>
            <th>Your Decision</th>
            <th>Outcome</th>
            <th>Note</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($historyRequests as $r): ?>
          <tr>
            <td>
              <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($r['title']) ?></div>
              <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['org_name']) ?></div>
            </td>
            <td style="font-size:13px;"><?= htmlspecialchars($r['officer_name']) ?></td>
            <td style="font-size:12px;"><?= (new DateTime($r['event_date']))->format('M d, Y') ?></td>
            <td>
              <?php $c = $r['organizer_status'] === 'approved' ? ['#16a34a','#dcfce7','Approved'] : ['#dc2626','#fef2f2','Rejected']; ?>
              <span style="background:<?= $c[1] ?>;color:<?= $c[0] ?>;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;"><?= $c[2] ?></span>
            </td>
            <td>
              <?php if ($r['organizer_status'] === 'approved'): ?>
                <?php if ($r['auto_approved']): ?>
                <span style="background:#dcfce7;color:#16a34a;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">
                  <i class="bi bi-lightning-charge-fill"></i> Auto Live
                </span>
                <?php elseif ($r['admin_status'] === 'approved'): ?>
                <span style="background:#dcfce7;color:#16a34a;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">Admin Approved</span>
                <?php elseif ($r['admin_status'] === 'rejected'): ?>
                <span style="background:#fef2f2;color:#dc2626;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">Admin Rejected</span>
                <?php else: ?>
                <span style="background:#f3f4f6;color:#6b7280;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;">Pending Admin</span>
                <?php endif; ?>
                <?php if ($r['live_event_id']): ?>
                <a href="../event_detail.php?id=<?= $r['live_event_id'] ?>" style="font-size:11px;color:#16a34a;display:block;margin-top:3px;">
                  <i class="bi bi-box-arrow-up-right"></i> View Event
                </a>
                <?php endif; ?>
              <?php else: ?>
              <span style="color:var(--text-muted);font-size:12px;">—</span>
              <?php endif; ?>
            </td>
            <td style="font-size:12px;color:var(--text-muted);max-width:180px;">
              <?= htmlspecialchars($r['organizer_note'] ?? '—') ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php endif; ?>

</main>
</div>

<!-- APPROVE MODAL -->
<div class="modal-overlay" id="approveModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:480px;width:92%;position:relative;">
    <button onclick="closeModals()" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:4px;"><i class="bi bi-check-circle" style="color:#16a34a;"></i> Approve Request</h3>
    <p id="approveEventName" style="font-size:14px;font-weight:600;margin-bottom:8px;"></p>
    <div id="approveAutoHint" style="font-size:13px;border-radius:8px;padding:10px 14px;margin-bottom:16px;"></div>
    <form method="POST" action="actions/review_event_request.php">
      <input type="hidden" name="request_id" id="approveRequestId">
      <input type="hidden" name="decision" value="approve">
      <div style="margin-bottom:16px;">
        <label style="font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px;">Note (optional)</label>
        <textarea name="note" rows="3" placeholder="Add a note for the officer..."
          style="width:100%;border:1px solid var(--border);border-radius:8px;padding:9px 12px;font-size:13px;resize:vertical;font-family:inherit;"></textarea>
      </div>
      <button type="submit" class="btn-primary" style="width:100%;justify-content:center;">
        <i class="bi bi-check-lg"></i> Confirm Approval
      </button>
    </form>
  </div>
</div>

<!-- REJECT MODAL -->
<div class="modal-overlay" id="rejectModal">
  <div style="background:#fff;border-radius:16px;padding:32px;max-width:460px;width:92%;position:relative;">
    <button onclick="closeModals()" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted);">&times;</button>
    <h3 style="font-size:17px;font-weight:700;margin-bottom:4px;"><i class="bi bi-x-circle" style="color:#dc2626;"></i> Reject Request</h3>
    <p id="rejectEventName" style="font-size:14px;font-weight:600;margin-bottom:16px;"></p>
    <form method="POST" action="actions/review_event_request.php">
      <input type="hidden" name="request_id" id="rejectRequestId">
      <input type="hidden" name="decision" value="reject">
      <div style="margin-bottom:16px;">
        <label style="font-size:12px;font-weight:600;color:var(--text-muted);display:block;margin-bottom:5px;">Reason for Rejection <span style="color:#dc2626;">*</span></label>
        <textarea name="note" rows="4" required placeholder="Explain why this request is being rejected..."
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
.btn-sm { padding:5px 12px;font-size:12px;border-radius:6px; }
.tab-btn { background:none;border:none;padding:10px 20px;font-size:13px;font-weight:600;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;transition:.15s; }
.tab-btn.active { color:var(--red);border-bottom-color:var(--red); }
.detail-label { font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:2px;display:block; }
.detail-val   { font-size:13px;font-weight:500; }
</style>

<script>
function switchTab(tab) {
  document.getElementById('panelPending').style.display = tab === 'pending' ? '' : 'none';
  document.getElementById('panelHistory').style.display = tab === 'history' ? '' : 'none';
  document.getElementById('tabPending').classList.toggle('active', tab === 'pending');
  document.getElementById('tabHistory').classList.toggle('active', tab === 'history');
}
function openApproveModal(id, title, willAutoApprove) {
  document.getElementById('approveRequestId').value    = id;
  document.getElementById('approveEventName').textContent = title;
  const hint = document.getElementById('approveAutoHint');
  if (willAutoApprove) {
    hint.style.cssText = 'background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;';
    hint.innerHTML = '<i class="bi bi-lightning-charge-fill"></i> <strong>This event will go live immediately.</strong> No admin review needed.';
  } else {
    hint.style.cssText = 'background:#fffbeb;border:1px solid #fde68a;color:#92400e;';
    hint.innerHTML = '<i class="bi bi-arrow-up-right-circle"></i> <strong>This request will be forwarded to admin</strong> for final approval (event exceeds auto-approve threshold).';
  }
  document.getElementById('approveModal').classList.add('active');
}
function openRejectModal(id, title) {
  document.getElementById('rejectRequestId').value    = id;
  document.getElementById('rejectEventName').textContent = title;
  document.getElementById('rejectModal').classList.add('active');
}
function closeModals() {
  document.querySelectorAll('.modal-overlay').forEach(m => m.classList.remove('active'));
}
</script>

</body>
</html>
