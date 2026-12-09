<?php
include 'includes/session.php';

// The columns every job card needs (shared by the queries below)
$jobColumns = 'j.job_id, j.title, j.job_type, j.work_mode, j.city, j.salary_min, j.salary_max, j.is_fresh_grad,
               j.is_disability_friendly, j.has_bpjs, j.created_at, c.company_id, c.name AS company_name, c.is_verified';

// Headline numbers, all counted live from the database
$facts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT
        COUNT(*) AS open_jobs,
        SUM(j.salary_min > 0) AS with_salary,
        SUM(j.is_fresh_grad) AS fresh_jobs
    FROM jobs j JOIN companies c ON c.company_id = j.company_id
    WHERE " . VISIBLE_JOB));
$verifiedCount = mysqli_fetch_assoc(mysqli_query($conn, 'SELECT COUNT(*) AS total FROM companies WHERE is_verified = 1'))['total'];
$salaryShare = $facts['open_jobs'] ? round($facts['with_salary'] / $facts['open_jobs'] * 100) : 0;

$latestJobs = mysqli_fetch_all(mysqli_query($conn, "SELECT $jobColumns
    FROM jobs j JOIN companies c ON c.company_id = j.company_id
    WHERE " . VISIBLE_JOB . " ORDER BY j.created_at DESC LIMIT 6"), MYSQLI_ASSOC);

// Most responsive verified companies (enough data, best reply rate, then fastest)
$stats = response_stats($conn);
$verifiedCompanies = mysqli_fetch_all(mysqli_query($conn, 'SELECT company_id, name, industry, city FROM companies WHERE is_verified = 1'), MYSQLI_ASSOC);
$responsive = [];
foreach ($verifiedCompanies as $company) {
    $stat = $stats[$company['company_id']] ?? null;
    if ($stat && $stat['eligible'] >= 3) {
        $company['stat'] = $stat;
        $responsive[] = $company;
    }
}
usort($responsive, function ($a, $b) {
    return [$b['stat']['rate'], $a['stat']['avg_days']] <=> [$a['stat']['rate'], $b['stat']['avg_days']];
});
$responsive = array_slice($responsive, 0, 5);

$cities = mysqli_fetch_all(mysqli_query($conn, "SELECT DISTINCT j.city FROM jobs j JOIN companies c ON c.company_id = j.company_id
    WHERE " . VISIBLE_JOB . " ORDER BY j.city"), MYSQLI_ASSOC);

$title = 'Verified jobs with visible salaries';
include 'includes/header.php';
?>

<section class="hero">
    <div class="container hero-inner">
        <div>
            <h1>Jobs from <em>verified</em> companies, with the salary on every post.</h1>
            <p class="hero-lead">HireUp helps fresh graduates and job seekers in Indonesia find decent work: no fake listings, no hidden pay, and you can see which employers actually reply.</p>

            <!-- Searching only reads data, so the form uses GET: the result page can be bookmarked and shared -->
            <form class="search-bar" method="get" action="jobs.php" role="search">
                <input type="search" name="q" placeholder="Job title, skill or company" aria-label="Keyword">
                <select name="city" aria-label="City">
                    <option value="">All cities</option>
                    <?php foreach ($cities as $c): ?>
                        <option value="<?= e($c['city']) ?>"><?= e($c['city']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary">Search jobs</button>
            </form>

            <div class="quick-links">
                <a href="jobs.php?fresh=1">Fresh-grad friendly</a>
                <a href="jobs.php?type=Internship">Internships</a>
                <a href="jobs.php?mode=Remote">Remote</a>
                <a href="jobs.php?disability=1">Disability friendly</a>
            </div>
        </div>

        <div class="facts">
            <div class="fact"><strong><?= $facts['open_jobs'] ?></strong><span>open jobs right now</span></div>
            <div class="fact"><strong><?= $salaryShare ?>%</strong><span>of jobs show their salary</span></div>
            <div class="fact"><strong><?= $verifiedCount ?></strong><span>companies checked by our team</span></div>
            <div class="fact"><strong><?= (int) $facts['fresh_jobs'] ?></strong><span>jobs open to fresh graduates</span></div>
        </div>
    </div>
</section>

<div class="container">
    <section class="section grid-3">
        <div class="card promise">
            <h3>Verified before visible</h3>
            <p>A company's jobs only appear after our admin checks the company. Anyone can report a suspicious post.</p>
            <span class="sdg-tag">SDG target 8.8: protection from scams</span>
        </div>
        <div class="card promise">
            <h3>Salary on every job</h3>
            <p>Posting a job requires a salary range. Compare pay across roles on the Salary insights page.</p>
            <span class="sdg-tag">SDG target 8.5: fair pay</span>
        </div>
        <div class="card promise">
            <h3>See who replies</h3>
            <p>Every company shows how many applicants it answers within 14 days, and how fast. A "no" beats silence.</p>
            <span class="sdg-tag">SDG target 8.8: fair treatment</span>
        </div>
    </section>

    <section class="section layout-side">
        <div>
            <div class="section-head">
                <h2>Latest jobs</h2>
                <a href="jobs.php">See all jobs</a>
            </div>
            <div class="job-list">
                <?php foreach ($latestJobs as $job): ?>
                    <?php include 'views/job_card.php'; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <aside class="card">
            <h3 class="card-title">Companies that reply</h3>
            <p class="muted small">Highest share of applicants answered within 14 days.</p>
            <?php foreach ($responsive as $company): ?>
                <div class="company-row">
                    <?= company_logo($company['company_id'], $company['name']) ?>
                    <div class="grow">
                        <a href="company.php?id=<?= $company['company_id'] ?>"><?= e($company['name']) ?></a>
                        <div class="small muted"><?= e($company['industry']) ?> · <?= e($company['city']) ?></div>
                    </div>
                    <span class="response response-good"><?= $company['stat']['rate'] ?>%</span>
                </div>
            <?php endforeach; ?>
        </aside>
    </section>

    <section class="sdg-band">
        <div>
            <h2>Built for SDG 8</h2>
            <p>Decent Work and Economic Growth. Youth unemployment in Indonesia is around 16 to 17 percent, and job scams target entry-level seekers most. HireUp is designed around those problems.</p>
        </div>
        <div class="sdg-targets">
            <div><b>8.5 Equal pay and work for all:</b> mandatory salary ranges, disability-friendly tags with real accommodation notes.</div>
            <div><b>8.6 Young people into work:</b> fresh-grad filters, internships, and a profile where organizations and projects count as experience.</div>
            <div><b>8.8 Safe and secure work:</b> verified companies, BPJS shown on every job, and a report button reviewed by our admin.</div>
        </div>
    </section>
</div>

<?php include 'includes/footer.php'; ?>
