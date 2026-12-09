<?php
include 'includes/hr_only.php';

// Already in a company: nothing to set up
if ($companyId) {
    redirect('dashboard.php');
}

$errors = [];
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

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
        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
            $errors['website'] = 'Enter a full address, like https://company.co.id, or leave it empty.';
        }
        if (strlen($about) < 30) {
            $errors['about'] = 'Tell applicants about the company in at least 30 characters.';
        }

        if (!$errors) {
            // Random 8-character join code without look-alike characters (0/O, 1/I)
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            do {
                $code = '';
                for ($i = 0; $i < 8; $i++) {
                    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
                $query = mysqli_prepare($conn, 'SELECT company_id FROM companies WHERE join_code = ?');
                mysqli_stmt_bind_param($query, 's', $code);
                mysqli_stmt_execute($query);
            } while (mysqli_fetch_assoc(mysqli_stmt_get_result($query)));

            $websiteValue = $website === '' ? null : $website;
            $query = mysqli_prepare($conn, 'INSERT INTO companies (owner_id, name, industry, city, website, about, join_code) VALUES (?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($query, 'issssss', $userId, $companyName, $industry, $city, $websiteValue, $about, $code);
            mysqli_stmt_execute($query);
            $newCompany = mysqli_insert_id($conn);

            $query = mysqli_prepare($conn, 'UPDATE users SET company_id = ? WHERE user_id = ?');
            mysqli_stmt_bind_param($query, 'ii', $newCompany, $userId);
            mysqli_stmt_execute($query);

            flash('success', 'Company created. An admin will verify it before your jobs become public.');
            redirect('dashboard.php');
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

                flash('success', 'You joined ' . $company['name'] . '.');
                redirect('dashboard.php');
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
        <p>Create a new company page, or join your company's existing page with the code your company owner gives you.</p>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>Create a company</h2>
            <p class="muted small">You become the owner. New companies are checked by an admin before their jobs appear in search.</p>

            <form method="post" class="form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="<?= isset($errors['company_name']) ? 'has-error' : '' ?>">
                    <label for="company_name">Company name</label>
                    <input type="text" id="company_name" name="company_name" value="<?= old('company_name') ?>" placeholder="PT Contoh Maju">
                    <?= field_error($errors, 'company_name') ?>
                </div>
                <div class="form-row">
                    <div class="<?= isset($errors['industry']) ? 'has-error' : '' ?>">
                        <label for="industry">Industry</label>
                        <input type="text" id="industry" name="industry" value="<?= old('industry') ?>" placeholder="Retail">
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
            <p class="muted small">Your company already uses HireUp? Ask the owner for the 8-character join code on their Company page.</p>

            <form method="post" class="form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="join">

                <div class="<?= isset($errors['join_code']) ? 'has-error' : '' ?>">
                    <label for="join_code">Join code</label>
                    <input type="text" id="join_code" name="join_code" value="<?= $action === 'join' ? old('join_code') : '' ?>" placeholder="e.g. SND7K2QX" maxlength="8">
                    <?= field_error($errors, 'join_code') ?>
                </div>
                <button type="submit" class="btn btn-ghost">Join company</button>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
