<?php
// Indonesian time for "today" and "now" (XAMPP's php.ini uses Europe/Berlin)
date_default_timezone_set('Asia/Jakarta');

$jobTypes = ['Full-time', 'Part-time', 'Contract', 'Internship', 'Freelance'];
$workModes = ['Onsite', 'Hybrid', 'Remote'];

// A job is public when: the company is verified, the job is open, and the deadline has not passed
define('VISIBLE_JOB', "c.is_verified = 1 AND j.status = 'open' AND j.deadline >= CURDATE()");

// Short name for htmlspecialchars, used on every value we print
function e($text)
{
    return htmlspecialchars($text ?? '');
}

// Keep what the user typed after a failed submit
function old($key)
{
    return e($_POST[$key] ?? '');
}

// The error message under one form field
function field_error($errors, $key)
{
    if (isset($errors[$key])) {
        return '<p class="field-error">' . e($errors[$key]) . '</p>';
    }
    return '';
}

function format_rupiah($amount)
{
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function format_salary($min, $max)
{
    return format_rupiah($min) . ' to ' . number_format($max, 0, ',', '.');
}

function format_date($date)
{
    return date('d M Y', strtotime($date));
}

// "today", "yesterday", "5 days ago"
function time_ago($datetime)
{
    $days = floor((time() - strtotime($datetime)) / 86400);
    if ($days <= 0) return 'today';
    if ($days == 1) return 'yesterday';
    if ($days < 30) return $days . ' days ago';
    return format_date($datetime);
}

function days_left($deadline)
{
    $days = round((strtotime($deadline) - strtotime(date('Y-m-d'))) / 86400);
    if ($days < 0) return 'Closed';
    if ($days == 0) return 'Closes today';
    return 'Closes in ' . $days . ' day(s)';
}

// Company "logo": first letter of the first two words (without PT/CV) on a colored square
function company_logo($id, $companyName, $size = '')
{
    $words = explode(' ', str_replace(['PT ', 'CV '], '', $companyName));
    $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1] ?? '', 0, 1));
    return '<span class="logo logo-' . ($id % 6) . ' ' . $size . '">' . e($initials) . '</span>';
}

// Response rate per company.
// Counted: applications already answered, or older than 14 days (time to answer is over).
// Answered = HR changed the status (responded_at is filled) within 14 days.
function response_stats($conn)
{
    $sql = "SELECT j.company_id,
                   COUNT(*) AS counted,
                   SUM(a.responded_at <= a.applied_at + INTERVAL 14 DAY) AS answered,
                   AVG(DATEDIFF(a.responded_at, a.applied_at)) AS avg_days
            FROM applications a JOIN jobs j ON j.job_id = a.job_id
            WHERE a.responded_at IS NOT NULL OR a.applied_at <= NOW() - INTERVAL 14 DAY
            GROUP BY j.company_id";
    $stats = [];
    foreach (mysqli_fetch_all(mysqli_query($conn, $sql), MYSQLI_ASSOC) as $row) {
        $row['rate'] = round($row['answered'] / $row['counted'] * 100);
        $stats[$row['company_id']] = $row;
    }
    return $stats;
}

// Text + color for a company's response; under 3 applications is too little to judge
function response_label($stat)
{
    if (!$stat || $stat['counted'] < 3) {
        return ['level' => 'none', 'text' => 'New on HireUp'];
    }
    if ($stat['rate'] >= 80) {
        $level = 'good';
    } elseif ($stat['rate'] >= 50) {
        $level = 'ok';
    } else {
        $level = 'low';
    }
    $text = 'Replies to ' . $stat['rate'] . '%';
    if ($stat['avg_days'] !== null) {
        $text .= ', about ' . max(1, round($stat['avg_days'])) . ' day(s)';
    }
    return ['level' => $level, 'text' => $text];
}
