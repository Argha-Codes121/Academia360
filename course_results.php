<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$user       = current_user();
$dept_id    = $user['department_id'];
$section_id = (int)($_GET['section'] ?? 0);

if (!$section_id) redirect(BASE_URL . '/admin/dept_results.php');

// ── Verify section belongs to admin's dept ────────────────────
$sec_stmt = $pdo->prepare(
    "SELECT * FROM v_dept_sections WHERE section_id=? AND department_id=?"
);
$sec_stmt->execute([$section_id, $dept_id]);
$section = $sec_stmt->fetch();
if (!$section) {
    set_flash('danger', 'Section not found in your department.');
    redirect(BASE_URL . '/admin/dept_results.php');
}

$page_title = 'Section Results — ' . $section['course_code'];
$active_nav = 'dept_results';

// ── Fetch assessment policies ─────────────────────────────────
$policies = $pdo->prepare(
    "SELECT * FROM assessment_policies WHERE section_id=? ORDER BY assessment_order"
);
$policies->execute([$section_id]);
$policies = $policies->fetchAll();

// ── Fetch all students with their marks (read-only) ──────────
// Uses CTE + JOIN to get per-student per-assessment marks
$students_stmt = $pdo->prepare(
    "SELECT
         u.id AS student_id,
         u.name AS student_name,
         u.email,
         e.id AS enrollment_id,
         r.grade, r.gpa_points, r.total_marks, r.percentage,
         COALESCE(SUM(am.marks_obtained), 0) AS current_total
     FROM enrollments e
     JOIN users u ON u.id = e.student_id
     LEFT JOIN assessment_marks am ON am.enrollment_id = e.id
     LEFT JOIN results r ON r.enrollment_id = e.id
     WHERE e.section_id = ?
     GROUP BY u.id, u.name, u.email, e.id, r.grade, r.gpa_points, r.total_marks, r.percentage
     ORDER BY u.name"
);
$students_stmt->execute([$section_id]);
$students = $students_stmt->fetchAll();

// Per-student per-policy marks lookup
$marks_lookup = [];
if (!empty($policies) && !empty($students)) {
    $enroll_ids = array_column($students, 'enrollment_id');
    $ph = implode(',', array_fill(0, count($enroll_ids), '?'));
    $m = $pdo->prepare(
        "SELECT enrollment_id, policy_id, marks_obtained
         FROM assessment_marks WHERE enrollment_id IN ($ph)"
    );
    $m->execute($enroll_ids);
    foreach ($m->fetchAll() as $mk) {
        $marks_lookup[$mk['enrollment_id']][$mk['policy_id']] = $mk['marks_obtained'];
    }
}

// Section stats (published)
$stats = $pdo->prepare(
    "SELECT
         COUNT(*) AS total,
         SUM(CASE WHEN r.grade='A+' THEN 1 ELSE 0 END) AS aplus,
         SUM(CASE WHEN r.grade='F'  THEN 1 ELSE 0 END) AS fail,
         ROUND(AVG(r.percentage),1) AS avg_pct,
         MAX(r.percentage) AS max_pct,
         MIN(r.percentage) AS min_pct
     FROM results r
     JOIN enrollments e ON e.id=r.enrollment_id
     WHERE e.section_id=?"
);
$stats->execute([$section_id]);
$stats = $stats->fetch();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a>
        <span class="sep">›</span>
        <a href="<?= BASE_URL ?>/admin/dept_results.php">Dept. Results</a>
        <span class="sep">›</span> <?= e($section['course_code']) ?>
    </div>
    <h1><?= e($section['course_code']) ?> — <?= e($section['course_name']) ?></h1>
    <p class="subtitle">
        Section <?= e($section['section_label']) ?> &nbsp;·&nbsp;
        <?= e($section['semester']) ?> &nbsp;·&nbsp;
        Faculty: <?= e($section['faculty_name']) ?> &nbsp;·&nbsp;
        <span class="badge <?= $section['is_result_published'] ? 'badge-published':'badge-unpublished' ?>">
            <?= $section['is_result_published'] ? 'Result Published' : 'Not Published' ?>
        </span>
    </p>
</div>

<?php if ($section['is_result_published'] && $stats['total'] > 0): ?>
<!-- Published Stats -->
<div class="grid grid-4 mb-3">
    <div class="stat-tile">
        <span class="stat-label">Students</span>
        <span class="stat-value" style="color:var(--ocean-bright);"><?= $stats['total'] ?></span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Average</span>
        <span class="stat-value" style="color:var(--cyan);"><?= $stats['avg_pct'] ?>%</span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">A+ Count</span>
        <span class="stat-value" style="color:#ffd740;"><?= $stats['aplus'] ?></span>
    </div>
    <div class="stat-tile">
        <span class="stat-label">Fail Count</span>
        <span class="stat-value" style="color:var(--danger);"><?= $stats['fail'] ?></span>
    </div>
</div>
<?php endif; ?>

<div class="glass-card">
    <div class="flex-between mb-2">
        <h3>📋 Student Marks (Read-Only)</h3>
        <span class="badge badge-info">
            <?= $section['enrolled_count'] ?> enrolled
        </span>
    </div>

    <?php if (empty($students)): ?>
        <div class="empty-state">
            <div class="empty-icon">🎓</div>
            <h3>No students enrolled</h3>
        </div>
    <?php else: ?>
    <div class="marks-table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="col-student">Student</th>
                    <?php foreach ($policies as $p): ?>
                        <th class="col-mark center" title="Max: <?= $p['max_marks'] ?>">
                            <?= e($p['assessment_name']) ?><br>
                            <span style="font-weight:400;color:var(--text-muted);font-size:0.7rem;">
                                /<?= number_format($p['max_marks'],0) ?>
                            </span>
                        </th>
                    <?php endforeach; ?>
                    <th class="center">Total</th>
                    <?php if ($section['is_result_published']): ?>
                        <th class="center">Grade</th>
                        <th class="center">GPA</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $st): ?>
                <tr>
                    <td>
                        <strong><?= e($st['student_name']) ?></strong><br>
                        <span style="font-size:0.75rem;color:var(--text-muted);"><?= e($st['email']) ?></span>
                    </td>
                    <?php foreach ($policies as $p):
                        $m = $marks_lookup[$st['enrollment_id']][$p['id']] ?? null;
                    ?>
                        <td class="center">
                            <?php if ($m !== null): ?>
                                <strong><?= number_format((float)$m, 1) ?></strong>
                            <?php else: ?>
                                <span style="color:var(--text-muted);">—</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                    <td class="center">
                        <strong style="color:var(--ocean-bright);">
                            <?= number_format((float)$st['current_total'], 1) ?>
                        </strong>
                    </td>
                    <?php if ($section['is_result_published']): ?>
                        <td class="center"><?= grade_badge($st['grade'] ?? 'F') ?></td>
                        <td class="center" style="color:var(--cyan);">
                            <?= $st['gpa_points'] !== null ? fmt_gpa((float)$st['gpa_points']) : '—' ?>
                        </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div style="margin-top:14px;padding:12px;background:var(--glass-bg);border-radius:8px;
                font-size:0.8rem;color:var(--text-muted);border:1px solid var(--glass-border);">
        ℹ️ This view is <strong>read-only</strong>. Only the assigned faculty can modify marks.
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
