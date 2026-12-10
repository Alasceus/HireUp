<?php
include_once 'includes/admin_only.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reportId = $_POST['report_id'] ?? 0;

    // Dismiss: the report was checked and the job is fine
    if ($action === 'dismiss') {
        $query = mysqli_prepare($conn, "UPDATE job_reports SET status = 'dismissed', handled_by = ?, handled_at = NOW()
            WHERE report_id = ? AND status = 'open'");
        mysqli_stmt_bind_param($query, 'ii', $userId, $reportId);
        mysqli_stmt_execute($query);
        header('Location: admin_reports.php?msg=dismissed');
        exit;
    }

    // Take down: hide the job for good, and close every open report about that job
    if ($action === 'take_down') {
        $query = mysqli_prepare($conn, 'SELECT job_id FROM job_reports WHERE report_id = ?');
        mysqli_stmt_bind_param($query, 'i', $reportId);
        mysqli_stmt_execute($query);
        $report = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

        if ($report) {
            $query = mysqli_prepare($conn, "UPDATE jobs SET status = 'removed' WHERE job_id = ?");
            mysqli_stmt_bind_param($query, 'i', $report['job_id']);
            mysqli_stmt_execute($query);

            $query = mysqli_prepare($conn, "UPDATE job_reports SET status = 'actioned', handled_by = ?, handled_at = NOW()
                WHERE job_id = ? AND status = 'open'");
            mysqli_stmt_bind_param($query, 'ii', $userId, $report['job_id']);
            mysqli_stmt_execute($query);
        }
        header('Location: admin_reports.php?msg=taken_down');
        exit;
    }
}

// Open reports first (the work queue); handled ones on request
$show = ($_GET['show'] ?? '') === 'handled' ? 'handled' : 'open';
$statusSql = $show === 'open' ? "r.status = 'open'" : "r.status <> 'open'";

$reports = mysqli_fetch_all(mysqli_query($conn, "SELECT r.report_id, r.reason, r.details, r.status, r.created_at, r.handled_at,
        j.job_id, j.title, j.status AS job_status, c.company_id, c.name AS company_name,
        reporter.name AS reporter_name, admin.name AS handled_by_name
    FROM job_reports r
    JOIN jobs j ON j.job_id = r.job_id
    JOIN companies c ON c.company_id = j.company_id
    JOIN users reporter ON reporter.user_id = r.user_id
    LEFT JOIN users admin ON admin.user_id = r.handled_by
    WHERE $statusSql
    ORDER BY r.created_at DESC"), MYSQLI_ASSOC);

$messages = [
    'dismissed' => 'Report dismissed.',
    'taken_down' => 'Job taken down. Its open reports are closed.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';

$title = 'Job reports';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Job reports</h1>
        <div class="chips">
            <a href="admin_reports.php" class="chip <?= $show === 'open' ? 'chip-brand' : '' ?>">Open</a>
            <a href="admin_reports.php?show=handled" class="chip <?= $show === 'handled' ? 'chip-brand' : '' ?>">Handled</a>
        </div>
    </div>

    <?php if (!$reports): ?>
        <div class="card empty"><p><?= $show === 'open' ? 'No open reports.' : 'No handled reports yet.' ?></p></div>
    <?php endif; ?>

    <div class="stack">
        <?php foreach ($reports as $r): ?>
            <article class="card">
                <div class="entry entry-head">
                    <div class="grow">
                        <h3><a href="job.php?id=<?= $r['job_id'] ?>"><?= e($r['title']) ?></a></h3>
                        <div class="muted small">
                            <a href="company.php?id=<?= $r['company_id'] ?>"><?= e($r['company_name']) ?></a>,
                            reported by <?= e($r['reporter_name']) ?> <?= time_ago($r['created_at']) ?>
                            <?php if ($r['job_status'] === 'removed'): ?>
                                <span class="pending">(job removed)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="status status-Rejected"><?= e($r['reason']) ?></span>
                </div>
                <p class="mt-md"><?= nl2br(e($r['details'])) ?></p>

                <?php if ($r['status'] === 'open'): ?>
                    <div class="row-actions row-actions-left">
                        <form method="POST" action="admin_reports.php">
                            <input type="hidden" name="action" value="dismiss">
                            <input type="hidden" name="report_id" value="<?= $r['report_id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm">Dismiss</button>
                        </form>
                        <form method="POST" action="admin_reports.php"
                            data-confirm="Take this job down? It disappears from HireUp and the company can't reopen it.">
                            <input type="hidden" name="action" value="take_down">
                            <input type="hidden" name="report_id" value="<?= $r['report_id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Take job down</button>
                        </form>
                    </div>
                <?php else: ?>
                    <p class="small muted">
                        <?= $r['status'] === 'actioned' ? 'Job taken down' : 'Dismissed' ?>
                        by <?= e($r['handled_by_name']) ?>, <?= format_date($r['handled_at']) ?>
                    </p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
