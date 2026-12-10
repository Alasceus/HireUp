<?php
include_once 'includes/seeker_only.php';

$errors = [];
$action = $_POST['action'] ?? '';
$degrees = ['SMA/SMK', 'D3', 'D4', 'S1', 'S2'];
$experienceTypes = [
    'job' => 'Job',
    'internship' => 'Internship',
    'organization' => 'Organization',
    'project' => 'Project',
    'volunteer' => 'Volunteer',
];
$thisYear = (int) date('Y');

// A date typed as YYYY-MM-DD that really exists (2026-02-30 does not)
function valid_date($date)
{
    return $date !== '' && date('Y-m-d', strtotime($date)) === $date;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Basic info (update)
    if ($action === 'basic') {
        $headline = trim($_POST['headline'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $skills = trim($_POST['skills'] ?? '');
        $summary = trim($_POST['summary'] ?? '');

        if ($headline === '' || strlen($headline) > 100) {
            $errors['headline'] = 'Headline is required (max 100 characters).';
        }
        if ($city === '' || strlen($city) > 60) {
            $errors['city'] = 'City is required (max 60 characters).';
        }
        if ($skills === '' || strlen($skills) > 255) {
            $errors['skills'] = 'List your skills, separated by commas (max 255 characters).';
        }
        if (strlen($summary) < 30 || strlen($summary) > 2000) {
            $errors['summary'] = 'Write 30 to 2000 characters about yourself.';
        }

        if (empty($errors)) {
            $query = mysqli_prepare($conn, 'UPDATE seeker_profiles
                SET headline = ?, city = ?, skills = ?, summary = ?
                WHERE user_id = ?');
            mysqli_stmt_bind_param($query, 'ssssi', $headline, $city, $skills, $summary, $userId);
            mysqli_stmt_execute($query);
            header('Location: profile.php?msg=basic');
            exit;
        }
    }

    // Education (add, delete)
    if ($action === 'add_education') {
        $school = trim($_POST['school'] ?? '');
        $degree = $_POST['degree'] ?? '';
        $major = trim($_POST['major'] ?? '');
        $gpa = trim($_POST['gpa'] ?? '');
        $startYear = $_POST['start_year'] ?? '';
        $endYear = $_POST['end_year'] ?? '';

        if ($school === '' || strlen($school) > 100) {
            $errors['school'] = 'School is required (max 100 characters).';
        }
        if (!in_array($degree, $degrees)) {
            $errors['degree'] = 'Choose a level.';
        }
        if ($major === '' || strlen($major) > 100) {
            $errors['major'] = 'Major is required (max 100 characters).';
        }
        if ($gpa !== '' && (!is_numeric($gpa) || $gpa < 0 || $gpa > 4)) {
            $errors['gpa'] = 'GPA must be between 0 and 4, or left empty.';
        }
        if (!ctype_digit($startYear) || $startYear < 1980 || $startYear > $thisYear) {
            $errors['start_year'] = 'Enter a start year between 1980 and ' . $thisYear . '.';
        }
        if ($endYear !== '' && (!ctype_digit($endYear) || $endYear < $startYear || $endYear > $thisYear + 6)) {
            $errors['end_year'] = 'End year must be after the start year, or left empty if still studying.';
        }

        if (empty($errors)) {
            $gpaValue = $gpa === '' ? null : $gpa;
            $endValue = $endYear === '' ? null : $endYear;
            $query = mysqli_prepare($conn, 'INSERT INTO educations (user_id, school, degree, major, gpa, start_year, end_year)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($query, 'isssdii',
                $userId, $school, $degree, $major, $gpaValue, $startYear, $endValue);
            mysqli_stmt_execute($query);
            header('Location: profile.php?msg=education#education');
            exit;
        }
    }

    if ($action === 'delete_education') {
        // "AND user_id = ?" makes sure people can only delete their own rows
        $query = mysqli_prepare($conn, 'DELETE FROM educations WHERE education_id = ? AND user_id = ?');
        mysqli_stmt_bind_param($query, 'ii', $_POST['id'], $userId);
        mysqli_stmt_execute($query);
        header('Location: profile.php?msg=deleted#education');
        exit;
    }

    // Experience (add, delete)
    if ($action === 'add_experience') {
        $expTitle = trim($_POST['title'] ?? '');
        $organization = trim($_POST['organization'] ?? '');
        $type = $_POST['type'] ?? '';
        $startDate = $_POST['start_date'] ?? '';
        $endDate = $_POST['end_date'] ?? '';
        $description = trim($_POST['description'] ?? '');

        if ($expTitle === '' || strlen($expTitle) > 100) {
            $errors['title'] = 'Role or title is required (max 100 characters).';
        }
        if ($organization === '' || strlen($organization) > 100) {
            $errors['organization'] = 'Organization is required (max 100 characters).';
        }
        if (!isset($experienceTypes[$type])) {
            $errors['type'] = 'Choose a type.';
        }
        if (!valid_date($startDate) || $startDate > date('Y-m-d')) {
            $errors['start_date'] = 'Enter a valid start date, not in the future.';
        }
        if ($endDate !== '' && (!valid_date($endDate) || $endDate < $startDate)) {
            $errors['end_date'] = 'End date must be after the start date, or left empty if ongoing.';
        }
        if (strlen($description) > 1000) {
            $errors['description'] = 'Keep the description under 1000 characters.';
        }

        if (empty($errors)) {
            $endValue = $endDate === '' ? null : $endDate;
            $query = mysqli_prepare($conn, 'INSERT INTO experiences
                (user_id, title, organization, type, start_date, end_date, description)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($query, 'issssss',
                $userId, $expTitle, $organization, $type, $startDate, $endValue, $description);
            mysqli_stmt_execute($query);
            header('Location: profile.php?msg=experience#experience');
            exit;
        }
    }

    if ($action === 'delete_experience') {
        $query = mysqli_prepare($conn, 'DELETE FROM experiences WHERE experience_id = ? AND user_id = ?');
        mysqli_stmt_bind_param($query, 'ii', $_POST['id'], $userId);
        mysqli_stmt_execute($query);
        header('Location: profile.php?msg=deleted#experience');
        exit;
    }

    // Certificates (upload, delete)
    if ($action === 'add_certificate') {
        $certTitle = trim($_POST['cert_title'] ?? '');
        $issuer = trim($_POST['issuer'] ?? '');
        $issuedDate = $_POST['issued_date'] ?? '';
        $file = $_FILES['file'] ?? null;

        if ($certTitle === '' || strlen($certTitle) > 100) {
            $errors['cert_title'] = 'Certificate name is required (max 100 characters).';
        }
        if ($issuer === '' || strlen($issuer) > 100) {
            $errors['issuer'] = 'Issuer is required (max 100 characters).';
        }
        if (!valid_date($issuedDate) || $issuedDate > date('Y-m-d')) {
            $errors['issued_date'] = 'Enter a valid issue date, not in the future.';
        }

        // File checks: something uploaded, allowed type, not too big
        $ext = '';
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $errors['file'] = 'Choose a file to upload.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors['file'] = 'The upload failed. Try again with a smaller file.';
        } else {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'])) {
                $errors['file'] = 'Only PDF, JPG or PNG files are allowed.';
            } elseif ($file['size'] > 2 * 1024 * 1024) {
                $errors['file'] = 'The file must be 2 MB or smaller.';
            }
        }

        if (empty($errors)) {
            // New file name: who + when, so names never clash, e.g. cert_44_1765350000.pdf
            $fileName = 'cert_' . $userId . '_' . time() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], 'uploads/certificates/' . $fileName)) {
                $query = mysqli_prepare($conn, 'INSERT INTO certificates (user_id, title, issuer, issued_date, file_name)
                    VALUES (?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($query, 'issss', $userId, $certTitle, $issuer, $issuedDate, $fileName);
                mysqli_stmt_execute($query);
                header('Location: profile.php?msg=certificate#certificates');
                exit;
            }
            $errors['file'] = 'The file could not be saved. Try again.';
        }
    }

    if ($action === 'delete_certificate') {
        $query = mysqli_prepare($conn, 'SELECT file_name FROM certificates WHERE certificate_id = ? AND user_id = ?');
        mysqli_stmt_bind_param($query, 'ii', $_POST['id'], $userId);
        mysqli_stmt_execute($query);
        $certificate = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

        if ($certificate) {
            // Remove the file from the folder, then the row from the database
            if (file_exists('uploads/certificates/' . $certificate['file_name'])) {
                unlink('uploads/certificates/' . $certificate['file_name']);
            }
            $query = mysqli_prepare($conn, 'DELETE FROM certificates WHERE certificate_id = ? AND user_id = ?');
            mysqli_stmt_bind_param($query, 'ii', $_POST['id'], $userId);
            mysqli_stmt_execute($query);
        }
        header('Location: profile.php?msg=deleted#certificates');
        exit;
    }
}

// Everything the page shows
$query = mysqli_prepare($conn, 'SELECT headline, city, skills, summary FROM seeker_profiles WHERE user_id = ?');
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$profile = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

$query = mysqli_prepare($conn, 'SELECT * FROM educations WHERE user_id = ? ORDER BY start_year DESC');
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$educations = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$query = mysqli_prepare($conn, 'SELECT * FROM experiences WHERE user_id = ? ORDER BY start_date DESC');
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$experiences = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$query = mysqli_prepare($conn, 'SELECT * FROM certificates WHERE user_id = ? ORDER BY issued_date DESC');
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$certificates = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

// The basic form shows what was typed after an error, otherwise what is saved
$basic = $action === 'basic' ? $_POST : $profile;

$messages = [
    'basic' => 'Profile saved.',
    'education' => 'Education added.',
    'experience' => 'Experience added.',
    'certificate' => 'Certificate uploaded.',
    'deleted' => 'Deleted.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';

$title = 'My profile';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>My profile</h1>
    </div>

    <?php if (!$profile['headline']): ?>
        <div class="alert alert-info">Complete your profile. Companies see it when you apply.</div>
    <?php endif; ?>

    <div class="stack">
        <!-- Basic info -->
        <section class="card">
            <h2>About me</h2>
            <form method="POST" action="profile.php" class="form">
                <input type="hidden" name="action" value="basic">
                <div class="form-row">
                    <div class="<?= isset($errors['headline']) ? 'has-error' : '' ?>">
                        <label for="headline">Headline</label>
                        <input type="text" id="headline" name="headline" value="<?= e($basic['headline'] ?? '') ?>"
                            placeholder="Fresh graduate in Accounting">
                        <?= field_error($errors, 'headline') ?>
                    </div>
                    <div class="<?= isset($errors['city']) ? 'has-error' : '' ?>">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" value="<?= e($basic['city'] ?? '') ?>">
                        <?= field_error($errors, 'city') ?>
                    </div>
                </div>
                <div class="<?= isset($errors['skills']) ? 'has-error' : '' ?>">
                    <label for="skills">Skills</label>
                    <input type="text" id="skills" name="skills" value="<?= e($basic['skills'] ?? '') ?>"
                        placeholder="Excel, Bookkeeping, Public speaking">
                    <?= field_error($errors, 'skills') ?>
                </div>
                <div class="<?= isset($errors['summary']) ? 'has-error' : '' ?>">
                    <label for="summary">Summary</label>
                    <textarea id="summary" name="summary"><?= e($basic['summary'] ?? '') ?></textarea>
                    <?= field_error($errors, 'summary') ?>
                </div>
                <div><button type="submit" class="btn btn-primary">Save</button></div>
            </form>
        </section>

        <!-- Education -->
        <section class="card" id="education">
            <h2>Education</h2>
            <?php foreach ($educations as $ed): ?>
                <div class="entry">
                    <div class="grow">
                        <strong><?= e($ed['degree']) ?> <?= e($ed['major']) ?></strong>
                        <div class="muted small">
                            <?= e($ed['school']) ?>, <?= $ed['start_year'] ?> to <?= $ed['end_year'] ?? 'now' ?>
                            <?= $ed['gpa'] ? '(GPA ' . $ed['gpa'] . ')' : '' ?>
                        </div>
                    </div>
                    <form method="POST" action="profile.php" data-confirm="Delete this education?">
                        <input type="hidden" name="action" value="delete_education">
                        <input type="hidden" name="id" value="<?= $ed['education_id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <details class="add-box" <?= $action === 'add_education' ? 'open' : '' ?>>
                <summary>Add education</summary>
                <form method="POST" action="profile.php" class="form">
                    <input type="hidden" name="action" value="add_education">
                    <div class="form-row">
                        <div class="<?= isset($errors['school']) ? 'has-error' : '' ?>">
                            <label for="school">School or university</label>
                            <input type="text" id="school" name="school" value="<?= old('school') ?>">
                            <?= field_error($errors, 'school') ?>
                        </div>
                        <div class="<?= isset($errors['major']) ? 'has-error' : '' ?>">
                            <label for="major">Major</label>
                            <input type="text" id="major" name="major" value="<?= old('major') ?>">
                            <?= field_error($errors, 'major') ?>
                        </div>
                    </div>
                    <div class="form-row form-row-4">
                        <div class="<?= isset($errors['degree']) ? 'has-error' : '' ?>">
                            <label for="degree">Level</label>
                            <select id="degree" name="degree">
                                <option value="">Choose</option>
                                <?php foreach ($degrees as $d): ?>
                                    <option value="<?= $d ?>" <?= ($_POST['degree'] ?? '') === $d ? 'selected' : '' ?>>
                                        <?= $d ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= field_error($errors, 'degree') ?>
                        </div>
                        <div class="<?= isset($errors['gpa']) ? 'has-error' : '' ?>">
                            <label for="gpa">GPA <span class="muted">(optional)</span></label>
                            <input type="text" id="gpa" name="gpa" value="<?= old('gpa') ?>" placeholder="3.50">
                            <?= field_error($errors, 'gpa') ?>
                        </div>
                        <div class="<?= isset($errors['start_year']) ? 'has-error' : '' ?>">
                            <label for="start_year">Start year</label>
                            <input type="text" id="start_year" name="start_year" value="<?= old('start_year') ?>"
                                placeholder="2022">
                            <?= field_error($errors, 'start_year') ?>
                        </div>
                        <div class="<?= isset($errors['end_year']) ? 'has-error' : '' ?>">
                            <label for="end_year">End year <span class="muted">(empty = now)</span></label>
                            <input type="text" id="end_year" name="end_year" value="<?= old('end_year') ?>"
                                placeholder="2026">
                            <?= field_error($errors, 'end_year') ?>
                        </div>
                    </div>
                    <div><button type="submit" class="btn btn-primary">Add</button></div>
                </form>
            </details>
        </section>

        <!-- Experience -->
        <section class="card" id="experience">
            <h2>Experience</h2>
            <p class="muted small">Jobs, internships, organizations, projects and volunteering all count.</p>
            <?php foreach ($experiences as $ex): ?>
                <div class="entry">
                    <div class="grow">
                        <strong><?= e($ex['title']) ?></strong>
                        <span class="chip"><?= $experienceTypes[$ex['type']] ?></span>
                        <div class="muted small">
                            <?= e($ex['organization']) ?>,
                            <?= date('M Y', strtotime($ex['start_date'])) ?> to
                            <?= $ex['end_date'] ? date('M Y', strtotime($ex['end_date'])) : 'now' ?>
                        </div>
                        <?php if ($ex['description']): ?>
                            <div class="small"><?= e($ex['description']) ?></div>
                        <?php endif; ?>
                    </div>
                    <form method="POST" action="profile.php" data-confirm="Delete this experience?">
                        <input type="hidden" name="action" value="delete_experience">
                        <input type="hidden" name="id" value="<?= $ex['experience_id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <details class="add-box" <?= $action === 'add_experience' ? 'open' : '' ?>>
                <summary>Add experience</summary>
                <form method="POST" action="profile.php" class="form">
                    <input type="hidden" name="action" value="add_experience">
                    <div class="form-row">
                        <div class="<?= isset($errors['title']) ? 'has-error' : '' ?>">
                            <label for="title">Role</label>
                            <input type="text" id="title" name="title" value="<?= old('title') ?>">
                            <?= field_error($errors, 'title') ?>
                        </div>
                        <div class="<?= isset($errors['organization']) ? 'has-error' : '' ?>">
                            <label for="organization">Organization</label>
                            <input type="text" id="organization" name="organization" value="<?= old('organization') ?>">
                            <?= field_error($errors, 'organization') ?>
                        </div>
                    </div>
                    <div class="form-row form-row-3">
                        <div class="<?= isset($errors['type']) ? 'has-error' : '' ?>">
                            <label for="type">Type</label>
                            <select id="type" name="type">
                                <option value="">Choose</option>
                                <?php foreach ($experienceTypes as $value => $label): ?>
                                    <option value="<?= $value ?>" <?= ($_POST['type'] ?? '') === $value ? 'selected' : '' ?>>
                                        <?= $label ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= field_error($errors, 'type') ?>
                        </div>
                        <div class="<?= isset($errors['start_date']) ? 'has-error' : '' ?>">
                            <label for="start_date">Start date</label>
                            <input type="date" id="start_date" name="start_date" value="<?= old('start_date') ?>">
                            <?= field_error($errors, 'start_date') ?>
                        </div>
                        <div class="<?= isset($errors['end_date']) ? 'has-error' : '' ?>">
                            <label for="end_date">End date <span class="muted">(empty = now)</span></label>
                            <input type="date" id="end_date" name="end_date" value="<?= old('end_date') ?>">
                            <?= field_error($errors, 'end_date') ?>
                        </div>
                    </div>
                    <div class="<?= isset($errors['description']) ? 'has-error' : '' ?>">
                        <label for="description">What you did <span class="muted">(optional)</span></label>
                        <textarea id="description" name="description"><?= old('description') ?></textarea>
                        <?= field_error($errors, 'description') ?>
                    </div>
                    <div><button type="submit" class="btn btn-primary">Add</button></div>
                </form>
            </details>
        </section>

        <!-- Certificates -->
        <section class="card" id="certificates">
            <h2>Certificates</h2>
            <?php foreach ($certificates as $cert): ?>
                <div class="entry">
                    <div class="grow">
                        <a href="uploads/certificates/<?= e($cert['file_name']) ?>" target="_blank">
                            <strong><?= e($cert['title']) ?></strong>
                        </a>
                        <div class="muted small"><?= e($cert['issuer']) ?>, <?= format_date($cert['issued_date']) ?></div>
                    </div>
                    <form method="POST" action="profile.php" data-confirm="Delete this certificate and its file?">
                        <input type="hidden" name="action" value="delete_certificate">
                        <input type="hidden" name="id" value="<?= $cert['certificate_id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <details class="add-box" <?= $action === 'add_certificate' ? 'open' : '' ?>>
                <summary>Upload a certificate</summary>
                <!-- enctype is needed so the browser sends the file itself -->
                <form method="POST" action="profile.php" enctype="multipart/form-data" class="form">
                    <input type="hidden" name="action" value="add_certificate">
                    <div class="form-row form-row-3">
                        <div class="<?= isset($errors['cert_title']) ? 'has-error' : '' ?>">
                            <label for="cert_title">Certificate name</label>
                            <input type="text" id="cert_title" name="cert_title" value="<?= old('cert_title') ?>">
                            <?= field_error($errors, 'cert_title') ?>
                        </div>
                        <div class="<?= isset($errors['issuer']) ? 'has-error' : '' ?>">
                            <label for="issuer">Issued by</label>
                            <input type="text" id="issuer" name="issuer" value="<?= old('issuer') ?>">
                            <?= field_error($errors, 'issuer') ?>
                        </div>
                        <div class="<?= isset($errors['issued_date']) ? 'has-error' : '' ?>">
                            <label for="issued_date">Issue date</label>
                            <input type="date" id="issued_date" name="issued_date" value="<?= old('issued_date') ?>">
                            <?= field_error($errors, 'issued_date') ?>
                        </div>
                    </div>
                    <div class="<?= isset($errors['file']) ? 'has-error' : '' ?>">
                        <label for="file">File <span class="muted">(PDF, JPG or PNG, max 2 MB)</span></label>
                        <input type="file" id="file" name="file">
                        <?= field_error($errors, 'file') ?>
                    </div>
                    <div><button type="submit" class="btn btn-primary">Upload</button></div>
                </form>
            </details>
        </section>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
