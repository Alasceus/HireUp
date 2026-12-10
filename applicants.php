<?php
include_once 'includes/hr_only.php';

// The job must belong to this HR member's company
$query = mysqli_prepare($conn, 'SELECT job_id, title, status, deadline FROM jobs WHERE job_id = ? AND company_id = ?');
mysqli_stmt_bind_param($query, 'ii', $_GET['job_id'], $companyId);
mysqli_stmt_execute($query);
$job = mysqli_fetch_assoc(mysqli_stmt_get_result($query));
if (!$job) {
    header('Location: manage_jobs.php');
    exit;
}

// Optional status filter (GET), e.g. only applicants still waiting for an answer
$statuses = ['Submitted', 'Reviewed', 'Interview', 'Accepted', 'Rejected'];
$filter = $_GET['status'] ?? '';

$query = mysqli_prepare($conn, "SELECT a.application_id, a.status, a.applied_at, u.name, p.headline, p.city,
        DATEDIFF(NOW(), a.applied_at) AS days_waiting
    FROM applications a
    JOIN users u ON u.user_id = a.user_id
    LEFT JOIN seeker_profiles p ON p.user_id = a.user_id
    WHERE a.job_id = ? AND (? = '' OR a.status = ?)
    ORDER BY a.applied_at");
mysqli_stmt_bind_param($query, 'iss', $job['job_id'], $filter, $filter);
mysqli_stmt_execute($query);
$applicants = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$title = 'Applicants';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <a href="manage_jobs.php" class="small">Back to jobs</a>
        <h1><?= e($job['title']) ?></h1>
        <div class="chips">
            <a href="applicants.php?job_id=<?= $job['job_id'] ?>" class="chip <?= $filter === '' ? 'chip-brand' : '' ?>">All</a>
            <?php foreach ($statuses as $s): ?>
                <a href="applicants.php?job_id=<?= $job['job_id'] ?>&status=<?= $s ?>"
                    class="chip <?= $filter === $s ? 'chip-brand' : '' ?>"><?= $s ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!$applicants): ?>
        <div class="card empty"><p>No applicants here.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Applicant</th><th>City</th><th>Applied</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($applicants as $a): ?>
                        <tr>
                            <td><strong><?= e($a['name']) ?></strong><div class="small muted"><?= e($a['headline']) ?></div></td>
                            <td><?= e($a['city']) ?></td>
                            <td>
                                <?= format_date($a['applied_at']) ?>
                                <?php if ($a['status'] === 'Submitted' && $a['days_waiting'] > 7): ?>
                                    <div class="small pending">Waiting <?= $a['days_waiting'] ?> days</div>
                                <?php endif; ?>
                            </td>
                            <td><span class="status status-<?= e($a['status']) ?>"><?= e($a['status']) ?></span></td>
                            <td class="row-actions">
                                <a href="applicant.php?id=<?= $a['application_id'] ?>" class="btn btn-ghost btn-sm">Open</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
