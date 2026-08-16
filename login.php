<?php
session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';


$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password =      $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password.';
    } else {
        // Fetch user by email (case-insensitive via LOWER())
        $stmt = $pdo->prepare(
            "SELECT id, name, email, password_hash, role, department_id, is_active
             FROM users
             WHERE LOWER(email) = LOWER(?)"
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = 'No account found with that email.';
        } elseif (!$user['is_active']) {
            $error = 'Your account has been deactivated. Contact admin.';
        } elseif (!password_verify($password, $user['password_hash'])) {
            $error = 'Incorrect password.';
        } else {
            // Successful login — clear any existing session then create a fresh one
            session_unset();
            session_regenerate_id(true);
            $_SESSION['user_id']       = $user['id'];
            $_SESSION['name']          = $user['name'];
            $_SESSION['email']         = $user['email'];
            $_SESSION['role']          = $user['role'];
            $_SESSION['department_id'] = $user['department_id'];

            // Generate a per-tab token. sessionStorage is tab-specific, so copying
            // the dashboard URL to a new tab will NOT carry this token over.
            $tab_token = bin2hex(random_bytes(16));
            $_SESSION['tab_token'] = $tab_token;

            $map  = ['admin'=>'/admin/dashboard.php','faculty'=>'/faculty/dashboard.php','student'=>'/student/dashboard.php'];
            $dest = BASE_URL . ($map[$user['role']] ?? '/login.php');

            // Must use JS redirect (not header()) so we can write to sessionStorage first
            echo '<!DOCTYPE html><html><head><meta charset="UTF-8">
<script>
sessionStorage.setItem("a360_tab_token",' . json_encode($tab_token) . ');
window.location.replace(' . json_encode($dest) . ');
</script></head><body></body></html>';
            exit;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Login to Academia360 University Management System">
    <title>Login — Academia360</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css?v=3">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-box">
        <div class="auth-logo">🎓 Academia360</div>
        <div class="auth-subtitle">University Management System</div>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <span class="alert-icon">❌</span>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($_GET['error']) && $_GET['error'] === 'unauthorized'): ?>
            <div class="alert alert-warning">
                <span class="alert-icon">⚠️</span>
                <span>You are not authorised to access that page.</span>
            </div>
        <?php endif; ?>

        <?php if (!empty($_GET['registered'])): ?>
            <div class="alert alert-success">
                <span class="alert-icon">✅</span>
                <span>Account created! Please log in.</span>
            </div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>
            <div class="form-group">
                <label class="form-label" for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    value="<?= e($_POST['email'] ?? '') ?>"
                    placeholder="your@email.edu"
                    required
                    autocomplete="email">
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="form-control"
                    placeholder="••••••••"
                    required
                    autocomplete="current-password">
            </div>

            <button type="submit" class="btn btn-primary w-full" style="justify-content:center;margin-top:8px;">
                Sign In &nbsp; →
            </button>
        </form>

        <div class="auth-footer">
            Don't have an account? <a href="<?= BASE_URL ?>/signup.php">Create one →</a>
        </div>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/script.js"></script>
</body>
</html>
