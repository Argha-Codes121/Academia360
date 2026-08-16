<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$user       = current_user();
$dept_id    = $user['department_id'];
$page_title = 'Department Results';
$active_nav = 'dept_results';

// ── Fetch all sections in dept with result status ─────────────
$sections = $pdo->prepare(
    "SELECT vd.*,
            (SELECT COUNT(*) FROM enrollments WHERE section_id=vd.section_id) AS enrolled_live
     FROM v_dept_sections vd
     WHERE vd.department_id=?
     ORDER BY vd.semester DESC, vd.course_code, vd.section_label"
);
$sections->execute([$dept_id]);
$sections = $sections->fetchAll();

// Dept-wide grade distribution (for published results)
$dist = $pdo->prepare(
    "SELECT r.grade, COUNT(*) AS cnt
     FROM results r
     JOIN enrollments e ON e.id=r.enrollment_id
     JOIN sections s ON s.id=e.section_id
     JOIN courses c ON c.id=s.course_id
     WHERE c.department_id=?
     GROUP BY r.grade
     ORDER BY r.grade"
);
$dist->execute([$dept_id]);
$grade_dist = $dist->fetchAll(PDO::FETCH_KEY_PAIR);

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a>
        <span class="sep">›</span> Department Results
    </div>
    <h1>Department Results</h1>
    <p class="subtitle">
        Overview of all section results in your department. Click a section to view individual marks.
    </p>
</div>

<?= get_flash() ?>

<!-- Grade Distribution (published) -->
<?php if (!empty($grade_dist)): ?>
<div class="glass-card mb-3">
    <h3 style="margin-bottom:16px;">📊 Published Grade Distribution</h3>
    <div style="display:flex;flex-wrap:wrap;gap:10px;">
        <?php foreach (array_keys(GRADE_THRESHOLDS) as $g):
            if ($g === 'F' && empty($grade_dist[$g])) continue;
            $cnt = $grade_dist[$g] ?? 0;
        ?>
            <div style="text-align:center;padding:12px 20px;
                        background:var(--glass-bg);border:1px solid var(--glass-border);
                        border-radius:10px;min-width:70px;">
                <?= grade_badge($g) ?>
                <div style="font-size:1.5rem;font-weight:800;margin-top:6px;"><?= $cnt ?></div>
                <div style="font-size:0.7rem;color:var(--text-muted);">students</div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Sections Table -->
<div class="glass-card">
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Course</th>
                    <th>Section</th>
                    <th>Semester</th>
                    <th>Faculty</th>
                    <th class="center">Enrolled</th>
                    <th class="center">Result Status</th>
                    <th class="center">Avg Marks</th>
                    <th class="center">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($sections)): ?>
                <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);">
                    No sections found.
                </td></tr>
            <?php else: foreach ($sections as $s):
                // Fetch avg marks for this section (published only)
                $avg_stmt = $pdo->prepare(
                    "SELECT ROUND(AVG(r.percentage),1) AS avg_pct
                     FROM results r JOIN enrollments e ON e.id=r.enrollment_id
                     WHERE e.section_id=?"
                );
                $avg_stmt->execute([$s['section_id']]);
                $avg_pct = $avg_stmt->fetchColumn();
            ?>
                <tr>
                    <td>
                        <strong><?= e($s['course_code']) ?></strong><br>
                        <span style="font-size:0.78rem;color:var(--text-muted);"><?= e($s['course_name']) ?></span>
                    </td>
                    <td><span class="badge badge-info">Sec <?= e($s['section_label']) ?></span></td>
                    <td class="muted"><?= e($s['semester']) ?></td>
                    <td class="muted"><?= e($s['faculty_name']) ?></td>
                    <td class="center"><?= (int)$s['enrolled_count'] ?></td>
                    <td class="center">
                        <span class="badge <?= $s['is_result_published'] ? 'badge-published' : 'badge-unpublished' ?>">
                            <?= $s['is_result_published'] ? '✅ Published' : '⏳ Pending' ?>
                        </span>
                    </td>
                    <td class="center">
                        <?php if ($avg_pct !== null && $avg_pct !== false): ?>
                            <strong style="color:var(--ocean-bright);"><?= $avg_pct ?>%</strong>
                        <?php else: ?>
                            <span style="color:var(--text-muted);">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="center">
                        <a href="<?= BASE_URL ?>/admin/course_results.php?section=<?= $s['section_id'] ?>"
                           class="btn btn-secondary btn-sm">
                            View →
                        </a>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
