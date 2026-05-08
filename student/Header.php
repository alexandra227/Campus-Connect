<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>CampusConnect — Student Portal</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/main.min.css" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --red: #D91636; --red-dark: #A90D25; --red-light: #FEECEF; --red-mid: rgba(217,22,54,0.12);
      --text-primary: #0F172A; --text-secondary: #475569; --text-muted: #94A3B8;
      --border: #E2E8F0; --border-light: #F1F5F9; --bg-page: #F8FAFC; --bg-card: #FFFFFF; --bg-hover: #F1F5F9;
      --shadow-sm: 0 1px 3px rgba(15,23,42,0.06),0 1px 2px rgba(15,23,42,0.04);
      --shadow-md: 0 4px 12px rgba(15,23,42,0.08),0 2px 6px rgba(15,23,42,0.04);
      --shadow-lg: 0 16px 40px rgba(15,23,42,0.12),0 4px 12px rgba(15,23,42,0.06);
      --shadow-red: 0 4px 16px rgba(217,22,54,0.28);
      --font-main: 'Plus Jakarta Sans', sans-serif; --font-body: 'DM Sans', sans-serif;
      --badge-h: 22px; --topnav-h: 68px; --subnav-h: 52px;
    }
    html { scroll-behavior: smooth; }
    body { background: var(--bg-page); color: var(--text-primary); font-family: var(--font-body); min-height: 100vh; display: flex; flex-direction: column; -webkit-font-smoothing: antialiased; }

    /* ── TOP NAV ── */
    .topnav { height: var(--topnav-h); background: #fff; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; padding: 0 28px; position: sticky; top: 0; z-index: 300; box-shadow: var(--shadow-sm); gap: 20px; }
    .brand { display: flex; align-items: center; gap: 11px; text-decoration: none; flex-shrink: 0; }
    .brand-icon { width: 38px; height: 38px; border-radius: 11px; background: linear-gradient(135deg, var(--red) 0%, #FF4D6D 100%); display: flex; align-items: center; justify-content: center; font-size: 17px; color: #fff; font-weight: 800; font-family: var(--font-main); box-shadow: var(--shadow-red); flex-shrink: 0; }
    .brand-text { line-height: 1.15; }
    .brand-name { font-family: var(--font-main); font-size: 15px; font-weight: 800; color: var(--text-primary); letter-spacing: -0.02em; }
    .brand-tag { font-size: 10.5px; font-weight: 600; color: var(--red); letter-spacing: 0.05em; text-transform: uppercase; }
    .nav-search { display: flex; align-items: center; gap: 9px; background: var(--bg-page); border: 1.5px solid var(--border); border-radius: 12px; padding: 8px 16px; width: 300px; transition: all 0.2s ease; }
    .nav-search:focus-within { border-color: var(--red); background: #fff; box-shadow: 0 0 0 3px var(--red-light); }
    .nav-search i { color: var(--text-muted); font-size: 15px; flex-shrink: 0; }
    .nav-search input { border: none; background: none; outline: none; font-size: 13.5px; font-family: var(--font-body); color: var(--text-primary); width: 100%; }
    .nav-search input::placeholder { color: var(--text-muted); }
    .nav-right { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
    .nav-icon-btn { width: 40px; height: 40px; border-radius: 10px; border: none; background: none; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 18px; color: var(--text-secondary); transition: all 0.18s ease; position: relative; }
    .nav-icon-btn:hover { background: var(--bg-hover); color: var(--red); }
    .notif-dot { position: absolute; top: 7px; right: 7px; width: 8px; height: 8px; border-radius: 50%; background: var(--red); border: 2px solid #fff; }
    .user-pill { display: flex; align-items: center; gap: 10px; background: none; border: 1.5px solid var(--border); border-radius: 50px; padding: 5px 14px 5px 5px; cursor: pointer; transition: all 0.2s; margin-left: 4px; }
    .user-pill:hover { border-color: var(--red); background: var(--red-light); }
    .user-avatar { width: 32px; height: 32px; border-radius: 50%; background: linear-gradient(135deg, var(--red), #FF4D6D); color: #fff; font-size: 13px; font-weight: 700; font-family: var(--font-main); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .user-info { line-height: 1.2; }
    .user-name { font-size: 13px; font-weight: 700; color: var(--text-primary); font-family: var(--font-main); }
    .user-role { font-size: 11px; color: var(--text-muted); font-weight: 500; }

    /* ── SUB NAV (TAB BAR) ── */
    .subnav { height: var(--subnav-h); background: #fff; border-bottom: 1px solid var(--border); display: flex; align-items: stretch; padding: 0 28px; position: sticky; top: var(--topnav-h); z-index: 299; gap: 4px; overflow-x: auto; scrollbar-width: none; }
    .subnav::-webkit-scrollbar { display: none; }
    .subnav-link { display: flex; align-items: center; gap: 8px; padding: 0 18px; font-size: 13.5px; font-weight: 600; font-family: var(--font-main); color: var(--text-muted); text-decoration: none; border-bottom: 2.5px solid transparent; white-space: nowrap; transition: all 0.2s ease; }
    .subnav-link i { font-size: 16px; }
    .subnav-link:hover { color: var(--text-primary); border-bottom-color: var(--border); }
    .subnav-link.active { color: var(--red); border-bottom-color: var(--red); }
    .subnav-badge { background: var(--red); color: #fff; font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 20px; min-width: 18px; text-align: center; font-family: var(--font-main); }

    /* ── LAYOUT ── */
    .student-layout { flex: 1; display: flex; flex-direction: column; min-width: 0; }
    /* Keep .layout alias for compatibility */
    .layout { flex: 1; display: flex; flex-direction: column; min-width: 0; }
    .student-main { flex: 1; padding: 32px 36px 64px; max-width: 1400px; width: 100%; margin: 0 auto; }
    /* .main alias for legacy includes */
    .main { flex: 1; padding: 32px 36px 64px; max-width: 1400px; width: 100%; margin: 0 auto; }

    /* ── WELCOME HERO ── */
    .welcome-hero { background: linear-gradient(135deg, #0F172A 0%, #1E293B 60%, #1a0a10 100%); border-radius: 20px; padding: 32px 36px; margin-bottom: 28px; position: relative; overflow: hidden; display: flex; align-items: center; justify-content: space-between; gap: 24px; }
    .welcome-hero::before { content: ''; position: absolute; top: -60px; right: -60px; width: 260px; height: 260px; border-radius: 50%; background: radial-gradient(circle, rgba(217,22,54,0.25) 0%, transparent 70%); pointer-events: none; }
    .welcome-hero::after { content: ''; position: absolute; bottom: -40px; left: 30%; width: 180px; height: 180px; border-radius: 50%; background: radial-gradient(circle, rgba(255,77,109,0.12) 0%, transparent 70%); pointer-events: none; }
    .welcome-content { position: relative; z-index: 1; }
    .welcome-greeting { font-size: 12.5px; font-weight: 600; color: rgba(255,255,255,0.5); letter-spacing: 0.07em; text-transform: uppercase; margin-bottom: 6px; font-family: var(--font-main); }
    .welcome-name { font-size: 28px; font-weight: 800; color: #fff; font-family: var(--font-main); letter-spacing: -0.02em; line-height: 1.1; margin-bottom: 10px; }
    .welcome-name span { color: #FF6B8A; }
    .welcome-sub { font-size: 14px; color: rgba(255,255,255,0.5); font-weight: 400; }
    .welcome-badges { display: flex; gap: 8px; margin-top: 14px; flex-wrap: wrap; }
    .welcome-badge { display: flex; align-items: center; gap: 6px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.12); border-radius: 20px; padding: 5px 12px; font-size: 12px; font-weight: 600; color: rgba(255,255,255,0.75); font-family: var(--font-main); }
    .welcome-badge i { font-size: 12px; color: #FF6B8A; }
    .welcome-illus { position: relative; z-index: 1; flex-shrink: 0; display: flex; flex-direction: column; align-items: flex-end; gap: 10px; }
    .welcome-stat-chip { background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 12px 18px; text-align: center; min-width: 100px; }
    .welcome-stat-chip .n { font-size: 26px; font-weight: 800; color: #fff; font-family: var(--font-main); line-height: 1; }
    .welcome-stat-chip .l { font-size: 11px; color: rgba(255,255,255,0.5); font-weight: 500; margin-top: 3px; }

    /* ── STAT STRIP ── */
    .stat-strip { display: grid; grid-template-columns: repeat(4,1fr); gap: 14px; margin-bottom: 28px; }
    .stat-row { display: grid; grid-template-columns: repeat(4,1fr); gap: 14px; margin-bottom: 28px; }
    .stat-card { background: var(--bg-card); border: 1.5px solid var(--border); border-radius: 16px; padding: 20px; display: flex; align-items: center; gap: 14px; box-shadow: var(--shadow-sm); transition: all 0.2s ease; cursor: pointer; }
    .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); border-color: var(--red); }
    .stat-icon { width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
    .stat-icon.red    { background: var(--red-light); color: var(--red); }
    .stat-icon.blue   { background: #EFF6FF; color: #3B82F6; }
    .stat-icon.purple { background: #F5F3FF; color: #7C3AED; }
    .stat-icon.green  { background: #ECFDF5; color: #059669; }
    .stat-icon.amber  { background: #FFFBEB; color: #D97706; }
    .stat-num { font-size: 24px; font-weight: 800; color: var(--text-primary); font-family: var(--font-main); line-height: 1; }
    .stat-label { font-size: 12.5px; font-weight: 500; color: var(--text-secondary); margin-top: 3px; }

    /* ── CONTENT GRID ── */
    .content-grid { display: grid; grid-template-columns: 1fr 330px; gap: 24px; align-items: start; }

    /* ── SECTION HEADS ── */
    .section-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; }
    .section-title { font-size: 16px; font-weight: 800; color: var(--text-primary); font-family: var(--font-main); letter-spacing: -0.01em; }
    .section-link { font-size: 12.5px; font-weight: 600; color: var(--red); text-decoration: none; cursor: pointer; }
    .section-link:hover { text-decoration: underline; }
    .page-header { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 24px; }
    .page-title { font-size: 22px; font-weight: 800; color: var(--text-primary); font-family: var(--font-main); letter-spacing: -0.02em; }
    .page-sub { font-size: 13.5px; color: var(--text-muted); margin-top: 4px; }
    .section-header { margin-bottom: 20px; }
    .section-header h2 { font-size: 20px; font-weight: 800; color: var(--text-primary); font-family: var(--font-main); }
    .section-header p { font-size: 13.5px; color: var(--text-muted); margin-top: 4px; }

    /* ── FILTER BAR ── */
    .filter-bar { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 18px; align-items: center; }
    .cat-pill { padding: 6px 16px; border-radius: 20px; font-size: 12.5px; font-weight: 600; border: 1.5px solid var(--border); background: var(--bg-card); color: var(--text-secondary); cursor: pointer; transition: all 0.18s; font-family: var(--font-main); }
    .cat-pill.active { background: var(--red); color: #fff; border-color: var(--red); box-shadow: var(--shadow-red); }
    .cat-pill:hover:not(.active) { border-color: var(--red); color: var(--red); }
    .view-toggle { display: flex; gap: 4px; }
    .view-btn { width: 34px; height: 34px; border-radius: 9px; border: 1.5px solid var(--border); background: var(--bg-card); display: flex; align-items: center; justify-content: center; cursor: pointer; color: var(--text-muted); font-size: 14px; transition: all .15s; }
    .view-btn.active { border-color: var(--red); color: var(--red); background: var(--red-light); }

    /* ── EVENT CARDS ── */
    .events-list { display: flex; flex-direction: column; gap: 12px; }
    .events-list.grid-view { display: grid; grid-template-columns: repeat(auto-fill,minmax(290px,1fr)); gap: 14px; }
    .events-list.grid-view .event-card { display: flex !important; flex-direction: column; }
    .events-list.grid-view .event-color-bar { width: 100%; height: 5px; }
    .events-list.grid-view .event-banner-col { width: 100%; height: 160px; }
    .events-list.grid-view .event-banner-img { height: 160px; }
    .events-list.grid-view .event-icon-col { width: 100%; height: 100px; font-size: 38px; }
    .event-card { background: var(--bg-card); border: 1.5px solid var(--border); border-radius: 16px; overflow: hidden; display: flex; transition: all 0.22s ease; box-shadow: var(--shadow-sm); }
    .event-card:hover { box-shadow: var(--shadow-md); transform: translateY(-2px); border-color: #CBD5E1; }
    .event-color-bar { width: 5px; flex-shrink: 0; }
    .event-color-bar.academic { background: #3b82f6; } .event-color-bar.social { background: #9333ea; } .event-color-bar.sports { background: var(--red); } .event-color-bar.org { background: #ca8a04; }
    .event-icon-col { width: 80px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 28px; }
    .event-banner-col { width: 100px; flex-shrink: 0; overflow: hidden; }
    .event-banner-img { width: 100%; height: 100%; object-fit: cover; display: block; min-height: 80px; }
    .event-icon-col.academic { background: #EFF6FF; color: #3b82f6; } .event-icon-col.social { background: #F5F3FF; color: #9333ea; } .event-icon-col.sports { background: var(--red-light); color: var(--red); } .event-icon-col.org { background: #FFFBEB; color: #ca8a04; }
    .event-info { padding: 14px 16px; flex: 1; min-width: 0; }
    .event-cat-badge { display: inline-flex; align-items: center; height: var(--badge-h); padding: 0 10px; border-radius: 20px; font-size: 11px; font-weight: 700; margin-bottom: 6px; font-family: var(--font-main); }
    .badge-academic { background: #DBEAFE; color: #1D4ED8; } .badge-social { background: #EDE9FE; color: #7C3AED; } .badge-sports { background: #FEE2E2; color: #DC2626; } .badge-org { background: #FEF9C3; color: #A16207; }
    .event-title-text { font-size: 14.5px; font-weight: 700; color: var(--text-primary); margin-bottom: 5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-family: var(--font-main); }
    .event-meta-row { display: flex; flex-wrap: wrap; gap: 10px; font-size: 11.5px; color: var(--text-muted); }
    .event-meta-row span { display: flex; align-items: center; gap: 4px; }
    .event-actions { padding: 14px 16px 14px 0; display: flex; flex-direction: column; align-items: flex-end; justify-content: center; gap: 6px; flex-shrink: 0; }
    .btn-details { padding: 8px 18px; border-radius: 10px; background: linear-gradient(135deg, var(--red), #FF4D6D); color: #fff; border: none; font-size: 12px; font-weight: 700; cursor: pointer; transition: all .2s; white-space: nowrap; box-shadow: var(--shadow-red); font-family: var(--font-main); }
    .btn-details:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(217,22,54,0.38); }
    .btn-save { padding: 8px 18px; border-radius: 10px; background: none; color: var(--text-secondary); border: 1.5px solid var(--border); font-size: 12px; font-weight: 600; cursor: pointer; transition: all .15s; white-space: nowrap; font-family: var(--font-main); }
    .btn-save:hover { border-color: var(--red); color: var(--red); }
    .btn-save.saved { background: var(--red-light); color: var(--red); border-color: var(--red); }

    /* ── PANELS ── */
    .right-col { display: flex; flex-direction: column; gap: 18px; }
    .panel { background: var(--bg-card); border: 1.5px solid var(--border); border-radius: 18px; padding: 20px; box-shadow: var(--shadow-sm); }
    .panel-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
    .panel-title { font-size: 14px; font-weight: 800; color: var(--text-primary); font-family: var(--font-main); }
    .panel-link { font-size: 12px; color: var(--red); text-decoration: none; cursor: pointer; font-weight: 600; }
    .panel-link:hover { text-decoration: underline; }
    .week-item { display: flex; align-items: center; gap: 12px; padding: 9px 0; border-bottom: 1px solid var(--border-light); cursor: pointer; transition: all .15s; border-radius: 8px; }
    .week-item:last-child { border-bottom: none; }
    .week-item:hover { background: var(--bg-hover); padding-left: 8px; }
    .week-badge { width: 38px; height: 38px; border-radius: 10px; background: var(--red-light); color: var(--red); font-size: 13px; font-weight: 800; font-family: var(--font-main); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .week-name { font-size: 13px; font-weight: 600; color: var(--text-primary); font-family: var(--font-main); }
    .week-sub  { font-size: 11px; color: var(--text-muted); }
    .mini-cal-nav-btn { width: 28px; height: 28px; border-radius: 8px; border: 1.5px solid var(--border); background: none; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 13px; color: var(--text-secondary); transition: all .15s; }
    .mini-cal-nav-btn:hover { background: var(--red-light); border-color: var(--red); color: var(--red); }
    .mini-cal-grid { display: grid; grid-template-columns: repeat(7,1fr); gap: 2px; margin-top: 10px; }
    .mini-cal-day-label { font-size: 10px; color: var(--text-muted); text-align: center; padding: 4px 0; font-weight: 700; }
    .mini-cal-day { font-size: 12px; text-align: center; padding: 6px 2px; border-radius: 6px; cursor: pointer; color: var(--text-secondary); transition: all .15s; }
    .mini-cal-day:hover:not(.today) { background: var(--red-light); color: var(--red); }
    .mini-cal-day.today { background: var(--red); color: #fff; font-weight: 800; border-radius: 50%; }
    .mini-cal-day.has-event { color: var(--red); font-weight: 700; position: relative; }
    .mini-cal-day.has-event::after { content: ''; display: block; width: 4px; height: 4px; border-radius: 50%; background: var(--red); margin: 1px auto 0; }
    .mini-cal-day.today::after { background: rgba(255,255,255,0.7); }
    .mini-day-tooltip { position: absolute; bottom: calc(100% + 8px); left: 50%; transform: translateX(-50%); background: #1F2937; color: #fff; font-size: 10px; white-space: nowrap; padding: 4px 8px; border-radius: 6px; pointer-events: none; z-index: 600; opacity: 0; transition: opacity .15s; }
    .mini-cal-day.has-event:hover .mini-day-tooltip { opacity: 1; }
    .org-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .org-card { border: 1.5px solid var(--border); border-radius: 12px; padding: 10px 12px; display: flex; align-items: center; gap: 10px; cursor: pointer; transition: all .18s; }
    .org-card:hover { border-color: var(--red); background: var(--red-light); }
    .org-icon-wrap { width: 34px; height: 34px; border-radius: 9px; background: var(--bg-page); display: flex; align-items: center; justify-content: center; font-size: 16px; color: var(--text-secondary); flex-shrink: 0; }
    .org-name-text { font-size: 12px; font-weight: 700; color: var(--text-primary); font-family: var(--font-main); }
    .org-members-text { font-size: 10.5px; color: var(--text-muted); }

    /* ── EMPTY STATE ── */
    .empty-state { text-align: center; padding: 60px 20px; }
    .empty-state i { font-size: 48px; color: var(--text-muted); margin-bottom: 14px; display: block; }
    .empty-state h3 { font-size: 16px; font-weight: 700; color: var(--text-primary); margin-bottom: 6px; font-family: var(--font-main); }
    .empty-state p { font-size: 13.5px; color: var(--text-muted); }

    /* ── MY EVENTS ── */
    .my-event-item { background: var(--bg-card); border: 1.5px solid var(--border); border-radius: 14px; padding: 14px 18px; display: flex; align-items: center; gap: 14px; margin-bottom: 10px; box-shadow: var(--shadow-sm); transition: all .2s; }
    .my-event-item:hover { box-shadow: var(--shadow-md); transform: translateY(-1px); }
    .my-event-badge { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
    .my-event-name { font-size: 14px; font-weight: 700; color: var(--text-primary); font-family: var(--font-main); }
    .my-event-sub  { font-size: 12px; color: var(--text-muted); margin-top: 2px; }
    .my-event-actions { margin-left: auto; display: flex; gap: 6px; }
    .btn-unsave { padding: 6px 14px; border-radius: 9px; font-size: 12px; font-weight: 600; border: 1.5px solid var(--border); background: none; color: var(--text-secondary); cursor: pointer; transition: all .15s; font-family: var(--font-main); }
    .btn-unsave:hover { border-color: #dc2626; color: #dc2626; background: #fee2e2; }

    /* ── NOTIFICATIONS PANEL ── */
    .notif-panel { position: fixed; top: calc(var(--topnav-h) + var(--subnav-h)); right: 0; width: 360px; max-height: calc(100vh - var(--topnav-h) - var(--subnav-h)); background: var(--bg-card); border-left: 1.5px solid var(--border); box-shadow: -4px 0 24px rgba(15,23,42,0.1); z-index: 280; display: none; flex-direction: column; overflow: hidden; }
    .notif-panel.open { display: flex; }
    .notif-panel-header { padding: 18px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
    .notif-panel-title { font-size: 14px; font-weight: 800; color: var(--text-primary); font-family: var(--font-main); }
    .notif-panel-actions { display: flex; gap: 8px; }
    .notif-mark-all { font-size: 12px; color: var(--red); cursor: pointer; border: none; background: none; font-weight: 600; }
    .notif-close { background: none; border: none; cursor: pointer; font-size: 18px; color: var(--text-muted); }
    .notif-list { overflow-y: auto; flex: 1; }
    .notif-item { display: flex; gap: 12px; padding: 14px 20px; border-bottom: 1px solid var(--border-light); cursor: pointer; transition: background .15s; }
    .notif-item:hover { background: var(--bg-hover); }
    .notif-item.unread { background: #FFFBFB; }
    .notif-item-icon { width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
    .notif-item-icon.red { background: var(--red-light); color: var(--red); } .notif-item-icon.blue { background: #EFF6FF; color: #3b82f6; } .notif-item-icon.green { background: #ECFDF5; color: #059669; } .notif-item-icon.purple { background: #F5F3FF; color: #9333ea; }
    .notif-item-text { font-size: 13px; color: var(--text-primary); line-height: 1.5; }
    .notif-item-text strong { font-weight: 700; }
    .notif-item-time { font-size: 11px; color: var(--text-muted); margin-top: 3px; }
    .notif-unread-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--red); margin-top: 6px; flex-shrink: 0; }

    /* ── MODALS ── */
    .modal-overlay { position: fixed; inset: 0; background: rgba(15,23,42,0.65); backdrop-filter: blur(6px); z-index: 400; display: none; align-items: center; justify-content: center; }
    .modal-overlay.open { display: flex; animation: fadeIn .2s ease-out; }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
    .modal-box { background: var(--bg-card); border-radius: 22px; width: 100%; max-width: 500px; max-height: 88vh; overflow-y: auto; margin: 20px; animation: slideUp .3s cubic-bezier(0.16,1,0.3,1); box-shadow: 0 30px 60px -12px rgba(15,23,42,0.3); }
    @keyframes slideUp { from { transform: translateY(24px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
    .modal-banner { height: 140px; display: flex; align-items: center; justify-content: center; font-size: 52px; border-radius: 22px 22px 0 0; }
    .modal-banner.academic { background: #EFF6FF; color: #3b82f6; } .modal-banner.social { background: #F5F3FF; color: #9333ea; } .modal-banner.sports { background: var(--red-light); color: var(--red); } .modal-banner.org { background: #FFFBEB; color: #ca8a04; }
    .modal-body { padding: 24px 28px 32px; }
    .modal-cat-badge { margin-bottom: 8px; display: inline-flex; }
    .modal-title { font-size: 20px; font-weight: 800; color: var(--text-primary); margin-bottom: 14px; font-family: var(--font-main); }
    .modal-section-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: var(--text-muted); margin-bottom: 12px; }
    .modal-field-label { display: block; font-size: 12.5px; font-weight: 700; color: var(--text-primary); margin-bottom: 6px; font-family: var(--font-main); }
    .modal-input { width: 100%; padding: 10px 14px; border: 1.5px solid var(--border); border-radius: 11px; font-size: 14px; color: var(--text-primary); outline: none; background: #fff; transition: all 0.2s; font-family: var(--font-body); }
    .modal-input:focus { border-color: var(--red); box-shadow: 0 0 0 3px var(--red-light); }
    .modal-meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 18px; }
    .modal-meta-item { display: flex; align-items: flex-start; gap: 8px; font-size: 13px; color: var(--text-secondary); }
    .modal-meta-item i { margin-top: 2px; color: var(--red); }
    .modal-desc { font-size: 13.5px; color: var(--text-secondary); line-height: 1.75; margin-bottom: 20px; }
    .modal-footer { display: flex; gap: 10px; margin-top: 20px; }
    .btn-join { flex: 1; padding: 12px; border-radius: 12px; background: linear-gradient(135deg, var(--red), #FF4D6D); color: #fff; border: none; font-size: 14px; font-weight: 700; cursor: pointer; transition: all .2s; box-shadow: var(--shadow-red); font-family: var(--font-main); }
    .btn-join:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(217,22,54,0.38); }
    .btn-join.joined { background: #ECFDF5; color: #059669; border: 1.5px solid #059669; box-shadow: none; }
    .btn-modal-save { padding: 12px 18px; border-radius: 12px; border: 1.5px solid var(--border); background: none; color: var(--text-secondary); font-size: 14px; font-weight: 600; cursor: pointer; transition: all .15s; font-family: var(--font-main); }
    .btn-modal-save:hover { border-color: var(--red); color: var(--red); }
    .btn-modal-close { position: absolute; top: 14px; right: 14px; width: 34px; height: 34px; border-radius: 50%; background: rgba(0,0,0,0.3); border: none; color: #fff; font-size: 16px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: background .15s; }
    .btn-modal-close:hover { background: rgba(0,0,0,0.5); }
    .modal-banner-wrap { position: relative; }
    .pw-eye-btn { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--text-muted); font-size: 15px; }

    /* ── TOAST ── */
    .toast-container { position: fixed; bottom: 24px; right: 24px; z-index: 500; display: flex; flex-direction: column; gap: 8px; }
    .toast { background: #0F172A; color: #fff; padding: 13px 20px; border-radius: 14px; font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 10px; animation: slideIn .25s ease; box-shadow: var(--shadow-lg); min-width: 240px; font-family: var(--font-body); }
    .toast.success i { color: #34D399; } .toast.info i { color: #60A5FA; } .toast.warning i { color: #FBBF24; }
    @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

    /* ── CALENDAR OVERRIDES ── */
    .fc-daygrid-event { cursor: pointer !important; border-radius: 5px !important; font-size: 11px !important; font-weight: 600 !important; padding: 2px 6px !important; transition: transform .15s, box-shadow .15s !important; }
    .fc-daygrid-event:hover { transform: translateY(-1px) !important; box-shadow: 0 3px 10px rgba(0,0,0,0.18) !important; }
    .cal-event-popup { position: absolute; background: #fff; border: 1.5px solid var(--border); border-radius: 16px; box-shadow: var(--shadow-lg); padding: 16px 18px; width: 250px; z-index: 500; animation: slideUp .18s ease; pointer-events: auto; }
    .cal-popup-banner { width: 100%; height: 68px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 30px; margin-bottom: 10px; }
    .cal-popup-banner.academic { background: #EFF6FF; } .cal-popup-banner.social { background: #F5F3FF; } .cal-popup-banner.sports { background: var(--red-light); } .cal-popup-banner.org { background: #FFFBEB; }
    .cal-popup-cat { display: inline-flex; align-items: center; height: 20px; padding: 0 8px; border-radius: 20px; font-size: 10px; font-weight: 700; margin-bottom: 6px; font-family: var(--font-main); }
    .cal-popup-title { font-size: 13px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px; line-height: 1.35; font-family: var(--font-main); }
    .cal-popup-meta { display: flex; flex-direction: column; gap: 4px; font-size: 11px; color: var(--text-muted); margin-bottom: 12px; }
    .cal-popup-meta span { display: flex; align-items: center; gap: 5px; }
    .cal-popup-btn { width: 100%; padding: 9px; border-radius: 9px; background: linear-gradient(135deg, var(--red), #FF4D6D); color: #fff; border: none; font-size: 12px; font-weight: 700; cursor: pointer; transition: all .15s; font-family: var(--font-main); }
    .cal-popup-btn:hover { transform: translateY(-1px); }
    #calendarEl .fc-toolbar-title { font-size: 16px; font-weight: 800; font-family: var(--font-main); }
    #calendarEl .fc-button { background: linear-gradient(135deg, var(--red), #FF4D6D) !important; border-color: var(--red) !important; font-size: 12px; font-weight: 700; }
    #calendarEl .fc-button:hover { background: var(--red-dark) !important; border-color: var(--red-dark) !important; }

    /* ── DROPDOWN ── */
    .dropdown { position: relative; }
    .dropdown-menu { display: none; position: absolute; right: 0; top: calc(100% + 10px); background: rgba(255,255,255,0.97); backdrop-filter: blur(16px); border: 1.5px solid var(--border); border-radius: 14px; box-shadow: var(--shadow-lg); min-width: 200px; z-index: 400; padding: 8px; animation: dropdownFadeIn .2s ease; }
    @keyframes dropdownFadeIn { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: translateY(0); } }
    .dropdown-menu.show { display: block; }
    .dropdown-item { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 10px; font-size: 13.5px; font-weight: 500; color: var(--text-secondary); text-decoration: none; cursor: pointer; transition: all .15s ease; font-family: var(--font-body); }
    .dropdown-item i { font-size: 16px; }
    .dropdown-item:hover { background: var(--bg-hover); color: var(--red); }
    .dropdown-item.text-danger:hover { background: #fee2e2; color: #b91c1c; }
    .dropdown-divider { border: none; border-top: 1.5px solid var(--border-light); margin: 6px 0; }

    /* ── ALERTS / HELPERS ── */
    .alert { border-radius: 12px; padding: 14px 20px; font-size: 14px; font-weight: 500; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; box-shadow: var(--shadow-sm); }
    .alert-success { background: #ECFDF5; border: 1.5px solid #A7F3D0; color: #065F46; }
    .alert-error   { background: #FEF2F2; border: 1.5px solid #FECACA; color: #991B1B; }
    .alert-info    { background: #EFF6FF; border: 1.5px solid #BFDBFE; color: #1E40AF; }
    .btn-primary-admin { background: linear-gradient(135deg, var(--red), #FF4D6D); color: #fff; border: none; padding: 10px 20px; border-radius: 10px; font-size: 14px; font-weight: 700; cursor: pointer; transition: all .2s; display: inline-flex; align-items: center; gap: 8px; box-shadow: var(--shadow-red); width: 100%; justify-content: center; font-family: var(--font-main); }
    .btn-primary-admin:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(217,22,54,0.38); }

    /* ── RESPONSIVE ── */
    @media (max-width: 1280px) { .content-grid { grid-template-columns: 1fr; } .right-col { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; } }
    @media (max-width: 900px) { .stat-strip,.stat-row { grid-template-columns: 1fr 1fr; } .welcome-illus { display: none; } .student-main,.main { padding: 20px 20px 48px; } .nav-search { width: 220px; } }
    @media (max-width: 640px) { .right-col { grid-template-columns: 1fr; } .student-main,.main { padding: 16px 14px 48px; } .nav-search { display: none; } .welcome-hero { padding: 22px 20px; } .welcome-name { font-size: 22px; } .subnav,.topnav { padding: 0 14px; } }
    @media (max-width: 480px) { .stat-strip,.stat-row { grid-template-columns: 1fr; } }

    /* ── SCROLLBARS ── */
    ::-webkit-scrollbar { width: 5px; height: 5px; } ::-webkit-scrollbar-track { background: transparent; } ::-webkit-scrollbar-thumb { background: #CBD5E1; border-radius: 4px; } ::-webkit-scrollbar-thumb:hover { background: #94A3B8; }
    button:focus-visible, a:focus-visible, input:focus-visible { outline: 2.5px solid var(--red); outline-offset: 2px; }
  </style>
</head>
