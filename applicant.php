<?php
include_once 'includes/hr_only.php';

// One application, only if its job belongs to this HR member's company
$query = mysqli_prepare($conn, "SELECT a.*, j.title AS job_title, u.name, u.email, u.phone,
        p.headline, p.city, p.skills, p.summary
    FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    JOIN users u ON u.user_id = a.user_id
    LEFT JOIN seeker_profiles p ON p.user_id = a.user_id
    WHERE a.application_id = ? AND j.company_id = ?");
mysqli_stmt_bind_param($query, 'ii', $_GET['id'], $companyId);
mysqli_stmt_execute($query);
$app = mysqli_fetch_assoc(mysqli_stmt_get_result($query));
if (!$app) {
    header('Location: manage_jobs.php');
    exit;
}

$errors = [];
$nextStatuses = ['Reviewed', 'Interview', 'Accepted', 'Rejected'];

// Change the status (UPDATE) and write it to the timeline (INSERT)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newStatus = $_POST['status'] ?? '';
    $note = trim($_POST['note'] ?? '');

    if (!in_array($newStatus, $nextStatuses)) {
        $errors['status'] = 'Choose a new status.';
    } elseif ($newStatus === $app['status']) {
        $errors['status'] = 'The application already has this status.';
    }
    if (strlen($note) > 255) {
        $errors['note'] = 'Keep the note under 255 characters.';
    }

    if (empty($errors)) {
        $query = mysqli_prepare($conn, 'UPDATE applications SET status = ? WHERE application_id = ?');
        mysqli_stmt_bind_param($query, 'si', $newStatus, $app['application_id']);
        mysqli_stmt_execute($query);

        // The first answer is what the response rate measures
        if ($app['responded_at'] === null) {
            $query = mysqli_prepare($conn, 'UPDATE applications SET responded_at = NOW() WHERE application_id = ?');
            mysqli_stmt_bind_param($query, 'i', $app['application_id']);
            mysqli_stmt_execute($query);
        }

        $query = mysqli_prepare($conn, 'INSERT INTO application_logs (application_id, status, note, changed_by)
            VALUES (?, ?, ?, ?)');
        mysqli_stmt_bind_param($query, 'issi', $app['application_id'], $newStatus, $note, $userId);
        mysqli_stmt_execute($query);

        header('Location: applicant.php?id=' . $app['application_id'] . '&msg=updated');
        exit;
    }
}

// The seeker's profile parts
$query = mysqli_prepare($conn, 'SELECT * FROM educations WHERE user_id = ? ORDER BY start_year DESC');
mysqli_stmt_bind_param($query, 'i', $app['user_id']);
mysqli_stmt_execute($query);
$educations = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$query = mysqli_prepare($conn, 'SELECT * FROM experiences WHERE user_id = ? ORDER BY start_date DESC');
mysqli_stmt_bind_param($query, 'i', $app['user_id']);
mysqli_stmt_execute($query);
$experiences = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$query = mysqli_prepare($conn, 'SELECT * FROM certificates WHERE user_id = ? ORDER BY issued_date DESC');
mysqli_stmt_bind_param($query, 'i', $app['user_id']);
mysqli_stmt_execute($query);
$certificates = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$query = mysqli_prepare($conn, 'SELECT l.status, l.note, l.changed_at, u.name AS changed_by_name, u.role AS changed_by_role
    FROM application_logs l LEFT JOIN users u ON u.user_id = l.changed_by
    WHERE l.application_id = ? ORDER BY l.changed_at');
mysqli_stmt_bind_param($query, 'i', $app['application_id']);
mysqli_stmt_execute($query);
$timeline = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$success = ($_GET['msg'] ?? '') === 'updated' ? 'Status updated. The applicant can see it now.' : '';

$title = $app['name'];
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <a href="applicants.php?job_id=<?= $app['job_id'] ?>" class="small">Back to applicants for <?= e($app['job_title']) ?></a>
        <h1><?= e($app['name']) ?></h1>
        <div class="job-company">
            <span><?= $app['headline'] ? e($app['headline'] . ', ' . $app['city']) : 'Profile not filled in yet' ?></span>
            <span class="status status-<?= e($app['status']) ?>"><?= e($app['status']) ?></span>
        </div>
    </div>

    <div class="layout-side">
        <div class="stack">
            <?php if ($app['cover_note']): ?>
                <div class="card">
                    <h3 class="card-title">Note from the applicant</h3>
                    <p><?= nl2br(e($app['cover_note'])) ?></p>
                </div>
            <?php endif; ?>

            <div class="card prose">
                <h2>Summary</h2>
                <p><?= $app['summary'] ? nl2br(e($app['summary'])) : '<span class="muted">No summary yet.</span>' ?></p>
                <?php if ($app['skills']): ?>
                    <div class="chips">
                        <?php foreach (explode(',', $app['skills']) as $skill): ?>
                            <span class="chip"><?= e(trim($skill)) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <h2>Experience</h2>
                <?php if (!$experiences): ?><p class="muted small">None listed.</p><?php endif; ?>
                <?php foreach ($experiences as $ex): ?>
                    <div class="entry">
                        <div class="grow">
                            <strong><?= e($ex['title']) ?></strong> <span class="chip"><?= e(ucfirst($ex['type'])) ?></span>
                            <div class="muted small">
                                <?= e($ex['organization']) ?>,
                                <?= date('M Y', strtotime($ex['start_date'])) ?> to
                                <?= $ex['end_date'] ? date('M Y', strtotime($ex['end_date'])) : 'now' ?>
                            </div>
                            <?php if ($ex['description']): ?>
                                <div class="small"><?= e($ex['description']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="card">
                <h2>Education</h2>
                <?php if (!$educations): ?><p class="muted small">None listed.</p><?php endif; ?>
                <?php foreach ($educations as $ed): ?>
                    <div class="entry">
                        <div class="grow">
                            <strong><?= e($ed['degree']) ?> <?= e($ed['major']) ?></strong>
                            <div class="muted small">
                                <?= e($ed['school']) ?>, <?= $ed['start_year'] ?> to <?= $ed['end_year'] ?? 'now' ?>
                                <?= $ed['gpa'] ? '(GPA ' . $ed['gpa'] . ')' : '' ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="card">
                <h2>Certificates</h2>
                <?php if (!$certificates): ?><p class="muted small">None uploaded.</p><?php endif; ?>
                <?php foreach ($certificates as $cert): ?>
                    <div class="entry">
                        <div class="grow">
                            <a href="uploads/certificates/<?= e($cert['file_name']) ?>" target="_blank">
                                <strong><?= e($cert['title']) ?></strong>
                            </a>
                            <div class="muted small"><?= e($cert['issuer']) ?>, <?= format_date($cert['issued_date']) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <aside class="stack">
            <div class="card">
                <h3 class="card-title">Update status</h3>
                <form method="POST" action="applicant.php?id=<?= $app['application_id'] ?>" class="form">
                    <div class="<?= isset($errors['status']) ? 'has-error' : '' ?>">
                        <label for="status">New status</label>
                        <select id="status" name="status">
                            <option value="">Choose</option>
                            <?php foreach ($nextStatuses as $s): ?>
                                <option value="<?= $s ?>" <?= ($_POST['status'] ?? '') === $s ? 'selected' : '' ?>>
                                    <?= $s ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'status') ?>
                    </div>
                    <div class="<?= isset($errors['note']) ? 'has-error' : '' ?>">
                        <label for="note">Note to the applicant <span class="muted">(optional)</span></label>
                        <textarea id="note" name="note"
                            placeholder="Interview on Monday 10:00, online."><?= old('note') ?></textarea>
                        <?= field_error($errors, 'note') ?>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Update</button>
                </form>
            </div>

            <div class="card">
                <h3 class="card-title">Contact</h3>
                <div class="small"><?= e($app['email']) ?></div>
                <div class="small"><?= e($app['phone']) ?></div>
            </div>

            <div class="card">
                <h3 class="card-title">Timeline</h3>
                <ol class="timeline">
                    <?php foreach ($timeline as $log): ?>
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
            </div>
        </aside>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
