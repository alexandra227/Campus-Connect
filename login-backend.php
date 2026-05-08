<?php
header('Content-Type: application/json');
require_once 'config.php';
require_once 'db_functions.php';
require_once 'audit_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'login') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $user = authenticate($pdo, $email, $password);

    if ($user) {
      // Block suspended users
      if (($user['status'] ?? 'active') === 'suspended') {
        echo json_encode(['success' => false, 'message' => 'Your account has been suspended. Please contact the administrator.']);
        exit;
      }
      log_login($pdo, $user['id'], 'success');
      echo json_encode(['success' => true, 'redirect' => match($user['role']) {
        'admin'     => 'admin/admin.php',
        'organizer' => 'organizer/organizer.php',
        'officer'   => 'officer/officer.php',
        'staff'     => 'staff/staff.php',
        default     => 'student/student.php',
      }]);
    } else {
      $s = $pdo->prepare("SELECT id FROM users WHERE email = ?");
      $s->execute([$email]);
      $uid = $s->fetchColumn();
      if ($uid) { log_login($pdo, (int)$uid, 'failed'); }
      echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
    }

  } elseif ($action === 'signup') {
    $name          = trim($_POST['name']          ?? '');
    $email         = trim($_POST['email']         ?? '');
    $password      = password_hash($_POST['password'] ?? '', PASSWORD_DEFAULT);
    $department_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
    $course        = trim($_POST['course']        ?? '') ?: null;
    $course_id     = !empty($_POST['course_id'])  ? (int)$_POST['course_id']  : null;
    $student_id    = trim($_POST['student_id']    ?? '') ?: null;
    $year_level    = trim($_POST['year_level']    ?? '') ?: null;

    // Validate required fields
    if (!$name || !$email || !$student_id) {
      echo json_encode(['success' => false, 'message' => 'Name, email, and student ID are required.']);
      exit;
    }

    // Validate year_level against allowed ENUM values
    $allowed_years = ['1st Year','2nd Year','3rd Year','4th Year','5th Year','Graduate'];
    if ($year_level && !in_array($year_level, $allowed_years)) { $year_level = null; }

    // If course_id given, resolve course text from it
    if ($course_id && !$course) {
      try {
        $cs = $pdo->prepare("SELECT code FROM courses WHERE id = ?");
        $cs->execute([$course_id]);
        $cr = $cs->fetch(PDO::FETCH_ASSOC);
        if ($cr) $course = $cr['code'];
      } catch (PDOException $e) { /* ignore */ }
    }

    try {
      $stmt = $pdo->prepare("
          INSERT INTO users
            (full_name, email, password, role, department_id, course, course_id, year_level, student_id)
          VALUES
            (?, ?, ?, 'student', ?, ?, ?, ?, ?)
      ");
      $stmt->execute([$name, $email, $password, $department_id, $course, $course_id, $year_level, $student_id]);
      $new_id = (int)$pdo->lastInsertId();
      audit_log($pdo, $new_id, 'user.signup', 'user', $new_id, $name, 'Self-registered via signup form');
      echo json_encode(['success' => true]);
    } catch (PDOException $e) {
      echo json_encode(['success' => false, 'message' => 'Email already exists or student ID already in use.']);
    }
  }
}
?>
