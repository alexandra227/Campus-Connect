<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('officer');

$officer_id    = (int)$_SESSION['user_id'];
$active_page = 'my_requests';
$page_title  = 'My Event Requests';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Fetch all requests submitted by this staff member
try {
    $stmt = $pdo->prepare("
        SELECT er.*,
               o.name  AS org_name,
               o.acronym AS org_acronym,
               d.name  AS dept_name,
               ou.full_name AS organizer_name,
               e.title AS live_event_title
        FROM event_requests er
        LEFT JOIN organizations o ON er.org_id = o.id
        LEFT JOIN departments   d ON er.department_id = d.id
        LEFT JOIN users        ou ON er.organizer_id = ou.id
        LEFT JOIN events        e ON er.converted_event_id = e.id
        WHERE er.officer_id = ?
        ORDER BY er.created_at DESC
    ");
    $stmt->execute([$officer_id]);
    $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $requests = [];
}

function statusBadge($status, $type = 'organizer') {
    $colors = [
        'pending'  => ['#6b7280','#f3f4f6','Pending'],
        'approved' => ['#16a34a','#dcfce7','Approved'],
        'rejected' => ['#dc2626','#fef2f2','Rejected'],
    ];
    [$color,$bg,$label] = $colors[$status] ?? ['#6b7280','#f3f4f6','Unknown'];
    return "<span style=\"background:$bg;color:$color;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;\">$label</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $page_title ?> – CampusConnect</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/officer.css">
</head>
<body>

<?php include 'header.php'; ?>

<div class="layout">
<?php include 'sidebar.php'; ?>

<main class="main">

  <?php if ($flash): ?>
  <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
    <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <div class="page-title">My Event Requests</div>
      <div class="page-sub">Track the status of your submitted event proposals</div>
    </div>
    <button class="btn-primary" onclick="openRequestModal()">
      <i class="bi bi-calendar-plus"></i> New Request
    </button>
  </div>

  <?php if (empty($requests)): ?>
  <div class="card" style="text-align:center;padding:60px 24px;">
    <i class="bi bi-calendar-x" style="font-size:48px;color:var(--border);display:block;margin-bottom:12px;"></i>
    <div style="font-size:15px;font-weight:600;color:var(--text-muted);">No event requests yet</div>
    <p style="font-size:13px;color:var(--text-muted);margin-top:6px;">
      Submit your first event proposal using the button above.
    </p>
  </div>

  <?php else: ?>
  <div class="card">
    <table class="data-table">
      <thead>
        <tr>
          <th>Event</th>
          <th>Organization</th>
          <th>Date Submitted</th>
          <th>Event Date</th>
          <th>Organizer Review</th>
          <th>Admin Review</th>
          <th>Result</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($requests as $r): ?>
        <tr>
          <td>
            <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($r['title']) ?></div>
            <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($r['location'] ?? '—') ?></div>
          </td>
          <td style="font-size:13px;">
            <?= htmlspecialchars($r['org_name']) ?>
            <?php if ($r['org_acronym']): ?>
            <span style="color:var(--text-muted);">(<?= htmlspecialchars($r['org_acronym']) ?>)</span>
            <?php endif; ?>
          </td>
          <td style="font-size:12px;color:var(--text-muted);">
            <?= (new DateTime($r['created_at']))->format('M d, Y') ?>
          </td>
          <td style="font-size:12px;">
            <?= (new DateTime($r['event_date']))->format('M d, Y g:i A') ?>
          </td>
          <td>
            <?= statusBadge($r['organizer_status']) ?>
            <?php if ($r['organizer_status'] === 'rejected' && $r['organizer_note']): ?>
            <div style="font-size:11px;color:#dc2626;margin-top:4px;padding:4px 8px;background:#fef2f2;border-radius:6px;max-width:200px;">
              <strong>Note:</strong> <?= htmlspecialchars($r['organizer_note']) ?>
            </div>
            <?php elseif ($r['organizer_status'] === 'approved' && $r['organizer_name']): ?>
            <div style="font-size:11px;color:var(--text-muted);margin-top:3px;">by <?= htmlspecialchars($r['organizer_name']) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($r['organizer_status'] !== 'approved'): ?>
            <span style="font-size:12px;color:var(--text-muted);">Awaiting organizer</span>
            <?php else: ?>
            <?= statusBadge($r['admin_status'], 'admin') ?>
            <?php if ($r['admin_status'] === 'rejected' && $r['admin_note']): ?>
            <div style="font-size:11px;color:#dc2626;margin-top:4px;padding:4px 8px;background:#fef2f2;border-radius:6px;max-width:200px;">
              <strong>Note:</strong> <?= htmlspecialchars($r['admin_note']) ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
          </td>
          <td>
            <?php
              $os = $r['organizer_status'];
              $as = $r['admin_status'];
              if ($os === 'rejected'): ?>
              <span style="color:#dc2626;font-size:12px;font-weight:500;"><i class="bi bi-x-circle"></i> Rejected by Organizer</span>
              <form method="POST" action="actions/submit_event_request.php" style="display:inline;margin-left:6px;" title="Resubmit as new request">
                <input type="hidden" name="resubmit_title" value="<?= htmlspecialchars($r['title']) ?>">
              </form>
            <?php elseif ($os === 'approved' && $as === 'rejected'): ?>
              <span style="color:#dc2626;font-size:12px;font-weight:500;"><i class="bi bi-x-circle"></i> Rejected by Admin</span>
            <?php elseif ($os === 'approved' && $as === 'approved' && $r['converted_event_id']): ?>
              <a href="../event_detail.php?id=<?= $r['converted_event_id'] ?>"
                 style="font-size:12px;color:#16a34a;font-weight:600;text-decoration:none;">
                <i class="bi bi-check-circle-fill"></i> Live — View Event
              </a>
            <?php elseif ($os === 'approved' && $as === 'pending'): ?>
              <span style="color:#d97706;font-size:12px;font-weight:500;"><i class="bi bi-clock-history"></i> Pending Admin</span>
            <?php else: ?>
              <div style="display:flex;flex-direction:column;gap:4px;">
                <span style="color:#6b7280;font-size:12px;"><i class="bi bi-hourglass-split"></i> Pending Organizer</span>
                <form method="POST" action="actions/withdraw_event_request.php"
                  onsubmit="return confirm('Withdraw this request? This cannot be undone.')">
                  <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                  <button type="submit" class="btn-outline btn-sm">
                    <i class="bi bi-trash3"></i> Withdraw
                  </button>
                </form>
              </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

</main>
</div>

<style>
.alert { padding:12px 16px;border-radius:8px;font-size:13px;display:flex;align-items:center;gap:8px;margin-bottom:20px; }
.alert-success { background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46; }
.alert-error   { background:#fef2f2;border:1px solid #fca5a5;color:#991b1b; }
</style>

<?php include 'request_event_modal.php'; ?>

</body>
</html>
