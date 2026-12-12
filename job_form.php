<?php
include_once 'includes/hr_only.php';

// With ?id= this page edits a job; without it, it creates a new one
$jobId = $_GET['id'] ?? '';
$job = null;
if ($jobId !== '') {
    // Only this company's jobs, and not ones an admin removed
    $query = mysqli_prepare($conn, "SELECT * FROM jobs WHERE job_id = ? AND company_id = ? AND status <> 'removed'");
    mysqli_stmt_bind_param($query, 'ii', $jobId, $companyId);
    mysqli_stmt_execute($query);
    $job = mysqli_fetch_assoc(mysqli_stmt_get_result($query));
    if (!$job) {
        header('Location: manage_jobs.php');
        exit;
    }
}

$categories = mysqli_fetch_all(mysqli_query($conn, 'SELECT category_id, name FROM categories ORDER BY name'), MYSQLI_ASSOC);
$categoryIds = array_column($categories, 'category_id');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jobTitle = trim($_POST['title'] ?? '');
    $category = $_POST['category_id'] ?? '';
    $type = $_POST['job_type'] ?? '';
    $mode = $_POST['work_mode'] ?? '';
    $city = trim($_POST['city'] ?? '');
    $salaryMin = trim($_POST['salary_min'] ?? '');
    $salaryMax = trim($_POST['salary_max'] ?? '');
    $deadline = $_POST['deadline'] ?? '';
    $description = trim($_POST['description'] ?? '');
    $requirements = trim($_POST['requirements'] ?? '');
    $freshGrad = isset($_POST['is_fresh_grad']) ? 1 : 0;
    $disability = isset($_POST['is_disability_friendly']) ? 1 : 0;
    $note = trim($_POST['accommodation_note'] ?? '');
    $bpjs = isset($_POST['has_bpjs']) ? 1 : 0;

    if (strlen($jobTitle) < 3 || strlen($jobTitle) > 100) {
        $errors['title'] = 'Job title must be 3 to 100 characters.';
    }
    if (!in_array($category, $categoryIds)) {
        $errors['category_id'] = 'Choose a category.';
    }
    if (!in_array($type, $jobTypes)) {
        $errors['job_type'] = 'Choose a job type.';
    }
    if (!in_array($mode, $workModes)) {
        $errors['work_mode'] = 'Choose a work mode.';
    }
    if ($city === '' || strlen($city) > 60) {
        $errors['city'] = 'City is required (max 60 characters).';
    }
    // Pay transparency: a salary range is required on every job
    if (!ctype_digit($salaryMin) || $salaryMin < 100000) {
        $errors['salary_min'] = 'Enter the lowest monthly salary in rupiah, numbers only (at least 100000).';
    }
    if (!ctype_digit($salaryMax) || $salaryMax < $salaryMin) {
        $errors['salary_max'] = 'Enter the highest monthly salary; it can\'t be lower than the lowest.';
    } elseif ($salaryMax > 1000000000) {
        $errors['salary_max'] = 'The highest monthly salary can\'t be more than 1000000000.';
    }
    if ($deadline === '' || date('Y-m-d', strtotime($deadline)) !== $deadline) {
        $errors['deadline'] = 'Enter a valid deadline.';
    } elseif ($deadline < date('Y-m-d')) {
        $errors['deadline'] = 'The deadline can\'t be in the past.';
    }
    if (strlen($description) < 50) {
        $errors['description'] = 'Describe the role in at least 50 characters.';
    }
    if (strlen($requirements) < 10) {
        $errors['requirements'] = 'List the requirements, one per line.';
    }
    if ($disability && ($note === '' || strlen($note) > 255)) {
        $errors['accommodation_note'] = 'Say what you offer, for example "wheelchair-accessible office" (max 255 characters).';
    }

    if (empty($errors)) {
        $noteValue = $disability ? $note : null;
        if ($job) {
            $query = mysqli_prepare($conn, 'UPDATE jobs
                SET category_id = ?, title = ?, description = ?, requirements = ?,
                    job_type = ?, work_mode = ?, city = ?, salary_min = ?, salary_max = ?,
                    is_fresh_grad = ?, is_disability_friendly = ?, accommodation_note = ?,
                    has_bpjs = ?, deadline = ?
                WHERE job_id = ? AND company_id = ?');
            mysqli_stmt_bind_param($query, 'issssssiiiisisii',
                $category, $jobTitle, $description, $requirements, $type, $mode, $city,
                $salaryMin, $salaryMax, $freshGrad, $disability, $noteValue, $bpjs, $deadline, $job['job_id'], $companyId);
            mysqli_stmt_execute($query);
            header('Location: manage_jobs.php?msg=updated');
        } else {
            $query = mysqli_prepare($conn, 'INSERT INTO jobs
                (company_id, category_id, posted_by, title, description, requirements, job_type, work_mode,
                city, salary_min, salary_max, is_fresh_grad, is_disability_friendly, accommodation_note,
                has_bpjs, deadline)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($query, 'iiissssssiiiisis',
                $companyId, $category, $userId, $jobTitle, $description, $requirements, $type, $mode, $city,
                $salaryMin, $salaryMax, $freshGrad, $disability, $noteValue, $bpjs, $deadline);
            mysqli_stmt_execute($query);
            header('Location: manage_jobs.php?msg=created');
        }
        exit;
    }
}

// The form shows what was typed after an error, the saved job when editing, or empty values
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = $_POST;
} elseif ($job) {
    $form = $job;
} else {
    $form = ['has_bpjs' => 1];
}

$title = $job ? 'Edit job' : 'Post a job';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1><?= $title ?></h1>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error">Please fix the fields marked below.</div>
    <?php endif; ?>

    <form method="POST" action="job_form.php<?= $job ? '?id=' . $job['job_id'] : '' ?>" class="card form">
        <div class="<?= isset($errors['title']) ? 'has-error' : '' ?>">
            <label for="title">Job title</label>
            <input type="text" id="title" name="title" value="<?= e($form['title'] ?? '') ?>">
            <?= field_error($errors, 'title') ?>
        </div>

        <div class="form-row form-row-4">
            <div class="<?= isset($errors['category_id']) ? 'has-error' : '' ?>">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id">
                    <option value="">Choose</option>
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
                    <option value="">Choose</option>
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
                    <option value="">Choose</option>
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
                <input type="text" id="city" name="city" value="<?= e($form['city'] ?? '') ?>">
                <?= field_error($errors, 'city') ?>
            </div>
        </div>

        <div class="form-row form-row-3">
            <div class="<?= isset($errors['salary_min']) ? 'has-error' : '' ?>">
                <label for="salary_min">Lowest salary per month (Rp)</label>
                <input type="text" id="salary_min" name="salary_min" value="<?= e($form['salary_min'] ?? '') ?>"
                    placeholder="5000000">
                <?= field_error($errors, 'salary_min') ?>
            </div>
            <div class="<?= isset($errors['salary_max']) ? 'has-error' : '' ?>">
                <label for="salary_max">Highest salary per month (Rp)</label>
                <input type="text" id="salary_max" name="salary_max" value="<?= e($form['salary_max'] ?? '') ?>"
                    placeholder="7000000">
                <?= field_error($errors, 'salary_max') ?>
            </div>
            <div class="<?= isset($errors['deadline']) ? 'has-error' : '' ?>">
                <label for="deadline">Deadline</label>
                <input type="date" id="deadline" name="deadline" value="<?= e($form['deadline'] ?? '') ?>">
                <?= field_error($errors, 'deadline') ?>
            </div>
        </div>

        <div class="<?= isset($errors['description']) ? 'has-error' : '' ?>">
            <label for="description">About the role</label>
            <textarea id="description" name="description"><?= e($form['description'] ?? '') ?></textarea>
            <?= field_error($errors, 'description') ?>
        </div>

        <div class="<?= isset($errors['requirements']) ? 'has-error' : '' ?>">
            <label for="requirements">Requirements <span class="muted">(one per line)</span></label>
            <textarea id="requirements" name="requirements"><?= e($form['requirements'] ?? '') ?></textarea>
            <?= field_error($errors, 'requirements') ?>
        </div>

        <div class="checks">
            <label class="check">
                <input type="checkbox" name="has_bpjs" value="1" <?= !empty($form['has_bpjs']) ? 'checked' : '' ?>>
                BPJS included
            </label>
            <label class="check">
                <input type="checkbox" name="is_fresh_grad" value="1" <?= !empty($form['is_fresh_grad']) ? 'checked' : '' ?>>
                Fresh graduates welcome
            </label>
            <label class="check">
                <input type="checkbox" name="is_disability_friendly" value="1" <?= !empty($form['is_disability_friendly']) ? 'checked' : '' ?>>
                Disability friendly
            </label>
        </div>

        <div class="<?= isset($errors['accommodation_note']) ? 'has-error' : '' ?>">
            <label for="accommodation_note">Accommodation <span class="muted">(required if disability friendly)</span></label>
            <input type="text" id="accommodation_note" name="accommodation_note" value="<?= e($form['accommodation_note'] ?? '') ?>"
                placeholder="Wheelchair-accessible office, flexible breaks">
            <?= field_error($errors, 'accommodation_note') ?>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $job ? 'Save changes' : 'Post job' ?></button>
            <a href="manage_jobs.php" class="btn btn-ghost">Cancel</a>
        </div>
    </form>
</div>

<?php include 'includes/footer.php'; ?>
