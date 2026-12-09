<?php
// Job seeker dashboard: my applications, jobs for me, saved jobs

// Every application with its latest timeline entry
$query = mysqli_prepare($conn, "SELECT a.application_id, a.status, a.applied_at, j.job_id, j.title, c.company_id, c.name AS company_name,
        (SELECT MAX(l.changed_at) FROM application_logs l WHERE l.application_id = a.application_id) AS last_update
    FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    JOIN companies c ON c.company_id = j.company_id
    WHERE a.user_id = ?
    ORDER BY last_update DESC");
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$applications = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$counts = ['Submitted' => 0, 'Reviewed' => 0, 'Interview' => 0, 'Accepted' => 0, 'Rejected' => 0];
foreach ($applications as $a) {
    $counts[$a['status']]++;
}

// Jobs for you: open jobs matching ANY saved preference (inside one preference, every filled field must match)
$query = mysqli_prepare($conn, 'SELECT category_id, job_type, work_mode, city FROM preferences WHERE user_id = ?');
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$preferences = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$forYou = [];
if ($preferences) {
    $groups = [];
    $types = '';
    $params = [];
    foreach ($preferences as $p) {
        $parts = [];
        foreach (['category_id' => 'i', 'job_type' => 's', 'work_mode' => 's', 'city' => 's'] as $column => $type) {
            if ($p[$column] !== null) {
                $parts[] = "j.$column = ?";
                $types .= $type;
                $params[] = $p[$column];
            }
        }
        $groups[] = $parts ? '(' . implode(' AND ', $parts) . ')' : '1';
    }
    $types .= 'i';
    $params[] = $userId;

    $query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.job_type, j.work_mode, j.city, j.salary_min, j.salary_max, j.is_fresh_grad,
            j.is_disability_friendly, j.has_bpjs, j.created_at, c.company_id, c.name AS company_name, c.is_verified
        FROM jobs j JOIN companies c ON c.company_id = j.company_id
        WHERE " . VISIBLE_JOB . " AND (" . implode(' OR ', $groups) . ")
          AND j.job_id NOT IN (SELECT job_id FROM applications WHERE user_id = ?)
        ORDER BY j.created_at DESC LIMIT 4");
    mysqli_stmt_bind_param($query, $types, ...$params);
    mysqli_stmt_execute($query);
    $forYou = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);
}
$stats = response_stats($conn);

$query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.salary_min, j.salary_max, j.deadline, c.company_id, c.name AS company_name,
        (c.is_verified = 1 AND j.status = 'open' AND j.deadline >= CURDATE()) AS is_visible
    FROM saved_jobs s JOIN jobs j ON j.job_id = s.job_id JOIN companies c ON c.company_id = j.company_id
    WHERE s.user_id = ? ORDER BY s.saved_at DESC LIMIT 5");
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$saved = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);
?>

<div class="container">
    <div class="page-head">
        <h1>Hi, <?= e(explode(' ', $name)[0]) ?></h1>
        <p>Follow your applications and find your next opportunity.</p>
    </div>

    <div class="grid-4">
        <div class="stat"><div class="stat-value"><?= count($applications) ?></div><div class="stat-label">Applications sent</div></div>
        <div class="stat"><div class="stat-value"><?= $counts['Submitted'] + $counts['Reviewed'] ?></div><div class="stat-label">Waiting or in review</div></div>
        <div class="stat"><div class="stat-value"><?= $counts['Interview'] ?></div><div class="stat-label">Interviews</div></div>
        <div class="stat"><div class="stat-value"><?= $counts['Accepted'] ?></div><div class="stat-label">Offers</div></div>
    </div>

    <section class="section">
        <div class="section-head"><h2>My applications</h2></div>
        <?php if (!$applications): ?>
            <div class="card empty">
                <h3>No applications yet</h3>
                <p>Find a job you like and apply in one click. Your progress shows up here.</p>
                <a href="jobs.php" class="btn btn-primary">Browse jobs</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Job</th><th>Company</th><th>Applied</th><th>Last update</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($applications as $a): ?>
                            <tr>
                                <td><a href="job.php?id=<?= $a['job_id'] ?>"><?= e($a['title']) ?></a></td>
                                <td><?= e($a['company_name']) ?></td>
                                <td><?= format_date($a['applied_at']) ?></td>
                                <td class="muted"><?= time_ago($a['last_update']) ?></td>
                                <td><span class="status status-<?= e($a['status']) ?>"><?= e($a['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="section layout-side">
        <div>
            <div class="section-head"><h2>Jobs for you</h2></div>
            <?php if (!$forYou): ?>
                <div class="card empty">
                    <p><?= $preferences ? 'No new jobs match your saved preferences right now.' : 'Save your preferred category, job type, work mode or city and matching jobs will show up here.' ?></p>
                </div>
            <?php else: ?>
                <div class="job-list">
                    <?php foreach ($forYou as $job): ?>
                        <?php include 'views/job_card.php'; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <aside class="card">
            <h3 class="card-title">Saved jobs</h3>
            <?php if (!$saved): ?>
                <p class="muted small">Press "Save for later" on any job to keep it here.</p>
            <?php endif; ?>
            <?php foreach ($saved as $s): ?>
                <div class="company-row">
                    <?= company_logo($s['company_id'], $s['company_name']) ?>
                    <div class="grow">
                        <a href="job.php?id=<?= $s['job_id'] ?>"><?= e($s['title']) ?></a>
                        <div class="small muted"><?= e($s['company_name']) ?></div>
                        <div class="small"><?= $s['is_visible'] ? days_left($s['deadline']) : '<span class="pending">No longer open</span>' ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </aside>
    </section>
</div>
