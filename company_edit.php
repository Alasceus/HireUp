<?php
include_once 'includes/hr_only.php';

$query = mysqli_prepare($conn, 'SELECT * FROM companies WHERE company_id = ?');
mysqli_stmt_bind_param($query, 'i', $companyId);
mysqli_stmt_execute($query);
$company = mysqli_fetch_assoc(mysqli_stmt_get_result($query));
$isOwner = $company['owner_id'] == $userId;

$errors = [];
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Edit the company profile (UPDATE): any HR member of the company may do this
    if ($action === 'edit') {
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
            $errors['about'] = 'Write at least 30 characters about the company.';
        }

        if (empty($errors)) {
            $websiteValue = $website === '' ? null : $website;
            // The admin verified the old name, so a new name has to be verified again
            $verified = $companyName === $company['name'] ? $company['is_verified'] : 0;
            $query = mysqli_prepare($conn, 'UPDATE companies
                SET name = ?, industry = ?, city = ?, website = ?, about = ?, is_verified = ?
                WHERE company_id = ?');
            mysqli_stmt_bind_param($query, 'sssssii',
                $companyName, $industry, $city, $websiteValue, $about, $verified, $companyId);
            mysqli_stmt_execute($query);
            header('Location: company_edit.php?msg=saved');
            exit;
        }
    }

    // Owner only: remove a member from the team (their account stays, it just leaves the company)
    if ($action === 'remove_member' && $isOwner && $_POST['user_id'] != $userId) {
        $query = mysqli_prepare($conn, 'UPDATE users SET company_id = NULL WHERE user_id = ? AND company_id = ?');
        mysqli_stmt_bind_param($query, 'ii', $_POST['user_id'], $companyId);
        mysqli_stmt_execute($query);
        header('Location: company_edit.php?msg=removed');
        exit;
    }

    // Owner only: a new join code, so the old one stops working
    if ($action === 'new_code' && $isOwner) {
        $code = strtoupper(substr(md5(uniqid()), 0, 8));
        $query = mysqli_prepare($conn, 'UPDATE companies SET join_code = ? WHERE company_id = ?');
        mysqli_stmt_bind_param($query, 'si', $code, $companyId);
        mysqli_stmt_execute($query);
        header('Location: company_edit.php?msg=code');
        exit;
    }
}

$query = mysqli_prepare($conn, 'SELECT user_id, name, email, created_at FROM users WHERE company_id = ? ORDER BY name');
mysqli_stmt_bind_param($query, 'i', $companyId);
mysqli_stmt_execute($query);
$members = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

// The form shows what was typed after an error, otherwise what is saved
if ($action === 'edit') {
    $form = $_POST;
} else {
    $form = $company;
    $form['company_name'] = $company['name'];
}

$messages = [
    'saved' => 'Company profile saved.',
    'removed' => 'Member removed from the team.',
    'code' => 'New join code created. The old code no longer works.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';

$title = 'Company';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head detail-head">
        <?= company_logo($company['company_id'], $company['name'], 'lg') ?>
        <div>
            <h1><?= e($company['name']) ?></h1>
            <div class="job-company">
                <?php if ($company['is_verified']): ?>
                    <span class="verified">Verified company</span>
                <?php else: ?>
                    <span class="pending">Waiting for admin verification</span>
                <?php endif; ?>
                <a href="company.php?id=<?= $company['company_id'] ?>">View public page</a>
            </div>
        </div>
    </div>

    <div class="layout-side">
        <section class="card">
            <h2>Company profile</h2>
            <form method="POST" action="company_edit.php" class="form">
                <input type="hidden" name="action" value="edit">
                <div class="<?= isset($errors['company_name']) ? 'has-error' : '' ?>">
                    <label for="company_name">Company name</label>
                    <input type="text" id="company_name" name="company_name" value="<?= e($form['company_name']) ?>">
                    <?= field_error($errors, 'company_name') ?>
                    <?php if ($company['is_verified']): ?>
                        <p class="hint">A new name needs to be verified again. Your jobs are hidden until then.</p>
                    <?php endif; ?>
                </div>
                <div class="form-row">
                    <div class="<?= isset($errors['industry']) ? 'has-error' : '' ?>">
                        <label for="industry">Industry</label>
                        <input type="text" id="industry" name="industry" value="<?= e($form['industry']) ?>">
                        <?= field_error($errors, 'industry') ?>
                    </div>
                    <div class="<?= isset($errors['city']) ? 'has-error' : '' ?>">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" value="<?= e($form['city']) ?>">
                        <?= field_error($errors, 'city') ?>
                    </div>
                </div>
                <div class="<?= isset($errors['website']) ? 'has-error' : '' ?>">
                    <label for="website">Website <span class="muted">(optional)</span></label>
                    <input type="text" id="website" name="website" value="<?= e($form['website']) ?>">
                    <?= field_error($errors, 'website') ?>
                </div>
                <div class="<?= isset($errors['about']) ? 'has-error' : '' ?>">
                    <label for="about">About</label>
                    <textarea id="about" name="about"><?= e($form['about']) ?></textarea>
                    <?= field_error($errors, 'about') ?>
                </div>
                <div><button type="submit" class="btn btn-primary">Save</button></div>
            </form>
        </section>

        <aside class="stack">
            <section class="card">
                <h3 class="card-title">HR team (<?= count($members) ?>)</h3>
                <?php foreach ($members as $m): ?>
                    <div class="entry">
                        <div class="grow">
                            <strong><?= e($m['name']) ?></strong>
                            <?php if ($m['user_id'] == $company['owner_id']): ?>
                                <span class="chip chip-brand">Owner</span>
                            <?php endif; ?>
                            <div class="muted small"><?= e($m['email']) ?></div>
                        </div>
                        <?php if ($isOwner && $m['user_id'] != $userId): ?>
                            <form method="POST" action="company_edit.php" data-confirm="Remove <?= e($m['name']) ?> from the team?">
                                <input type="hidden" name="action" value="remove_member">
                                <input type="hidden" name="user_id" value="<?= $m['user_id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </section>

            <?php if ($isOwner): ?>
                <section class="card">
                    <h3 class="card-title">Join code</h3>
                    <p class="salary-big code"><?= e($company['join_code']) ?></p>
                    <form method="POST" action="company_edit.php"
                        data-confirm="Create a new code? The current one will stop working.">
                        <input type="hidden" name="action" value="new_code">
                        <button type="submit" class="btn btn-ghost btn-sm">New code</button>
                    </form>
                </section>
            <?php endif; ?>
        </aside>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
