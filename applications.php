<?php
include_once 'includes/seeker_only.php';

// Withdraw (DELETE): only your own application, and only before the company has answered
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'withdraw') {
    $query = mysqli_prepare($conn, "DELETE FROM applications WHERE application_id = ? AND user_id = ? AND status = 'Submitted'");
    mysqli_stmt_bind_param($query, 'ii', $_POST['id'], $userId);
    mysqli_stmt_execute($query);
    // affected rows = 0 means nothing was deleted (not yours, or already answered)
    if (mysqli_stmt_affected_rows($query) > 0) {
        header('Location: applications.php?msg=withdrawn');
    } else {
        header('Location: applications.php');
    }
    exit;
}

$query = mysqli_prepare($conn, "SELECT a.application_id, a.status, a.applied_at, a.cover_note, j.job_id, j.title, j.city,
        c.company_id, c.name AS company_name
    FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    JOIN companies c ON c.company_id = j.company_id
    WHERE a.user_id = ?
    ORDER BY a.applied_at DESC");
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$applications = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

// Every timeline entry of this seeker's applications, grouped by application
$query = mysqli_prepare($conn, "SELECT l.application_id, l.status, l.note, l.changed_at, u.name AS changed_by_name,
        u.role AS changed_by_role
    FROM application_logs l
    JOIN applications a ON a.application_id = l.application_id
    LEFT JOIN users u ON u.user_id = l.changed_by
    WHERE a.user_id = ?
    ORDER BY l.changed_at");
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$timeline = [];
foreach (mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC) as $log) {
    $timeline[$log['application_id']][] = $log;
}

$success = ($_GET['msg'] ?? '') === 'withdrawn' ? 'Application withdrawn.' : '';

$title = 'My applications';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>My applications</h1>
    </div>

    <?php if (!$applications): ?>
        <div class="card empty">
            <h3>No applications yet</h3>
            <a href="jobs.php" class="btn btn-primary">Browse jobs</a>
        </div>
    <?php endif; ?>

    <div class="stack">
        <?php foreach ($applications as $a): ?>
            <article class="card">
                <div class="entry entry-head">
                    <?= company_logo($a['company_id'], $a['company_name']) ?>
                    <div class="grow">
                        <h3><a href="job.php?id=<?= $a['job_id'] ?>"><?= e($a['title']) ?></a></h3>
                        <div class="muted small">
                            <?= e($a['company_name']) ?>, <?= e($a['city']) ?>. Applied <?= format_date($a['applied_at']) ?>
                        </div>
                    </div>
                    <span class="status status-<?= e($a['status']) ?>"><?= e($a['status']) ?></span>
                </div>

                <ol class="timeline">
                    <?php foreach ($timeline[$a['application_id']] ?? [] as $log): ?>
                        <li>
                            <span class="status status-<?= e($log['status']) ?>"><?= e($log['status']) ?></span>
                            <span class="small muted">
                                <?= date('d M Y, H:i', strtotime($log['changed_at'])) ?>
                                <?= $log['changed_by_role'] === 'hr' ? 'by ' . e($log['changed_by_name']) : '' ?>
                            </span>
                            <?php if ($log['note']): ?><div class="small"><?= e($log['note']) ?></div><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>

                <?php if ($a['status'] === 'Submitted'): ?>
                    <form method="POST" action="applications.php" data-confirm="Withdraw this application?">
                        <input type="hidden" name="action" value="withdraw">
                        <input type="hidden" name="id" value="<?= $a['application_id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Withdraw</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
