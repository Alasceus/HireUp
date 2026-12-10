<?php
// Admin dashboard: the SDG Impact numbers, plus what needs attention

// Job numbers over all public jobs
$jobFacts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS open_jobs,
        SUM(j.salary_min > 0) AS with_salary,
        SUM(j.is_fresh_grad) AS fresh,
        SUM(j.is_disability_friendly) AS disability,
        SUM(j.has_bpjs) AS bpjs
    FROM jobs j JOIN companies c ON c.company_id = j.company_id WHERE " . VISIBLE_JOB));

$appFacts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total, SUM(status = 'Accepted') AS hired
    FROM applications"));
$companyFacts = mysqli_fetch_assoc(mysqli_query($conn, 'SELECT SUM(is_verified = 1) AS verified, SUM(is_verified = 0) AS waiting
    FROM companies'));
$reportFacts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(status = 'open') AS open_reports,
        SUM(status <> 'open') AS handled
    FROM job_reports"));

// Platform-wide response rate: all counted applications together
$replyFacts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS counted,
        SUM(responded_at <= applied_at + INTERVAL 14 DAY) AS answered
    FROM applications WHERE responded_at IS NOT NULL OR applied_at <= NOW() - INTERVAL 14 DAY"));
$platformRate = $replyFacts['counted'] ? round($replyFacts['answered'] / $replyFacts['counted'] * 100) : 0;

// Share of open jobs, as a percentage
$openJobs = $jobFacts['open_jobs'];
$salaryShare = $openJobs ? round($jobFacts['with_salary'] / $openJobs * 100) : 0;
$freshShare = $openJobs ? round($jobFacts['fresh'] / $openJobs * 100) : 0;
$bpjsShare = $openJobs ? round($jobFacts['bpjs'] / $openJobs * 100) : 0;

$waitingCompanies = mysqli_fetch_all(mysqli_query($conn, 'SELECT c.company_id, c.name, c.industry, c.city,
        c.created_at, u.name AS owner_name
    FROM companies c LEFT JOIN users u ON u.user_id = c.owner_id
    WHERE c.is_verified = 0
    ORDER BY c.created_at'), MYSQLI_ASSOC);
$openReports = mysqli_fetch_all(mysqli_query($conn, "SELECT r.report_id, r.reason, r.created_at, j.job_id, j.title,
        c.name AS company_name
    FROM job_reports r JOIN jobs j ON j.job_id = r.job_id JOIN companies c ON c.company_id = j.company_id
    WHERE r.status = 'open' ORDER BY r.created_at"), MYSQLI_ASSOC);
?>

<div class="container">
    <div class="page-head">
        <h1>SDG impact</h1>
    </div>

    <div class="grid-4">
        <div class="stat">
            <div class="stat-value"><?= $jobFacts['open_jobs'] ?></div>
            <div class="stat-label">Open jobs</div>
        </div>
        <div class="stat">
            <div class="stat-value"><?= (int) $appFacts['total'] ?></div>
            <div class="stat-label">Applications sent</div>
        </div>
        <div class="stat">
            <div class="stat-value"><?= (int) $appFacts['hired'] ?></div>
            <div class="stat-label">People hired</div>
        </div>
        <div class="stat">
            <div class="stat-value"><?= (int) $companyFacts['verified'] ?></div>
            <div class="stat-label">Verified companies</div>
        </div>
    </div>

    <div class="grid-3 section">
        <div class="card">
            <span class="chip chip-brand">Target 8.5: Fair pay, work for all</span>
            <dl class="key-facts mt-md">
                <div><dt>Jobs showing salary</dt><dd class="salary-big"><?= $salaryShare ?>%</dd></div>
                <div><dt>Disability friendly</dt><dd class="salary-big"><?= (int) $jobFacts['disability'] ?></dd></div>
            </dl>
        </div>
        <div class="card">
            <span class="chip chip-brand">Target 8.6: Youth into work</span>
            <dl class="key-facts mt-md">
                <div><dt>Fresh-grad friendly</dt><dd class="salary-big"><?= (int) $jobFacts['fresh'] ?></dd></div>
                <div><dt>Share of open jobs</dt><dd class="salary-big"><?= $freshShare ?>%</dd></div>
            </dl>
        </div>
        <div class="card">
            <span class="chip chip-brand">Target 8.8: Safe, fair hiring</span>
            <dl class="key-facts mt-md">
                <div><dt>Jobs with BPJS</dt><dd class="salary-big"><?= $bpjsShare ?>%</dd></div>
                <div><dt>Applicants answered</dt><dd class="salary-big"><?= $platformRate ?>%</dd></div>
                <div><dt>Reports handled</dt><dd><?= (int) $reportFacts['handled'] ?></dd></div>
                <div><dt>Reports open</dt><dd><?= (int) $reportFacts['open_reports'] ?></dd></div>
            </dl>
        </div>
    </div>

    <section class="section grid-2">
        <div class="card">
            <div class="section-head">
                <h3 class="card-title">Companies waiting for verification (<?= count($waitingCompanies) ?>)</h3>
                <a href="admin_companies.php" class="small">Review</a>
            </div>
            <?php if (!$waitingCompanies): ?><p class="muted small">Nothing waiting.</p><?php endif; ?>
            <?php foreach ($waitingCompanies as $c): ?>
                <div class="company-row">
                    <?= company_logo($c['company_id'], $c['name']) ?>
                    <div class="grow">
                        <a href="company.php?id=<?= $c['company_id'] ?>"><?= e($c['name']) ?></a>
                        <div class="small muted">
                            <?= e($c['industry']) ?>, <?= e($c['city']) ?>. Owner: <?= e($c['owner_name']) ?>
                        </div>
                    </div>
                    <span class="small muted"><?= time_ago($c['created_at']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <div class="section-head">
                <h3 class="card-title">Open job reports (<?= count($openReports) ?>)</h3>
                <a href="admin_reports.php" class="small">Review</a>
            </div>
            <?php if (!$openReports): ?><p class="muted small">No open reports.</p><?php endif; ?>
            <?php foreach ($openReports as $r): ?>
                <div class="company-row">
                    <div class="grow">
                        <a href="job.php?id=<?= $r['job_id'] ?>"><?= e($r['title']) ?></a>
                        <div class="small muted"><?= e($r['company_name']) ?></div>
                    </div>
                    <span class="status status-Rejected"><?= e($r['reason']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
