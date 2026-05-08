<?php
// Staff Header Component
if (!isset($_SESSION['user_id'])) {
    header('Location: /CAMPUS_CONNECT/login.php');
    exit;
}

$user_id   = (int)$_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Staff';
$role      = $_SESSION['role'] ?? 'staff';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard – CampusConnect</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/staff.css?v=<?= time() ?>">
</head>
<body>
<header class="staff-header">
    <div class="header-left">
        <button class="btn btn-sm" onclick="toggleSidebar()">
            <i class="bi bi-list"></i>
        </button>
        <span class="brand">CampusConnect</span>
    </div>
    <div class="header-right">
        <span class="text-muted">Welcome, <?= htmlspecialchars($user_name) ?></span>
        <a href="/CAMPUS_CONNECT/logout.php" class="btn btn-sm btn-outline-danger">Logout</a>
    </div>
</header>
