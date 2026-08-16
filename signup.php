<?php
session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (!empty($_SESSION['user_id'])) {
    $map = ['admin'=>'/admin/dashboard.php','faculty'=>'/faculty/dashboard.php','student'=>'/student/dashboard.php'];
    redirect(BASE_URL . ($map[$_SESSION['role']] ?? '/login.php'));
}

// Fetch departments for dropdown
$departments = $pdo->query("SELECT id, name, short_name FROM departments ORDER BY name")->fetchAll();

$errors = [];
$input  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input['name']          = trim($_POST['name']          ?? '');
    $input['email']         = trim($_POST['email']         ?? '');
    $input['password']      =      $_POST['password']      ?? '';
    $input['role']          =      $_POST['role']          ?? '';
    $input['department_id'] = (int)($_POST['department_id'] ?? 0);

    // Validate name
    if (strlen($input['name']) < 2)
        $errors['name'] = 'Full name must be at least 2 characters.';

    // Validate role
    if (!in_array($input['role'], ['student','faculty','admin'], true))
        $errors['role'] = 'Please select a valid role.';

    // Validate email domain
    if (!isset($errors['role'])) {
        $emailErr = validate_email_domain($input['email'], $input['role']);
        if ($emailErr) $errors['email'] = $emailErr;
    }

    // Validate password
    $pwErr = validate_password($input['password']);
    if ($pwErr) $errors['password'] = $pwErr;

    // Validate department
    if ($input['department_id'] < 1)
        $errors['department_id'] = 'Please select your department.';

    // Check duplicate email
    if (!isset($errors['email'])) {
        $ck = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email)=LOWER(?)");
        $ck->execute([$input['email']]);
        if ($ck->fetchColumn() > 0)
            $errors['email'] = 'An account with this email already exists.';
    }

    if (empty($errors)) {
        $hash = password_hash($input['password'], PASSWORD_BCRYPT);

        $pdo->beginTransaction();
        try {
            // Insert user
            $stmt = $pdo->prepare(
                "INSERT INTO users (name, email, password_hash, role, department_id)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([$input['name'], $input['email'], $hash, $input['role'], $input['department_id']]);
            $new_id = (int)$pdo->lastInsertId();

            // If admin, link them as dept admin if not already set
            if ($input['role'] === 'admin') {
                $pdo->prepare(
                    "UPDATE departments SET admin_id = ? WHERE id = ? AND admin_id IS NULL"
                )->execute([$new_id, $input['department_id']]);
            }

            $pdo->commit();
            redirect(BASE_URL . '/login.php?registered=1');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors['general'] = 'Registration failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Create your Academia360 account">
    <title>Sign Up — Academia360</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-box" style="max-width:520px;">
        <div class="auth-logo">🎓 Academia360</div>
        <div class="auth-subtitle">Create your account</div>

        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-danger">
                <span class="alert-icon">❌</span>
                <span><?= e($errors['general']) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>

            <!-- Role Selector -->
            <div class="form-group">
                <label class="form-label">I am a…</label>
                <div class="role-selector">
                    <?php foreach (['student'=>'🎓 Student','faculty'=>'📚 Faculty','admin'=>'🛡 Admin'] as $val=>$lbl): ?>
                    <input type="radio" class="role-option" id="role-<?= $val ?>"
                           name="role" value="<?= $val ?>"
                           <?= (($input['role'] ?? '') === $val) ? 'checked' : '' ?>>
                    <label class="role-label" for="role-<?= $val ?>"><?= $lbl ?></label>
                    <?php endforeach; ?>
                </div>
                <?php if (!empty($errors['role'])): ?>
                    <div class="form-error"><?= e($errors['role']) ?></div>
                <?php endif; ?>
            </div>

            <!-- Full Name -->
            <div class="form-group">
                <label class="form-label" for="name">Full Name</label>
                <input type="text" id="name" name="name" class="form-control"
                       value="<?= e($input['name'] ?? '') ?>" placeholder="Your full name" required>
                <?php if (!empty($errors['name'])): ?>
                    <div class="form-error"><?= e($errors['name']) ?></div>
                <?php endif; ?>
            </div>

            <!-- Email -->
            <div class="form-group">
                <label class="form-label" for="signup-email">Email Address</label>
                <input type="email" id="signup-email" name="email" class="form-control"
                       value="<?= e($input['email'] ?? '') ?>"
                       placeholder="you@std.edu" required autocomplete="email">
                <div class="form-hint" id="email-hint">Select a role to see the required email domain</div>
                <?php if (!empty($errors['email'])): ?>
                    <div class="form-error"><?= e($errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <!-- Department -->
            <div class="form-group">
                <label class="form-label" for="department_id">Department</label>
                <select id="department_id" name="department_id" class="form-control" required>
                    <option value="">— Select Department —</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?= $dept['id'] ?>"
                            <?= (($input['department_id'] ?? 0) == $dept['id']) ? 'selected' : '' ?>>
                            <?= e($dept['short_name']) ?> — <?= e($dept['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['department_id'])): ?>
                    <div class="form-error"><?= e($errors['department_id']) ?></div>
                <?php endif; ?>
            </div>

            <!-- Password -->
            <div class="form-group">
                <label class="form-label" for="signup-password">Password</label>
                <input type="password" id="signup-password" name="password"
                       class="form-control" placeholder="Min 8 chars, 1 uppercase, 1 special" required>
                <div class="form-hint">
                    Must be ≥8 characters, contain 1 uppercase letter &amp; 1 special character.
                    &nbsp;<span id="pw-strength" style="font-weight:700;"></span>
                </div>
                <?php if (!empty($errors['password'])): ?>
                    <div class="form-error"><?= e($errors['password']) ?></div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary w-full" style="justify-content:center;margin-top:4px;">
                Create Account &nbsp; →
            </button>
        </form>

        <div class="auth-footer">
            Already have an account? <a href="<?= BASE_URL ?>/login.php">Sign in →</a>
        </div>

        <!-- Domain Reference Card -->
        <div style="margin-top:20px;padding:14px;background:rgba(255,255,255,0.03);border:1px solid var(--glass-border);border-radius:10px;font-size:0.78rem;color:var(--text-muted);">
            <strong style="color:var(--text-sub);">Email domains:</strong>
            &nbsp;Student: <code style="color:var(--stu-color);">@std.edu</code>
            &nbsp;Faculty: <code style="color:var(--fac-color);">@fac.edu</code>
            &nbsp;Admin: <code style="color:var(--admin-color);">@adm.edu</code>
        </div>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/script.js"></script>
</body>
</html>
