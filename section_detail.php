<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('student');
$user          = current_user();
$enrollment_id = (int)($_GET['enrollment'] ?? 0);
if (!$enrollment_id) redirect(BASE_URL . '/student/dashboard.php');

// ── Verify this enrollment belongs to the student ─────────────
$enroll_stmt = $pdo->prepare(
    "SELECT * FROM v_student_sections WHERE enrollment_id=? AND student_id=?"
);
$enroll_stmt->execute([$enrollment_id, $user['id']]);
$section = $enroll_stmt->fetch();
if (!$section) redirect(BASE_URL . '/student/dashboard.php');

$page_title = $section['course_code'] . ' — My Marks';
$active_nav = 'courses';

// ── Assessment policies for this section ─────────────────────
$policies = $pdo->prepare(
    "SELECT * FROM assessment_policies WHERE section_id=? ORDER BY assessment_order, id"
);
$policies->execute([$section['section_id']]);
$policies = $policies->fetchAll();

// ── Student's marks ───────────────────────────────────────────
$marks_stmt = $pdo->prepare(
    "SELECT am.policy_id, am.marks_obtained, ap.assessment_name, ap.max_marks
     FROM assessment_marks am
     JOIN assessment_policies ap ON ap.id=am.policy_id
     WHERE am.enrollment_id=?
     ORDER BY ap.assessment_order"
);
$marks_stmt->execute([$enrollment_id]);
$marks_rows = $marks_stmt->fetchAll();

// Build lookup: policy_id → marks_obtained
$marks_lookup = [];
$total_obtained = 0.0;
foreach ($marks_rows as $mk) {
    $marks_lookup[$mk['policy_id']] = (float)$mk['marks_obtained'];
    $total_obtained += (float)$mk['marks_obtained'];
}

// ── Remaining assessments (no marks yet) ─────────────────────
$remaining_max = 0.0;
$entered_policies = array_keys($marks_lookup);
foreach ($policies as $p) {
    if (!in_array($p['id'], $entered_policies, true)) {
        $remaining_max += (float)$p['max_marks'];
    }
}

$policy_total = array_sum(array_column($policies, 'max_marks'));
$current_pct  = $total_obtained; // policy total = 100

// ── Marks needed prediction table ─────────────────────────────
$predictions = marks_needed_table($total_obtained, $remaining_max);

// At-risk check
$at_risk = ($policy_total > 0 && ($total_obtained + $remaining_max) < 40);
$heading_note = '';
if ($at_risk) {
    $heading_note = 'Even if you score full marks in remaining assessments, you will fail this course.';
}

// ── Published result (if any) ─────────────────────────────────
$pub_result = null;
if ($section['published_grade']) {
    $pub_result = [
        'grade'      => $section['published_grade'],
        'gpa_points' => $section['published_gpa'],
        'marks'      => $section['published_marks'],
    ];
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/student/dashboard.php">Dashboard</a>
        <span class="sep">›</span> <?= e($section['course_code']) ?>
    </div>
    <h1><?= e($section['course_code']) ?> — <?= e($section['course_name']) ?></h1>
    <p class="subtitle">
        Section <?= e($section['section_label']) ?> &nbsp;·&nbsp;
        <?= e($section['semester']) ?> &nbsp;·&nbsp;
        Faculty: <?= e($section['faculty_name']) ?> &nbsp;·&nbsp;
        <?= e($section['credit_hours']) ?> Credits
    </p>
</div>

<?= get_flash() ?>

<?php if ($at_risk): ?>
<div class="at-risk-banner">
    <span style="font-size:1.5rem;">🚨</span>
    <div>
        <strong>You are at serious risk of failing this course!</strong><br>
        <span style="font-size:0.875rem;"><?= e($heading_note) ?> Contact your faculty immediately.</span>
    </div>
</div>
<?php elseif ($total_obtained < 40 && count($entered_policies) > 0): ?>
<div class="alert alert-warning">
    <span class="alert-icon">⚠️</span>
    <span>
        <strong>Warning:</strong> Your current marks (<?= number_format($total_obtained,1) ?>/<?= number_format($policy_total,1) ?>)
        are below 40. You need to improve to pass this course.
    </span>
</div>
<?php endif; ?>

<!-- Published Result Banner -->
<?php if ($pub_result && $section['is_result_published']): ?>
<div class="glass-card mb-3" style="background:linear-gradient(135deg,rgba(0,230,118,0.08),rgba(0,230,118,0.03));border-color:var(--success);">
    <div style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
        <div style="font-size:3rem;">🎓</div>
        <div>
            <div style="font-size:0.75rem;text-transform:uppercase;letter-spacing:1px;color:var(--success);">Final Result</div>
            <div style="display:flex;align-items:center;gap:12px;margin-top:6px;">
                <?= grade_badge($pub_result['grade']) ?>
                <span style="font-size:1.5rem;font-weight:800;color:var(--text-main);">
                    GPA: <?= fmt_gpa((float)$pub_result['gpa_points']) ?>
                </span>
                <span style="color:var(--text-sub);">
                    (<?= number_format((float)$pub_result['marks'],1) ?>/100)
                </span>
            </div>
        </div>
    </div>
</div>
<?php elseif ($section['is_result_published']): ?>
<div class="glass-card mb-3" style="background:linear-gradient(135deg,rgba(0,230,118,0.08),rgba(0,230,118,0.03));border-color:var(--success);">
    <div style="display:flex;align-items:center;gap:20px;">
        <div style="font-size:2.5rem;">✅</div>
        <div>
            <div style="font-size:0.75rem;color:var(--success);text-transform:uppercase;letter-spacing:1px;">Result Published</div>
            <div style="margin-top:4px;display:flex;align-items:center;gap:12px;">
                <?= grade_badge($section['published_grade']) ?>
                <span style="font-size:1.4rem;font-weight:700;">GPA <?= fmt_gpa((float)$section['published_gpa']) ?></span>
                <span style="color:var(--text-sub);">(<?= number_format((float)$section['published_marks'],1) ?>/100)</span>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-2" style="gap:24px;">

    <!-- Marks Table -->
    <div class="glass-card">
        <div class="flex-between mb-2">
            <h3>📋 Assessment Marks</h3>
            <div style="display:flex;align-items:center;gap:8px;">
                <span style="color:var(--ocean-bright);font-weight:700;">
                    <?= number_format($total_obtained,1) ?> / <?= number_format($policy_total,1) ?>
                </span>
                <span style="background:rgba(255,255,255,0.07);color:var(--text-muted);
                             font-size:0.68rem;font-weight:700;padding:2px 8px;border-radius:5px;
                             border:1px solid var(--border);letter-spacing:0.4px;">
                    🔒 Read-only
                </span>
            </div>
        </div>

        <?php if (empty($policies)): ?>
            <p style="color:var(--text-muted);">No assessments defined yet.</p>
        <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Assessment</th>
                        <th class="center">Your Marks</th>
                        <th class="center">Max</th>
                        <th class="center">%</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($policies as $p):
                    $m    = $marks_lookup[$p['id']] ?? null;
                    $pct_a = $m !== null && $p['max_marks']>0 ? round($m / $p['max_marks'] * 100, 1) : null;
                ?>
                    <tr>
                        <td><?= e($p['assessment_name']) ?></td>
                        <td class="center">
                            <?php if ($m !== null): ?>
                                <strong style="color:var(--ocean-bright);"><?= number_format($m,1) ?></strong>
                            <?php else: ?>
                                <span class="badge badge-pending">Not yet</span>
                            <?php endif; ?>
                        </td>
                        <td class="center muted"><?= number_format($p['max_marks'],1) ?></td>
                        <td class="center">
                            <?php if ($pct_a !== null): ?>
                                <span style="color:<?= $pct_a < 40 ? 'var(--danger)' : 'var(--success)' ?>;">
                                    <?= $pct_a ?>%
                                </span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr style="background:rgba(255,255,255,0.03);">
                    <td><strong>Total</strong></td>
                    <td class="center">
                        <strong style="color:var(--cyan);font-size:1.1rem;">
                            <?= number_format($total_obtained,1) ?>
                        </strong>
                    </td>
                    <td class="center"><strong><?= number_format($policy_total,1) ?></strong></td>
                    <td class="center">
                        <strong style="color:<?= $current_pct < 40 ? 'var(--danger)' : ($current_pct >= 80 ? 'var(--success)' : 'var(--warning)') ?>;">
                            <?= number_format($current_pct,1) ?>%
                        </strong>
                    </td>
                </tr>
                </tbody>
            </table>
        </div>

        <!-- Progress bar -->
        <div style="margin-top:16px;">
            <div style="display:flex;justify-content:space-between;font-size:0.8rem;color:var(--text-muted);margin-bottom:6px;">
                <span>Current Progress</span>
                <span><?= number_format($current_pct,1) ?>%</span>
            </div>
            <div class="progress-bar-wrap" style="height:10px;">
                <div class="progress-bar-fill <?= pct_class($current_pct) ?>"
                     style="width:<?= min(100,$current_pct) ?>%"></div>
            </div>
            <div style="display:flex;justify-content:space-between;font-size:0.72rem;color:var(--text-muted);margin-top:4px;">
                <span>Remaining potential: +<?= number_format($remaining_max,1) ?></span>
                <span>Max achievable: <?= number_format($total_obtained + $remaining_max,1) ?>%</span>
            </div>
        </div>

        <!-- Read-only notice -->
        <div style="margin-top:14px;padding:8px 12px;background:rgba(255,255,255,0.03);
                    border:1px solid var(--border);border-radius:8px;
                    display:flex;align-items:center;gap:8px;">
            <span style="font-size:0.95rem;">🔒</span>
            <span style="font-size:0.78rem;color:var(--text-muted);">
                Marks are entered by your faculty. You can view but not modify them.
            </span>
        </div>
        <?php endif; ?>
    </div>

    <!-- Prediction Table -->
    <div class="glass-card">
        <h3 style="margin-bottom:4px;">🎯 What Marks Do You Need?</h3>
        <p style="font-size:0.8rem;color:var(--text-sub);margin-bottom:16px;">
            Based on your current <?= number_format($total_obtained,1) ?> marks,
            you have <strong style="color:var(--cyan);"><?= number_format($remaining_max,1) ?></strong>
            marks still possible from unentered assessments.
        </p>

        <?php if (empty($policies)): ?>
            <p style="color:var(--text-muted);">Policy not defined yet.</p>
        <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table prediction-table">
                <thead>
                    <tr>
                        <th>Grade</th>
                        <th class="center">Min %</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($predictions as $grade => $pred): ?>
                    <tr>
                        <td><?= grade_badge($grade) ?></td>
                        <td class="center">
                            <span style="color:var(--text-muted);">≥<?= GRADE_THRESHOLDS[$grade] ?>%</span>
                        </td>
                        <td>
                            <span class="status-<?= $pred['status'] ?>">
                                <?= e($pred['message']) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php
        // Find the best currently achievable grade
        $best = 'F';
        foreach ($predictions as $g => $p) {
            if ($p['status'] === 'secured') { $best = $g; break; }
        }
        if ($best !== 'F'): ?>
        <div style="margin-top:16px;padding:12px;background:var(--success-dim);
                    border:1px solid var(--success);border-radius:8px;font-size:0.875rem;">
            <strong style="color:var(--success);">
                🎉 You have already secured at least <?= $best ?> in this course!
            </strong>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
