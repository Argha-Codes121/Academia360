<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$user       = current_user();
$dept_id    = $user['department_id'];
$page_title = 'Assign Faculty';
$active_nav = 'assign_faculty';

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action     = $_POST['action']     ?? '';
    $section_id = (int)($_POST['section_id']  ?? 0);
    $faculty_id = (int)($_POST['faculty_id']  ?? 0);

    // Security: ensure section belongs to admin's dept
    $check = $pdo->prepare(
        "SELECT s.id FROM sections s
         JOIN courses c ON c.id = s.course_id
         WHERE s.id = ? AND c.department_id = ?"
    );
    $check->execute([$section_id, $dept_id]);

    if ($check->rowCount() > 0) {
        if ($action === 'assign' && $faculty_id > 0) {
            $pdo->prepare("UPDATE sections SET faculty_id=? WHERE id=?")
                ->execute([$faculty_id, $section_id]);
            set_flash('success', 'Faculty assigned successfully.');
        } elseif ($action === 'remove') {
            $pdo->prepare("UPDATE sections SET faculty_id=NULL WHERE id=?")
                ->execute([$section_id]);
            set_flash('success', 'Faculty removed from section.');
        }
    } else {
        set_flash('danger', 'Section does not belong to your department.');
    }
    redirect(BASE_URL . '/admin/assign_faculty.php');
}

// ── Fetch sections in this dept ───────────────────────────────
$sections = $pdo->prepare(
    "SELECT * FROM v_dept_sections WHERE department_id=?
     ORDER BY semester DESC, course_code, section_label"
);
$sections->execute([$dept_id]);
$sections = $sections->fetchAll();

// ── Fetch faculty/admin users in this dept ─────────────────────
$faculty_list = $pdo->prepare(
    "SELECT id, name, role FROM users
     WHERE department_id=? AND role IN ('faculty','admin') AND is_active=1
     ORDER BY name"
);
$faculty_list->execute([$dept_id]);
$faculty_list = $faculty_list->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a>
        <span class="sep">›</span> Assign Faculty
    </div>
    <h1>Assign Faculty to Sections</h1>
    <p class="subtitle">Assign or remove faculty from your department's course sections.</p>
</div>

<?= get_flash() ?>

<div class="glass-card">
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Course</th>
                    <th>Section</th>
                    <th>Semester</th>
                    <th>Current Faculty</th>
                    <th>Enrolled</th>
                    <th>Result</th>
                    <th style="min-width:300px;">Assign / Remove</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($sections)): ?>
                <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:40px;">
                    No sections found in your department.
                </td></tr>
            <?php else: foreach ($sections as $s): ?>
                <tr>
                    <td>
                        <strong><?= e($s['course_code']) ?></strong><br>
                        <span style="font-size:0.78rem;color:var(--text-muted);"><?= e($s['course_name']) ?></span>
                    </td>
                    <td><span class="badge badge-info">Sec <?= e($s['section_label']) ?></span></td>
                    <td class="muted"><?= e($s['semester']) ?></td>
                    <td>
                        <?php if ($s['faculty_id']): ?>
                            <span style="color:var(--fac-color);font-weight:600;"><?= e($s['faculty_name']) ?></span>
                        <?php else: ?>
                            <span class="badge badge-pending">Unassigned</span>
                        <?php endif; ?>
                    </td>
                    <td class="center"><?= $s['enrolled_count'] ?> / <?= $s['max_seats'] ?></td>
                    <td>
                        <span class="badge <?= $s['is_result_published'] ? 'badge-published' : 'badge-unpublished' ?>">
                            <?= $s['is_result_published'] ? 'Published' : 'Pending' ?>
                        </span>
                    </td>
                    <td>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                            <!-- Assign form -->
                            <form method="POST" style="display:flex;gap:6px;align-items:center;">
                                <input type="hidden" name="action"     value="assign">
                                <input type="hidden" name="section_id" value="<?= $s['section_id'] ?>">
                                <select name="faculty_id" class="form-control" style="width:160px;padding:6px 10px;">
                                    <option value="">— Select —</option>
                                    <?php foreach ($faculty_list as $f): ?>
                                        <option value="<?= $f['id'] ?>"
                                            <?= $f['id'] == $s['faculty_id'] ? 'selected' : '' ?>>
                                            <?= e($f['name']) ?>
                                            (<?= ucfirst($f['role']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Assign</button>
                            </form>
                            <!-- Remove form -->
                            <?php if ($s['faculty_id']): ?>
                            <form method="POST">
                                <input type="hidden" name="action"     value="remove">
                                <input type="hidden" name="section_id" value="<?= $s['section_id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm"
                                        data-confirm="Remove faculty from this section?">Remove</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
