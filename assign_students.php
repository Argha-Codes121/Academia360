<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$user       = current_user();
$dept_id    = $user['department_id'];
$page_title = 'Enroll Students';
$active_nav = 'assign_students';

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action     = $_POST['action']     ?? '';
    $section_id = (int)($_POST['section_id']  ?? 0);
    $student_id = (int)($_POST['student_id']  ?? 0);

    // Verify section belongs to admin's dept
    $check = $pdo->prepare(
        "SELECT s.id FROM sections s JOIN courses c ON c.id=s.course_id
         WHERE s.id=? AND c.department_id=?"
    );
    $check->execute([$section_id, $dept_id]);

    if ($check->rowCount() > 0) {
        if ($action === 'enroll') {
            try {
                // INSERT triggers trg_seat_check automatically
                $pdo->prepare(
                    "INSERT INTO enrollments (student_id, section_id) VALUES (?,?)"
                )->execute([$student_id, $section_id]);
                set_flash('success', 'Student enrolled successfully.');
            } catch (PDOException $e) {
                // Trigger error or duplicate key
                $msg = str_contains($e->getMessage(), 'Section is full')
                     ? 'Cannot enroll: section is full!'
                     : (str_contains($e->getMessage(), 'Duplicate')
                        ? 'Student is already enrolled in this section.'
                        : $e->getMessage());
                set_flash('danger', $msg);
            }
        } elseif ($action === 'remove') {
            $pdo->prepare(
                "DELETE FROM enrollments WHERE student_id=? AND section_id=?"
            )->execute([$student_id, $section_id]);
            set_flash('success', 'Student removed from section.');
        }
    } else {
        set_flash('danger', 'Section does not belong to your department.');
    }
    redirect(BASE_URL . '/admin/assign_students.php' .
             ($section_id ? '?section=' . $section_id : ''));
}

// ── Fetch sections (filter) ───────────────────────────────────
$filter_section = (int)($_GET['section'] ?? 0);

$sections = $pdo->prepare(
    "SELECT * FROM v_dept_sections WHERE department_id=?
     ORDER BY semester DESC, course_code, section_label"
);
$sections->execute([$dept_id]);
$sections = $sections->fetchAll();

$selected_section = null;
$enrolled_students= [];
$available_students = [];

if ($filter_section) {
    // Fetch selected section details
    foreach ($sections as $s) {
        if ($s['section_id'] == $filter_section) { $selected_section = $s; break; }
    }

    // Currently enrolled in this section
    $enrolled_students = $pdo->prepare(
        "SELECT u.id, u.name, u.email
         FROM enrollments e JOIN users u ON u.id=e.student_id
         WHERE e.section_id=?
         ORDER BY u.name"
    );
    $enrolled_students->execute([$filter_section]);
    $enrolled_students = $enrolled_students->fetchAll();

    // Students in this dept NOT yet enrolled in this section
    $available_students = $pdo->prepare(
        "SELECT u.id, u.name, u.email
         FROM users u
         WHERE u.department_id=? AND u.role='student' AND u.is_active=1
           AND u.id NOT IN (SELECT student_id FROM enrollments WHERE section_id=?)
         ORDER BY u.name"
    );
    $available_students->execute([$dept_id, $filter_section]);
    $available_students = $available_students->fetchAll();
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a>
        <span class="sep">›</span> Enroll Students
    </div>
    <h1>Student Enrollment</h1>
    <p class="subtitle">Add or remove students from course sections.</p>
</div>

<?= get_flash() ?>

<div class="glass-card mb-3">
    <h3 style="margin-bottom:14px;">Select a Section to Manage</h3>
    <form method="GET" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
        <div class="form-group" style="margin:0;flex:1;min-width:240px;">
            <label class="form-label">Section</label>
            <select name="section" class="form-control">
                <option value="">— Choose section —</option>
                <?php foreach ($sections as $s): ?>
                    <option value="<?= $s['section_id'] ?>"
                        <?= $filter_section == $s['section_id'] ? 'selected' : '' ?>>
                        <?= e($s['course_code']) ?> — <?= e($s['course_name']) ?>
                        [Sec <?= e($s['section_label']) ?>, <?= e($s['semester']) ?>]
                        (<?= $s['enrolled_count'] ?>/<?= $s['max_seats'] ?> seats)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Load Section</button>
    </form>
</div>

<?php if ($selected_section): ?>
<div class="glass-card mb-3">
    <div class="card-header">
        <div class="card-title-bar">
            <div class="card-icon">📋</div>
            <div>
                <h3><?= e($selected_section['course_code']) ?> — <?= e($selected_section['course_name']) ?></h3>
                <span class="badge badge-info">Section <?= e($selected_section['section_label']) ?></span>
                <span class="badge badge-role-faculty" style="margin-left:6px;">
                    Faculty: <?= e($selected_section['faculty_name']) ?>
                </span>
            </div>
        </div>
        <div>
            <span class="seat-count" style="color:<?= $selected_section['enrolled_count'] >= $selected_section['max_seats'] ? 'var(--danger)' : 'var(--success)' ?>;">
                <?= $selected_section['enrolled_count'] ?>
            </span>
            <span class="seat-max">/ <?= $selected_section['max_seats'] ?> seats</span>
        </div>
    </div>

    <div class="grid grid-2" style="gap:24px;">

        <!-- Enrolled Students -->
        <div>
            <h4 style="margin-bottom:12px;color:var(--text-sub);">
                ✅ Enrolled Students (<?= count($enrolled_students) ?>)
            </h4>
            <?php if (empty($enrolled_students)): ?>
                <p style="color:var(--text-muted);font-size:0.85rem;">No students enrolled yet.</p>
            <?php else: ?>
            <div style="max-height:340px;overflow-y:auto;padding-right:4px;">
                <?php foreach ($enrolled_students as $st): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;
                            padding:10px 12px;background:var(--glass-bg);border-radius:8px;
                            margin-bottom:6px;border:1px solid var(--glass-border);">
                    <div>
                        <div style="font-weight:600;font-size:0.875rem;"><?= e($st['name']) ?></div>
                        <div style="font-size:0.75rem;color:var(--text-muted);"><?= e($st['email']) ?></div>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="action"     value="remove">
                        <input type="hidden" name="section_id" value="<?= $filter_section ?>">
                        <input type="hidden" name="student_id" value="<?= $st['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-xs"
                                data-confirm="Remove <?= e($st['name']) ?> from this section?">
                            Remove
                        </button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Available Students -->
        <div>
            <h4 style="margin-bottom:12px;color:var(--text-sub);">
                ➕ Available Students (<?= count($available_students) ?>)
            </h4>
            <?php if (empty($available_students)): ?>
                <p style="color:var(--text-muted);font-size:0.85rem;">All students are already enrolled.</p>
            <?php else: ?>
            <form method="POST">
                <input type="hidden" name="action"     value="enroll">
                <input type="hidden" name="section_id" value="<?= $filter_section ?>">
                <div style="max-height:300px;overflow-y:auto;padding-right:4px;margin-bottom:12px;">
                    <?php foreach ($available_students as $st): ?>
                    <label style="display:flex;align-items:center;gap:10px;
                                  padding:10px 12px;background:var(--glass-bg);
                                  border-radius:8px;margin-bottom:6px;cursor:pointer;
                                  border:1px solid var(--glass-border);">
                        <input type="radio" name="student_id" value="<?= $st['id'] ?>"
                               style="accent-color:var(--ocean-bright);">
                        <div>
                            <div style="font-weight:600;font-size:0.875rem;"><?= e($st['name']) ?></div>
                            <div style="font-size:0.75rem;color:var(--text-muted);"><?= e($st['email']) ?></div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-success">
                    ➕ Enroll Selected Student
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
