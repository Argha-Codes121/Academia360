<?php
// includes/header.php
// Required vars: $page_title (string), $user (array), $active_nav (string)
$role     = $user['role']  ?? '';
$dept_id  = $user['department_id'] ?? 0;
$role_cls = htmlspecialchars($role);
$base     = BASE_URL;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Academia360 – University Management System">
    <title><?= e($page_title) ?> — Academia360</title>
    <link rel="stylesheet" href="<?= $base ?>/assets/style.css?v=3">
    <script>
    /* Tab-isolation guard: new-tab URL access requires re-login */
    (function () {
        var serverToken = <?= json_encode($_SESSION['tab_token'] ?? '') ?>;
        if (serverToken !== '') {
            var tabToken = sessionStorage.getItem('a360_tab_token');
            if (tabToken !== serverToken) {
                sessionStorage.removeItem('a360_tab_token');
                window.location.replace(<?= json_encode(BASE_URL . '/login.php') ?>);
            }
        }
    })();
    </script>
</head>
<body>
<div class="layout">

<!-- Sidebar -->
<aside class="sidebar">
    <div class="sidebar-brand">
        <span class="logo">🎓 Academia360</span>
        <span class="tagline">University Management</span>
    </div>

    <div class="sidebar-user">
        <div class="avatar <?= $role_cls ?>"><?= avatar_char($user['name']) ?></div>
        <div class="user-info">
            <div class="user-name"><?= e($user['name']) ?></div>
            <div class="user-role">
                <span class="badge badge-role-<?= $role_cls ?>"><?= e(ucfirst($role)) ?></span>
            </div>
        </div>
    </div>

    <?php if ($role === 'admin'): ?>
    <!-- ADMIN NAVIGATION -->
    <div class="nav-section">
        <span class="nav-section-label">🛡 Admin Panel</span>
        <a class="nav-link admin-link <?= $active_nav === 'dashboard' ? 'active' : '' ?>"
           href="<?= $base ?>/admin/dashboard.php">
            <span class="nav-icon">🏠</span> Dashboard
        </a>
        <a class="nav-link admin-link <?= $active_nav === 'assign_faculty' ? 'active' : '' ?>"
           href="<?= $base ?>/admin/assign_faculty.php">
            <span class="nav-icon">👨‍🏫</span> Assign Faculty
        </a>
        <a class="nav-link admin-link <?= $active_nav === 'assign_students' ? 'active' : '' ?>"
           href="<?= $base ?>/admin/assign_students.php">
            <span class="nav-icon">🎓</span> Enroll Students
        </a>
        <a class="nav-link admin-link <?= $active_nav === 'manage_seats' ? 'active' : '' ?>"
           href="<?= $base ?>/admin/manage_seats.php">
            <span class="nav-icon">💺</span> Manage Seats
        </a>
        <a class="nav-link admin-link <?= $active_nav === 'dept_results' ? 'active' : '' ?>"
           href="<?= $base ?>/admin/dept_results.php">
            <span class="nav-icon">📊</span> Dept. Results
        </a>
        <div class="nav-divider"></div>
        <span class="nav-section-label">📚 My Sections</span>
        <a class="nav-link faculty-link <?= $active_nav === 'fac_dashboard' ? 'active' : '' ?>"
           href="<?= $base ?>/faculty/dashboard.php">
            <span class="nav-icon">📋</span> Faculty Dashboard
        </a>
    </div>

    <?php elseif ($role === 'faculty'): ?>
    <!-- FACULTY NAVIGATION -->
    <div class="nav-section">
        <span class="nav-section-label">📚 Faculty Panel</span>
        <a class="nav-link faculty-link <?= $active_nav === 'dashboard' ? 'active' : '' ?>"
           href="<?= $base ?>/faculty/dashboard.php">
            <span class="nav-icon">🏠</span> Dashboard
        </a>
        <a class="nav-link faculty-link <?= $active_nav === 'my_sections' ? 'active' : '' ?>"
           href="<?= $base ?>/faculty/dashboard.php">
            <span class="nav-icon">📋</span> My Sections
        </a>
    </div>

    <?php elseif ($role === 'student'): ?>
    <!-- STUDENT NAVIGATION -->
    <div class="nav-section">
        <span class="nav-section-label">🎓 Student Panel</span>
        <a class="nav-link student-link <?= $active_nav === 'dashboard' ? 'active' : '' ?>"
           href="<?= $base ?>/student/dashboard.php">
            <span class="nav-icon">🏠</span> Dashboard
        </a>
        <a class="nav-link student-link <?= $active_nav === 'courses' ? 'active' : '' ?>"
           href="<?= $base ?>/student/dashboard.php">
            <span class="nav-icon">📖</span> My Courses
        </a>
        <a class="nav-link student-link <?= $active_nav === 'overall' ? 'active' : '' ?>"
           href="<?= $base ?>/student/overall_result.php">
            <span class="nav-icon">📈</span> Overall Result
        </a>
    </div>
    <?php endif; ?>

    <div class="sidebar-footer">
        <a class="btn-logout" href="<?= $base ?>/logout.php">
            <span>🚪</span> Logout
        </a>
    </div>
</aside>

<!-- Main Content -->
<main class="main-content" data-tabs>
<?php
