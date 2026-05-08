<?php
session_start();
require_once '../config.php';
require_once '../db_functions.php';
require_login('student');

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("
  SELECT u.*, d.name AS department_name, d.code AS dept_code,
         c.code AS course_code, c.name AS course_name
  FROM users u
  LEFT JOIN departments d ON u.department_id = d.id
  LEFT JOIN courses     c ON u.course_id     = c.id
  WHERE u.id = ?
");
$stmt->execute([$user_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) { session_destroy(); header('Location: ../login.php'); exit; }

$studentName      = $student['full_name'] ?? 'Student';
$studentFirstName = explode(' ', $studentName)[0];
$studentInitial   = strtoupper(substr($studentName, 0, 1));

$deptCode    = $student['dept_code']    ?? '';
$yearLevel   = $student['year_level']   ?? '';
$courseLabel = $student['course_code']  ?? $student['course'] ?? $deptCode ?? 'WMSU';
if ($deptCode === 'CICT') $deptCode = 'CCS';
if (!$courseLabel) $courseLabel = $deptCode ?: 'WMSU';

$studentYear = trim($yearLevel . ($yearLevel && $courseLabel ? ' · ' : '') . $courseLabel, ' · ');
$studentCourseId = (int)($student['course_id'] ?? 0);
$activePage  = 'dashboard';
$filterCat   = isset($_GET['cat']) ? htmlspecialchars($_GET['cat']) : null;
?>
<?php include 'Header.php'; ?>
<body>
<div class="toast-container" id="toastContainer"></div>
<?php include 'Modals.php'; ?>
<?php include 'Navbar.php'; ?>
<?php include 'Notification.php'; ?>

<!-- Full-width layout, no sidebar -->
<div class="student-layout">
  <main class="student-main">
    <?php include 'Dashboard.php'; ?>
  </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/notifications.js"></script>
<script src="js/app.js"></script>

<script>
function confirmLogout() {
  if (confirm("Are you sure you want to sign out?")) {
    window.location.href = '../logout.php';
  }
  return false;
}
</script>

<?php if ($filterCat): ?>
<script>
  document.addEventListener('DOMContentLoaded', function() { filterCat(null, '<?= $filterCat ?>'); });
</script>
<?php endif; ?>
</body>
</html>
