<?php
// index.php — Landing redirect
session_start();
$base = 'http://localhost/academia360';
if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? '';
    $map  = ['admin' => '/admin/dashboard.php', 'faculty' => '/faculty/dashboard.php', 'student' => '/student/dashboard.php'];
    header('Location: ' . $base . ($map[$role] ?? '/login.php'));
} else {
    header('Location: ' . $base . '/login.php');
}
exit;
