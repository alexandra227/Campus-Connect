<?php
/**
 * Admin — Platform Analytics
 * Full platform-wide metrics with charts, per-event table, and CSV export.
 */
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('admin');

$active_page = 'analytics';

/* ══════════════════════════════════════════════════════════
   PLATFORM TOTALS
   ══════════════════════════════════════════════════════════ */
$total_students   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='student'  AND status='active'")->fetchColumn();
$total_organizers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='organizer' AND status='active'")->fetchColumn();
$total_officers   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='officer'  AND status='active'")->fetchColumn();
$total_admins_cnt = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'    AND status='active'")->fetchColumn();
$total_suspended  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status='suspended'")->fetchColumn();
$total_users_active = $total_students + $total_organizers + $total_officers + $total_admins_cnt;

$total_events     = (int)$pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
$events_pending   = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='pending'")->fetchColumn();
$events_approved  = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='approved'")->fetchColumn();
$events_ongoing   = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='ongoing'")->fetchColumn();
$events_completed = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='completed'")->fetchColumn();
$events_draft     = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='draft'")->fetchColumn();
$events_rejected  = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='rejected'")->fetchColumn();
$events_deleted   = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status='deleted'")->fetchColumn();

$total_reg      = (int)$pdo->query("SELECT COUNT(*) FROM registrations WHERE approval_status='approved'")->fetchColumn();
$total_pend_reg = (int)$pdo->query("SELECT COUNT(*) FROM registrations WHERE approval_status='pending'")->fetchColumn();
$total_att      = (int)$pdo->query("SELECT COUNT(*) FROM attendance WHERE time_in IS NOT NULL")->fetchColumn();
$total_comp     = (int)$pdo->query("SELECT COUNT(*) FROM attendance WHERE time_in IS NOT NULL AND time_out IS NOT NULL")->fetchColumn();
$total_noshow   = max(0, $total_reg - $total_att);
$total_dropoff  = max(0, $total_att - $total_comp);

$att_rate   = $total_reg  > 0 ? round($total_att  / $total_reg  * 100, 1) : 0;
$comp_rate  = $total_att  > 0 ? round($total_comp / $total_att  * 100, 1) : 0;
$drop_rate  = $total_att  > 0 ? round($total_dropoff / $total_att * 100, 1) : 0;

$active_users   = (int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM registrations WHERE approval_status='approved'")->fetchColumn();
$inactive_users = max(0, $total_users_active - $active_users);
$act_pct        = $total_users_active > 0 ? round($active_users / $total_users_active * 100) : 0;

/* ══════════════════════════════════════════════════════════
   MONTHLY TREND (last 12 months) — aligned on event months
   ══════════════════════════════════════════════════════════ */
$evMonthly = $pdo->query("
    SELECT DATE_FORMAT(created_at,'%Y-%m') AS ym,
           DATE_FORMAT(created_at,'%b %Y') AS label,
           COUNT(*) AS total
    FROM events
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY ym, label ORDER BY ym ASC
")->fetchAll(PDO::FETCH_ASSOC);

$regMonthly = $pdo->query("
    SELECT DATE_FORMAT(registered_at,'%Y-%m') AS ym, COUNT(*) AS total
    FROM registrations
    WHERE approval_status='approved' AND registered_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY ym ORDER BY ym ASC
")->fetchAll(PDO::FETCH_ASSOC);
$regMap = array_column($regMonthly, 'total', 'ym');

$attMonthly = $pdo->query("
    SELECT DATE_FORMAT(time_in,'%Y-%m') AS ym, COUNT(*) AS total
    FROM attendance
    WHERE time_in IS NOT NULL AND time_in >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY ym ORDER BY ym ASC
")->fetchAll(PDO::FETCH_ASSOC);
$attMap = array_column($attMonthly, 'total', 'ym');

$chartLabels = $chartEvMon = $chartRegMon = $chartAttMon = [];
foreach ($evMonthly as $row) {
    $chartLabels[]  = $row['label'];
    $chartEvMon[]   = (int)$row['total'];
    $chartRegMon[]  = $regMap[$row['ym']] ?? 0;
    $chartAttMon[]  = $attMap[$row['ym']] ?? 0;
}

/* ══════════════════════════════════════════════════════════
   USER SIGNUP TREND (last 12 months)
   ══════════════════════════════════════════════════════════ */
$userSignups = $pdo->query("
    SELECT DATE_FORMAT(created_at,'%b %Y') AS label,
           COUNT(*) AS total
    FROM users
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(created_at,'%Y-%m'), label
    ORDER BY DATE_FORMAT(created_at,'%Y-%m') ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* ══════════════════════════════════════════════════════════
   CHART BREAKDOWN DATA
   ══════════════════════════════════════════════════════════ */
$usersPerRole = $pdo->query("
    SELECT role, COUNT(*) AS total FROM users WHERE status='active' GROUP BY role ORDER BY total DESC
")->fetchAll(PDO::FETCH_ASSOC);

$eventsPerCat = $pdo->query("
    SELECT COALESCE(NULLIF(category,''),'General') AS category, COUNT(*) AS total
    FROM events GROUP BY category ORDER BY total DESC
")->fetchAll(PDO::FETCH_ASSOC);

$eventsPerDept = $pdo->query("
    SELECT COALESCE(d.code,'University-wide') AS dept, COUNT(e.id) AS total
    FROM events e LEFT JOIN departments d ON e.department_id = d.id
    GROUP BY dept ORDER BY total DESC LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

/* ══════════════════════════════════════════════════════════
   PER-EVENT TABLE (top 50 non-deleted, sorted by participants)
   ══════════════════════════════════════════════════════════ */
$eventRows = $pdo->query("
    SELECT e.id, e.title, e.event_date, e.status, e.max_attendees,
           COALESCE(d.name,'University-wide') AS dept,
           COALESCE(u.full_name,'—') AS organizer,
           (SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id AND r.approval_status='approved')   AS participants,
           (SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id)                                    AS total_reg,
           (SELECT COUNT(*) FROM attendance   a WHERE a.event_id=e.id AND a.time_in IS NOT NULL)           AS attended,
           (SELECT COUNT(*) FROM attendance   a WHERE a.event_id=e.id AND a.time_in IS NOT NULL AND a.time_out IS NOT NULL) AS completed
    FROM events e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN users u ON e.organizer_id = u.id
    WHERE e.status NOT IN ('deleted')
    ORDER BY participants DESC
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);

// Compute rates
foreach ($eventRows as &$ev) {
    $ev['cap']         = max(1,(int)($ev['max_attendees'] ?? 100));
    $ev['no_show']     = max(0, $ev['participants'] - $ev['attended']);
    $ev['dropped_off'] = max(0, $ev['attended'] - $ev['completed']);
    $ev['att_rate']    = $ev['participants'] > 0 ? round($ev['attended']     / $ev['participants'] * 100,1) : 0;
    $ev['comp_rate']   = $ev['attended']     > 0 ? round($ev['completed']   / $ev['attended']     * 100,1) : 0;
    $ev['drop_rate']   = $ev['attended']     > 0 ? round($ev['dropped_off'] / $ev['attended']     * 100,1) : 0;
    $ev['cap_fill']    = $ev['cap']          > 0 ? round($ev['participants']/ $ev['cap']          * 100,1) : 0;
}
unset($ev);

/* ══════════════════════════════════════════════════════════
   TOP ORGS BY EVENT COUNT
   ══════════════════════════════════════════════════════════ */
$topOrgs = $pdo->query("
    SELECT o.name AS org_name,
           COUNT(DISTINCT e.id) AS event_count,
           SUM((SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id AND r.approval_status='approved')) AS participants
    FROM organizations o
    JOIN events e ON e.organizer_id IN (
        SELECT id FROM users WHERE role='organizer'
        /* simplified — events linked to org's department */
    )
    GROUP BY o.id LIMIT 1
")->fetchAll(PDO::FETCH_ASSOC); // fallback below if joins are complex

// Simpler: top organizers
$topOrganizers = $pdo->query("
    SELECT u.full_name AS organizer,
           COUNT(DISTINCT e.id) AS event_count,
           COUNT(DISTINCT CASE WHEN e.status='completed' THEN e.id END) AS completed,
           SUM((SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id AND r.approval_status='approved')) AS participants
    FROM users u
    JOIN events e ON e.organizer_id = u.id
    WHERE u.role='organizer' AND e.status NOT IN ('deleted')
    GROUP BY u.id
    ORDER BY event_count DESC
    LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

/* ══════════════════════════════════════════════════════════
   RECENT REGISTRATIONS FEED
   ══════════════════════════════════════════════════════════ */
$recentRegs = $pdo->query("
    SELECT u.full_name, e.title AS event_title, r.registered_at
    FROM registrations r
    JOIN users u ON r.user_id = u.id
    JOIN events e ON r.event_id = e.id
    WHERE r.approval_status = 'approved'
    ORDER BY r.registered_at DESC LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

/* ══════════════════════════════════════════════════════════
   JS DATA
   ══════════════════════════════════════════════════════════ */
$jsLabels    = json_encode($chartLabels);
$jsEvMon     = json_encode($chartEvMon);
$jsRegMon    = json_encode($chartRegMon);
$jsAttMon    = json_encode($chartAttMon);
$jsRoleL     = json_encode(array_column($usersPerRole,'role'));
$jsRoleD     = json_encode(array_map('intval', array_column($usersPerRole,'total')));
$jsCatL      = json_encode(array_column($eventsPerCat,'category'));
$jsCatD      = json_encode(array_map('intval', array_column($eventsPerCat,'total')));
$jsDeptL     = json_encode(array_column($eventsPerDept,'dept'));
$jsDeptD     = json_encode(array_map('intval', array_column($eventsPerDept,'total')));
$jsSignupL   = json_encode(array_column($userSignups,'label'));
$jsSignupD   = json_encode(array_map('intval', array_column($userSignups,'total')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Analytics — CampusConnect Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= time() ?>">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <style>
    :root {
      --an-red:    #C0272D; --an-blue:   #2563eb;
      --an-green:  #16a34a; --an-amber:  #d97706;
      --an-purple: #7c3aed; --an-indigo: #4f46e5;
      --an-teal:   #0d9488; --an-orange: #ea580c;
      --card-r: 14px;
      --sh: 0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.05);
    }

    /* ── Page header ──────────────────────────────────────── */
    .an-ph { display:flex;align-items:flex-start;justify-content:space-between;
      flex-wrap:wrap;gap:14px;margin-bottom:24px; }
    .an-ph h1 { font-size:22px;font-weight:700;color:var(--text-primary,#0f172a);margin:0 0 3px; }
    .an-ph p  { font-size:13px;color:var(--text-muted,#64748b);margin:0; }
    .an-ph-actions { display:flex;gap:10px;align-items:center;flex-wrap:wrap; }

    /* ── Buttons ──────────────────────────────────────────── */
    .btn-x {
      display:inline-flex;align-items:center;gap:7px;
      padding:9px 18px;border-radius:8px;
      font-size:13px;font-weight:600;cursor:pointer;
      transition:all .18s;text-decoration:none;border:none;font-family:inherit;
    }
    .btn-x.g  { background:#16a34a;color:#fff; }
    .btn-x.g:hover  { background:#15803d; }
    .btn-x.ol { background:#fff;color:#374151;border:1.5px solid #d1d5db; }
    .btn-x.ol:hover { background:#f9fafb; }

    /* ── Section label ────────────────────────────────────── */
    .sec-lbl { font-size:11px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;
      color:var(--text-muted,#64748b);margin:20px 0 12px;display:flex;align-items:center;gap:8px; }
    .sec-lbl::after { content:'';flex:1;height:1px;background:#e2e8f0; }

    /* ── KPI grid ─────────────────────────────────────────── */
    .an-stats { display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:14px;margin-bottom:6px; }
    .an-stat { background:#fff;border-radius:var(--card-r);padding:18px 20px;
      box-shadow:var(--sh);display:flex;align-items:center;gap:14px;
      position:relative;overflow:hidden; }
    .an-stat::before { content:'';position:absolute;left:0;top:0;bottom:0;
      width:4px;border-radius:4px 0 0 4px; }
    .an-stat.re::before { background:var(--an-red); }
    .an-stat.bl::before { background:var(--an-blue); }
    .an-stat.gr::before { background:var(--an-green); }
    .an-stat.am::before { background:var(--an-amber); }
    .an-stat.pu::before { background:var(--an-purple); }
    .an-stat.in::before { background:var(--an-indigo); }
    .an-stat.te::before { background:var(--an-teal); }
    .an-stat.or::before { background:var(--an-orange); }

    .an-ico { width:44px;height:44px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:19px;flex-shrink:0; }
    .an-stat.re .an-ico { background:#fef0f0;color:var(--an-red); }
    .an-stat.bl .an-ico { background:#eff6ff;color:var(--an-blue); }
    .an-stat.gr .an-ico { background:#f0fdf4;color:var(--an-green); }
    .an-stat.am .an-ico { background:#fffbeb;color:var(--an-amber); }
    .an-stat.pu .an-ico { background:#f5f3ff;color:var(--an-purple); }
    .an-stat.in .an-ico { background:#eef2ff;color:var(--an-indigo); }
    .an-stat.te .an-ico { background:#f0fdfa;color:var(--an-teal); }
    .an-stat.or .an-ico { background:#fff7ed;color:var(--an-orange); }

    .an-val { font-size:28px;font-weight:700;color:#0f172a;line-height:1; }
    .an-lbl { font-size:11.5px;color:#64748b;margin-top:3px; }
    .an-sub { font-size:10.5px;color:#94a3b8;margin-top:1px; }

    /* Pills */
    .pill { display:inline-block;padding:2px 8px;border-radius:99px;font-size:10px;font-weight:600;margin:1px; }
    .p-bl { background:#dbeafe;color:#1d4ed8; } .p-gr { background:#dcfce7;color:#16a34a; }
    .p-am { background:#fef9c3;color:#92400e; } .p-gy { background:#f1f5f9;color:#64748b; }
    .p-re { background:#fee2e2;color:#b91c1c; } .p-pu { background:#ede9fe;color:#6d28d9; }
    .p-or { background:#fff7ed;color:#c2410c; }

    /* ── Charts ───────────────────────────────────────────── */
    .an-charts-2 { display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-bottom:16px; }
    .an-charts-3 { display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-bottom:16px; }
    .an-charts-b { display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px; }
    @media(max-width:1100px){.an-charts-2,.an-charts-3{grid-template-columns:1fr 1fr;}}
    @media(max-width:700px){.an-charts-2,.an-charts-3,.an-charts-b{grid-template-columns:1fr;}}

    .an-cc { background:#fff;border-radius:var(--card-r);box-shadow:var(--sh);padding:20px 22px; }
    .an-cc-title { font-size:13px;font-weight:700;color:#0f172a;margin-bottom:3px; }
    .an-cc-sub   { font-size:11.5px;color:#64748b;margin-bottom:16px; }
    .cw canvas   { max-height:240px; }
    .cw.sm canvas{ max-height:190px; }

    /* ── Mini bar ─────────────────────────────────────────── */
    .mb { display:flex;align-items:center;gap:8px;min-width:110px; }
    .mb-t { flex:1;height:6px;background:#e2e8f0;border-radius:99px;overflow:hidden; }
    .mb-f { height:100%;border-radius:99px;transition:width .4s; }
    .mf-g { background:#22c55e; } .mf-y { background:#f59e0b; }
    .mf-r { background:#ef4444; } .mf-i { background:#4f46e5; }
    .mb-p { font-size:12px;font-weight:600;width:40px;text-align:right;color:#374151; }

    /* ── Badges ───────────────────────────────────────────── */
    .badge { display:inline-block;padding:2px 9px;border-radius:99px;font-size:11px;font-weight:600; }
    .b-completed{background:#f0fdf4;color:#15803d;}.b-approved{background:#eff6ff;color:#1d4ed8;}
    .b-ongoing{background:#fdf4ff;color:#7e22ce;}.b-pending{background:#fefce8;color:#92400e;}
    .b-draft{background:#f1f5f9;color:#475569;}.b-rejected{background:#fef2f2;color:#b91c1c;}

    /* ── Table card ───────────────────────────────────────── */
    .an-tc { background:#fff;border-radius:var(--card-r);box-shadow:var(--sh);overflow:hidden;margin-bottom:16px; }
    .an-tc-h { padding:16px 20px 0;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:14px; }
    .an-tc-ht { font-size:13px;font-weight:700;color:#0f172a; }
    .an-tc-hs { font-size:11.5px;color:#64748b; }

    .an-tbl { width:100%;border-collapse:collapse; }
    .an-tbl thead th { font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;
      letter-spacing:.05em;padding:10px 16px;background:#f8fafc;border-bottom:1px solid #e2e8f0;white-space:nowrap; }
    .an-tbl tbody tr { transition:background .12s; }
    .an-tbl tbody tr:hover { background:#f8fafc; }
    .an-tbl tbody td { padding:12px 16px;font-size:13px;border-bottom:1px solid #f1f5f9;vertical-align:middle; }
    .an-tbl tbody tr:last-child td { border-bottom:none; }

    /* ── Toolbar ──────────────────────────────────────────── */
    .an-tb { display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:0 20px 14px; }
    .an-tb select,.an-tb input[type=text] {
      padding:8px 12px;border:1.5px solid #e2e8f0;border-radius:8px;
      font-size:13px;font-family:inherit;background:#fff;color:#374151;transition:border-color .15s;
    }
    .an-tb select:focus,.an-tb input[type=text]:focus { outline:none;border-color:var(--an-blue); }
    .an-tb input[type=text] { min-width:210px; }
    .an-tb-sp { flex:1; }

    /* ── Activity feed ────────────────────────────────────── */
    .feed-item { display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #f3f4f6;font-size:12.5px; }
    .feed-item:last-child { border-bottom:none; }
    .feed-av { width:32px;height:32px;border-radius:50%;background:#fef0f0;color:var(--an-red);
      display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0; }
    .feed-name { font-weight:600;color:#0f172a; }
    .feed-ev   { color:#64748b;font-size:11.5px; }
    .feed-time { font-size:11px;color:#94a3b8;margin-left:auto;white-space:nowrap; }

    /* ── Top organizers ───────────────────────────────────── */
    .to-row { display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid #f3f4f6; }
    .to-row:last-child { border-bottom:none; }
    .to-name { font-size:12.5px;font-weight:500;color:#0f172a;flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
    .to-bar-w { flex:1;background:#f1f5f9;border-radius:4px;height:6px;overflow:hidden; }
    .to-bar-f { height:100%;border-radius:4px;background:var(--an-red); }
    .to-cnt   { font-size:12px;font-weight:700;color:#0f172a;min-width:28px;text-align:right; }

    /* ── Detail modal ─────────────────────────────────────── */
    .m-ov { display:none;position:fixed;inset:0;background:rgba(15,23,42,.5);
      z-index:2000;align-items:center;justify-content:center;padding:16px; }
    .m-ov.open { display:flex; }
    .m-box { background:#fff;border-radius:18px;padding:28px;width:100%;max-width:580px;
      box-shadow:0 24px 80px rgba(0,0,0,.22);max-height:92vh;overflow-y:auto;
      animation:slideUp .22s ease-out; }
    @keyframes slideUp { from{transform:translateY(16px);opacity:0}to{transform:translateY(0);opacity:1} }
    .m-hdr { display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:20px; }
    .m-title { font-size:16px;font-weight:700;color:#0f172a;margin:0 0 3px; }
    .m-sub   { font-size:12px;color:#64748b;margin:0; }
    .m-close { background:#f1f5f9;border:none;border-radius:8px;width:32px;height:32px;
      cursor:pointer;font-size:17px;color:#64748b;display:flex;align-items:center;
      justify-content:center;flex-shrink:0;transition:background .15s; }
    .m-close:hover { background:#e2e8f0; }

    .dkpig { display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:20px; }
    @media(max-width:480px){.dkpig{grid-template-columns:1fr 1fr;}}
    .dkpi { border-radius:11px;padding:13px 14px;text-align:center; }
    .dkpi-val { font-size:26px;font-weight:700;line-height:1; }
    .dkpi-lbl { font-size:10.5px;color:#64748b;margin-top:4px; }
    .dkpi.dk-bl{background:#eff6ff;}.dkpi.dk-bl .dkpi-val{color:#1d4ed8;}
    .dkpi.dk-gr{background:#f0fdf4;}.dkpi.dk-gr .dkpi-val{color:#15803d;}
    .dkpi.dk-am{background:#fffbeb;}.dkpi.dk-am .dkpi-val{color:#92400e;}
    .dkpi.dk-re{background:#fef2f2;}.dkpi.dk-re .dkpi-val{color:#b91c1c;}
    .dkpi.dk-in{background:#eef2ff;}.dkpi.dk-in .dkpi-val{color:#4f46e5;}
    .dkpi.dk-pu{background:#f5f3ff;}.dkpi.dk-pu .dkpi-val{color:#6d28d9;}

    .dbars .db-row { margin-bottom:12px; }
    .dbars .db-lbl { display:flex;justify-content:space-between;font-size:12px;font-weight:600;color:#374151;margin-bottom:5px; }
    .dbars .db-tr  { height:9px;background:#e2e8f0;border-radius:99px;overflow:hidden; }
    .dbars .db-fi  { height:100%;border-radius:99px;transition:width .5s cubic-bezier(.4,0,.2,1); }
    .m-defs { background:#f8fafc;border-radius:10px;padding:14px 16px;margin-top:18px;
      font-size:11.5px;color:#64748b;line-height:1.7; }
    .m-defs strong { color:#374151; }

    /* ── Empty ────────────────────────────────────────────── */
    .an-empty { text-align:center;padding:50px 20px;color:#94a3b8; }
    .an-empty i { font-size:48px;display:block;margin-bottom:12px;opacity:.4; }
    .an-empty p { font-size:14px;margin:0; }

    /* ── Print ────────────────────────────────────────────── */
    @media print {
      .topbar,.sidebar,.an-ph-actions { display:none!important; }
      .layout { display:block!important; }
      .main { margin:0!important;padding:10px!important; }
      .an-cc,.an-tc,.an-stat { break-inside:avoid; }
    }
  </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="layout">
<?php include 'sidebar.php'; ?>
<div class="main">

  <!-- Page Header -->
  <div class="an-ph">
    <div>
      <h1><i class="bi bi-bar-chart-line-fill" style="color:var(--an-red);margin-right:8px;"></i>Platform Analytics</h1>
      <p>System-wide metrics — all data live from the database &bull; <?= date('F j, Y g:i A') ?></p>
    </div>
    <div class="an-ph-actions">
      <a href="actions/export_analytics_csv.php" class="btn-x g">
        <i class="bi bi-file-earmark-spreadsheet"></i> Export CSV
      </a>
      <button class="btn-x ol" onclick="window.print()">
        <i class="bi bi-printer"></i> Print
      </button>
    </div>
  </div>

  <!-- ── USERS ──────────────────────────────────────────────── -->
  <div class="sec-lbl">Users</div>
  <div class="an-stats" style="margin-bottom:20px;">
    <div class="an-stat bl">
      <div class="an-ico"><i class="bi bi-people-fill"></i></div>
      <div>
        <div class="an-val"><?= number_format($total_users_active) ?></div>
        <div class="an-lbl">Active Users</div>
        <div class="an-sub">
          <span class="pill p-bl"><?= $total_students ?> students</span>
          <span class="pill p-am"><?= $total_organizers ?> organizers</span>
          <span class="pill p-gr"><?= $total_officers ?> officers</span>
        </div>
      </div>
    </div>
    <div class="an-stat gr">
      <div class="an-ico"><i class="bi bi-person-check-fill"></i></div>
      <div>
        <div class="an-val"><?= number_format($active_users) ?></div>
        <div class="an-lbl">Engaged Users</div>
        <div class="an-sub"><?= $act_pct ?>% have ≥1 registration</div>
      </div>
    </div>
    <div class="an-stat am">
      <div class="an-ico"><i class="bi bi-person-dash-fill"></i></div>
      <div>
        <div class="an-val"><?= number_format($inactive_users) ?></div>
        <div class="an-lbl">Unengaged Users</div>
        <div class="an-sub">no event registrations</div>
      </div>
    </div>
    <div class="an-stat re">
      <div class="an-ico"><i class="bi bi-slash-circle-fill"></i></div>
      <div>
        <div class="an-val"><?= number_format($total_suspended) ?></div>
        <div class="an-lbl">Suspended Accounts</div>
        <div class="an-sub">admin action required</div>
      </div>
    </div>
  </div>

  <!-- ── EVENTS ─────────────────────────────────────────────── -->
  <div class="sec-lbl">Events</div>
  <div class="an-stats" style="margin-bottom:20px;">
    <div class="an-stat pu">
      <div class="an-ico"><i class="bi bi-calendar-event-fill"></i></div>
      <div>
        <div class="an-val"><?= number_format($total_events) ?></div>
        <div class="an-lbl">Total Events</div>
        <div class="an-sub">
          <span class="pill p-gy"><?= $events_draft ?> draft</span>
          <span class="pill p-am"><?= $events_pending ?> pending</span>
          <span class="pill p-gr"><?= $events_approved ?> approved</span>
        </div>
      </div>
    </div>
    <div class="an-stat or">
      <div class="an-ico"><i class="bi bi-play-circle-fill"></i></div>
      <div>
        <div class="an-val"><?= $events_ongoing ?></div>
        <div class="an-lbl">Ongoing Events</div>
        <div class="an-sub"><?= $events_completed ?> completed, <?= $events_rejected ?> rejected</div>
      </div>
    </div>
    <div class="an-stat bl">
      <div class="an-ico"><i class="bi bi-ticket-perforated-fill"></i></div>
      <div>
        <div class="an-val"><?= number_format($total_reg) ?></div>
        <div class="an-lbl">Approved Registrations</div>
        <div class="an-sub"><?= $total_pend_reg ?> pending approval</div>
      </div>
    </div>
    <div class="an-stat gr">
      <div class="an-ico"><i class="bi bi-person-check-fill"></i></div>
      <div>
        <div class="an-val"><?= $att_rate ?>%</div>
        <div class="an-lbl">Attendance Rate</div>
        <div class="an-sub"><?= number_format($total_att) ?> of <?= number_format($total_reg) ?> attended</div>
      </div>
    </div>
    <div class="an-stat in">
      <div class="an-ico"><i class="bi bi-check2-circle"></i></div>
      <div>
        <div class="an-val"><?= $comp_rate ?>%</div>
        <div class="an-lbl">Completion Rate</div>
        <div class="an-sub"><?= number_format($total_comp) ?> stayed full event</div>
      </div>
    </div>
    <div class="an-stat re">
      <div class="an-ico"><i class="bi bi-box-arrow-left"></i></div>
      <div>
        <div class="an-val"><?= $drop_rate ?>%</div>
        <div class="an-lbl">Drop-off Rate</div>
        <div class="an-sub"><?= number_format($total_dropoff) ?> left early</div>
      </div>
    </div>
  </div>

  <!-- ── TREND CHARTS ───────────────────────────────────────── -->
  <div class="sec-lbl">Trends (Last 12 Months)</div>
  <div class="an-charts-2">
    <div class="an-cc">
      <div class="an-cc-title">Events, Registrations &amp; Attendance Over Time</div>
      <div class="an-cc-sub">Monthly breakdown of platform activity</div>
      <?php if (empty($chartLabels)): ?>
        <div class="an-empty"><i class="bi bi-bar-chart"></i><p>Not enough data yet.</p></div>
      <?php else: ?>
      <div class="cw"><canvas id="timelineChart"></canvas></div>
      <?php endif; ?>
    </div>
    <div class="an-cc">
      <div class="an-cc-title">New User Signups</div>
      <div class="an-cc-sub">Monthly registrations to the platform</div>
      <?php if (empty($userSignups)): ?>
        <div class="an-empty"><i class="bi bi-people"></i><p>No signup data yet.</p></div>
      <?php else: ?>
      <div class="cw"><canvas id="signupChart"></canvas></div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ── BREAKDOWN CHARTS ───────────────────────────────────── -->
  <div class="sec-lbl">Breakdown</div>
  <div class="an-charts-3">
    <div class="an-cc">
      <div class="an-cc-title">Users by Role</div>
      <div class="an-cc-sub"><?= $total_users_active ?> active users</div>
      <div class="cw sm"><canvas id="roleDonut"></canvas></div>
    </div>
    <div class="an-cc">
      <div class="an-cc-title">Events by Status</div>
      <div class="an-cc-sub"><?= $total_events ?> total events</div>
      <div class="cw sm"><canvas id="statusDonut"></canvas></div>
    </div>
    <div class="an-cc">
      <div class="an-cc-title">Events by Category</div>
      <div class="an-cc-sub">Top categories platform-wide</div>
      <?php if (empty($eventsPerCat)): ?>
        <div class="an-empty" style="padding:30px;"><i class="bi bi-tag"></i><p>No data.</p></div>
      <?php else: ?>
      <div class="cw sm"><canvas id="categoryChart"></canvas></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="an-charts-b">
    <div class="an-cc">
      <div class="an-cc-title">Events by Department</div>
      <div class="an-cc-sub">Top <?= count($eventsPerDept) ?> departments by event count</div>
      <?php if (empty($eventsPerDept)): ?>
        <div class="an-empty" style="padding:30px;"><i class="bi bi-building"></i><p>No data.</p></div>
      <?php else: ?>
      <div class="cw"><canvas id="deptChart"></canvas></div>
      <?php endif; ?>
    </div>
    <div class="an-cc">
      <div class="an-cc-title">Top Organizers by Events</div>
      <div class="an-cc-sub">Most active event organizers</div>
      <?php if (empty($topOrganizers)): ?>
        <div class="an-empty" style="padding:30px;"><i class="bi bi-person-badge"></i><p>No data.</p></div>
      <?php else:
        $maxEv = max(array_column($topOrganizers,'event_count')) ?: 1;
        foreach ($topOrganizers as $to): ?>
        <div class="to-row">
          <div class="to-name" title="<?= htmlspecialchars($to['organizer']) ?>"><?= htmlspecialchars($to['organizer']) ?></div>
          <div class="to-bar-w">
            <div class="to-bar-f" style="width:<?= round($to['event_count']/$maxEv*100) ?>%;"></div>
          </div>
          <div class="to-cnt"><?= $to['event_count'] ?></div>
          <span class="pill p-pu"><?= $to['completed'] ?> done</span>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <!-- ── PER-EVENT TABLE ────────────────────────────────────── -->
  <div class="sec-lbl">Per-Event Breakdown</div>
  <div class="an-tc">
    <div class="an-tc-h">
      <div>
        <div class="an-tc-ht">All Events — Detailed Metrics</div>
        <div class="an-tc-hs">Top <?= count($eventRows) ?> events by participant count — click <i class="bi bi-bar-chart-line" style="color:#4f46e5;"></i> for full breakdown</div>
      </div>
    </div>
    <div class="an-tb">
      <input type="text" id="searchInput" placeholder="🔍  Search event or organizer…" oninput="filterTable()">
      <select id="statusFilter" onchange="filterTable()">
        <option value="">All Statuses</option>
        <option value="completed">Completed</option>
        <option value="ongoing">Ongoing</option>
        <option value="approved">Approved</option>
        <option value="pending">Pending</option>
        <option value="draft">Draft</option>
      </select>
      <select id="sortSelect" onchange="sortTable()">
        <option value="">Sort by…</option>
        <option value="att_desc">Attendance Rate ↓</option>
        <option value="att_asc">Attendance Rate ↑</option>
        <option value="comp_desc">Completion Rate ↓</option>
        <option value="drop_desc">Drop-off Rate ↓</option>
        <option value="part_desc">Participants ↓</option>
        <option value="date_desc">Date (Newest)</option>
        <option value="date_asc">Date (Oldest)</option>
      </select>
      <div class="an-tb-sp"></div>
      <span id="rowCount" style="font-size:12px;color:#94a3b8;"></span>
    </div>

    <?php if (empty($eventRows)): ?>
    <div class="an-empty" style="padding:50px;"><i class="bi bi-bar-chart-line"></i><p>No events yet.</p></div>
    <?php else: ?>
    <table class="an-tbl" id="analyticsTable">
      <thead>
        <tr>
          <th>Event</th>
          <th>Organizer</th>
          <th>Date</th>
          <th>Status</th>
          <th>Dept</th>
          <th>Participants</th>
          <th title="Attended ÷ Participants">Attendance</th>
          <th title="Completed ÷ Attended">Completion</th>
          <th title="Left Early ÷ Attended">Drop-off</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($eventRows as $ev):
          $aC = $ev['att_rate']  >= 70 ? 'g' : ($ev['att_rate']  >= 40 ? 'y' : 'r');
          $cC = $ev['comp_rate'] >= 70 ? 'g' : ($ev['comp_rate'] >= 40 ? 'y' : 'r');
          $dC = $ev['drop_rate'] <= 20 ? 'g' : ($ev['drop_rate'] <= 50 ? 'y' : 'r');
          $bMap = ['completed'=>'b-completed','approved'=>'b-approved','ongoing'=>'b-ongoing',
                   'pending'=>'b-pending','draft'=>'b-draft','rejected'=>'b-rejected'];
          $bCls = $bMap[$ev['status']] ?? 'b-draft';
        ?>
        <tr
          data-title="<?= strtolower(htmlspecialchars($ev['title'])) ?>"
          data-organizer="<?= strtolower(htmlspecialchars($ev['organizer'])) ?>"
          data-status="<?= $ev['status'] ?>"
          data-att="<?= $ev['att_rate'] ?>"
          data-comp="<?= $ev['comp_rate'] ?>"
          data-drop="<?= $ev['drop_rate'] ?>"
          data-participants="<?= $ev['participants'] ?>"
          data-date="<?= $ev['event_date'] ?>"
        >
          <td><strong style="font-size:13px;color:#0f172a;"><?= htmlspecialchars($ev['title']) ?></strong></td>
          <td style="font-size:12px;color:#64748b;"><?= htmlspecialchars($ev['organizer']) ?></td>
          <td style="font-size:12px;color:#64748b;white-space:nowrap;">
            <?= $ev['event_date'] ? date('M j, Y', strtotime($ev['event_date'])) : '—' ?>
          </td>
          <td><span class="badge <?= $bCls ?>"><?= ucfirst($ev['status']) ?></span></td>
          <td><span style="font-size:11.5px;color:#64748b;"><?= htmlspecialchars($ev['dept']) ?></span></td>
          <td>
            <span style="font-weight:600;font-size:14px;color:#0f172a;"><?= $ev['participants'] ?></span>
            <span style="font-size:11px;color:#94a3b8;"> / <?= $ev['cap'] ?></span>
            <?php if ($ev['no_show'] > 0): ?>
            <div style="font-size:10.5px;color:#d97706;margin-top:1px;"><i class="bi bi-person-x"></i> <?= $ev['no_show'] ?> no-shows</div>
            <?php endif; ?>
          </td>
          <td>
            <div class="mb">
              <div class="mb-t"><div class="mb-f mf-<?= $aC ?>" style="width:<?= $ev['att_rate'] ?>%"></div></div>
              <span class="mb-p"><?= $ev['att_rate'] ?>%</span>
            </div>
          </td>
          <td>
            <div class="mb">
              <div class="mb-t"><div class="mb-f mf-<?= $cC ?>" style="width:<?= $ev['comp_rate'] ?>%"></div></div>
              <span class="mb-p"><?= $ev['comp_rate'] ?>%</span>
            </div>
          </td>
          <td>
            <div class="mb">
              <div class="mb-t"><div class="mb-f mf-<?= $dC ?>" style="width:<?= $ev['drop_rate'] ?>%"></div></div>
              <span class="mb-p"><?= $ev['drop_rate'] ?>%</span>
            </div>
          </td>
          <td>
            <button
              style="background:#4f46e5;color:#fff;border:none;border-radius:8px;padding:6px 10px;cursor:pointer;font-size:13px;transition:background .15s;"
              onmouseover="this.style.background='#4338ca'" onmouseout="this.style.background='#4f46e5'"
              title="View Full Breakdown"
              onclick='openDetail(<?= json_encode($ev) ?>)'
            ><i class="bi bi-bar-chart-line"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- ── BOTTOM ROW ─────────────────────────────────────────── -->
  <div class="an-charts-b">
    <div class="an-cc">
      <div class="an-cc-title">Recent Registrations</div>
      <div class="an-cc-sub">Latest approved registrations platform-wide</div>
      <?php if (empty($recentRegs)): ?>
        <div class="an-empty" style="padding:30px;"><i class="bi bi-activity"></i><p>No registrations yet.</p></div>
      <?php else: foreach ($recentRegs as $rr): ?>
        <div class="feed-item">
          <div class="feed-av"><?= strtoupper(substr($rr['full_name'],0,1)) ?></div>
          <div>
            <div class="feed-name"><?= htmlspecialchars($rr['full_name']) ?></div>
            <div class="feed-ev">Registered for <?= htmlspecialchars($rr['event_title']) ?></div>
          </div>
          <div class="feed-time"><?= date('M j', strtotime($rr['registered_at'])) ?></div>
        </div>
      <?php endforeach; endif; ?>
    </div>

    <!-- Attendance health overview -->
    <div class="an-cc">
      <div class="an-cc-title">Platform Attendance Health</div>
      <div class="an-cc-sub">Overall engagement quality across all events</div>
      <div style="display:flex;flex-direction:column;gap:14px;margin-top:8px;">
        <?php
          $bars = [
            ['label'=>'Attendance Rate',  'val'=>$att_rate,   'color'=>'#22c55e', 'desc'=>$total_att.' attended of '.$total_reg.' registered'],
            ['label'=>'Completion Rate',  'val'=>$comp_rate,  'color'=>'#4f46e5', 'desc'=>$total_comp.' stayed full event'],
            ['label'=>'Drop-off Rate',    'val'=>$drop_rate,  'color'=>'#ef4444', 'desc'=>$total_dropoff.' left early'],
            ['label'=>'User Engagement',  'val'=>$act_pct,    'color'=>'#d97706', 'desc'=>$active_users.' of '.$total_users_active.' users engaged'],
          ];
          foreach ($bars as $b): ?>
        <div>
          <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:600;color:#374151;margin-bottom:5px;">
            <span><?= $b['label'] ?></span><span><?= $b['val'] ?>%</span>
          </div>
          <div style="height:9px;background:#e2e8f0;border-radius:99px;overflow:hidden;margin-bottom:3px;">
            <div style="height:100%;width:<?= $b['val'] ?>%;background:<?= $b['color'] ?>;border-radius:99px;transition:width .5s;"></div>
          </div>
          <div style="font-size:10.5px;color:#94a3b8;"><?= $b['desc'] ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

</div><!-- .main -->
</div><!-- .layout -->

<!-- ── Detail Modal ──────────────────────────────────────────── -->
<div class="m-ov" id="detailModal">
  <div class="m-box">
    <div class="m-hdr">
      <div>
        <div class="m-title" id="dm-title">—</div>
        <div class="m-sub"   id="dm-sub">—</div>
      </div>
      <button class="m-close" onclick="closeDetail()">&times;</button>
    </div>
    <div class="dkpig">
      <div class="dkpi dk-bl"><div class="dkpi-val" id="dm-participants">—</div><div class="dkpi-lbl">Participants</div></div>
      <div class="dkpi dk-gr"><div class="dkpi-val" id="dm-attended">—</div><div class="dkpi-lbl">Attended</div></div>
      <div class="dkpi dk-in"><div class="dkpi-val" id="dm-completed">—</div><div class="dkpi-lbl">Completed</div></div>
      <div class="dkpi dk-am"><div class="dkpi-val" id="dm-noshow">—</div><div class="dkpi-lbl">No-Shows</div></div>
      <div class="dkpi dk-re"><div class="dkpi-val" id="dm-dropped">—</div><div class="dkpi-lbl">Left Early</div></div>
      <div class="dkpi dk-pu"><div class="dkpi-val" id="dm-cap">—</div><div class="dkpi-lbl">Capacity Fill</div></div>
    </div>
    <div class="dbars">
      <div class="db-row">
        <div class="db-lbl"><span>Attendance Rate</span><span id="dm-att-l">—</span></div>
        <div class="db-tr"><div class="db-fi" id="dm-att-b" style="width:0%;background:#22c55e;"></div></div>
      </div>
      <div class="db-row">
        <div class="db-lbl"><span>Completion Rate</span><span id="dm-comp-l">—</span></div>
        <div class="db-tr"><div class="db-fi" id="dm-comp-b" style="width:0%;background:#4f46e5;"></div></div>
      </div>
      <div class="db-row">
        <div class="db-lbl"><span>Drop-off Rate</span><span id="dm-drop-l">—</span></div>
        <div class="db-tr"><div class="db-fi" id="dm-drop-b" style="width:0%;background:#ef4444;"></div></div>
      </div>
      <div class="db-row" style="margin-bottom:0;">
        <div class="db-lbl"><span>Capacity Fill</span><span id="dm-capf-l">—</span></div>
        <div class="db-tr"><div class="db-fi" id="dm-cap-b" style="width:0%;background:#7c3aed;"></div></div>
      </div>
    </div>
    <div class="m-defs">
      <strong>Metric definitions:</strong><br>
      <strong>Attendance Rate</strong>  = (timed in) ÷ (approved registrations) × 100<br>
      <strong>Completion Rate</strong>  = (timed in <em>and</em> out) ÷ (timed in) × 100<br>
      <strong>Drop-off Rate</strong>    = (timed in, NOT out) ÷ (timed in) × 100<br>
      <strong>No-Shows</strong>         = approved registrations − timed in<br>
      <strong>Capacity Fill</strong>    = approved registrations ÷ event capacity × 100
    </div>
  </div>
</div>

<?php // include 'footer.php'; — admin pages may not have a footer ?>

<script>
Chart.defaults.font.family = "'Poppins', sans-serif";
Chart.defaults.font.size   = 11;
Chart.defaults.color       = '#64748b';

const PALETTE = ['#C0272D','#2563eb','#16a34a','#d97706','#7c3aed','#0d9488','#ea580c','#ec4899','#14b8a6','#6366f1'];
const SC = { draft:'#94a3b8',pending:'#f59e0b',approved:'#16a34a',
             ongoing:'#f97316',completed:'#6366f1',rejected:'#ef4444',deleted:'#cbd5e1' };

/* ── Timeline ────────────────────────────────────────────────── */
<?php if (!empty($chartLabels)): ?>
new Chart(document.getElementById('timelineChart'), {
  type:'bar',
  data:{
    labels: <?= $jsLabels ?>,
    datasets:[
      { label:'Events Created', data:<?= $jsEvMon ?>, backgroundColor:'rgba(192,39,45,.75)', borderRadius:4, order:1 },
      { label:'Registrations',  data:<?= $jsRegMon ?>, backgroundColor:'rgba(37,99,235,.65)', borderRadius:4, order:2 },
      { label:'Attendance', data:<?= $jsAttMon ?>, type:'line', borderColor:'#16a34a',
        backgroundColor:'rgba(22,163,74,.08)', tension:.4, fill:true, pointRadius:4,
        pointBackgroundColor:'#16a34a', order:0 }
    ]
  },
  options:{
    responsive:true, plugins:{ legend:{position:'top',labels:{boxWidth:12,padding:14}}, tooltip:{mode:'index',intersect:false} },
    scales:{ x:{grid:{display:false},ticks:{maxRotation:40}}, y:{beginAtZero:true,grid:{color:'#f1f5f9'},ticks:{precision:0}} }
  }
});
<?php endif; ?>

/* ── User Signups line ───────────────────────────────────────── */
<?php if (!empty($userSignups)): ?>
new Chart(document.getElementById('signupChart'), {
  type:'line',
  data:{
    labels: <?= $jsSignupL ?>,
    datasets:[{
      label:'New Users', data:<?= $jsSignupD ?>,
      borderColor:'#2563eb', backgroundColor:'rgba(37,99,235,.08)',
      tension:.4, fill:true, pointRadius:4, pointBackgroundColor:'#2563eb'
    }]
  },
  options:{
    responsive:true,
    plugins:{ legend:{display:false}, tooltip:{mode:'index'} },
    scales:{ x:{grid:{display:false}}, y:{beginAtZero:true,grid:{color:'#f1f5f9'},ticks:{precision:0}} }
  }
});
<?php endif; ?>

/* ── Role donut ──────────────────────────────────────────────── */
<?php if ($total_users_active > 0): ?>
new Chart(document.getElementById('roleDonut'), {
  type:'doughnut',
  data:{
    labels: <?= $jsRoleL ?>.map(l=>l.charAt(0).toUpperCase()+l.slice(1)),
    datasets:[{ data:<?= $jsRoleD ?>, backgroundColor:PALETTE, borderWidth:2, borderColor:'#fff', hoverOffset:4 }]
  },
  options:{ responsive:true, cutout:'65%', plugins:{ legend:{position:'bottom',labels:{boxWidth:12,padding:12}} } }
});
<?php endif; ?>

/* ── Status donut ────────────────────────────────────────────── */
(function(){
  const sl=['Draft','Pending','Approved','Ongoing','Completed','Rejected'];
  const sd=[<?= $events_draft ?>,<?= $events_pending ?>,<?= $events_approved ?>,
            <?= $events_ongoing ?>,<?= $events_completed ?>,<?= $events_rejected ?>];
  const sc=[SC.draft,SC.pending,SC.approved,SC.ongoing,SC.completed,SC.rejected];
  if(!sd.reduce((a,b)=>a+b,0)) return;
  new Chart(document.getElementById('statusDonut'),{
    type:'doughnut',
    data:{ labels:sl, datasets:[{ data:sd, backgroundColor:sc, borderWidth:2, borderColor:'#fff', hoverOffset:4 }] },
    options:{ responsive:true, cutout:'65%', plugins:{ legend:{position:'bottom',labels:{boxWidth:10,padding:10,font:{size:10}}} } }
  });
})();

/* ── Category bar ────────────────────────────────────────────── */
<?php if (!empty($eventsPerCat)): ?>
new Chart(document.getElementById('categoryChart'), {
  type:'bar', indexAxis:'y',
  data:{
    labels:<?= $jsCatL ?>,
    datasets:[{ label:'Events', data:<?= $jsCatD ?>, backgroundColor:PALETTE, borderRadius:5 }]
  },
  options:{
    responsive:true,
    plugins:{ legend:{display:false} },
    scales:{ x:{beginAtZero:true,grid:{color:'#f1f5f9'},ticks:{precision:0}}, y:{grid:{display:false}} }
  }
});
<?php endif; ?>

/* ── Dept bar ────────────────────────────────────────────────── */
<?php if (!empty($eventsPerDept)): ?>
new Chart(document.getElementById('deptChart'), {
  type:'bar', indexAxis:'y',
  data:{
    labels:<?= $jsDeptL ?>,
    datasets:[{ label:'Events', data:<?= $jsDeptD ?>, backgroundColor:'rgba(99,102,241,.75)', borderRadius:5 }]
  },
  options:{
    responsive:true,
    plugins:{ legend:{display:false} },
    scales:{ x:{beginAtZero:true,grid:{color:'#f1f5f9'},ticks:{precision:0}},
             y:{grid:{display:false},ticks:{font:{size:10}}} }
  }
});
<?php endif; ?>

/* ── Detail Modal ────────────────────────────────────────────── */
function openDetail(ev) {
  document.getElementById('dm-title').textContent = ev.title;
  document.getElementById('dm-sub').textContent   = [
    ev.organizer,
    ev.dept,
    ev.event_date ? new Date(ev.event_date+'T00:00:00').toLocaleDateString('en-US',{month:'long',day:'numeric',year:'numeric'}) : 'Date not set'
  ].filter(Boolean).join(' · ');
  document.getElementById('dm-participants').textContent = ev.participants;
  document.getElementById('dm-attended').textContent     = ev.attended;
  document.getElementById('dm-completed').textContent    = ev.completed;
  document.getElementById('dm-noshow').textContent       = ev.no_show;
  document.getElementById('dm-dropped').textContent      = ev.dropped_off;
  var cp = ev.cap>0 ? Math.min(100,Math.round(ev.participants/ev.cap*100)) : 0;
  document.getElementById('dm-cap').textContent    = cp+'%';
  document.getElementById('dm-att-l').textContent  = ev.att_rate+'%';
  document.getElementById('dm-comp-l').textContent = ev.comp_rate+'%';
  document.getElementById('dm-drop-l').textContent = ev.drop_rate+'%';
  document.getElementById('dm-capf-l').textContent = cp+'% ('+ev.participants+' / '+ev.cap+')';
  setTimeout(function(){
    document.getElementById('dm-att-b').style.width  = ev.att_rate+'%';
    document.getElementById('dm-comp-b').style.width = ev.comp_rate+'%';
    document.getElementById('dm-drop-b').style.width = ev.drop_rate+'%';
    document.getElementById('dm-cap-b').style.width  = cp+'%';
  }, 60);
  document.getElementById('detailModal').classList.add('open');
}
function closeDetail() {
  document.getElementById('detailModal').classList.remove('open');
  ['dm-att-b','dm-comp-b','dm-drop-b','dm-cap-b'].forEach(id=>{
    document.getElementById(id).style.width='0%';
  });
}
document.querySelector('.m-ov').addEventListener('click',function(e){ if(e.target===this) closeDetail(); });

/* ── Table filter & sort ─────────────────────────────────────── */
function updateRowCount() {
  var v = document.querySelectorAll('#analyticsTable tbody tr:not([style*="none"])').length;
  var t = document.querySelectorAll('#analyticsTable tbody tr').length;
  document.getElementById('rowCount').textContent = v===t ? t+' events' : v+' of '+t+' events';
}
function filterTable() {
  var q = document.getElementById('searchInput').value.toLowerCase();
  var s = document.getElementById('statusFilter').value;
  document.querySelectorAll('#analyticsTable tbody tr').forEach(function(tr){
    var ok = (!q || tr.dataset.title.includes(q) || tr.dataset.organizer.includes(q))
          && (!s || tr.dataset.status === s);
    tr.style.display = ok ? '' : 'none';
  });
  updateRowCount();
}
function sortTable() {
  var val = document.getElementById('sortSelect').value;
  var tbody = document.querySelector('#analyticsTable tbody');
  if (!tbody||!val) return;
  var rows = Array.from(tbody.querySelectorAll('tr'));
  rows.sort(function(a,b){
    switch(val){
      case 'att_desc':  return parseFloat(b.dataset.att)-parseFloat(a.dataset.att);
      case 'att_asc':   return parseFloat(a.dataset.att)-parseFloat(b.dataset.att);
      case 'comp_desc': return parseFloat(b.dataset.comp)-parseFloat(a.dataset.comp);
      case 'drop_desc': return parseFloat(b.dataset.drop)-parseFloat(a.dataset.drop);
      case 'part_desc': return parseInt(b.dataset.participants)-parseInt(a.dataset.participants);
      case 'date_desc': return (b.dataset.date||'').localeCompare(a.dataset.date||'');
      case 'date_asc':  return (a.dataset.date||'').localeCompare(b.dataset.date||'');
      default: return 0;
    }
  });
  rows.forEach(tr=>tbody.appendChild(tr));
}
updateRowCount();
</script>
</body>
</html>