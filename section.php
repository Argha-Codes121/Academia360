<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('faculty');

$user       = current_user();
$section_id = (int)($_GET['id'] ?? 0);
if (!$section_id) redirect(BASE_URL . '/faculty/dashboard.php');

$sec_stmt = $pdo->prepare("SELECT * FROM v_faculty_sections WHERE section_id=? AND faculty_id=?");
$sec_stmt->execute([$section_id, $user['id']]);
$section = $sec_stmt->fetch();
if (!$section) {
    set_flash('danger', 'Section not found or not assigned to you.');
    redirect(BASE_URL . '/faculty/dashboard.php');
}

$page_title = $section['course_code'] . ' - Section ' . $section['section_label'];
$active_nav = 'my_sections';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_policy') {
        $name  = trim($_POST['assessment_name'] ?? '');
        $max   = (float)($_POST['max_marks'] ?? 0);
        $order = (int)($_POST['assessment_order'] ?? 1);
        if (empty($name) || $max <= 0) {
            set_flash('danger', 'Name and max marks required.');
        } else {
            $ts = $pdo->prepare("SELECT COALESCE(SUM(max_marks),0) FROM assessment_policies WHERE section_id=?");
            $ts->execute([$section_id]);
            $ct = (float)$ts->fetchColumn();
            if ($ct + $max > 100) {
                set_flash('danger', "Cannot add. Current total {$ct}/100. Remaining: " . (100-$ct) . ".");
            } else {
                $pdo->prepare("INSERT INTO assessment_policies (section_id, assessment_name, max_marks, assessment_order) VALUES (?,?,?,?)")
                    ->execute([$section_id, $name, $max, $order]);
                set_flash('success', 'Assessment added successfully.');
            }
        }
        redirect(BASE_URL . "/faculty/section.php?id={$section_id}&tab=policy");
    }

    if ($action === 'delete_policy') {
        $pid = (int)($_POST['policy_id'] ?? 0);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM assessment_marks WHERE policy_id=?");
        $chk->execute([$pid]);
        if ((int)$chk->fetchColumn() > 0) {
            set_flash('danger', 'Cannot delete - marks already entered.');
        } else {
            $pdo->prepare("DELETE FROM assessment_policies WHERE id=? AND section_id=?")->execute([$pid, $section_id]);
            set_flash('success', 'Assessment removed.');
        }
        redirect(BASE_URL . "/faculty/section.php?id={$section_id}&tab=policy");
    }

    if ($action === 'submit_marks') {
        $marks_data = $_POST['marks'] ?? [];
        $count = 0; $errs = [];
        foreach ($marks_data as $eid => $pmks) {
            $eid = (int)$eid;
            foreach ($pmks as $pid => $mv) {
                $pid = (int)$pid;
                $mv  = trim($mv);
                if ($mv === '') continue;
                try {
                    $pdo->prepare("INSERT INTO assessment_marks (enrollment_id, policy_id, marks_obtained) VALUES (?,?,?) ON DUPLICATE KEY UPDATE marks_obtained=VALUES(marks_obtained), updated_at=CURRENT_TIMESTAMP")
                        ->execute([$eid, $pid, (float)$mv]);
                    $count++;
                } catch (PDOException $e) { $errs[] = $e->getMessage(); }
            }
        }
        if (!empty($errs)) set_flash('danger', 'Some marks rejected: ' . implode('; ', array_unique($errs)));
        else set_flash('success', "Marks saved ({$count} entries).");
        redirect(BASE_URL . "/faculty/section.php?id={$section_id}&tab=marks");
    }

    if ($action === 'publish') {
        try {
            $pdo->prepare("CALL sp_publish_section_result(?)")->execute([$section_id]);
            set_flash('success', 'Results published!');
        } catch (PDOException $e) { set_flash('danger', 'Error: ' . $e->getMessage()); }
        redirect(BASE_URL . "/faculty/section.php?id={$section_id}&tab=result");
    }
}

// ---- Load all data upfront so JS tab switching works ----
$pol_stmt = $pdo->prepare("SELECT * FROM assessment_policies WHERE section_id=? ORDER BY assessment_order, id");
$pol_stmt->execute([$section_id]);
$policies = $pol_stmt->fetchAll();
foreach ($policies as &$pol) {
    $chk = $pdo->prepare("SELECT COUNT(*) FROM assessment_marks WHERE policy_id=?");
    $chk->execute([$pol['id']]);
    $pol['has_marks'] = (int)$chk->fetchColumn() > 0;
}
unset($pol);
$policy_total = array_sum(array_column($policies, 'max_marks'));

$stu_stmt = $pdo->prepare(
    "SELECT u.id AS student_id, u.name, u.email, e.id AS enrollment_id
     FROM enrollments e JOIN users u ON u.id=e.student_id
     WHERE e.section_id=? ORDER BY u.id"
);
$stu_stmt->execute([$section_id]);
$students = $stu_stmt->fetchAll();

$marks_lookup = [];
if (!empty($students)) {
    $eids = array_column($students, 'enrollment_id');
    $ph   = implode(',', array_fill(0, count($eids), '?'));
    $mk   = $pdo->prepare("SELECT enrollment_id, policy_id, marks_obtained FROM assessment_marks WHERE enrollment_id IN ({$ph})");
    $mk->execute($eids);
    foreach ($mk->fetchAll() as $row) {
        $marks_lookup[$row['enrollment_id']][$row['policy_id']] = (float)$row['marks_obtained'];
    }
}

$result_preview = [];
try {
    $rp = $pdo->prepare("CALL sp_section_result_preview(?)");
    $rp->execute([$section_id]);
    $result_preview = $rp->fetchAll();
    $rp->closeCursor();
} catch (PDOException $e) { $result_preview = []; }

$best_n_results = []; $best_n_error = '';
if (isset($_GET['prefix']) && trim($_GET['prefix']) !== '') {
    $prefix = trim($_GET['prefix']);
    $n = max(1, (int)($_GET['n'] ?? 2));
    try {
        $bn = $pdo->prepare("CALL sp_best_n_quiz(?,?,?)");
        $bn->execute([$section_id, $prefix, $n]);
        $best_n_results = $bn->fetchAll();
        $bn->closeCursor();
    } catch (PDOException $e) { $best_n_error = $e->getMessage(); }
}

$active_tab = $_GET['tab'] ?? 'policy';
if (!in_array($active_tab, ['policy','marks','result'])) $active_tab = 'policy';

$unique_prefixes = [];
foreach ($policies as $p) {
    $words = explode(' ', trim($p['assessment_name']));
    $pfx   = $words[0];
    if (strlen($pfx) >= 2 && !in_array($pfx, $unique_prefixes)) $unique_prefixes[] = $pfx;
}

include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/faculty/dashboard.php">Dashboard</a>
        <span class="sep">&#8250;</span>
        <?= e($section['course_code']) ?> &mdash; Sec <?= e($section['section_label']) ?>
    </div>
    <h1><?= e($section['course_code']) ?> &mdash; <?= e($section['course_name']) ?></h1>
    <p class="subtitle">
        Section <?= e($section['section_label']) ?> &nbsp;&middot;&nbsp;
        <?= e($section['semester']) ?> &nbsp;&middot;&nbsp;
        <?= $section['enrolled_count'] ?> students &nbsp;&middot;&nbsp;
        Policy:
        <strong style="color:<?= abs($policy_total-100)<0.01 ? 'var(--success)' : 'var(--warning)' ?>;">
            <?= number_format($policy_total,0) ?>/100
        </strong>
        <?php if ($section['policy_locked']): ?>
            &nbsp;<span class="badge badge-warning">&#128274; Locked</span>
        <?php endif; ?>
        <?php if ($section['is_result_published']): ?>
            &nbsp;<span class="badge badge-published">&#128226; Published</span>
        <?php endif; ?>
    </p>
</div>

<?= get_flash() ?>

<div class="tab-nav">
    <button class="tab-btn <?= $active_tab==='policy'?'active':'' ?>" data-tab="policy">&#128203; Assessment Policy</button>
    <button class="tab-btn <?= $active_tab==='marks'?'active':'' ?>"  data-tab="marks">&#9999;&#65039; Give Marks &amp; Calculate</button>
    <button class="tab-btn <?= $active_tab==='result'?'active':'' ?>" data-tab="result">&#128202; Section Result</button>
</div>

<!-- ====== TAB 1: POLICY ====== -->
<div id="tab-policy" class="tab-panel <?= $active_tab==='policy'?'active':'' ?>">
    <?php if ($section['policy_locked']): ?>
    <div class="alert alert-info">
        <span class="alert-icon">&#8505;&#65039;</span>
        Some assessments have marks entered and cannot be deleted. You can still add new ones.
    </div>
    <?php endif; ?>

    <div class="glass-card mb-3">
        <h3 style="margin-bottom:16px;">Add Assessment</h3>
        <form method="POST" id="policy-form">
            <input type="hidden" name="action" value="add_policy">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Assessment Name</label>
                    <input type="text" name="assessment_name" class="form-control"
                           placeholder="e.g. Quiz 1, Mid Exam, Final Exam" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Max Marks</label>
                    <input type="number" id="new-max-marks" name="max_marks" class="form-control"
                           placeholder="e.g. 10" min="0.5" max="100" step="0.5" required>
                    <div class="form-hint">
                        Current total:
                        <span id="policy-total-counter"
                              data-current="<?= number_format($policy_total,0) ?>">
                            <?= number_format($policy_total,0) ?> / 100
                        </span>
                    </div>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Display Order</label>
                    <input type="number" name="assessment_order" class="form-control"
                           value="<?= count($policies)+1 ?>" min="1" max="50">
                </div>
                <div class="form-group" style="display:flex;align-items:flex-end;">
                    <button type="submit" class="btn btn-primary w-full">&#43; Add Assessment</button>
                </div>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <div class="flex-between mb-2">
            <h3>Current Policy</h3>
            <span class="badge <?= abs($policy_total-100)<0.01 ? 'badge-published' : 'badge-warning' ?>">
                Total: <?= number_format($policy_total,1) ?> / 100
            </span>
        </div>
        <?php if (empty($policies)): ?>
        <div class="empty-state" style="padding:30px;">
            <div class="empty-icon">&#128203;</div>
            <p>No assessments defined yet. Add your first assessment above.</p>
        </div>
        <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Assessment</th>
                        <th class="center">Max Marks</th>
                        <th class="center">Share</th>
                        <th class="center">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($policies as $p): ?>
                <tr>
                    <td class="muted"><?= $p['assessment_order'] ?></td>
                    <td><strong><?= e($p['assessment_name']) ?></strong></td>
                    <td class="center"><strong style="color:var(--cyan);"><?= number_format($p['max_marks'],1) ?></strong></td>
                    <td style="min-width:120px;">
                        <div class="progress-bar-wrap">
                            <div class="progress-bar-fill good" style="width:<?= $p['max_marks'] ?>%;"></div>
                        </div>
                        <span style="font-size:0.72rem;color:var(--text-muted);"><?= $p['max_marks'] ?>%</span>
                    </td>
                    <td class="center">
                        <?php if ($p['has_marks']): ?>
                            <span class="btn btn-secondary btn-xs" style="opacity:0.5;"
                                  title="Cannot delete - marks already entered">&#128274;</span>
                        <?php else: ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action"    value="delete_policy">
                            <input type="hidden" name="policy_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-xs"
                                    data-confirm="Remove <?= e($p['assessment_name']) ?>?">
                                &#128465; Remove
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr style="background:rgba(255,255,255,0.03);">
                    <td colspan="2" style="text-align:right;font-weight:700;">Total:</td>
                    <td class="center">
                        <strong style="color:<?= abs($policy_total-100)<0.01 ? 'var(--success)' : 'var(--warning)' ?>;">
                            <?= number_format($policy_total,1) ?>
                        </strong>
                    </td>
                    <td colspan="2"></td>
                </tr>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ====== TAB 2: GIVE MARKS ====== -->
<div id="tab-marks" class="tab-panel <?= $active_tab==='marks'?'active':'' ?>">
    <?php if (empty($policies)): ?>
    <div class="alert alert-warning">
        <span class="alert-icon">&#9888;&#65039;</span>
        Define your assessment policy first before entering marks.
    </div>
    <?php elseif (empty($students)): ?>
    <div class="empty-state glass-card">
        <div class="empty-icon">&#127891;</div>
        <h3>No Students Enrolled</h3>
        <p>Ask your admin to enroll students into this section.</p>
    </div>
    <?php else: ?>

    <!-- Assessment Header Badges -->
    <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:18px;">
        <?php foreach ($policies as $pi => $p): ?>
        <div style="display:flex;align-items:center;gap:10px;
                    background:linear-gradient(135deg,rgba(99,102,241,0.15),rgba(139,92,246,0.08));
                    border:1px solid rgba(139,92,246,0.4);border-radius:10px;padding:10px 16px;">
            <span style="background:rgba(139,92,246,0.3);color:#c4b5fd;font-size:0.7rem;
                         font-weight:800;padding:2px 8px;border-radius:5px;">
                #<?= $pi+1 ?>
            </span>
            <div>
                <div style="font-weight:700;font-size:0.88rem;"><?= e($p['assessment_name']) ?></div>
                <div style="font-size:0.72rem;color:var(--accent);font-weight:600;margin-top:2px;">
                    Max: <?= number_format($p['max_marks'],0) ?> marks
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <div style="display:flex;align-items:center;gap:10px;
                    background:linear-gradient(135deg,rgba(0,212,255,0.12),rgba(0,150,200,0.06));
                    border:1px solid rgba(0,212,255,0.35);border-radius:10px;padding:10px 16px;">
            <div>
                <div style="font-weight:700;font-size:0.88rem;color:var(--cyan);">Total Policy</div>
                <div style="font-size:0.72rem;color:var(--text-muted);font-weight:600;margin-top:2px;">
                    <?= number_format($policy_total,0) ?> / 100 marks
                </div>
            </div>
        </div>
    </div>

    <!-- Marks Entry Table -->
    <div class="glass-card" style="padding:0;margin-bottom:24px;">
        <div style="padding:14px 20px;border-bottom:1px solid var(--border);
                    display:flex;align-items:center;justify-content:space-between;">
            <h3 style="margin:0;">Student Marks Entry</h3>
            <span style="font-size:0.82rem;color:var(--text-secondary);">
                <?= count($students) ?> students &middot; <?= count($policies) ?> assessments
            </span>
        </div>
        <form method="POST" id="marks-form">
            <input type="hidden" name="action" value="submit_marks">
            <div style="overflow-x:auto;">
                <table class="data-table" style="min-width:max-content;">
                    <thead>
                        <tr>
                            <th style="width:46px;text-align:center;">#</th>
                            <th style="min-width:200px;">Student</th>
                            <?php foreach ($policies as $p): ?>
                            <th class="center" style="min-width:120px;">
                                <div style="font-weight:700;"><?= e($p['assessment_name']) ?></div>
                                <div style="font-size:0.7rem;color:var(--accent);background:var(--accent-dim);
                                            border-radius:4px;padding:1px 7px;display:inline-block;margin-top:3px;">
                                    Max: <?= number_format($p['max_marks'],0) ?>
                                </div>
                            </th>
                            <?php endforeach; ?>
                            <th class="center">Total / <?= number_format($policy_total,0) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($students as $idx => $st): ?>
                    <tr data-student="<?= $st['student_id'] ?>">
                        <td style="text-align:center;font-weight:800;font-size:0.82rem;color:var(--text-muted);">
                            <?= $idx+1 ?>
                        </td>
                        <td>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span style="background:var(--accent-dim);color:var(--accent);
                                            font-size:0.7rem;font-weight:700;padding:2px 7px;border-radius:4px;">
                                    ID-<?= $st['student_id'] ?>
                                </span>
                                <div>
                                    <div style="font-weight:600;font-size:0.85rem;"><?= e($st['name']) ?></div>
                                    <div style="font-size:0.7rem;color:var(--text-muted);"><?= e($st['email']) ?></div>
                                </div>
                            </div>
                        </td>
                        <?php foreach ($policies as $p):
                            $existing = $marks_lookup[$st['enrollment_id']][$p['id']] ?? '';
                        ?>
                        <td class="center">
                            <input type="number"
                                   name="marks[<?= $st['enrollment_id'] ?>][<?= $p['id'] ?>]"
                                   class="mark-input"
                                   value="<?= $existing !== '' ? number_format((float)$existing,1) : '' ?>"
                                   min="0" max="<?= $p['max_marks'] ?>" step="0.5"
                                   placeholder="-">
                        </td>
                        <?php endforeach; ?>
                        <td class="center">
                            <strong class="row-total" style="color:var(--accent);font-size:0.95rem;">-</strong>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div style="padding:14px 20px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-success" style="padding:10px 32px;">
                    &#128190; Save All Marks
                </button>
            </div>
        </form>
    </div>

    <!-- Best-N Calculator -->
    <div class="glass-card">
        <h3 style="margin-bottom:14px;">&#129518; Best-N Quiz Calculator</h3>
        <?php if (!empty($unique_prefixes)): ?>
        <div style="margin-bottom:18px;">
            <div style="font-size:0.75rem;font-weight:700;text-transform:uppercase;
                        letter-spacing:0.8px;color:var(--text-muted);margin-bottom:10px;">
                Quick Calculate
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:10px;">
                <?php foreach ($unique_prefixes as $pfx):
                    $mc = 0;
                    foreach ($policies as $p) {
                        if (stripos($p['assessment_name'], $pfx) === 0) $mc++;
                    }
                    if ($mc < 1) continue;
                ?>
                <div style="background:rgba(255,255,255,0.04);border:1px solid var(--border);
                            border-radius:10px;padding:10px 14px;">
                    <div style="font-size:0.75rem;font-weight:700;color:var(--text-sub);margin-bottom:6px;">
                        <?= e($pfx) ?> (<?= $mc ?> found)
                    </div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        <a href="?id=<?= $section_id ?>&prefix=<?= urlencode($pfx) ?>&n=<?= $mc ?>&tab=marks"
                           class="btn btn-secondary btn-xs">Avg All</a>
                        <?php if ($mc >= 2): ?>
                        <a href="?id=<?= $section_id ?>&prefix=<?= urlencode($pfx) ?>&n=2&tab=marks"
                           class="btn btn-primary btn-xs">Best 2</a>
                        <?php endif; ?>
                        <a href="?id=<?= $section_id ?>&prefix=<?= urlencode($pfx) ?>&n=1&tab=marks"
                           class="btn btn-warning btn-xs">Best 1</a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <details>
            <summary style="cursor:pointer;font-size:0.82rem;color:var(--text-sub);font-weight:600;
                            padding:8px 12px;background:rgba(255,255,255,0.03);border-radius:8px;
                            border:1px solid var(--border);list-style:none;">
                Manual Calculator (custom prefix and N)
            </summary>
            <div style="padding:14px 0 0;">
                <form method="GET" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;">
                    <input type="hidden" name="id"  value="<?= $section_id ?>">
                    <input type="hidden" name="tab" value="marks">
                    <div class="form-group" style="margin:0;flex:1;min-width:160px;">
                        <label class="form-label">Assessment Prefix</label>
                        <input type="text" name="prefix" class="form-control"
                               value="<?= e($_GET['prefix'] ?? 'Quiz') ?>" required>
                        <div class="form-hint">Matches assessments starting with this text</div>
                    </div>
                    <div class="form-group" style="margin:0;min-width:110px;">
                        <label class="form-label">Best N</label>
                        <input type="number" name="n" class="form-control"
                               value="<?= (int)($_GET['n'] ?? 2) ?>" min="1" max="20">
                    </div>
                    <button type="submit" class="btn btn-primary">Calculate</button>
                </form>
            </div>
        </details>

        <?php if (!empty($best_n_error)): ?>
        <div class="alert alert-danger" style="margin-top:16px;">
            <span class="alert-icon">&#10060;</span><?= e($best_n_error) ?>
        </div>
        <?php elseif (!empty($best_n_results)): ?>
        <div style="margin-top:18px;margin-bottom:10px;">
            <strong>Results: Best <?= (int)($_GET['n'] ?? 2) ?> of
            &quot;<?= e($_GET['prefix'] ?? '') ?>&quot;</strong>
        </div>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th class="center">Taken</th>
                        <th class="center">All Scores</th>
                        <th class="center">Sum Best <?= (int)($_GET['n'] ?? 2) ?></th>
                        <th class="center">Avg Best <?= (int)($_GET['n'] ?? 2) ?></th>
                        <th class="center">Overall Avg</th>
                    </tr>
                </thead>
                <tbody>
                <?php $rank=1; foreach ($best_n_results as $r): ?>
                <tr>
                    <td><?= $rank++ ?></td>
                    <td>
                        <strong><?= e($r['student_name']) ?></strong>
                        <div style="font-size:0.72rem;color:var(--text-muted);">ID-<?= $r['student_id'] ?? '' ?></div>
                    </td>
                    <td class="center"><?= $r['total_assessments'] ?></td>
                    <td class="center muted" style="font-family:monospace;font-size:0.82rem;">
                        <?= e($r['marks_desc']) ?>
                    </td>
                    <td class="center">
                        <strong style="color:var(--accent);font-size:1rem;">
                            <?= number_format((float)$r['best_n_sum'],2) ?>
                        </strong>
                    </td>
                    <td class="center">
                        <strong style="color:var(--success);">
                            <?= number_format((float)$r['best_n_avg'],2) ?>
                        </strong>
                    </td>
                    <td class="center muted"><?= number_format((float)$r['all_avg'],2) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php elseif (isset($_GET['prefix']) && trim($_GET['prefix']) !== ''): ?>
        <div class="alert alert-info" style="margin-top:16px;">
            <span class="alert-icon">&#8505;&#65039;</span>
            No marks found for prefix "<?= e($_GET['prefix'] ?? '') ?>". Enter marks first.
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<!-- ====== TAB 3: SECTION RESULT ====== -->
<div id="tab-result" class="tab-panel <?= $active_tab==='result'?'active':'' ?>">
    <?php if ($section['is_result_published']): ?>
    <div class="alert alert-success">
        <span class="alert-icon">&#10003;</span>
        Result is published. Students and admins can now see grades.
    </div>
    <?php else: ?>
    <div class="alert alert-info">
        <span class="alert-icon">&#128202;</span>
        Preview of results based on current marks. Click Publish to release to students.
    </div>
    <?php endif; ?>

    <?php if (!empty($result_preview)): ?>
    <div class="glass-card mb-3">
        <?php
        $grade_counts = [];
        foreach ($result_preview as $r) {
            $g = $r['predicted_grade'];
            $grade_counts[$g] = ($grade_counts[$g] ?? 0) + 1;
        }
        $total_st = count($result_preview);
        $fail = $grade_counts['F'] ?? 0;
        ?>
        <h3 style="margin-bottom:16px;">Result Preview</h3>
        <div class="grid grid-4 mb-3">
            <div class="stat-tile">
                <span class="stat-label">Total Students</span>
                <span class="stat-value"><?= $total_st ?></span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Pass</span>
                <span class="stat-value" style="color:var(--success);"><?= $total_st - $fail ?></span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Fail</span>
                <span class="stat-value" style="color:var(--danger);"><?= $fail ?></span>
            </div>
            <div class="stat-tile">
                <span class="stat-label">Pass Rate</span>
                <span class="stat-value" style="color:var(--cyan);">
                    <?= $total_st > 0 ? round(($total_st-$fail)/$total_st*100) : 0 ?>%
                </span>
            </div>
        </div>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th class="center">Total Marks</th>
                        <th class="center">Percentage</th>
                        <th class="center">Grade</th>
                        <th class="center">GPA</th>
                    </tr>
                </thead>
                <tbody>
                <?php $rank=1; foreach ($result_preview as $r): ?>
                <tr>
                    <td><?= $rank++ ?></td>
                    <td><strong><?= e($r['student_name']) ?></strong></td>
                    <td class="center">
                        <strong style="color:var(--ocean-bright);">
                            <?= number_format((float)$r['total_marks'],1) ?>
                        </strong>
                    </td>
                    <td class="center">
                        <div class="progress-bar-wrap" style="width:80px;display:inline-block;">
                            <div class="progress-bar-fill <?= pct_class((float)$r['total_marks']) ?>"
                                 style="width:<?= min(100,(float)$r['total_marks']) ?>%"></div>
                        </div>
                        <span style="margin-left:6px;"><?= number_format((float)$r['total_marks'],1) ?>%</span>
                    </td>
                    <td class="center"><?= grade_badge($r['predicted_grade']) ?></td>
                    <td class="center" style="color:var(--cyan);">
                        <?= fmt_gpa((float)$r['predicted_gpa']) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="glass-card">
        <form method="POST">
            <input type="hidden" name="action" value="publish">
            <h3 style="margin-bottom:10px;">
                <?= $section['is_result_published'] ? 'Re-Publish Results' : 'Publish Result' ?>
            </h3>
            <p style="color:var(--text-sub);font-size:0.875rem;margin-bottom:16px;">
                Grades will be visible to all students and admins after publishing.
            </p>
            <button type="submit"
                    class="btn <?= $section['is_result_published'] ? 'btn-warning' : 'btn-success btn-lg' ?>"
                    data-confirm="Publish results for all students in this section?">
                &#128226; <?= $section['is_result_published'] ? 'Re-Publish' : 'Publish Section Result' ?>
            </button>
        </form>
    </div>
    <?php else: ?>
    <div class="empty-state glass-card">
        <div class="empty-icon">&#128202;</div>
        <h3>No Marks Entered Yet</h3>
        <p>Enter marks in the "Give Marks" tab to see results here.</p>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Row total live calculation
    document.querySelectorAll('tr[data-student]').forEach(function(row) {
        var inputs = row.querySelectorAll('.mark-input');
        var sumEl  = row.querySelector('.row-total');
        if (!sumEl) return;
        function calcSum() {
            var s = 0;
            inputs.forEach(function(inp) { s += parseFloat(inp.value) || 0; });
            sumEl.textContent = s.toFixed(1);
        }
        inputs.forEach(function(inp) { inp.addEventListener('input', calcSum); });
        calcSum();
    });
    // Policy total counter
    var counter   = document.getElementById('policy-total-counter');
    var markField = document.getElementById('new-max-marks');
    if (counter && markField) {
        markField.addEventListener('input', function() {
            var existing = parseFloat(counter.dataset.current || '0');
            var adding   = parseFloat(markField.value) || 0;
            var total    = existing + adding;
            counter.textContent = total.toFixed(0) + ' / 100';
            counter.style.color = total > 100 ? '#ff5252' : total === 100 ? '#00e676' : '';
        });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
