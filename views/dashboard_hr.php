<?php
// Company HR dashboard: my company's jobs, applicants and response rate

$query = mysqli_prepare($conn, 'SELECT * FROM companies WHERE company_id = ?');
mysqli_stmt_bind_param($query, 'i', $companyId);
mysqli_stmt_execute($query);
$company = mysqli_fetch_assoc(mysqli_stmt_get_result($query));
$isOwner = $company['owner_id'] == $userId;

// Every job of this company with its applicant counts
$query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.status, j.deadline, j.created_at,
        COUNT(a.application_id) AS applicants,
        SUM(a.status = 'Submitted') AS waiting
    FROM jobs j LEFT JOIN applications a ON a.job_id = j.job_id
    WHERE j.company_id = ?
    GROUP BY j.job_id
    ORDER BY j.created_at DESC");
mysqli_stmt_bind_param($query, 'i', $companyId);
mysqli_stmt_execute($query);
$jobs = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$openJobs = 0;
$applicants = 0;
$waiting = 0;
foreach ($jobs as $j) {
    if ($j['status'] === 'open' && $j['deadline'] >= date('Y-m-d')) $openJobs++;
    $applicants += $j['applicants'];
    $waiting += $j['waiting'];
}

// Applicants who have waited more than 7 days: they will soon count against the response rate
$query = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM applications a JOIN jobs j ON j.job_id = a.job_id
    WHERE j.company_id = ? AND a.status = 'Submitted' AND a.applied_at < NOW() - INTERVAL 7 DAY");
mysqli_stmt_bind_param($query, 'i', $companyId);
mysqli_stmt_execute($query);
$overdue = mysqli_fetch_assoc(mysqli_stmt_get_result($query))['total'];

$stats = response_stats($conn);
$stat = $stats[$companyId] ?? null;
$resp = response_label($stat);

function job_state($job)
{
    if ($job['status'] === 'removed') return ['Removed by admin', 'status-Rejected'];
    if ($job['status'] === 'closed') return ['Closed', 'status-Submitted'];
    if ($job['deadline'] < date('Y-m-d')) return ['Deadline passed', 'status-Submitted'];
    return ['Open', 'status-Accepted'];
}
?>

<div class="container">
    <div class="page-head detail-head">
        <?= company_logo($company['company_id'], $company['name'], 'lg') ?>
        <div>
            <h1><?= e($company['name']) ?></h1>
            <div class="job-company">
                <?php if ($company['is_verified']): ?>
                    <span class="verified">Verified company</span>
                <?php else: ?>
                    <span class="pending">Waiting for admin verification</span>
                <?php endif; ?>
                <span>You are <?= $isOwner ? 'the owner' : 'an HR member' ?></span>
                <a href="company.php?id=<?= $company['company_id'] ?>">View public page</a>
            </div>
        </div>
    </div>

    <?php if (!$company['is_verified']): ?>
        <div class="alert alert-warn">Your jobs are hidden until an admin verifies your company.</div>
    <?php endif; ?>
    <?php if ($overdue > 0): ?>
        <div class="alert alert-info">
            <?= $overdue ?> applicant<?= $overdue == 1 ? ' has' : 's have' ?> waited more than 7 days for an answer.
        </div>
    <?php endif; ?>

    <div class="grid-4 mt-md">
        <div class="stat"><div class="stat-value"><?= $openJobs ?></div><div class="stat-label">Open jobs</div></div>
        <div class="stat">
            <div class="stat-value"><?= $applicants ?></div>
            <div class="stat-label">Applicants in total</div>
        </div>
        <div class="stat">
            <div class="stat-value"><?= $waiting ?></div>
            <div class="stat-label">Waiting for your answer</div>
        </div>
        <div class="stat">
            <div class="stat-value"><?= $resp['level'] === 'none' ? 'New' : $stat['rate'] . '%' ?></div>
            <div class="stat-label">Response rate (14 days)</div>
        </div>
    </div>

    <section class="section">
        <div class="section-head">
            <h2>Your jobs</h2>
            <a href="job_form.php" class="btn btn-primary btn-sm">Post a job</a>
        </div>
        <?php if (!$jobs): ?>
            <div class="card empty"><h3>No jobs yet</h3><p>Post a job to start receiving applicants.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Job</th>
                            <th>Status</th>
                            <th>Deadline</th>
                            <th class="num">Applicants</th>
                            <th class="num">Waiting</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jobs as $j): ?>
                            <?php $state = job_state($j); ?>
                            <tr>
                                <td>
                                    <a href="applicants.php?job_id=<?= $j['job_id'] ?>"><?= e($j['title']) ?></a>
                                    <div class="small muted">Posted <?= time_ago($j['created_at']) ?></div>
                                </td>
                                <td><span class="status <?= $state[1] ?>"><?= $state[0] ?></span></td>
                                <td><?= format_date($j['deadline']) ?></td>
                                <td class="num"><?= $j['applicants'] ?></td>
                                <td class="num"><?= $j['waiting'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($isOwner): ?>
        <section class="section card">
            <h3 class="card-title">Invite your HR team</h3>
            <p class="muted small">Colleagues enter this code when they sign up as HR.</p>
            <p class="salary-big code"><?= e($company['join_code']) ?></p>
        </section>
    <?php endif; ?>
</div>
