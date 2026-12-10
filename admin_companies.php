<?php
include_once 'includes/admin_only.php';

// Verify or unverify a company (UPDATE). Unverified companies' jobs are hidden from the public.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'verify' || $action === 'unverify') {
        $verified = $action === 'verify' ? 1 : 0;
        $query = mysqli_prepare($conn, 'UPDATE companies SET is_verified = ? WHERE company_id = ?');
        mysqli_stmt_bind_param($query, 'ii', $verified, $_POST['company_id']);
        mysqli_stmt_execute($query);
        header('Location: admin_companies.php?msg=' . $action . '&show=' . urlencode($_POST['show'] ?? ''));
        exit;
    }
}

// Which companies to list (GET): waiting (default), verified, or all
$show = $_GET['show'] ?? 'waiting';
if ($show === 'verified') {
    $verifiedFilter = '1';
} elseif ($show === 'all') {
    $verifiedFilter = '';
} else {
    $show = 'waiting';
    $verifiedFilter = '0';
}

$query = mysqli_prepare($conn, "SELECT c.company_id, c.name, c.industry, c.city, c.website, c.about, c.is_verified, c.created_at,
        u.name AS owner_name, u.email AS owner_email,
        (SELECT COUNT(*) FROM users m WHERE m.company_id = c.company_id) AS team_size,
        (SELECT COUNT(*) FROM jobs j WHERE j.company_id = c.company_id) AS jobs,
        (SELECT COUNT(*) FROM job_reports r JOIN jobs j ON j.job_id = r.job_id
        WHERE j.company_id = c.company_id AND r.status = 'open') AS open_reports
    FROM companies c LEFT JOIN users u ON u.user_id = c.owner_id
    WHERE (? = '' OR c.is_verified = ?)
    ORDER BY c.created_at DESC");
mysqli_stmt_bind_param($query, 'ss', $verifiedFilter, $verifiedFilter);
mysqli_stmt_execute($query);
$companies = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$messages = [
    'verify' => 'Company verified. Its open jobs are now public.',
    'unverify' => 'Verification removed. Its jobs are hidden again.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';

$title = 'Companies';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Companies</h1>
        <div class="chips">
            <a href="admin_companies.php?show=waiting" class="chip <?= $show === 'waiting' ? 'chip-brand' : '' ?>">Waiting</a>
            <a href="admin_companies.php?show=verified" class="chip <?= $show === 'verified' ? 'chip-brand' : '' ?>">Verified</a>
            <a href="admin_companies.php?show=all" class="chip <?= $show === 'all' ? 'chip-brand' : '' ?>">All</a>
        </div>
    </div>

    <?php if (!$companies): ?>
        <div class="card empty"><p>No companies here.</p></div>
    <?php endif; ?>

    <div class="stack">
        <?php foreach ($companies as $c): ?>
            <article class="card">
                <div class="entry entry-head">
                    <?= company_logo($c['company_id'], $c['name']) ?>
                    <div class="grow">
                        <h3><a href="company.php?id=<?= $c['company_id'] ?>"><?= e($c['name']) ?></a></h3>
                        <div class="muted small">
                            <?= e($c['industry']) ?>, <?= e($c['city']) ?>. Joined <?= format_date($c['created_at']) ?>
                        </div>
                    </div>
                    <?php if ($c['is_verified']): ?>
                        <span class="verified">Verified</span>
                    <?php else: ?>
                        <span class="pending">Waiting</span>
                    <?php endif; ?>
                </div>
                <p class="small mt-md"><?= e($c['about']) ?></p>
                <div class="admin-facts small muted">
                    <span>Owner: <?= e($c['owner_name']) ?> (<?= e($c['owner_email']) ?>)</span>
                    <span>Website: <?= $c['website'] ? e($c['website']) : 'none' ?></span>
                    <span><?= $c['team_size'] ?> HR, <?= $c['jobs'] ?> jobs</span>
                    <?php if ($c['open_reports'] > 0): ?>
                        <span class="pending"><?= $c['open_reports'] ?> open report(s)</span>
                    <?php endif; ?>
                </div>
                <form method="POST" action="admin_companies.php"
                    <?= $c['is_verified'] ? 'data-confirm="Remove verification? Its jobs will be hidden."' : '' ?>>
                    <input type="hidden" name="company_id" value="<?= $c['company_id'] ?>">
                    <input type="hidden" name="show" value="<?= $show ?>">
                    <?php if ($c['is_verified']): ?>
                        <button type="submit" name="action" value="unverify" class="btn btn-danger btn-sm">
                            Remove verification
                        </button>
                    <?php else: ?>
                        <button type="submit" name="action" value="verify" class="btn btn-primary btn-sm">Verify</button>
                    <?php endif; ?>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
