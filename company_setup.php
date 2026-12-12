<?php
include_once 'includes/hr_only.php';

// Already in a company: nothing to set up
if ($companyId) {
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'create') {
        $companyName = trim($_POST['company_name'] ?? '');
        $industry = trim($_POST['industry'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $website = trim($_POST['website'] ?? '');
        $about = trim($_POST['about'] ?? '');

        if (strlen($companyName) < 3 || strlen($companyName) > 100) {
            $errors['company_name'] = 'Company name must be 3 to 100 characters.';
        }
        if ($industry === '' || strlen($industry) > 60) {
            $errors['industry'] = 'Industry is required (max 60 characters).';
        }
        if ($city === '' || strlen($city) > 60) {
            $errors['city'] = 'City is required (max 60 characters).';
        }
        if ($website !== '' && (!preg_match('#^https?://#i', $website) || !filter_var($website, FILTER_VALIDATE_URL))) {
            $errors['website'] = 'Enter a full address, like https://company.co.id, or leave it empty.';
        } elseif (strlen($website) > 150) {
            $errors['website'] = 'Use a website address of at most 150 characters.';
        }
        if (strlen($about) < 30) {
            $errors['about'] = 'Tell applicants about the company in at least 30 characters.';
        }

        if (empty($errors)) {
            // Random 8-character join code, e.g. "3F9A1C7B"
            $code = strtoupper(substr(md5(uniqid()), 0, 8));

            $websiteValue = $website === '' ? null : $website;
            $query = mysqli_prepare($conn, 'INSERT INTO companies (owner_id, name, industry, city, website, about, join_code)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($query, 'issssss', $userId, $companyName, $industry, $city, $websiteValue, $about, $code);
            mysqli_stmt_execute($query);
            $newCompany = mysqli_insert_id($conn);

            $query = mysqli_prepare($conn, 'UPDATE users SET company_id = ? WHERE user_id = ?');
            mysqli_stmt_bind_param($query, 'ii', $newCompany, $userId);
            mysqli_stmt_execute($query);

            $_SESSION['company_id'] = $newCompany;
            header('Location: dashboard.php?msg=company_created');
            exit;
        }
    } elseif ($action === 'join') {
        $code = strtoupper(trim($_POST['join_code'] ?? ''));

        if (!preg_match('/^[A-Z0-9]{8}$/', $code)) {
            $errors['join_code'] = 'A join code has exactly 8 letters and numbers.';
        } else {
            $query = mysqli_prepare($conn, 'SELECT company_id, name FROM companies WHERE join_code = ?');
            mysqli_stmt_bind_param($query, 's', $code);
            mysqli_stmt_execute($query);
            $company = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

            if (!$company) {
                $errors['join_code'] = 'No company has this code. Ask your company owner for the current code.';
            } else {
                $query = mysqli_prepare($conn, 'UPDATE users SET company_id = ? WHERE user_id = ?');
                mysqli_stmt_bind_param($query, 'ii', $company['company_id'], $userId);
                mysqli_stmt_execute($query);

                $_SESSION['company_id'] = $company['company_id'];
                header('Location: dashboard.php?msg=company_joined');
                exit;
            }
        }
    }
}

$title = 'Set up your company';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Set up your company</h1>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>Create a company</h2>
            <p class="muted small">Your jobs stay hidden until an admin verifies the company.</p>

            <form method="POST" action="company_setup.php" class="form">
                <input type="hidden" name="action" value="create">

                <div class="<?= isset($errors['company_name']) ? 'has-error' : '' ?>">
                    <label for="company_name">Company name</label>
                    <input type="text" id="company_name" name="company_name" value="<?= old('company_name') ?>"
                        placeholder="PT Contoh Maju">
                    <?= field_error($errors, 'company_name') ?>
                </div>
                <div class="form-row">
                    <div class="<?= isset($errors['industry']) ? 'has-error' : '' ?>">
                        <label for="industry">Industry</label>
                        <input type="text" id="industry" name="industry" value="<?= old('industry') ?>"
                            placeholder="Retail">
                        <?= field_error($errors, 'industry') ?>
                    </div>
                    <div class="<?= isset($errors['city']) ? 'has-error' : '' ?>">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" value="<?= old('city') ?>" placeholder="Jakarta">
                        <?= field_error($errors, 'city') ?>
                    </div>
                </div>
                <div class="<?= isset($errors['website']) ? 'has-error' : '' ?>">
                    <label for="website">Website <span class="muted">(optional)</span></label>
                    <input type="url" id="website" name="website" value="<?= old('website') ?>" placeholder="https://">
                    <?= field_error($errors, 'website') ?>
                </div>
                <div class="<?= isset($errors['about']) ? 'has-error' : '' ?>">
                    <label for="about">About the company</label>
                    <textarea id="about" name="about"><?= old('about') ?></textarea>
                    <?= field_error($errors, 'about') ?>
                </div>
                <button type="submit" class="btn btn-primary">Create company</button>
            </form>
        </div>

        <div class="card">
            <h2>Join your company</h2>
            <p class="muted small">Enter the 8-character code from your company owner.</p>

            <form method="POST" action="company_setup.php" class="form">
                <input type="hidden" name="action" value="join">

                <div class="<?= isset($errors['join_code']) ? 'has-error' : '' ?>">
                    <label for="join_code">Join code</label>
                    <input type="text" id="join_code" name="join_code" value="<?= $action === 'join' ? old('join_code') : '' ?>"
                        placeholder="e.g. SND7K2QX" maxlength="8">
                    <?= field_error($errors, 'join_code') ?>
                </div>
                <button type="submit" class="btn btn-ghost">Join company</button>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
