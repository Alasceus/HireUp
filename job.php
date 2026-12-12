<?php
include_once 'includes/session.php';

$jobId = $_GET['id'] ?? 0;

$query = mysqli_prepare($conn, "SELECT j.*, c.name AS company_name, c.is_verified,
        cat.name AS category_name, u.name AS posted_by_name,
        (c.is_verified = 1 AND j.status = 'open' AND j.deadline >= CURDATE()) AS is_visible
    FROM jobs j
    JOIN companies c ON c.company_id = j.company_id
    JOIN categories cat ON cat.category_id = j.category_id
    LEFT JOIN users u ON u.user_id = j.posted_by
    WHERE j.job_id = ?");
mysqli_stmt_bind_param($query, 'i', $jobId);
mysqli_stmt_execute($query);
$job = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

// Hidden jobs (closed, expired, unverified company) are only shown to that company's HR and to admins
if ($job && !$job['is_visible']) {
    $isOwnTeam = $role === 'hr' && $companyId == $job['company_id'];
    if (!$isOwnTeam && $role !== 'admin') {
        $job = null;
    }
}

// What this seeker already did with this job
$application = null;
$isSaved = false;
$isReported = false;
if ($job && $role === 'seeker') {
    $query = mysqli_prepare($conn, 'SELECT status, applied_at FROM applications WHERE job_id = ? AND user_id = ?');
    mysqli_stmt_bind_param($query, 'ii', $jobId, $userId);
    mysqli_stmt_execute($query);
    $application = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

    $query = mysqli_prepare($conn, 'SELECT job_id FROM saved_jobs WHERE job_id = ? AND user_id = ?');
    mysqli_stmt_bind_param($query, 'ii', $jobId, $userId);
    mysqli_stmt_execute($query);
    $isSaved = mysqli_fetch_assoc(mysqli_stmt_get_result($query)) !== null;

    $query = mysqli_prepare($conn, 'SELECT report_id FROM job_reports WHERE job_id = ? AND user_id = ?');
    mysqli_stmt_bind_param($query, 'ii', $jobId, $userId);
    mysqli_stmt_execute($query);
    $isReported = mysqli_fetch_assoc(mysqli_stmt_get_result($query)) !== null;
}

// Seeker actions: apply, save, unsave, report (POST)
$errors = [];
$reasons = ['Asks for money', 'Fake company', 'Discriminatory requirement', 'Misleading salary', 'Other'];

// Only a logged-in job seeker on an open job may do these
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role === 'seeker' && $job && $job['is_visible']) {
    $action = $_POST['action'] ?? '';

    if ($action === 'apply' && !$application) {
        $cover = trim($_POST['cover_note'] ?? '');
        if (strlen($cover) > 1000) {
            $errors['cover_note'] = 'Keep your note under 1000 characters.';
        }

        if (empty($errors)) {
            $query = mysqli_prepare($conn, 'INSERT INTO applications (job_id, user_id, cover_note) VALUES (?, ?, ?)');
            mysqli_stmt_bind_param($query, 'iis', $jobId, $userId, $cover);
            mysqli_stmt_execute($query);
            $newApp = mysqli_insert_id($conn);

            // First line of the application's timeline
            $query = mysqli_prepare($conn, "INSERT INTO application_logs (application_id, status, note, changed_by)
                VALUES (?, 'Submitted', 'Application sent.', ?)");
            mysqli_stmt_bind_param($query, 'ii', $newApp, $userId);
            mysqli_stmt_execute($query);

            header('Location: job.php?id=' . $job['job_id'] . '&msg=applied');
            exit;
        }
    }

    if ($action === 'save' && !$isSaved) {
        $query = mysqli_prepare($conn, 'INSERT INTO saved_jobs (user_id, job_id) VALUES (?, ?)');
        mysqli_stmt_bind_param($query, 'ii', $userId, $jobId);
        mysqli_stmt_execute($query);
        header('Location: job.php?id=' . $job['job_id'] . '&msg=saved');
        exit;
    }

    if ($action === 'unsave') {
        $query = mysqli_prepare($conn, 'DELETE FROM saved_jobs WHERE user_id = ? AND job_id = ?');
        mysqli_stmt_bind_param($query, 'ii', $userId, $jobId);
        mysqli_stmt_execute($query);
        header('Location: job.php?id=' . $job['job_id'] . '&msg=unsaved');
        exit;
    }

    if ($action === 'report' && !$isReported) {
        $reason = $_POST['reason'] ?? '';
        $details = trim($_POST['details'] ?? '');

        if (!in_array($reason, $reasons)) {
            $errors['reason'] = 'Choose a reason.';
        }
        if (strlen($details) < 20 || strlen($details) > 1000) {
            $errors['details'] = 'Describe what happened in 20 to 1000 characters.';
        }

        if (empty($errors)) {
            $query = mysqli_prepare($conn, 'INSERT INTO job_reports (job_id, user_id, reason, details) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($query, 'iiss', $jobId, $userId, $reason, $details);
            mysqli_stmt_execute($query);
            header('Location: job.php?id=' . $job['job_id'] . '&msg=reported');
            exit;
        }
    }
}

// Success message after a redirect (?msg=...)
$messages = [
    'applied' => 'Application sent. You can follow its status on your dashboard.',
    'saved' => 'Job saved.',
    'unsaved' => 'Job removed from your saved list.',
    'reported' => 'Thank you. Our admin will review this report.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';

if ($job) {
    $stats = response_stats($conn);
    $stat = $stats[$job['company_id']] ?? null;
    $resp = response_label($stat);
    $requirements = explode("\n", $job['requirements']);

    // Similar open jobs: same category, not this job
    $query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.salary_min, j.salary_max, j.city,
            c.company_id, c.name AS company_name
        FROM jobs j JOIN companies c ON c.company_id = j.company_id
        WHERE " . VISIBLE_JOB . " AND j.category_id = ? AND j.job_id <> ?
        ORDER BY j.created_at DESC
        LIMIT 3");
    mysqli_stmt_bind_param($query, 'ii', $job['category_id'], $jobId);
    mysqli_stmt_execute($query);
    $similar = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);
} else {
    http_response_code(404);
}

$title = $job ? $job['title'] . ' at ' . $job['company_name'] : 'Job not found';
include 'includes/header.php';
?>

<div class="container">
<?php if (!$job): ?>
    <div class="card empty mt-lg">
        <h3>This job is not available</h3>
        <p>It may have been closed, passed its deadline, or never existed.</p>
        <a href="jobs.php" class="btn btn-primary">Browse open jobs</a>
    </div>
<?php else: ?>
    <?php if (!$job['is_visible']): ?>
        <div class="alert alert-warn">
            Only your team and admins can see this job right now:
            <?php if (!$job['is_verified']): ?>
                the company is not verified yet.
            <?php elseif ($job['status'] !== 'open'): ?>
                it is <?= e($job['status']) ?>.
            <?php else: ?>
                its deadline has passed.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="page-head detail-head">
        <?= company_logo($job['company_id'], $job['company_name'], 'lg') ?>
        <div>
            <h1><?= e($job['title']) ?></h1>
            <div class="job-company">
                <a href="company.php?id=<?= $job['company_id'] ?>"><?= e($job['company_name']) ?></a>
                <?php if ($job['is_verified']): ?>
                    <span class="verified">Verified company</span>
                <?php else: ?>
                    <span class="pending">Not verified yet</span>
                <?php endif; ?>
            </div>
            <div class="chips">
                <span class="chip"><?= e($job['category_name']) ?></span>
                <span class="chip"><?= e($job['job_type']) ?></span>
                <span class="chip"><?= e($job['work_mode']) ?></span>
                <span class="chip"><?= e($job['city']) ?></span>
                <?php if ($job['is_fresh_grad']): ?>
                    <span class="chip chip-brand">Fresh-grad friendly</span>
                <?php endif; ?>
                <?php if ($job['is_disability_friendly']): ?>
                    <span class="chip chip-info">Disability friendly</span>
                <?php endif; ?>
                <?php if ($job['has_bpjs']): ?>
                    <span class="chip chip-good">BPJS</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="layout-side">
        <div class="stack">
            <div class="card">
                <dl class="key-facts">
                    <div>
                        <dt>Salary (monthly)</dt>
                        <dd class="salary-big"><?= format_salary($job['salary_min'], $job['salary_max']) ?></dd>
                    </div>
                    <div>
                        <dt>Deadline</dt>
                        <dd>
                            <?= format_date($job['deadline']) ?>
                            <span class="muted small">(<?= days_left($job['deadline']) ?>)</span>
                        </dd>
                    </div>
                    <div>
                        <dt>BPJS coverage</dt>
                        <dd><?= $job['has_bpjs'] ? 'Yes, BPJS Kesehatan and Ketenagakerjaan' : 'Not included' ?></dd>
                    </div>
                    <div>
                        <dt>Posted</dt>
                        <dd>
                            <?= time_ago($job['created_at']) ?>
                            <?= $job['posted_by_name'] ? 'by ' . e($job['posted_by_name']) : '' ?>
                        </dd>
                    </div>
                </dl>
            </div>

            <div class="card prose">
                <h2>About the role</h2>
                <p><?= nl2br(e($job['description'])) ?></p>
                <h2>Requirements</h2>
                <ul>
                    <?php foreach ($requirements as $line): ?>
                        <li><?= e($line) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($job['is_disability_friendly'] && $job['accommodation_note']): ?>
                    <div class="note-box"><strong>Accessibility:</strong> <?= e($job['accommodation_note']) ?></div>
                <?php endif; ?>
            </div>

            <?php if ($isReported): ?>
                <p class="muted small">You reported this job.</p>
            <?php elseif ($role === 'seeker' && $job['is_visible']): ?>
                <details class="card" <?= isset($errors['reason']) || isset($errors['details']) ? 'open' : '' ?>>
                    <summary><strong>Report this job</strong></summary>
                    <form method="POST" action="job.php?id=<?= $job['job_id'] ?>" class="form mt-md">
                        <input type="hidden" name="action" value="report">
                        <div class="<?= isset($errors['reason']) ? 'has-error' : '' ?>">
                            <label for="reason">Reason</label>
                            <select id="reason" name="reason">
                                <option value="">Choose a reason</option>
                                <?php foreach ($reasons as $r): ?>
                                    <option value="<?= $r ?>" <?= ($_POST['reason'] ?? '') === $r ? 'selected' : '' ?>>
                                        <?= $r ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= field_error($errors, 'reason') ?>
                        </div>
                        <div class="<?= isset($errors['details']) ? 'has-error' : '' ?>">
                            <label for="details">What happened?</label>
                            <textarea id="details" name="details"
                                placeholder="For example: the recruiter asked me to pay for training before the interview."><?= old('details') ?></textarea>
                            <?= field_error($errors, 'details') ?>
                        </div>
                        <div><button type="submit" class="btn btn-danger">Send report</button></div>
                    </form>
                </details>
            <?php endif; ?>
        </div>

        <aside class="stack">
            <?php if ($role === 'guest' || $role === 'seeker'): ?>
            <div class="card">
                <?php if ($role === 'guest'): ?>
                    <a href="login.php" class="btn btn-primary btn-block">Log in to apply</a>
                    <p class="small muted mt-sm text-center">New here? <a href="register.php">Create an account</a></p>

                <?php elseif ($role === 'seeker' && $application): ?>
                    <h3 class="card-title">You applied</h3>
                    <p class="small muted">Applied on <?= format_date($application['applied_at']) ?></p>
                    <p>
                        <span class="status status-<?= e($application['status']) ?>"><?= e($application['status']) ?></span>
                    </p>
                    <a href="dashboard.php" class="btn btn-ghost btn-block">Go to my dashboard</a>

                <?php elseif ($role === 'seeker' && $job['is_visible']): ?>
                    <h3 class="card-title">Apply</h3>
                    <form method="POST" action="job.php?id=<?= $job['job_id'] ?>" class="form">
                        <input type="hidden" name="action" value="apply">
                        <div class="<?= isset($errors['cover_note']) ? 'has-error' : '' ?>">
                            <label for="cover_note">
                                Short note to the company <span class="muted">(optional)</span>
                            </label>
                            <textarea id="cover_note" name="cover_note"
                                placeholder="Why you fit this role, in a few sentences."><?= old('cover_note') ?></textarea>
                            <?= field_error($errors, 'cover_note') ?>
                        </div>
                        <p class="hint hint-tight">The company sees your HireUp profile and certificates.</p>
                        <button type="submit" class="btn btn-primary btn-block">Send application</button>
                    </form>

                <?php endif; ?>

                <?php if ($role === 'seeker' && $job['is_visible']): ?>
                    <form method="POST" action="job.php?id=<?= $job['job_id'] ?>" class="mt-sm">
                        <input type="hidden" name="action" value="<?= $isSaved ? 'unsave' : 'save' ?>">
                        <button type="submit" class="btn btn-ghost btn-block">
                            <?= $isSaved ? 'Saved (remove)' : 'Save for later' ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="card">
                <h3 class="card-title">How this company responds</h3>
                <?php if ($resp['level'] === 'none'): ?>
                    <p class="muted small">Not enough applications yet.</p>
                <?php else: ?>
                    <div class="salary-big"><?= $stat['rate'] ?>%</div>
                    <div class="meter <?= $resp['level'] === 'good' ? '' : $resp['level'] ?>">
                        <span style="width: <?= $stat['rate'] ?>%"></span>
                    </div>
                    <p class="small muted">
                        of applicants got an answer within 14 days.
                        <?php if ($stat['avg_days'] !== null): ?>
                            It usually takes about <?= max(1, round($stat['avg_days'])) ?> day(s).
                        <?php endif; ?>
                        Based on <?= $stat['counted'] ?> applications.
                    </p>
                <?php endif; ?>
                <a href="company.php?id=<?= $job['company_id'] ?>" class="small">
                    About <?= e($job['company_name']) ?>
                </a>
            </div>

            <?php if ($similar): ?>
                <div class="card">
                    <h3 class="card-title">Similar jobs</h3>
                    <?php foreach ($similar as $s): ?>
                        <div class="company-row">
                            <?= company_logo($s['company_id'], $s['company_name']) ?>
                            <div class="grow">
                                <a href="job.php?id=<?= $s['job_id'] ?>"><?= e($s['title']) ?></a>
                                <div class="small muted"><?= e($s['company_name']) ?>, <?= e($s['city']) ?></div>
                                <div class="small"><?= format_salary($s['salary_min'], $s['salary_max']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </aside>
    </div>
<?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
