<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('admin');

$active_page = 'audit';

$tab    = $_GET['tab']    ?? 'all';
$search = trim($_GET['q'] ?? '');
$limit  = 100;

// ── Fetch audit logs ──────────────────────────────────────────
$where  = [];
$params = [];
if ($tab === 'user')  { $where[] = "action LIKE 'user.%'"; }
if ($tab === 'event') { $where[] = "action LIKE 'event.%'"; }
if ($search) {
    $where[]  = "(actor_name LIKE ? OR action LIKE ? OR target_label LIKE ? OR detail LIKE ?)";
    $like = "%$search%";
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
}
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$logs_stmt = $pdo->prepare("SELECT * FROM audit_logs $whereSQL ORDER BY created_at DESC LIMIT $limit");
$logs_stmt->execute($params);
$logs = $logs_stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Fetch login history ───────────────────────────────────────
$login_where  = [];
$login_params = [];
if ($search) {
    $login_where[]  = "(u.full_name LIKE ? OR lh.ip_address LIKE ?)";
    $login_params[] = "%$search%"; $login_params[] = "%$search%";
}
$lwhereSQL = $login_where ? 'WHERE ' . implode(' AND ', $login_where) : '';
$login_stmt = $pdo->prepare("
    SELECT lh.*, u.full_name, u.email,
           DATE_FORMAT(lh.logged_at, '%M %d, %Y %h:%i %p') AS logged_at_fmt
    FROM login_history lh
    JOIN users u ON lh.user_id = u.id
    $lwhereSQL
    ORDER BY lh.logged_at DESC
    LIMIT $limit
");
$login_stmt->execute($login_params);
$logins = $login_stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Counts ────────────────────────────────────────────────────
$cnt_all   = $pdo->query("SELECT COUNT(*) FROM audit_logs")->fetchColumn();
$cnt_user  = $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'user.%'")->fetchColumn();
$cnt_event = $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'event.%'")->fetchColumn();
$cnt_login = $pdo->query("SELECT COUNT(*) FROM login_history")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Audit Log – CampusConnect Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
  <style>
    .tab-row{display:flex;gap:6px;margin-bottom:20px;border-bottom:2px solid var(--border);padding-bottom:0;}
    .tab-btn{padding:9px 18px;border:none;background:none;font-size:13px;font-weight:500;color:var(--text-secondary);cursor:pointer;border-bottom:3px solid transparent;margin-bottom:-2px;font-family:inherit;text-decoration:none;display:inline-block;}
    .tab-btn:hover{color:var(--text-primary);}
    .tab-btn.active{color:var(--red);border-bottom-color:var(--red);font-weight:600;}

    .search-bar{display:flex;align-items:center;gap:10px;margin-bottom:16px;}
    .search-bar input{flex:1;padding:9px 14px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;outline:none;font-family:inherit;}
    .search-bar input:focus{border-color:var(--red);}

    .stat-row{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px;}
    .stat-card{flex:1;min-width:110px;background:#fff;border:1.5px solid var(--border);border-radius:12px;padding:14px 16px;text-align:center;}
    .stat-num{font-size:22px;font-weight:700;color:var(--text-primary);}
    .stat-lbl{font-size:11px;color:var(--text-muted);margin-top:2px;}

    .log-table{width:100%;border-collapse:collapse;}
    .log-table th{padding:10px 14px;text-align:left;background:var(--bg-page);font-size:11px;font-weight:700;color:var(--text-secondary);text-transform:uppercase;letter-spacing:.04em;border-bottom:1px solid var(--border);}
    .log-table td{padding:10px 14px;font-size:12px;border-bottom:1px solid var(--border);vertical-align:middle;}
    .log-table tr:hover td{background:#fafbfc;}

    .badge-action{padding:3px 10px;border-radius:20px;font-size:10px;font-weight:700;letter-spacing:.02em;}
    .ba-user   {background:#dbeafe;color:#1d4ed8;}
    .ba-event  {background:#ede9fe;color:#6d28d9;}
    .ba-system {background:#f3f4f6;color:#6b7280;}
    .ba-login  {background:#dcfce7;color:#15803d;}
    .ba-failed {background:#fee2e2;color:#b91c1c;}

    .actor-cell{display:flex;align-items:center;gap:8px;}
    .actor-avatar{width:28px;height:28px;border-radius:50%;background:var(--red);color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}

    .alert-success{background:#dcfce7;color:#15803d;border:1px solid #bbf7d0;border-radius:8px;padding:10px 14px;margin-bottom:14px;font-size:13px;}
    .empty-state{text-align:center;padding:60px 20px;color:var(--text-muted);}
    .empty-state i{font-size:40px;display:block;margin-bottom:12px;}
  </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>
<div class="main">

  <div class="page-header">
    <div>
      <div class="page-title">Audit Log</div>
      <div class="page-sub">Full activity trail — events created/deleted, user changes, and login history</div>
    </div>
  </div>

  <!-- Stat cards -->
  <div class="stat-row">
    <div class="stat-card">
      <div class="stat-num"><?= number_format($cnt_all) ?></div>
      <div class="stat-lbl">Total Actions</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= number_format($cnt_event) ?></div>
      <div class="stat-lbl">Event Actions</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= number_format($cnt_user) ?></div>
      <div class="stat-lbl">User Actions</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= number_format($cnt_login) ?></div>
      <div class="stat-lbl">Login Records</div>
    </div>
  </div>

  <!-- Tabs -->
  <div class="tab-row">
    <a href="audit_log.php"             class="tab-btn <?= $tab==='all'   ?'active':'' ?>">All Actions</a>
    <a href="audit_log.php?tab=event"   class="tab-btn <?= $tab==='event' ?'active':'' ?>">📅 Event Actions</a>
    <a href="audit_log.php?tab=user"    class="tab-btn <?= $tab==='user'  ?'active':'' ?>">👤 User Actions</a>
    <a href="audit_log.php?tab=login"   class="tab-btn <?= $tab==='login' ?'active':'' ?>">🔑 Login History</a>
  </div>

  <!-- Search -->
  <form method="GET" class="search-bar">
    <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
    <i class="bi bi-search" style="color:var(--text-muted);font-size:15px;"></i>
    <input type="text" name="q" placeholder="Search by actor, action, or target…" value="<?= htmlspecialchars($search) ?>">
    <button type="submit" style="padding:9px 16px;background:var(--red);color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;">Search</button>
    <?php if ($search): ?><a href="audit_log.php?tab=<?= htmlspecialchars($tab) ?>" style="font-size:12px;color:var(--text-muted);text-decoration:none;">✕ Clear</a><?php endif; ?>
  </form>

  <?php if ($tab === 'login'): ?>
  <!-- ══ LOGIN HISTORY TABLE ══ -->
  <div class="card">
    <div class="card-header">
      <h4>Login History <span style="font-weight:400;color:var(--text-muted);font-size:13px;">(<?= count($logins) ?> of <?= $cnt_login ?>)</span></h4>
    </div>
    <?php if (empty($logins)): ?>
    <div class="empty-state"><i class="bi bi-shield-lock"></i><p>No login records found.</p></div>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="log-table">
      <thead>
        <tr><th>User</th><th>Date &amp; Time</th><th>Result</th><th>IP Address</th></tr>
      </thead>
      <tbody>
        <?php foreach ($logins as $row): ?>
        <tr>
          <td>
            <div class="actor-cell">
              <div class="actor-avatar"><?= strtoupper(substr($row['full_name']??'?',0,1)) ?></div>
              <div>
                <div style="font-size:12px;font-weight:600;"><?= htmlspecialchars($row['full_name']??'') ?></div>
                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($row['email']??'') ?></div>
              </div>
            </div>
          </td>
          <td style="color:var(--text-muted);"><?= htmlspecialchars($row['logged_at_fmt']??'') ?></td>
          <td>
            <?php if ($row['status']==='success'): ?>
              <span class="badge-action ba-login">✓ Success</span>
            <?php else: ?>
              <span class="badge-action ba-failed">✗ Failed</span>
            <?php endif; ?>
          </td>
          <td style="color:var(--text-muted);font-family:monospace;font-size:11px;"><?= htmlspecialchars($row['ip_address']??'—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>

  <?php else: ?>
  <!-- ══ AUDIT LOG TABLE ══ -->
  <div class="card">
    <div class="card-header">
      <h4>
        <?= $tab==='event' ? 'Event Actions' : ($tab==='user' ? 'User Actions' : 'All Actions') ?>
        <span style="font-weight:400;color:var(--text-muted);font-size:13px;">(<?= count($logs) ?> of <?= $cnt_all ?>)</span>
      </h4>
    </div>
    <?php if (empty($logs)): ?>
    <div class="empty-state"><i class="bi bi-journal-text"></i><p>No audit records found.</p></div>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="log-table">
      <thead>
        <tr><th>Who</th><th>Action</th><th>Target</th><th>Detail</th><th>IP</th><th>When</th></tr>
      </thead>
      <tbody>
        <?php foreach ($logs as $row):
          $actionType = explode('.', $row['action'])[0] ?? 'system';
          $badgeClass = match($actionType) {
            'user'   => 'ba-user',
            'event'  => 'ba-event',
            'system' => 'ba-system',
            default  => 'ba-system'
          };
        ?>
        <tr>
          <td>
            <div class="actor-cell">
              <div class="actor-avatar" style="<?= !$row['actor_name']?'background:#9ca3af':'' ?>">
                <?= $row['actor_name'] ? strtoupper(substr($row['actor_name'],0,1)) : 'S' ?>
              </div>
              <span style="font-size:12px;font-weight:500;"><?= htmlspecialchars($row['actor_name']??'System') ?></span>
            </div>
          </td>
          <td><span class="badge-action <?= $badgeClass ?>"><?= htmlspecialchars($row['action']) ?></span></td>
          <td style="font-size:12px;">
            <?php if ($row['target_type']): ?>
            <span style="color:var(--text-muted);font-size:10px;"><?= htmlspecialchars($row['target_type']) ?>#<?= $row['target_id'] ?> &nbsp;</span>
            <?php endif; ?>
            <?php if ($row['target_label']): ?>
            <span style="font-weight:500;"><?= htmlspecialchars($row['target_label']) ?></span>
            <?php endif; ?>
          </td>
          <td style="font-size:11px;color:var(--text-muted);max-width:220px;word-break:break-word;"><?= htmlspecialchars($row['detail']??'') ?></td>
          <td style="font-family:monospace;font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($row['ip_address']??'—') ?></td>
          <td style="font-size:11px;color:var(--text-muted);white-space:nowrap;"><?= date('M j, Y H:i', strtotime($row['created_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</div><!-- /main -->
</div><!-- /layout -->
</body>
</html>
