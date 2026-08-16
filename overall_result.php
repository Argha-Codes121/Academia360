<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('student');
$user       = current_user();
$page_title = 'Overall Result & CGPA';
$active_nav = 'overall';

// ── Published results this student has ────────────────────────
$published_stmt = $pdo->prepare(
    "SELECT
         c.course_code, c.course_name, c.credit_hours,
         s.semester, s.section_label,
         r.grade, r.gpa_points, r.percentage, r.total_marks
     FROM results r
     JOIN enrollments e ON e.id = r.enrollment_id
     JOIN sections   s ON s.id = e.section_id
     JOIN courses    c ON c.id = s.course_id
     WHERE e.student_id = ?
     ORDER BY s.semester DESC, c.course_code"
);
$published_stmt->execute([$user['id']]);
$published = $published_stmt->fetchAll();

// ── Unpublished sections with current marks (for prediction) ──
$unpub_stmt = $pdo->prepare(
    "SELECT
         c.course_code, c.course_name, c.credit_hours,
         s.id AS section_id, s.semester, s.section_label,
         e.id AS enrollment_id,
         COALESCE(SUM(am.marks_obtained),0) AS current_marks
     FROM enrollments e
     JOIN sections s ON s.id = e.section_id
     JOIN courses  c ON c.id = s.course_id
     LEFT JOIN assessment_marks am ON am.enrollment_id = e.id
     WHERE e.student_id = ? AND s.is_result_published = 0
     GROUP BY c.course_code, c.course_name, c.credit_hours,
              s.id, s.semester, s.section_label, e.id"
);
$unpub_stmt->execute([$user['id']]);
$unpublished = $unpub_stmt->fetchAll();

// ── Handle CGPA form submission ───────────────────────────────
$prev_gpa     = (float)($_POST['prev_gpa']     ?? 0);
$prev_credits = (int)  ($_POST['prev_credits'] ?? 0);

// ── Term CGPA from published results ─────────────────────────
$term_results = array_map(fn($r) => [
    'gpa_points'   => (float)$r['gpa_points'],
    'credit_hours' => (int)$r['credit_hours'],
], $published);

$cgpa_data = calculate_cgpa($term_results, $prev_gpa, $prev_credits);

// ── Predicted term GPA (including unpublished with current marks) ─
$predicted_results = $term_results;
foreach ($unpublished as $u) {
    $predicted_grade  = get_grade((float)$u['current_marks']);
    $predicted_gpa    = get_gpa($predicted_grade);
    $predicted_results[] = ['gpa_points' => $predicted_gpa, 'credit_hours' => (int)$u['credit_hours']];
}
$predicted_cgpa_data = calculate_cgpa($predicted_results, $prev_gpa, $prev_credits);

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/student/dashboard.php">Dashboard</a>
        <span class="sep">›</span> Overall Result
    </div>
    <h1>Overall Result &amp; CGPA</h1>
    <p class="subtitle">
        Published results, CGPA calculation, and predicted grades for ongoing courses.
    </p>
</div>

<?= get_flash() ?>

<div class="grid grid-2" style="gap:24px;margin-bottom:24px;">

    <!-- CGPA Input Card -->
    <div class="glass-card">
        <h3 style="margin-bottom:14px;">🎓 CGPA Calculator</h3>
        <p style="font-size:0.85rem;color:var(--text-sub);margin-bottom:16px;">
            Enter your previous semester's GPA and completed credits to calculate
            your cumulative CGPA.
        </p>
        <form method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Previous Cumulative GPA</label>
                    <input type="number" name="prev_gpa" class="form-control"
                           value="<?= e($prev_gpa) ?>"
                           min="0" max="4" step="0.01" placeholder="0.00">
                    <div class="form-hint">Enter 0 if this is your first semester</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Previous Credits Completed</label>
                    <input type="number" name="prev_credits" class="form-control"
                           value="<?= e($prev_credits) ?>"
                           min="0" step="1" placeholder="0">
                    <div class="form-hint">Total credit hours from previous semesters</div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Calculate CGPA →</button>
        </form>
    </div>

    <!-- CGPA Display -->
    <div class="glass-card"
         style="background:linear-gradient(135deg,rgba(30,144,255,0.08),rgba(0,212,255,0.04));">
        <h3 style="margin-bottom:20px;">📊 GPA Summary</h3>
        <div class="grid grid-2" style="gap:16px;">
            <div>
                <div style="font-size:0.72rem;text-transform:uppercase;letter-spacing:1px;color:var(--text-muted);">
                    Term GPA (Published)
                </div>
                <div style="font-size:2.2rem;font-weight:800;color:var(--ocean-bright);">
                    <?= fmt_gpa($cgpa_data['term_gpa']) ?>
                </div>
                <div style="font-size:0.8rem;color:var(--text-muted);">
                    <?= $cgpa_data['term_credits'] ?> credits this term
                </div>
            </div>
            <div>
                <div style="font-size:0.72rem;text-transform:uppercase;letter-spacing:1px;color:var(--text-muted);">
                    Cumulative CGPA
                </div>
                <div style="font-size:2.2rem;font-weight:800;color:var(--cyan);">
                    <?= fmt_gpa($cgpa_data['cumulative_cgpa']) ?>
                </div>
                <div style="font-size:0.8rem;color:var(--text-muted);">
                    <?= $cgpa_data['total_credits'] ?> total credits
                </div>
            </div>
            <div>
                <div style="font-size:0.72rem;text-transform:uppercase;letter-spacing:1px;color:var(--text-muted);">
                    Predicted Term GPA ⚡
                </div>
                <div style="font-size:2.2rem;font-weight:800;color:var(--warning);">
                    <?= fmt_gpa($predicted_cgpa_data['term_gpa']) ?>
                </div>
                <div style="font-size:0.78rem;color:var(--text-muted);">
                    Including ongoing courses
                </div>
            </div>
            <div>
                <div style="font-size:0.72rem;text-transform:uppercase;letter-spacing:1px;color:var(--text-muted);">
                    Predicted CGPA ⚡
                </div>
                <div style="font-size:2.2rem;font-weight:800;color:var(--warning);">
                    <?= fmt_gpa($predicted_cgpa_data['cumulative_cgpa']) ?>
                </div>
                <div style="font-size:0.78rem;color:var(--text-muted);">
                    If current marks are final
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Published Results Table -->
<div class="glass-card mb-3">
    <h3 style="margin-bottom:16px;">✅ Published Results</h3>
    <?php if (empty($published)): ?>
        <div class="empty-state" style="padding:30px;">
            <div class="empty-icon">📊</div>
            <p>No published results yet. Faculty need to publish results first.</p>
        </div>
    <?php else: ?>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Course</th>
                    <th>Semester</th>
                    <th class="center">Credits</th>
                    <th class="center">Marks</th>
                    <th class="center">Percentage</th>
                    <th class="center">Grade</th>
                    <th class="center">GPA Points</th>
                    <th class="center">Weighted</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $term_weighted = 0; $term_credits = 0;
            foreach ($published as $r):
                $weighted = (float)$r['gpa_points'] * (int)$r['credit_hours'];
                $term_weighted += $weighted;
                $term_credits  += (int)$r['credit_hours'];
            ?>
                <tr>
                    <td>
                        <strong><?= e($r['course_code']) ?></strong><br>
                        <span style="font-size:0.78rem;color:var(--text-muted);"><?= e($r['course_name']) ?></span>
                    </td>
                    <td class="muted"><?= e($r['semester']) ?> · Sec <?= e($r['section_label']) ?></td>
                    <td class="center"><?= $r['credit_hours'] ?></td>
                    <td class="center">
                        <strong style="color:var(--ocean-bright);">
                            <?= number_format((float)$r['total_marks'],1) ?>
                        </strong>
                    </td>
                    <td class="center">
                        <div class="progress-bar-wrap" style="width:70px;display:inline-block;vertical-align:middle;">
                            <div class="progress-bar-fill <?= pct_class((float)$r['percentage']) ?>"
                                 style="width:<?= min(100,(float)$r['percentage']) ?>%"></div>
                        </div>
                        <span style="margin-left:6px;"><?= number_format((float)$r['percentage'],1) ?>%</span>
                    </td>
                    <td class="center"><?= grade_badge($r['grade']) ?></td>
                    <td class="center" style="color:var(--cyan);"><?= fmt_gpa((float)$r['gpa_points']) ?></td>
                    <td class="center">
                        <span style="color:var(--text-sub);">
                            <?= number_format($weighted,2) ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>
            <!-- Term totals -->
            <tr style="background:rgba(255,255,255,0.04);">
                <td><strong>Term Total</strong></td>
                <td></td>
                <td class="center"><strong><?= $term_credits ?></strong></td>
                <td></td>
                <td></td>
                <td></td>
                <td class="center">
                    <strong style="color:var(--ocean-bright);">
                        <?= $term_credits > 0 ? fmt_gpa($term_weighted/$term_credits) : '—' ?>
                    </strong>
                </td>
                <td class="center">
                    <strong style="color:var(--text-sub);"><?= number_format($term_weighted,2) ?></strong>
                </td>
            </tr>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Predicted Results for Ongoing Courses -->
<?php if (!empty($unpublished)): ?>
<div class="glass-card">
    <h3 style="margin-bottom:8px;">⚡ Ongoing Courses — Predicted Grades</h3>
    <p style="font-size:0.82rem;color:var(--text-sub);margin-bottom:16px;">
        Based on marks entered so far. Final grade depends on remaining assessments.
    </p>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Course</th>
                    <th>Semester</th>
                    <th class="center">Credits</th>
                    <th class="center">Current Marks</th>
                    <th class="center">Predicted Grade</th>
                    <th class="center">Predicted GPA</th>
                    <th>Risk</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($unpublished as $u):
                $pg  = get_grade((float)$u['current_marks']);
                $pgp = get_gpa($pg);
                $risk = $u['current_marks'] < 40;
            ?>
                <tr>
                    <td>
                        <strong><?= e($u['course_code']) ?></strong><br>
                        <span style="font-size:0.78rem;color:var(--text-muted);"><?= e($u['course_name']) ?></span>
                    </td>
                    <td class="muted"><?= e($u['semester']) ?></td>
                    <td class="center"><?= $u['credit_hours'] ?></td>
                    <td class="center">
                        <strong style="color:<?= $risk ? 'var(--danger)' : 'var(--ocean-bright)' ?>;">
                            <?= number_format((float)$u['current_marks'],1) ?>
                        </strong>
                    </td>
                    <td class="center"><?= grade_badge($pg) ?></td>
                    <td class="center" style="color:var(--cyan);"><?= fmt_gpa($pgp) ?></td>
                    <td>
                        <?php if ($risk): ?>
                            <span class="badge badge-f">⚠️ At Risk</span>
                        <?php else: ?>
                            <span class="badge badge-published">On Track</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div style="margin-top:12px;font-size:0.78rem;color:var(--text-muted);">
        ⚡ Predicted grades update automatically as your faculty enters more marks.
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
