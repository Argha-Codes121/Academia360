<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('student');
$user       = current_user();
$page_title = 'Student Dashboard';
$active_nav = 'dashboard';

// ── Enrolled sections via v_student_sections view ─────────────
$sections = $pdo->prepare(
    "SELECT * FROM v_student_sections WHERE student_id=?
     ORDER BY semester DESC, course_code"
);
$sections->execute([$user['id']]);
$sections = $sections->fetchAll();

// ── Per-section current marks (for warning) ───────────────────
$marks_summary = [];
if (!empty($sections)) {
    $section_ids = array_column($sections, 'section_id');
    foreach ($section_ids as $sid) {
        $ms = $pdo->prepare(
            "SELECT * FROM v_section_marks_summary WHERE student_id=? AND section_id=?"
        );
        $ms->execute([$user['id'], $sid]);
        $row = $ms->fetch();
        if ($row) $marks_summary[$sid] = $row;
    }
}

// Published CGPA from view
$cgpa_row = $pdo->prepare("SELECT * FROM v_student_cgpa WHERE student_id=?");
$cgpa_row->execute([$user['id']]);
$cgpa_data = $cgpa_row->fetch() ?: ['cgpa'=>0,'total_credits'=>0,'published_courses'=>0];

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>My Courses</h1>
    <p class="subtitle">
        Welcome, <?= e($user['name']) ?> &nbsp;·&nbsp;
        <?= count($sections) ?> enrolled section<?= count($sections)!==1?'s':'' ?> &nbsp;·&nbsp;
        CGPA: <strong style="color:var(--cyan);"><?= fmt_gpa((float)$cgpa_data['cgpa']) ?></strong>
    </p>
</div>

<?= get_flash() ?>

<!-- CGPA quick card -->
<?php if ($cgpa_data['published_courses'] > 0): ?>
<div class="glass-card mb-3" style="background:linear-gradient(135deg,rgba(30,144,255,0.08),rgba(0,212,255,0.04));">
    <div style="display:flex;align-items:center;gap:32px;flex-wrap:wrap;">
        <div class="cgpa-circle" data-cgpa="<?= $cgpa_data['cgpa'] ?>">
            <span class="cgpa-value"><?= fmt_gpa((float)$cgpa_data['cgpa']) ?></span>
        </div>
        <div>
            <div style="font-size:0.75rem;text-transform:uppercase;letter-spacing:1px;color:var(--text-muted);">
                Cumulative GPA
            </div>
            <div style="font-size:2rem;font-weight:800;color:var(--ocean-bright);">
                <?= fmt_gpa((float)$cgpa_data['cgpa']) ?> / 4.00
            </div>
            <div style="color:var(--text-sub);font-size:0.875rem;margin-top:4px;">
                Based on <?= $cgpa_data['published_courses'] ?> published course<?= $cgpa_data['published_courses']!=1?'s':'' ?>
                &nbsp;(<?= $cgpa_data['total_credits'] ?> credits)
            </div>
        </div>
        <div style="margin-left:auto;">
            <a href="<?= BASE_URL ?>/student/overall_result.php" class="btn btn-primary">
                📈 Full CGPA Report →
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Section Cards -->
<?php if (empty($sections)): ?>
    <div class="empty-state glass-card">
        <div class="empty-icon">📚</div>
        <h3>No courses enrolled</h3>
        <p>Your admin will enroll you in courses after advising.</p>
    </div>
<?php else: ?>
    <div class="grid grid-auto" style="gap:20px;">
        <?php foreach ($sections as $s):
            $ms   = $marks_summary[$s['section_id']] ?? null;
            $pct  = $ms ? (float)$ms['percentage'] : 0;
            $policy_max = $ms ? (float)$ms['policy_total_max'] : 0;
            $at_risk = $policy_max > 0 && $pct < 40;
        ?>
        <a class="section-card <?= $at_risk ? 'at-risk' : '' ?>"
           href="<?= BASE_URL ?>/student/section_detail.php?enrollment=<?= $s['enrollment_id'] ?>">

            <?php if ($at_risk): ?>
            <div style="font-size:0.72rem;font-weight:700;color:var(--danger);
                        text-transform:uppercase;letter-spacing:1px;margin-bottom:6px;">
                ⚠️ At Risk of Failing
            </div>
            <?php endif; ?>

            <div class="course-code"><?= e($s['course_code']) ?></div>
            <div class="course-name"><?= e($s['course_name']) ?></div>

            <div style="margin:12px 0;">
                <?php if ($ms && $policy_max > 0): ?>
                    <div class="progress-bar-wrap" style="margin-bottom:4px;">
                        <div class="progress-bar-fill <?= pct_class($pct) ?>"
                             style="width:<?= min(100,$pct) ?>%"></div>
                    </div>
                    <div style="font-size:0.75rem;color:var(--text-muted);">
                        Current marks: <?= number_format($pct,1) ?>%
                    </div>
                <?php else: ?>
                    <div style="font-size:0.78rem;color:var(--text-muted);">No marks yet</div>
                <?php endif; ?>
            </div>

            <div class="section-footer">
                <div>
                    <div style="font-size:0.78rem;color:var(--text-sub);">
                        👨‍🏫 <?= e($s['faculty_name']) ?>
                    </div>
                    <div style="font-size:0.73rem;color:var(--text-muted);">
                        Sec <?= e($s['section_label']) ?> · <?= e($s['semester']) ?>
                    </div>
                </div>
                <div>
                    <?php if ($s['published_grade']): ?>
                        <?= grade_badge($s['published_grade']) ?>
                        <div style="font-size:0.72rem;color:var(--success);margin-top:3px;text-align:right;">
                            GPA: <?= fmt_gpa((float)$s['published_gpa']) ?>
                        </div>
                    <?php else: ?>
                        <span class="badge badge-pending">⏳ Pending</span>
                    <?php endif; ?>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
