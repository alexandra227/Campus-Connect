<?php
/**
 * event_detail.php — Public event detail page for students
 * Shows banner, description, gallery, and downloadable attachments.
 * Access: ?id=<event_id>
 */
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db_functions.php';
require_login('student');

$event_id = (int)($_GET['id'] ?? 0);
if (!$event_id) {
    header('Location: events.php');
    exit;
}

// Load event
$stmt = $pdo->prepare("
    SELECT e.*,
           u.full_name  AS organizer_name,
           o.name       AS org_name,
           o.acronym    AS org_acronym,
           d.name       AS dept_name,
           (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS attendee_count
    FROM   events e
    LEFT JOIN users         u ON e.organizer_id = u.id
    LEFT JOIN organizations o ON e.org_id       = o.id
    LEFT JOIN departments   d ON e.department_id = d.id
    WHERE  e.id = ? AND e.status = 'approved'
");
$stmt->execute([$event_id]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    header('Location: events.php');
    exit;
}

// Load gallery
$gallery = $pdo->prepare("SELECT * FROM event_gallery WHERE event_id = ? ORDER BY sort_order ASC");
$gallery->execute([$event_id]);
$gallery_items = $gallery->fetchAll(PDO::FETCH_ASSOC);

// Load attachments
$atts = $pdo->prepare("SELECT * FROM event_attachments WHERE event_id = ? ORDER BY uploaded_at ASC");
$atts->execute([$event_id]);
$attachments = $atts->fetchAll(PDO::FETCH_ASSOC);

$user_id = (int)$_SESSION['user_id'];
$is_joined = (bool)$pdo->prepare("SELECT 1 FROM registrations WHERE event_id=? AND user_id=?")
                        ->execute([$event_id, $user_id]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($event['title']) ?> – CampusConnect</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { font-family: 'Segoe UI', sans-serif; background: #f5f6fa; margin: 0; color: #1a1a2e; }

    /* ── Banner ── */
    .event-banner {
      width: 100%; max-height: 340px; object-fit: cover;
      display: block; border-bottom: 3px solid #e63946;
    }
    .banner-placeholder {
      height: 180px; background: linear-gradient(135deg,#e63946 0%,#c1121f 100%);
      display: flex; align-items: center; justify-content: center;
    }
    .banner-placeholder i { font-size: 3rem; color: rgba(255,255,255,.5); }

    /* ── Content wrapper ── */
    .container { max-width: 860px; margin: 0 auto; padding: 28px 20px 60px; }

    .event-title { font-size: 1.7rem; font-weight: 700; margin: 20px 0 6px; }
    .event-meta  { display: flex; flex-wrap: wrap; gap: 14px; color: #64748b; font-size: .88rem; margin-bottom: 20px; }
    .event-meta span { display: flex; align-items: center; gap: 5px; }

    .section-title { font-size: 1rem; font-weight: 700; margin: 32px 0 12px;
                     display: flex; align-items: center; gap: 8px; }
    .section-title::after { content:''; flex:1; height:1px; background:#e5e7eb; }

    /* ── Gallery grid ── */
    .gallery-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
      gap: 10px;
    }
    .gallery-grid img {
      width: 100%; aspect-ratio: 4/3; object-fit: cover;
      border-radius: 8px; cursor: pointer;
      transition: transform .2s, box-shadow .2s;
      border: 1px solid #e5e7eb;
    }
    .gallery-grid img:hover { transform: scale(1.03); box-shadow: 0 4px 16px rgba(0,0,0,.12); }

    /* ── Lightbox ── */
    #lightbox {
      display: none; position: fixed; inset: 0;
      background: rgba(0,0,0,.88); z-index: 9999;
      align-items: center; justify-content: center;
    }
    #lightbox.open { display: flex; }
    #lightbox img { max-width: 90vw; max-height: 88vh; border-radius: 8px; }
    #lightbox-close {
      position: absolute; top: 20px; right: 24px;
      color: #fff; font-size: 2rem; cursor: pointer; line-height: 1;
    }
    #lightbox-prev, #lightbox-next {
      position: absolute; top: 50%; transform: translateY(-50%);
      color: #fff; font-size: 2rem; cursor: pointer; background: rgba(255,255,255,.1);
      border: none; border-radius: 50%; width: 48px; height: 48px;
      display: flex; align-items: center; justify-content: center;
    }
    #lightbox-prev { left: 16px; }
    #lightbox-next { right: 16px; }

    /* ── Attachments ── */
    .attachment-item {
      display: flex; align-items: center; gap: 12px;
      padding: 12px 14px; background: #fff;
      border: 1px solid #e5e7eb; border-radius: 8px; margin-bottom: 8px;
      text-decoration: none; color: inherit;
      transition: border-color .2s, box-shadow .2s;
    }
    .attachment-item:hover { border-color: #e63946; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
    .attachment-item i { font-size: 1.4rem; color: #e63946; flex-shrink: 0; }
    .att-name { font-size: .9rem; font-weight: 600; }
    .att-size { font-size: .78rem; color: #9ca3af; }
    .att-dl   { margin-left: auto; font-size: .8rem; color: #e63946; font-weight: 600; }

    .back-link { display: inline-flex; align-items: center; gap: 6px;
                 color: #64748b; font-size: .88rem; text-decoration: none; margin-bottom: 4px; }
    .back-link:hover { color: #e63946; }
  </style>
</head>
<body>

<!-- Banner -->
<?php if (!empty($event['banner_path'])): ?>
  <img src="<?= htmlspecialchars($event['banner_path']) ?>" alt="Event banner" class="event-banner">
<?php else: ?>
  <div class="banner-placeholder"><i class="bi bi-calendar-event"></i></div>
<?php endif; ?>

<div class="container">
  <a href="events.php" class="back-link"><i class="bi bi-arrow-left"></i> Back to Events</a>

  <h1 class="event-title"><?= htmlspecialchars($event['title']) ?></h1>

  <div class="event-meta">
    <span><i class="bi bi-calendar3"></i> <?= date('F j, Y', strtotime($event['event_date'])) ?></span>
    <span><i class="bi bi-clock"></i> <?= date('g:i A', strtotime($event['event_date'])) ?></span>
    <?php if ($event['location']): ?>
    <span><i class="bi bi-geo-alt"></i> <?= htmlspecialchars($event['location']) ?></span>
    <?php endif; ?>
    <span><i class="bi bi-people"></i> <?= $event['attendee_count'] ?>/<?= $event['max_attendees'] ?> registered</span>
    <?php if ($event['org_name']): ?>
    <span><i class="bi bi-building"></i> <?= htmlspecialchars($event['org_name']) ?></span>
    <?php endif; ?>
  </div>

  <?php if ($event['description']): ?>
  <div class="section-title"><i class="bi bi-text-paragraph"></i> About this event</div>
  <p style="line-height:1.7;color:#374151;"><?= nl2br(htmlspecialchars($event['description'])) ?></p>
  <?php endif; ?>

  <!-- Gallery -->
  <?php if (!empty($gallery_items)): ?>
  <div class="section-title"><i class="bi bi-images"></i> Gallery</div>
  <div class="gallery-grid" id="galleryGrid">
    <?php foreach ($gallery_items as $idx => $img): ?>
    <img src="<?= htmlspecialchars($img['file_path']) ?>"
         alt="<?= htmlspecialchars($img['caption'] ?? 'Gallery photo') ?>"
         onclick="openLightbox(<?= $idx ?>)" loading="lazy">
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Attachments -->
  <?php if (!empty($attachments)): ?>
  <div class="section-title"><i class="bi bi-paperclip"></i> Attachments</div>
  <?php foreach ($attachments as $att):
    $icon = match(true) {
      str_contains($att['mime_type'], 'pdf')        => 'bi-file-earmark-pdf',
      str_contains($att['mime_type'], 'word')       => 'bi-file-earmark-word',
      str_contains($att['mime_type'], 'excel')      ,
      str_contains($att['mime_type'], 'spreadsheet')=> 'bi-file-earmark-excel',
      str_contains($att['mime_type'], 'powerpoint') ,
      str_contains($att['mime_type'], 'presentation')=> 'bi-file-earmark-ppt',
      default                                        => 'bi-file-earmark',
    };
    $kb = number_format($att['file_size'] / 1024, 1);
  ?>
  <a href="<?= htmlspecialchars($att['file_path']) ?>" target="_blank" class="attachment-item" download="<?= htmlspecialchars($att['original_name']) ?>">
    <i class="bi <?= $icon ?>"></i>
    <div>
      <div class="att-name"><?= htmlspecialchars($att['original_name']) ?></div>
      <div class="att-size"><?= $kb ?> KB</div>
    </div>
    <span class="att-dl"><i class="bi bi-download"></i> Download</span>
  </a>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Lightbox -->
<div id="lightbox">
  <span id="lightbox-close" onclick="closeLightbox()">&times;</span>
  <button id="lightbox-prev" onclick="shiftLightbox(-1)"><i class="bi bi-chevron-left"></i></button>
  <img id="lightbox-img" src="" alt="">
  <button id="lightbox-next" onclick="shiftLightbox(1)"><i class="bi bi-chevron-right"></i></button>
</div>

<script>
const galleryItems = <?= json_encode(array_map(fn($g) => $g['file_path'], $gallery_items)) ?>;
let currentIdx = 0;

function openLightbox(idx) {
  currentIdx = idx;
  document.getElementById('lightbox-img').src = galleryItems[idx];
  document.getElementById('lightbox').classList.add('open');
}
function closeLightbox() {
  document.getElementById('lightbox').classList.remove('open');
}
function shiftLightbox(dir) {
  currentIdx = (currentIdx + dir + galleryItems.length) % galleryItems.length;
  document.getElementById('lightbox-img').src = galleryItems[currentIdx];
}
document.getElementById('lightbox').addEventListener('click', function(e) {
  if (e.target === this) closeLightbox();
});
document.addEventListener('keydown', e => {
  if (!document.getElementById('lightbox').classList.contains('open')) return;
  if (e.key === 'Escape') closeLightbox();
  if (e.key === 'ArrowLeft')  shiftLightbox(-1);
  if (e.key === 'ArrowRight') shiftLightbox(1);
});
</script>
</body>
</html>
