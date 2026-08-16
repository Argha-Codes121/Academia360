<?php
/**
 * Academia360 — Sample Data Seeder
 * Run ONCE at: http://localhost/academia360/db/seed.php
 * Requires schema.sql to be imported first in phpMyAdmin.
 */
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Prevent double-run
$check = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($check > 0 && !isset($_POST['force'])) {
    $already_seeded = true;
}

$messages = [];
$errors   = [];

if (isset($_POST['seed']) || isset($_POST['force'])) {
    try {
        // ── 1. Clear existing user data (keep departments & courses) ──
        $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
        $pdo->exec("DELETE FROM results");
        $pdo->exec("DELETE FROM assessment_marks");
        $pdo->exec("DELETE FROM assessment_policies");
        $pdo->exec("DELETE FROM enrollments");
        $pdo->exec("UPDATE sections SET faculty_id=NULL");
        $pdo->exec("UPDATE departments SET admin_id=NULL");
        $pdo->exec("DELETE FROM users");
        $pdo->exec("ALTER TABLE users AUTO_INCREMENT=1");
        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");

        $pdo->beginTransaction();

        // ── 2. Create Users ────────────────────────────────────────────
        // Password for ALL test accounts: Admin@123
        $pw = password_hash('Admin@123', PASSWORD_BCRYPT);

        $users_data = [
            // Admins (also faculty of their dept)
            ['name'=>'Dr. Alice Rahman',   'email'=>'alice@adm.edu',    'role'=>'admin',   'dept'=>1],
            ['name'=>'Prof. Hasan Ahmed',  'email'=>'hasan@adm.edu',    'role'=>'admin',   'dept'=>2],
            // Faculty (CSE)
            ['name'=>'Prof. Bob Smith',    'email'=>'bob@fac.edu',      'role'=>'faculty', 'dept'=>1],
            ['name'=>'Dr. Carol Johnson',  'email'=>'carol@fac.edu',    'role'=>'faculty', 'dept'=>1],
            ['name'=>'Prof. David Lee',    'email'=>'david@fac.edu',    'role'=>'faculty', 'dept'=>1],
            // Faculty (EEE)
            ['name'=>'Dr. Fatima Khan',    'email'=>'fatima@fac.edu',   'role'=>'faculty', 'dept'=>2],
            // Faculty (BBA)
            ['name'=>'Prof. George Brown', 'email'=>'george@fac.edu',   'role'=>'faculty', 'dept'=>3],
            // Students (CSE)
            ['name'=>'Aryan Das',          'email'=>'aryan@std.edu',    'role'=>'student', 'dept'=>1],
            ['name'=>'Priya Sen',          'email'=>'priya@std.edu',    'role'=>'student', 'dept'=>1],
            ['name'=>'Tanvir Hossain',     'email'=>'tanvir@std.edu',   'role'=>'student', 'dept'=>1],
            ['name'=>'Sadia Islam',        'email'=>'sadia@std.edu',    'role'=>'student', 'dept'=>1],
            ['name'=>'Rajib Chowdhury',    'email'=>'rajib@std.edu',    'role'=>'student', 'dept'=>1],
            // Students (EEE)
            ['name'=>'Nusrat Jahan',       'email'=>'nusrat@std.edu',   'role'=>'student', 'dept'=>2],
            ['name'=>'Mehedi Hasan',       'email'=>'mehedi@std.edu',   'role'=>'student', 'dept'=>2],
            // Students (BBA)
            ['name'=>'Rina Begum',         'email'=>'rina@std.edu',     'role'=>'student', 'dept'=>3],
        ];

        $user_ids = [];
        $stmt = $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role, department_id) VALUES (?,?,?,?,?)"
        );
        foreach ($users_data as $i => $u) {
            $stmt->execute([$u['name'], $u['email'], $pw, $u['role'], $u['dept']]);
            $user_ids[$u['email']] = (int)$pdo->lastInsertId();
        }
        $messages[] = '✅ ' . count($users_data) . ' users created (password: Admin@123)';

        // ── 3. Link admins to departments ─────────────────────────────
        $pdo->prepare("UPDATE departments SET admin_id=? WHERE id=1")
            ->execute([$user_ids['alice@adm.edu']]);
        $pdo->prepare("UPDATE departments SET admin_id=? WHERE id=2")
            ->execute([$user_ids['hasan@adm.edu']]);
        $messages[] = '✅ Admin-department links created';

        // ── 4. Assign faculty to sections ─────────────────────────────
        // Section IDs (as inserted in schema.sql):
        // 1=CSE101/A, 2=CSE201/A, 3=CSE301/A, 4=CSE401/A
        // 5=EEE101/A, 6=EEE201/A, 7=BBA101/A, 8=BBA201/A
        $fac_assignments = [
            1 => $user_ids['bob@fac.edu'],     // CSE101 → Bob
            2 => $user_ids['carol@fac.edu'],   // CSE201 → Carol
            3 => $user_ids['alice@adm.edu'],   // CSE301 → Alice (admin-faculty)
            4 => $user_ids['david@fac.edu'],   // CSE401 → David
            5 => $user_ids['fatima@fac.edu'],  // EEE101 → Fatima
            6 => $user_ids['hasan@adm.edu'],   // EEE201 → Hasan (admin-faculty)
            7 => $user_ids['george@fac.edu'],  // BBA101 → George
            8 => $user_ids['george@fac.edu'],  // BBA201 → George
        ];
        $upd = $pdo->prepare("UPDATE sections SET faculty_id=? WHERE id=?");
        foreach ($fac_assignments as $sid => $fid) {
            $upd->execute([$fid, $sid]);
        }
        $messages[] = '✅ Faculty assigned to sections';

        // ── 5. Enroll students ─────────────────────────────────────────
        $cse_students = [
            $user_ids['aryan@std.edu'],
            $user_ids['priya@std.edu'],
            $user_ids['tanvir@std.edu'],
            $user_ids['sadia@std.edu'],
            $user_ids['rajib@std.edu'],
        ];
        $eee_students = [
            $user_ids['nusrat@std.edu'],
            $user_ids['mehedi@std.edu'],
        ];
        $bba_students = [
            $user_ids['rina@std.edu'],
        ];

        $enroll_map = [
            1 => $cse_students, // CSE101
            2 => $cse_students, // CSE201
            3 => $cse_students, // CSE301
            4 => $cse_students, // CSE401
            5 => $eee_students, // EEE101
            6 => $eee_students, // EEE201
            7 => $bba_students, // BBA101
            8 => $bba_students, // BBA201
        ];

        $enroll_ids = [];
        $enr_stmt = $pdo->prepare("INSERT INTO enrollments (student_id, section_id) VALUES (?,?)");
        foreach ($enroll_map as $section_id => $students) {
            foreach ($students as $sid) {
                $enr_stmt->execute([$sid, $section_id]);
                $eid = (int)$pdo->lastInsertId();
                $enroll_ids[$section_id][$sid] = $eid;
            }
        }
        $messages[] = '✅ Students enrolled in sections';

        // ── 6. Assessment policies for CSE101 (section 1) ────────────
        $policies_s1 = [
            ['Quiz 1',        10, 1],
            ['Quiz 2',        10, 2],
            ['Mid Exam',      30, 3],
            ['Final Exam',    40, 4],
            ['Attendance',    10, 5],
        ]; // Total = 100
        $pol_stmt = $pdo->prepare(
            "INSERT INTO assessment_policies (section_id, assessment_name, max_marks, assessment_order)
             VALUES (?,?,?,?)"
        );
        $pol_ids_s1 = [];
        foreach ($policies_s1 as [$name, $max, $ord]) {
            $pol_stmt->execute([1, $name, $max, $ord]);
            $pol_ids_s1[$name] = (int)$pdo->lastInsertId();
        }
        $messages[] = '✅ Assessment policy set for CSE101';

        // ── 7. Assessment policies for CSE201 (section 2) ────────────
        $policies_s2 = [
            ['Quiz 1', 10, 1], ['Quiz 2', 10, 2], ['Quiz 3', 10, 3],
            ['Mid Exam', 30, 4], ['Final Exam', 35, 5], ['Lab', 5, 6],
        ]; // Total = 100
        $pol_ids_s2 = [];
        foreach ($policies_s2 as [$name, $max, $ord]) {
            $pol_stmt->execute([2, $name, $max, $ord]);
            $pol_ids_s2[$name] = (int)$pdo->lastInsertId();
        }
        $messages[] = '✅ Assessment policy set for CSE201';

        // Policy for CSE301 (section 3)
        $policies_s3 = [
            ['Quiz 1', 10, 1], ['Quiz 2', 10, 2],
            ['Mid Exam', 30, 3], ['Final Exam', 40, 4], ['Project', 10, 5],
        ];
        $pol_ids_s3 = [];
        foreach ($policies_s3 as [$name, $max, $ord]) {
            $pol_stmt->execute([3, $name, $max, $ord]);
            $pol_ids_s3[$name] = (int)$pdo->lastInsertId();
        }

        // ── 8. Enter marks for CSE101 (section 1) ─────────────────────
        // marks[student_email][assessment_name] = marks
        $cse101_marks = [
            'aryan@std.edu'  => ['Quiz 1'=>9,  'Quiz 2'=>8,  'Mid Exam'=>26, 'Final Exam'=>36, 'Attendance'=>9],
            'priya@std.edu'  => ['Quiz 1'=>10, 'Quiz 2'=>9,  'Mid Exam'=>28, 'Final Exam'=>38, 'Attendance'=>10],
            'tanvir@std.edu' => ['Quiz 1'=>7,  'Quiz 2'=>6,  'Mid Exam'=>20, 'Final Exam'=>28, 'Attendance'=>8],
            'sadia@std.edu'  => ['Quiz 1'=>8,  'Quiz 2'=>8,  'Mid Exam'=>24, 'Final Exam'=>33, 'Attendance'=>9],
            'rajib@std.edu'  => ['Quiz 1'=>5,  'Quiz 2'=>4,  'Mid Exam'=>15, 'Final Exam'=>19, 'Attendance'=>6],
        ];

        $mk_stmt = $pdo->prepare(
            "INSERT INTO assessment_marks (enrollment_id, policy_id, marks_obtained)
             VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE marks_obtained=VALUES(marks_obtained)"
        );

        foreach ($cse101_marks as $email => $amarks) {
            $uid = $user_ids[$email];
            $eid = $enroll_ids[1][$uid];
            foreach ($amarks as $aname => $val) {
                $pid = $pol_ids_s1[$aname] ?? null;
                if ($pid) $mk_stmt->execute([$eid, $pid, $val]);
            }
        }
        $messages[] = '✅ Marks entered for CSE101';

        // CSE201 marks
        $cse201_marks = [
            'aryan@std.edu'  => ['Quiz 1'=>9, 'Quiz 2'=>7, 'Quiz 3'=>8, 'Mid Exam'=>25, 'Final Exam'=>30, 'Lab'=>4],
            'priya@std.edu'  => ['Quiz 1'=>10,'Quiz 2'=>9, 'Quiz 3'=>9, 'Mid Exam'=>28, 'Final Exam'=>34, 'Lab'=>5],
            'tanvir@std.edu' => ['Quiz 1'=>6, 'Quiz 2'=>5, 'Quiz 3'=>7, 'Mid Exam'=>18, 'Final Exam'=>22, 'Lab'=>3],
            'sadia@std.edu'  => ['Quiz 1'=>8, 'Quiz 2'=>8, 'Quiz 3'=>7, 'Mid Exam'=>23, 'Final Exam'=>30, 'Lab'=>4],
            'rajib@std.edu'  => ['Quiz 1'=>4, 'Quiz 2'=>3, 'Quiz 3'=>5, 'Mid Exam'=>12, 'Final Exam'=>16, 'Lab'=>2],
        ];
        foreach ($cse201_marks as $email => $amarks) {
            $uid = $user_ids[$email];
            $eid = $enroll_ids[2][$uid];
            foreach ($amarks as $aname => $val) {
                $pid = $pol_ids_s2[$aname] ?? null;
                if ($pid) $mk_stmt->execute([$eid, $pid, $val]);
            }
        }
        $messages[] = '✅ Marks entered for CSE201';

        // CSE301 — partial marks (some assessments not yet done)
        $cse301_marks = [
            'aryan@std.edu'  => ['Quiz 1'=>8, 'Quiz 2'=>9, 'Mid Exam'=>25],
            'priya@std.edu'  => ['Quiz 1'=>10,'Quiz 2'=>10,'Mid Exam'=>29],
            'tanvir@std.edu' => ['Quiz 1'=>5, 'Quiz 2'=>6, 'Mid Exam'=>16],
            'sadia@std.edu'  => ['Quiz 1'=>7, 'Quiz 2'=>8, 'Mid Exam'=>22],
            'rajib@std.edu'  => ['Quiz 1'=>3, 'Quiz 2'=>4, 'Mid Exam'=>10],
        ];
        foreach ($cse301_marks as $email => $amarks) {
            $uid = $user_ids[$email];
            $eid = $enroll_ids[3][$uid];
            foreach ($amarks as $aname => $val) {
                $pid = $pol_ids_s3[$aname] ?? null;
                if ($pid) $mk_stmt->execute([$eid, $pid, $val]);
            }
        }
        $messages[] = '✅ Partial marks entered for CSE301 (Final Exam + Project pending)';

        // ── 9. Commit main transaction before stored procedure calls ──
        $pdo->commit();

        // Publish results for CSE101 and CSE201 (stored procedure handles its own operations)
        $pdo->prepare("CALL sp_publish_section_result(?)")->execute([1]);
        $pdo->prepare("CALL sp_publish_section_result(?)")->execute([2]);
        $messages[] = '✅ Results published for CSE101 and CSE201';

        $messages[] = '🎉 Seeding complete! You can now log in.';

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errors[] = '❌ Database error: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seed Data — Academia360</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
</head>
<body>
<div class="auth-wrapper" style="align-items:flex-start;padding-top:40px;">
    <div class="auth-box" style="max-width:640px;">
        <div class="auth-logo">🌱 Data Seeder</div>
        <div class="auth-subtitle">Academia360 — Sample Data Setup</div>

        <?php if (!empty($errors)): foreach ($errors as $e): ?>
            <div class="alert alert-danger"><span class="alert-icon">❌</span><?= e($e) ?></div>
        <?php endforeach; endif; ?>

        <?php if (!empty($messages)): ?>
            <div style="background:rgba(0,230,118,0.06);border:1px solid var(--success);
                        border-radius:10px;padding:16px;margin-bottom:20px;">
                <?php foreach ($messages as $m): ?>
                    <div style="font-size:0.875rem;color:var(--text-main);margin-bottom:6px;">
                        <?= htmlspecialchars($m) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="glass-card mb-3" style="margin-bottom:20px;">
            <h3 style="margin-bottom:12px;">Test Accounts Created</h3>
            <div class="table-wrapper">
                <table class="data-table" style="font-size:0.82rem;">
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Dept</th></tr></thead>
                    <tbody>
                        <tr><td>Dr. Alice Rahman</td><td>alice@adm.edu</td><td><span class="badge badge-role-admin">Admin</span></td><td>CSE</td></tr>
                        <tr><td>Prof. Hasan Ahmed</td><td>hasan@adm.edu</td><td><span class="badge badge-role-admin">Admin</span></td><td>EEE</td></tr>
                        <tr><td>Prof. Bob Smith</td><td>bob@fac.edu</td><td><span class="badge badge-role-faculty">Faculty</span></td><td>CSE</td></tr>
                        <tr><td>Dr. Carol Johnson</td><td>carol@fac.edu</td><td><span class="badge badge-role-faculty">Faculty</span></td><td>CSE</td></tr>
                        <tr><td>Aryan Das</td><td>aryan@std.edu</td><td><span class="badge badge-role-student">Student</span></td><td>CSE</td></tr>
                        <tr><td>Priya Sen</td><td>priya@std.edu</td><td><span class="badge badge-role-student">Student</span></td><td>CSE</td></tr>
                        <tr><td>Rajib Chowdhury</td><td>rajib@std.edu</td><td><span class="badge badge-role-student">Student</span></td><td>CSE</td></tr>
                        <tr><td colspan="4" style="color:var(--text-muted);text-align:center;">
                            Password for all: <strong style="color:var(--cyan);">Admin@123</strong>
                        </td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if (empty($messages)): ?>
        <form method="POST">
            <p style="color:var(--text-sub);font-size:0.875rem;margin-bottom:16px;">
                This will create sample users, enroll students, set assessment policies,
                enter marks, and publish results for CSE101 and CSE201.
                <strong style="color:var(--warning);">Will clear existing user data.</strong>
            </p>
            <button type="submit" name="seed" class="btn btn-success btn-lg w-full"
                    style="justify-content:center;">
                🌱 Run Seed Data
            </button>
        </form>
        <?php else: ?>
        <form method="POST">
            <button type="submit" name="force" class="btn btn-warning w-full"
                    style="justify-content:center;margin-bottom:12px;">
                🔄 Re-seed (clears existing data)
            </button>
        </form>
        <a href="<?= BASE_URL ?>/login.php" class="btn btn-primary w-full"
           style="justify-content:center;">
            🔐 Go to Login →
        </a>
        <?php endif; ?>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/script.js"></script>
</body>
</html>
