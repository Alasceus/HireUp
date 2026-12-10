<?php
include_once 'includes/seeker_only.php';

$errors = [];
$categories = mysqli_fetch_all(mysqli_query($conn, 'SELECT category_id, name FROM categories ORDER BY name'), MYSQLI_ASSOC);
$categoryIds = array_column($categories, 'category_id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Remove a saved job
    if ($action === 'unsave') {
        $query = mysqli_prepare($conn, 'DELETE FROM saved_jobs WHERE user_id = ? AND job_id = ?');
        mysqli_stmt_bind_param($query, 'ii', $userId, $_POST['job_id']);
        mysqli_stmt_execute($query);
        header('Location: saved.php?msg=unsaved');
        exit;
    }

    // Save the job preference (one per seeker): update it if it exists, otherwise insert it
    if ($action === 'preference') {
        $category = $_POST['category_id'] ?? '';
        $type = $_POST['job_type'] ?? '';
        $mode = $_POST['work_mode'] ?? '';
        $city = trim($_POST['city'] ?? '');

        if ($category !== '' && !in_array($category, $categoryIds)) {
            $errors['category_id'] = 'Choose a category from the list.';
        }
        if ($type !== '' && !in_array($type, $jobTypes)) {
            $errors['job_type'] = 'Choose a job type from the list.';
        }
        if ($mode !== '' && !in_array($mode, $workModes)) {
            $errors['work_mode'] = 'Choose a work mode from the list.';
        }
        if (strlen($city) > 60) {
            $errors['city'] = 'City is too long (max 60 characters).';
        }
        if ($category === '' && $type === '' && $mode === '' && $city === '') {
            $errors['category_id'] = 'Fill in at least one field.';
        }

        if (empty($errors)) {
            // Empty fields are stored as NULL, which means "any"
            $categoryValue = $category === '' ? null : $category;
            $typeValue = $type === '' ? null : $type;
            $modeValue = $mode === '' ? null : $mode;
            $cityValue = $city === '' ? null : $city;

            $query = mysqli_prepare($conn, 'SELECT user_id FROM preferences WHERE user_id = ?');
            mysqli_stmt_bind_param($query, 'i', $userId);
            mysqli_stmt_execute($query);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($query))) {
                $query = mysqli_prepare($conn, 'UPDATE preferences SET category_id = ?, job_type = ?, work_mode = ?, city = ?
                    WHERE user_id = ?');
                mysqli_stmt_bind_param($query, 'isssi', $categoryValue, $typeValue, $modeValue, $cityValue, $userId);
            } else {
                $query = mysqli_prepare($conn, 'INSERT INTO preferences (category_id, job_type, work_mode, city, user_id)
                    VALUES (?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($query, 'isssi', $categoryValue, $typeValue, $modeValue, $cityValue, $userId);
            }
            mysqli_stmt_execute($query);
            header('Location: saved.php?msg=preference');
            exit;
        }
    }

    if ($action === 'clear_preference') {
        $query = mysqli_prepare($conn, 'DELETE FROM preferences WHERE user_id = ?');
        mysqli_stmt_bind_param($query, 'i', $userId);
        mysqli_stmt_execute($query);
        header('Location: saved.php?msg=cleared');
        exit;
    }
}

$query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.job_type, j.work_mode, j.city,
        j.salary_min, j.salary_max, j.is_fresh_grad, j.is_disability_friendly, j.has_bpjs, j.created_at, j.deadline,
        c.company_id, c.name AS company_name, c.is_verified,
        (c.is_verified = 1 AND j.status = 'open' AND j.deadline >= CURDATE()) AS is_visible
    FROM saved_jobs s
    JOIN jobs j ON j.job_id = s.job_id
    JOIN companies c ON c.company_id = j.company_id
    WHERE s.user_id = ?
    ORDER BY s.saved_at DESC");
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$saved = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);
$stats = response_stats($conn);

$query = mysqli_prepare($conn, 'SELECT category_id, job_type, work_mode, city FROM preferences WHERE user_id = ?');
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$preference = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

// The form shows what was typed after an error, otherwise what is saved
$form = ($_POST['action'] ?? '') === 'preference' ? $_POST : ($preference ?? []);

$messages = [
    'unsaved' => 'Removed from saved jobs.',
    'preference' => 'Preference saved. Matching jobs show on your dashboard.',
    'cleared' => 'Preference cleared.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';

$title = 'Saved';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Saved</h1>
    </div>

    <div class="layout-side">
        <div>
            <h2>Saved jobs (<?= count($saved) ?>)</h2>
            <?php if (!$saved): ?>
                <div class="card empty"><p>Use "Save for later" on a job to keep it here.</p></div>
            <?php endif; ?>
            <div class="job-list">
                <?php foreach ($saved as $job): ?>
                    <div>
                        <?php include 'views/job_card.php'; ?>
                        <div class="saved-actions">
                            <?php if ($job['is_visible']): ?>
                                <span class="small muted"><?= days_left($job['deadline']) ?></span>
                            <?php else: ?>
                                <span class="small pending">No longer open</span>
                            <?php endif; ?>
                            <form method="POST" action="saved.php">
                                <input type="hidden" name="action" value="unsave">
                                <input type="hidden" name="job_id" value="<?= $job['job_id'] ?>">
                                <button type="submit" class="btn-link small">Remove</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <aside class="card">
            <h3 class="card-title">Job preference</h3>
            <p class="muted small">Used for "Jobs for you" on your dashboard. Leave a field empty for "any".</p>
            <form method="POST" action="saved.php" class="form">
                <input type="hidden" name="action" value="preference">
                <div class="<?= isset($errors['category_id']) ? 'has-error' : '' ?>">
                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id">
                        <option value="">Any</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['category_id'] ?>" <?= ($form['category_id'] ?? '') == $c['category_id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'category_id') ?>
                </div>
                <div class="<?= isset($errors['job_type']) ? 'has-error' : '' ?>">
                    <label for="job_type">Job type</label>
                    <select id="job_type" name="job_type">
                        <option value="">Any</option>
                        <?php foreach ($jobTypes as $t): ?>
                            <option value="<?= $t ?>" <?= ($form['job_type'] ?? '') === $t ? 'selected' : '' ?>>
                                <?= $t ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'job_type') ?>
                </div>
                <div class="<?= isset($errors['work_mode']) ? 'has-error' : '' ?>">
                    <label for="work_mode">Work mode</label>
                    <select id="work_mode" name="work_mode">
                        <option value="">Any</option>
                        <?php foreach ($workModes as $m): ?>
                            <option value="<?= $m ?>" <?= ($form['work_mode'] ?? '') === $m ? 'selected' : '' ?>>
                                <?= $m ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'work_mode') ?>
                </div>
                <div class="<?= isset($errors['city']) ? 'has-error' : '' ?>">
                    <label for="city">City</label>
                    <input type="text" id="city" name="city" value="<?= e($form['city'] ?? '') ?>" placeholder="Any">
                    <?= field_error($errors, 'city') ?>
                </div>
                <button type="submit" class="btn btn-primary">Save preference</button>
            </form>
            <?php if ($preference): ?>
                <form method="POST" action="saved.php" class="mt-sm">
                    <input type="hidden" name="action" value="clear_preference">
                    <button type="submit" class="btn-link small">Clear preference</button>
                </form>
            <?php endif; ?>
        </aside>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
