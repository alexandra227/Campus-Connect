<?php
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'msg' => 'Not logged in']);
    exit;
}

$user_id   = (int)$_SESSION['user_id'];
$full_name = trim($_POST['full_name']  ?? '');
$year_level= trim($_POST['year_level'] ?? '');
$course_id = !empty($_POST['course_id']) ? (int)$_POST['course_id'] : null;
$bio       = trim($_POST['bio']        ?? '');

if (!$full_name) {
    echo json_encode(['success' => false, 'msg' => 'Full name is required']);
    exit;
}

// Resolve course code from course_id for the legacy 'course' text column
$course_code = null;
if ($course_id) {
    try {
        $cs = $pdo->prepare("SELECT code FROM courses WHERE id = ?");
        $cs->execute([$course_id]);
        $cr = $cs->fetch(PDO::FETCH_ASSOC);
        if ($cr) $course_code = $cr['code'];
    } catch (PDOException $e) {}
}

try {
    // Department is NOT updated here — locked after signup, only admin can change it
    $stmt = $pdo->prepare("
        UPDATE users
        SET full_name  = ?,
            year_level = ?,
            course_id  = ?,
            course     = ?,
            bio        = ?
        WHERE id = ?
    ");
    $stmt->execute([
        $full_name,
        $year_level  ?: null,
        $course_id,
        $course_code ?: null,
        $bio         ?: null,
        $user_id,
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'msg' => 'Database error. Please try again.']);
    exit;
}

$_SESSION['full_name'] = $full_name;

// Re-fetch the updated row for response
try {
    $upd = $pdo->prepare("
        SELECT u.*, d.name AS department_name, d.code AS dept_code,
               c.code AS course_code, c.name AS course_name
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN courses     c ON u.course_id     = c.id
        WHERE u.id = ?
    ");
    $upd->execute([$user_id]);
    $row = $upd->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $row = ['full_name' => $full_name, 'dept_code' => '', 'year_level' => $year_level, 'course_code' => ''];
}

echo json_encode([
    'success'      => true,
    'msg'          => 'Profile updated successfully.',
    'full_name'    => $row['full_name'],
    'initial'      => strtoupper(substr($row['full_name'], 0, 1)),
    'year_level'   => $row['year_level'] ?? '',
    'course_code'  => $row['course_code'] ?? $row['course'] ?? '',
    'course'       => $row['course_code'] ?? $row['course'] ?? '',  // JS compat
    'college_code' => $row['dept_code'] ?? 'WMSU',
]);
