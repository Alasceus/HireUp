<?php
include_once 'includes/session.php';

$id = $_GET['id'] ?? 0;

$query = mysqli_prepare($conn, 'SELECT c.*, (SELECT COUNT(*) FROM users u WHERE u.company_id = c.company_id) AS team_size
    FROM companies c WHERE c.company_id = ?');
mysqli_stmt_bind_param($query, 'i', $id);
mysqli_stmt_execute($query);
$company = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

// An unverified company page is private to its own HR team and to admins
if ($company && !$company['is_verified']) {
    $isOwnTeam = $role === 'hr' && $companyId == $company['company_id'];
    if (!$isOwnTeam && $role !== 'admin') {
        $company = null;
    }
}

if ($company) {
    $stats = response_stats($conn);
    $stat = $stats[$company['company_id']] ?? null;
    $resp = response_label($stat);

    $query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.job_type, j.work_mode, j.city,
            j.salary_min, j.salary_max, j.is_fresh_grad, j.is_disability_friendly, j.has_bpjs, j.created_at,
            c.company_id, c.name AS company_name, c.is_verified
        FROM jobs j JOIN companies c ON c.company_id = j.company_id
        WHERE " . VISIBLE_JOB . " AND c.company_id = ? ORDER BY j.created_at DESC");
    mysqli_stmt_bind_param($query, 'i', $id);
    mysqli_stmt_execute($query);
    $jobs = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

    // How applications at this company end up (only counts final answers)
    $query = mysqli_prepare($conn, "SELECT a.status, COUNT(*) AS total FROM applications a JOIN jobs j ON j.job_id = a.job_id
        WHERE j.company_id = ? GROUP BY a.status");
    mysqli_stmt_bind_param($query, 'i', $id);
    mysqli_stmt_execute($query);
    $outcomes = ['Interview' => 0, 'Accepted' => 0];
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC) as $row) {
        $outcomes[$row['status']] = $row['total'];
    }
} else {
    http_response_code(404);
}

$title = $company ? $company['name'] : 'Company not found';
include 'includes/header.php';
?>

<div class="container">
<?php if (!$company): ?>
    <div class="card empty mt-lg">
        <h3>This company page is not available</h3>
        <p>It may not be verified yet, or it does not exist.</p>
        <a href="jobs.php" class="btn btn-primary">Browse open jobs</a>
    </div>
<?php else: ?>
    <?php if (!$company['is_verified']): ?>
        <div class="alert alert-warn">Waiting for admin verification. Hidden from the public until then.</div>
    <?php endif; ?>

    <div class="page-head detail-head">
        <?= company_logo($company['company_id'], $company['name'], 'lg') ?>
        <div>
            <h1><?= e($company['name']) ?></h1>
            <div class="job-company">
                <?php if ($company['is_verified']): ?>
                    <span class="verified">Verified company</span>
                <?php else: ?>
                    <span class="pending">Not verified yet</span>
                <?php endif; ?>
                <span><?= e($company['industry']) ?>, <?= e($company['city']) ?></span>
                <?php if ($company['website']): ?>
                    <a href="<?= e($company['website']) ?>" rel="nofollow noopener" target="_blank">
                        <?= e(preg_replace('#^https?://#', '', $company['website'])) ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="layout-side">
        <div class="stack">
            <div class="card prose">
                <h2>About</h2>
                <p><?= nl2br(e($company['about'])) ?></p>
            </div>

            <div>
                <div class="section-head">
                    <h2>Open jobs (<?= count($jobs) ?>)</h2>
                </div>
                <?php if (!$jobs): ?>
                    <div class="card empty"><p>No open jobs right now.</p></div>
                <?php else: ?>
                    <div class="job-list">
                        <?php foreach ($jobs as $job): ?>
                            <?php include 'views/job_card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <aside class="stack">
            <div class="card">
                <h3 class="card-title">Response record</h3>
                <?php if ($resp['level'] === 'none'): ?>
                    <p class="muted small">Not enough applications yet.</p>
                <?php else: ?>
                    <div class="salary-big"><?= $stat['rate'] ?>%</div>
                    <div class="meter <?= $resp['level'] === 'good' ? '' : $resp['level'] ?>">
                        <span style="width: <?= $stat['rate'] ?>%"></span>
                    </div>
                    <p class="small muted">of applicants answered within 14 days.</p>
                    <dl class="key-facts">
                        <div>
                            <dt>Usual reply time</dt>
                            <dd>
                                <?php if ($stat['avg_days'] !== null): ?>
                                    About <?= max(1, round($stat['avg_days'])) ?> day(s)
                                <?php else: ?>
                                    No replies yet
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div><dt>Applications counted</dt><dd><?= $stat['counted'] ?></dd></div>
                    </dl>
                <?php endif; ?>
            </div>

            <div class="card">
                <h3 class="card-title">Hiring at a glance</h3>
                <dl class="key-facts">
                    <div>
                        <dt>HR team</dt>
                        <dd><?= $company['team_size'] ?> member<?= $company['team_size'] == 1 ? '' : 's' ?></dd>
                    </div>
                    <div><dt>On HireUp since</dt><dd><?= date('M Y', strtotime($company['created_at'])) ?></dd></div>
                    <div><dt>Interviews given</dt><dd><?= $outcomes['Interview'] + $outcomes['Accepted'] ?></dd></div>
                    <div><dt>People hired</dt><dd><?= $outcomes['Accepted'] ?></dd></div>
                </dl>
            </div>
        </aside>
    </div>
<?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
