<?php
// XAMPP's php.ini uses Europe/Berlin; we want Indonesian time for "today" and "now"
date_default_timezone_set('Asia/Jakarta');

const JOB_TYPES = ['Full-time', 'Part-time', 'Contract', 'Internship', 'Freelance'];
const WORK_MODES = ['Onsite', 'Hybrid', 'Remote'];

// The rule for a job being public: verified company, still open, deadline not passed
const VISIBLE_JOB = "c.is_verified = 1 AND j.status = 'open' AND j.deadline >= CURDATE()";

// Escape text before printing it into HTML (stops XSS)
function e($text)
{
    return htmlspecialchars((string) ($text ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

// ---------- Flash messages: shown once on the next page (Post/Redirect/Get) ----------
function flash($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash()
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

// ---------- CSRF: every POST form carries a secret token only our pages know ----------
function csrf_field()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function check_csrf()
{
    if (!isset($_POST['csrf'], $_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(400);
        exit('This form expired or came from another site. Go back, refresh the page and try again.');
    }
}

// ---------- Remember me: the cookie holds a random token, the database only its hash ----------
function remember_me($conn, $userId)
{
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $query = mysqli_prepare($conn, 'UPDATE users SET remember_token_hash = ?, remember_expires = NOW() + INTERVAL 7 DAY WHERE user_id = ?');
    mysqli_stmt_bind_param($query, 'si', $tokenHash, $userId);
    mysqli_stmt_execute($query);
    setcookie('remember', $token, ['expires' => time() + 7 * 24 * 3600, 'httponly' => true, 'samesite' => 'Lax']);
}

function forget_me($conn, $userId)
{
    if ($userId) {
        $query = mysqli_prepare($conn, 'UPDATE users SET remember_token_hash = NULL, remember_expires = NULL WHERE user_id = ?');
        mysqli_stmt_bind_param($query, 'i', $userId);
        mysqli_stmt_execute($query);
    }
    setcookie('remember', '', ['expires' => time() - 3600, 'httponly' => true, 'samesite' => 'Lax']);
}

// ---------- Forms: keep typed values and show errors next to fields ----------
function old($key, $default = '')
{
    return e($_POST[$key] ?? $default);
}

function field_error($errors, $key)
{
    return isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';
}

// ---------- Display formats ----------
function format_rupiah($amount)
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function format_salary($min, $max)
{
    return format_rupiah($min) . ' - ' . number_format((float) $max, 0, ',', '.');
}

function format_date($date)
{
    return $date ? date('d M Y', strtotime($date)) : '';
}

function time_ago($datetime)
{
    $days = (int) floor((time() - strtotime($datetime)) / 86400);
    if ($days <= 0) return 'today';
    if ($days === 1) return 'yesterday';
    if ($days < 30) return $days . ' days ago';
    return format_date($datetime);
}

function days_left($deadline)
{
    $days = (int) round((strtotime($deadline) - strtotime(date('Y-m-d'))) / 86400);
    if ($days < 0) return 'Closed';
    if ($days === 0) return 'Closes today';
    if ($days === 1) return 'Closes tomorrow';
    return 'Closes in ' . $days . ' days';
}

// Company logo = two initials on a color picked from the company id
function company_logo($id, $name, $size = '')
{
    $words = preg_split('/\s+/', trim(preg_replace('/^(PT|CV)\s+/i', '', $name)));
    $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1] ?? '', 0, 1));
    return '<span class="logo logo-' . ($id % 6) . ' ' . $size . '" aria-hidden="true">' . e($initials) . '</span>';
}

// ---------- Response rate: how often (and how fast) a company answers applicants ----------
// An application counts once it was answered, or once 14 days passed without an answer.
// "Answered" = the first HR status change (anything after "Submitted") within 14 days.
function response_stats($conn, $companyId = null)
{
    $sql = "SELECT x.company_id, COUNT(*) AS eligible,
                   SUM(x.first_reply IS NOT NULL AND x.first_reply <= x.applied_at + INTERVAL 14 DAY) AS answered,
                   AVG(TIMESTAMPDIFF(HOUR, x.applied_at, x.first_reply)) / 24 AS avg_days
            FROM (SELECT j.company_id, a.applied_at,
                         (SELECT MIN(l.changed_at) FROM application_logs l
                          WHERE l.application_id = a.application_id AND l.status <> 'Submitted') AS first_reply
                  FROM applications a JOIN jobs j ON j.job_id = a.job_id) x
            WHERE (x.first_reply IS NOT NULL OR x.applied_at <= NOW() - INTERVAL 14 DAY)"
        . ($companyId ? ' AND x.company_id = ?' : '') . ' GROUP BY x.company_id';

    $query = mysqli_prepare($conn, $sql);
    if ($companyId) {
        mysqli_stmt_bind_param($query, 'i', $companyId);
    }
    mysqli_stmt_execute($query);

    $stats = [];
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC) as $row) {
        $row['rate'] = round($row['answered'] / $row['eligible'] * 100);
        $stats[$row['company_id']] = $row;
    }
    return $stats;
}

// Short text for job cards; fewer than 3 counted applications is too little to judge
function response_label($stat)
{
    if (!$stat || $stat['eligible'] < 3) {
        return ['level' => 'none', 'text' => 'New on HireUp'];
    }
    $level = $stat['rate'] >= 80 ? 'good' : ($stat['rate'] >= 50 ? 'ok' : 'low');
    $text = 'Replies to ' . $stat['rate'] . '%';
    if ($stat['avg_days'] !== null) {
        $days = max(1, round($stat['avg_days']));
        $text .= ' · ~' . $days . ($days == 1 ? ' day' : ' days');
    }
    return ['level' => $level, 'text' => $text];
}
