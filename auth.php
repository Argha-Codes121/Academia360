<?php
// ============================================================
// Academia360 — Authentication Helpers
// ============================================================

/**
 * Redirect if not logged in.
 */
function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/login.php?next=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}

/**
 * Redirect if user does not have the required role.
 * Admins may also access faculty pages (they are both).
 */
function require_role(string $role): void {
    require_login();
    $user_role = $_SESSION['role'] ?? '';
    // Admin can also be treated as faculty
    if ($user_role === $role) return;
    if ($role === 'faculty' && $user_role === 'admin') return;
    // Redirect unauthorised users
    header('Location: ' . BASE_URL . '/login.php?error=unauthorized');
    exit;
}

/**
 * Return current session user array.
 */
function current_user(): array {
    return [
        'id'            => (int)($_SESSION['user_id']    ?? 0),
        'name'          => $_SESSION['name']             ?? '',
        'email'         => $_SESSION['email']            ?? '',
        'role'          => $_SESSION['role']             ?? '',
        'department_id' => (int)($_SESSION['department_id'] ?? 0),
    ];
}

/**
 * Store a flash message in session (shown once on next page).
 */
function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = compact('type', 'message');
}

/**
 * Return HTML for a flash message if one exists, then clear it.
 */
function get_flash(): string {
    if (empty($_SESSION['flash'])) return '';
    $f    = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $icon = match($f['type']) {
        'success' => '✅', 'danger' => '❌', 'warning' => '⚠️', default => 'ℹ️'
    };
    return '<div class="alert alert-' . htmlspecialchars($f['type']) . '">'
         . '<span class="alert-icon">' . $icon . '</span>'
         . '<span>' . htmlspecialchars($f['message']) . '</span>'
         . '</div>';
}

/**
 * Safely redirect with Location header.
 */
function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

/**
 * Quick HTML escape helper.
 */
function e(mixed $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
