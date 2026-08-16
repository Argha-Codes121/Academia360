<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$user       = current_user();
$dept_id    = $user['department_id'];
$page_title = 'Manage Seats';
$active_nav = 'manage_seats';

// ── Handle POST (increase or decrease seats) ──────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $section_id = (int)($_POST['section_id'] ?? 0);
    $new_seats  = (int)($_POST['new_seats']  ?? 0);

    // Verify section belongs to admin's dept
    $check = $pdo->prepare(
        "SELECT s.id,
                (SELECT COUNT(*) FROM enrollments WHERE section_id=s.id) AS enrolled
         FROM sections s JOIN courses c ON c.id=s.course_id
         WHERE s.id=? AND c.department_id=?"
    );
    $check->execute([$section_id, $dept_id]);
    $row = $check->fetch();

    if ($row) {
        // Seats cannot go below current enrollment
        if ($new_seats < $row['enrolled']) {
            set_flash('danger', "Cannot reduce seats below current enrollment ({$row['enrolled']}).");
        } elseif ($new_seats < 1) {
            set_flash('danger', 'Minimum seats allowed is 1.');
        } else {
            $pdo->prepare("UPDATE sections SET max_seats=? WHERE id=?")
                ->execute([$new_seats, $section_id]);
            set_flash('success', 'Section capacity updated to ' . $new_seats . ' seats.');
        }
    } else {
        set_flash('danger', 'Section not found in your department.');
    }
    redirect(BASE_URL . '/admin/manage_seats.php');
}

// ── Fetch sections with enrollment counts ─────────────────────
$sections = $pdo->prepare(
    "SELECT vd.*,
            (SELECT COUNT(*) FROM enrollments WHERE section_id=vd.section_id) AS enrolled_count_live
     FROM v_dept_sections vd
     WHERE vd.department_id=?
     ORDER BY vd.semester DESC, vd.course_code, vd.section_label"
);
$sections->execute([$dept_id]);
$sections = $sections->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a>
        <span class="sep">›</span> Manage Seats
    </div>
    <h1>Manage Section Seats</h1>
    <p class="subtitle">Increase or decrease seat capacity for each section. Cannot go below enrolled count.</p>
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
                    <th>Faculty</th>
                    <th class="center">Enrolled</th>
                    <th class="center">Max Seats</th>
                    <th class="center">Occupancy</th>
                    <th style="min-width:260px;">Update Seats</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($sections)): ?>
                <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);">
                    No sections in your department.
                </td></tr>
            <?php else: foreach ($sections as $s):
                $enrolled  = (int)$s['enrolled_count'];
                $max       = (int)$s['max_seats'];
                $pct       = $max > 0 ? round($enrolled / $max * 100) : 0;
                $pct_class = $pct >= 90 ? 'poor' : ($pct >= 70 ? 'average' : 'good');
            ?>
                <tr>
                    <td>
                        <strong><?= e($s['course_code']) ?></strong><br>
                        <span style="font-size:0.78rem;color:var(--text-muted);"><?= e($s['course_name']) ?></span>
                    </td>
                    <td><span class="badge badge-info">Sec <?= e($s['section_label']) ?></span></td>
                    <td class="muted"><?= e($s['semester']) ?></td>
                    <td class="muted"><?= e($s['faculty_name']) ?></td>
                    <td class="center">
                        <strong style="color:<?= $pct >= 90 ? 'var(--danger)' : 'var(--success)' ?>;">
                            <?= $enrolled ?>
                        </strong>
                    </td>
                    <td class="center"><strong><?= $max ?></strong></td>
                    <td style="min-width:120px;">
                        <div class="progress-bar-wrap">
                            <div class="progress-bar-fill <?= $pct_class ?>" style="width:<?= $pct ?>%;"></div>
                        </div>
                        <div style="font-size:0.72rem;color:var(--text-muted);text-align:center;margin-top:3px;">
                            <?= $pct ?>%
                        </div>
                    </td>
                    <td>
                        <form method="POST" style="display:flex;align-items:center;gap:8px;">
                            <input type="hidden" name="section_id" value="<?= $s['section_id'] ?>">
                            <div style="display:flex;align-items:center;gap:4px;">
                                <button type="button" class="btn btn-secondary btn-xs seat-adjust"
                                        data-section="<?= $s['section_id'] ?>" data-delta="-5">−5</button>
                                <button type="button" class="btn btn-secondary btn-xs seat-adjust"
                                        data-section="<?= $s['section_id'] ?>" data-delta="-1">−</button>
                                <input type="number" name="new_seats"
                                       id="seats-<?= $s['section_id'] ?>"
                                       class="form-control" style="width:70px;padding:6px;text-align:center;"
                                       value="<?= $max ?>" min="<?= $enrolled ?>">
                                <button type="button" class="btn btn-secondary btn-xs seat-adjust"
                                        data-section="<?= $s['section_id'] ?>" data-delta="1">+</button>
                                <button type="button" class="btn btn-secondary btn-xs seat-adjust"
                                        data-section="<?= $s['section_id'] ?>" data-delta="5">+5</button>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
