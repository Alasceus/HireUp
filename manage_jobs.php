<?php
include_once 'includes/hr_only.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $jobId = $_POST['job_id'] ?? 0;

    // Every action below only touches jobs of this HR member's own company ("AND company_id = ?")
    // A job removed by an admin stays removed: HR can't reopen it.
    if ($action === 'close') {
        $query = mysqli_prepare($conn, "UPDATE jobs SET status = 'closed'
            WHERE job_id = ? AND company_id = ? AND status = 'open'");
        mysqli_stmt_bind_param($query, 'ii', $jobId, $companyId);
        mysqli_stmt_execute($query);
        // affected rows = 0: not this company's job, or already in that state
        header('Location: manage_jobs.php' . (mysqli_stmt_affected_rows($query) > 0 ? '?msg=closed' : ''));
        exit;
    }

    if ($action === 'reopen') {
        $query = mysqli_prepare($conn, "UPDATE jobs SET status = 'open'
            WHERE job_id = ? AND company_id = ? AND status = 'closed'");
        mysqli_stmt_bind_param($query, 'ii', $jobId, $companyId);
        mysqli_stmt_execute($query);
        // affected rows = 0: not this company's job, or already in that state
        header('Location: manage_jobs.php' . (mysqli_stmt_affected_rows($query) > 0 ? '?msg=reopened' : ''));
        exit;
    }

    // Delete only jobs without applicants or reports: applicants keep their history, the admin keeps the reports
    if ($action === 'delete') {
        $query = mysqli_prepare($conn, 'SELECT (SELECT COUNT(*) FROM applications WHERE job_id = ?)
            + (SELECT COUNT(*) FROM job_reports WHERE job_id = ?) AS total');
        mysqli_stmt_bind_param($query, 'ii', $jobId, $jobId);
        mysqli_stmt_execute($query);
        $linked = mysqli_fetch_assoc(mysqli_stmt_get_result($query))['total'];

        if ($linked > 0) {
            header('Location: manage_jobs.php?msg=not_deletable');
            exit;
        }
        $query = mysqli_prepare($conn, 'DELETE FROM jobs WHERE job_id = ? AND company_id = ?');
        mysqli_stmt_bind_param($query, 'ii', $jobId, $companyId);
        mysqli_stmt_execute($query);
        header('Location: manage_jobs.php' . (mysqli_stmt_affected_rows($query) > 0 ? '?msg=deleted' : ''));
        exit;
    }
}

$query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.job_type, j.work_mode, j.city,
        j.salary_min, j.salary_max, j.status, j.deadline, j.created_at,
        COUNT(a.application_id) AS applicants,
        SUM(a.status = 'Submitted') AS waiting,
        (SELECT COUNT(*) FROM job_reports r WHERE r.job_id = j.job_id) AS reports
    FROM jobs j LEFT JOIN applications a ON a.job_id = j.job_id
    WHERE j.company_id = ?
    GROUP BY j.job_id
    ORDER BY j.created_at DESC");
mysqli_stmt_bind_param($query, 'i', $companyId);
mysqli_stmt_execute($query);
$jobs = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$messages = [
    'created' => 'Job posted.',
    'updated' => 'Job updated.',
    'closed' => 'Job closed. It no longer appears in search.',
    'reopened' => 'Job reopened.',
    'deleted' => 'Job deleted.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';
$error = ($_GET['msg'] ?? '') === 'not_deletable' ? 'This job has applicants or a report, so it can only be closed, not deleted.' : '';

$title = 'Jobs';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head section-head">
        <h1>Jobs</h1>
        <a href="job_form.php" class="btn btn-primary">Post a job</a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$jobs): ?>
        <div class="card empty">
            <h3>No jobs yet</h3>
            <a href="job_form.php" class="btn btn-primary">Post a job</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Job</th><th>Salary</th><th>Status</th><th>Deadline</th><th class="num">Applicants</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($jobs as $j): ?>
                        <?php
                        // Status shown to HR: removed by admin, closed, past deadline, or open
                        if ($j['status'] === 'removed') {
                            $label = 'Removed by admin';
                            $class = 'status-Rejected';
                        } elseif ($j['status'] === 'closed') {
                            $label = 'Closed';
                            $class = 'status-Submitted';
                        } elseif ($j['deadline'] < date('Y-m-d')) {
                            $label = 'Deadline passed';
                            $class = 'status-Submitted';
                        } else {
                            $label = 'Open';
                            $class = 'status-Accepted';
                        }
                        ?>
                        <tr>
                            <td>
                                <a href="job.php?id=<?= $j['job_id'] ?>"><?= e($j['title']) ?></a>
                                <div class="small muted"><?= e($j['job_type']) ?>, <?= e($j['work_mode']) ?>, <?= e($j['city']) ?></div>
                            </td>
                            <td class="small"><?= format_salary($j['salary_min'], $j['salary_max']) ?></td>
                            <td><span class="status <?= $class ?>"><?= $label ?></span></td>
                            <td><?= format_date($j['deadline']) ?></td>
                            <td class="num">
                                <a href="applicants.php?job_id=<?= $j['job_id'] ?>"><?= $j['applicants'] ?></a>
                                <?php if ($j['waiting'] > 0): ?>
                                    <div class="small pending"><?= $j['waiting'] ?> waiting</div>
                                <?php endif; ?>
                            </td>
                            <td class="row-actions">
                                <?php if ($j['status'] !== 'removed'): ?>
                                    <a href="job_form.php?id=<?= $j['job_id'] ?>" class="btn btn-ghost btn-sm">Edit</a>
                                <?php endif; ?>
                                <?php if ($j['status'] === 'open'): ?>
                                    <form method="POST" action="manage_jobs.php">
                                        <input type="hidden" name="action" value="close">
                                        <input type="hidden" name="job_id" value="<?= $j['job_id'] ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">Close</button>
                                    </form>
                                <?php elseif ($j['status'] === 'closed'): ?>
                                    <form method="POST" action="manage_jobs.php">
                                        <input type="hidden" name="action" value="reopen">
                                        <input type="hidden" name="job_id" value="<?= $j['job_id'] ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">Reopen</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($j['applicants'] == 0 && $j['reports'] == 0): ?>
                                    <form method="POST" action="manage_jobs.php" data-confirm="Delete this job?">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="job_id" value="<?= $j['job_id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
