<?php
/**
 * get_courses_by_dept.php — Public endpoint
 *
 * GET ?dept_id=5          → courses for one department
 * GET ?all=1              → all courses (with dept_code) for cross-dept dropdowns
 *
 * Response: [{id, code, name, level, dept_code?}, ...]
 */
require_once 'config.php';
header('Content-Type: application/json');

// All courses across departments (for "course only" eligibility)
if (!empty($_GET['all'])) {
    try {
        $stmt = $pdo->query("
            SELECT c.id, c.code, c.name, c.level, d.code AS dept_code
            FROM courses c
            JOIN departments d ON c.department_id = d.id
            ORDER BY d.code ASC, c.level ASC, c.code ASC
        ");
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        echo json_encode([]);
    }
    exit;
}

// Courses for a specific department
$dept_id = (int)($_GET['dept_id'] ?? 0);
if (!$dept_id) {
    echo json_encode([]);
    exit;
}

try {
    $stmt = $pdo->prepare(
        "SELECT id, code, name, level FROM courses WHERE department_id = ? ORDER BY level ASC, code ASC"
    );
    $stmt->execute([$dept_id]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
} catch (PDOException $e) {
    echo json_encode([]);
}
