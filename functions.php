<?php
// ============================================================
// Academia360 — Business Logic Helpers
// ============================================================

// ── Grading Scale (80-based) ──────────────────────────────────
const GRADE_THRESHOLDS = [
    'A+' => 80, 'A'  => 75, 'A-' => 70,
    'B+' => 65, 'B'  => 60, 'B-' => 55,
    'C+' => 50, 'C'  => 45, 'D'  => 40, 'F' => 0,
];
const GPA_POINTS = [
    'A+' => 4.00, 'A' => 3.75, 'A-' => 3.50,
    'B+' => 3.25, 'B' => 3.00, 'B-' => 2.75,
    'C+' => 2.50, 'C' => 2.25, 'D'  => 2.00, 'F' => 0.00,
];

function get_grade(float $pct): string {
    foreach (GRADE_THRESHOLDS as $grade => $min) {
        if ($pct >= $min) return $grade;
    }
    return 'F';
}

function get_gpa(string $grade): float {
    return GPA_POINTS[$grade] ?? 0.00;
}

/** HTML badge element for a grade */
function grade_badge(string $grade): string {
    $cls = match($grade) {
        'A+'          => 'badge-aplus',
        'A'           => 'badge-a',
        'A-'          => 'badge-aminus',
        'B+'          => 'badge-bplus',
        'B'           => 'badge-b',
        'B-'          => 'badge-bminus',
        'C+'          => 'badge-cplus',
        'C'           => 'badge-c',
        'D'           => 'badge-d',
        'F'           => 'badge-f',
        default       => 'badge-pending',
    };
    return '<span class="badge ' . $cls . '">' . e($grade) . '</span>';
}

/** Progress-bar CSS class based on percentage */
function pct_class(float $pct): string {
    return match(true) {
        $pct >= 75 => 'excellent',
        $pct >= 60 => 'good',
        $pct >= 40 => 'average',
        default    => 'poor',
    };
}

// ── Marks Needed Calculator ───────────────────────────────────
/**
 * For each grade, compute how many marks a student needs from
 * the remaining assessments.
 *
 * @param float $obtained      Marks obtained so far (sum of entered marks)
 * @param float $remaining_max Max marks still possible (unentered assessments)
 * @return array<string, array{status:string, message:string}>
 */
function marks_needed_table(float $obtained, float $remaining_max): array {
    $result = [];
    foreach (GRADE_THRESHOLDS as $grade => $threshold) {
        if ($threshold === 0) continue; // skip F (trivially possible)
        $needed = $threshold - $obtained;
        if ($needed <= 0) {
            $result[$grade] = ['status' => 'secured',    'message' => 'Already secured ✓'];
        } elseif ($needed > $remaining_max) {
            $result[$grade] = ['status' => 'impossible', 'message' => 'Not achievable ✗'];
        } else {
            $result[$grade] = [
                'status'  => 'possible',
                'message' => sprintf('Need %.0f out of %.0f remaining', $needed, $remaining_max),
            ];
        }
    }
    return $result;
}

// ── CGPA Calculator ───────────────────────────────────────────
/**
 * Calculate term GPA and cumulative CGPA.
 *
 * @param array $term_results  [ ['gpa_points'=>float, 'credit_hours'=>int], … ]
 * @param float $prev_gpa      Previous cumulative GPA
 * @param int   $prev_credits  Total credits completed before this term
 */
function calculate_cgpa(array $term_results, float $prev_gpa, int $prev_credits): array {
    $term_weighted = 0.0;
    $term_credits  = 0;
    foreach ($term_results as $r) {
        $term_weighted += $r['gpa_points'] * $r['credit_hours'];
        $term_credits  += $r['credit_hours'];
    }
    $term_gpa  = $term_credits  > 0 ? round($term_weighted / $term_credits, 2)  : 0.0;
    $total_credits = $prev_credits + $term_credits;
    $cumulative    = $total_credits > 0
        ? round(($prev_gpa * $prev_credits + $term_gpa * $term_credits) / $total_credits, 2)
        : $term_gpa;
    return [
        'term_gpa'       => $term_gpa,
        'term_credits'   => $term_credits,
        'total_credits'  => $total_credits,
        'cumulative_cgpa'=> $cumulative,
    ];
}

// ── Password & Email Validation ───────────────────────────────
function validate_password(string $pw): ?string {
    if (strlen($pw) < 8)
        return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Z]/', $pw))
        return 'Password must contain at least one uppercase letter.';
    if (!preg_match('/[^a-zA-Z0-9]/', $pw))
        return 'Password must contain at least one special character (!@#$%^&*…).';
    return null;
}

function validate_email_domain(string $email, string $role): ?string {
    $domains = ['student' => '@std.edu', 'faculty' => '@fac.edu', 'admin' => '@adm.edu'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        return 'Invalid email format.';
    if (!isset($domains[$role]))
        return 'Invalid role selected.';
    if (!str_contains(strtolower($email), strtolower($domains[$role])))
        return "Email for {$role} must contain {$domains[$role]}";
    return null;
}

// ── Misc Helpers ──────────────────────────────────────────────
/** Format a decimal as percentage string */
function fmt_pct(float $v): string { return number_format($v, 1) . '%'; }

/** Format GPA */
function fmt_gpa(float $v): string { return number_format($v, 2); }

/** First letter of a name for avatars */
function avatar_char(string $name): string { return strtoupper(mb_substr(trim($name), 0, 1)); }
