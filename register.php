<?php
include_once 'includes/guest_only.php';

$errors = [];
$accountType = $_POST['role'] ?? ($_GET['role'] ?? 'seeker');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    // Validation, all done in PHP
    if (!in_array($accountType, ['seeker', 'hr'])) {
        $errors['role'] = 'Choose how you will use HireUp.';
    }
    if ($fullName === '') {
        $errors['name'] = 'Full name is required.';
    } elseif (!preg_match("/^[a-zA-Z .'-]{3,100}$/", $fullName)) {
        $errors['name'] = 'Use 3 to 100 letters (spaces, dots and apostrophes are fine).';
    }
    if ($email === '') {
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address, like name@example.com.';
    } elseif (strlen($email) > 100) {
        $errors['email'] = 'Use an email address of at most 100 characters.';
    } else {
        $query = mysqli_prepare($conn, 'SELECT user_id FROM users WHERE email = ?');
        mysqli_stmt_bind_param($query, 's', $email);
        mysqli_stmt_execute($query);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($query))) {
            $errors['email'] = 'This email is already registered. Try logging in.';
        }
    }
    if ($phone === '') {
        $errors['phone'] = 'Phone number is required.';
    } elseif (!preg_match('/^08[0-9]{8,11}$/', $phone)) {
        $errors['phone'] = 'Use an Indonesian mobile number: starts with 08, 10 to 13 digits.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'At least 8 characters, with at least one letter and one number.';
    }
    if ($confirm !== $password) {
        $errors['confirm'] = 'The two passwords do not match.';
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $query = mysqli_prepare($conn, 'INSERT INTO users (name, email, password, phone, role) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($query, 'sssss', $fullName, $email, $hash, $phone, $accountType);
        mysqli_stmt_execute($query);
        $newId = mysqli_insert_id($conn);

        // Every job seeker gets an empty profile row to fill in later
        if ($accountType === 'seeker') {
            $query = mysqli_prepare($conn, 'INSERT INTO seeker_profiles (user_id) VALUES (?)');
            mysqli_stmt_bind_param($query, 'i', $newId);
            mysqli_stmt_execute($query);
        }

        // Log the new user in straight away
        session_regenerate_id(true);
        $_SESSION['user_id'] = $newId;
        $_SESSION['name'] = $fullName;
        $_SESSION['role'] = $accountType;
        $_SESSION['company_id'] = null;

        // HR accounts first create or join a company
        if ($accountType === 'hr') {
            header('Location: company_setup.php');
        } else {
            header('Location: dashboard.php?msg=registered');
        }
        exit;
    }
}

$title = 'Create an account';
include 'includes/header.php';
?>

<div class="container">
    <div class="auth auth-wide">
        <div class="card">
            <h1>Create your HireUp account</h1>

            <?php if ($errors): ?>
                <div class="alert alert-error">Please fix the fields marked below.</div>
            <?php endif; ?>

            <form method="POST" action="register.php" class="form">

                <div>
                    <span class="label">I want to</span>
                    <div class="choice-group">
                        <label class="choice">
                            <input type="radio" name="role" value="seeker" <?= $accountType !== 'hr' ? 'checked' : '' ?>>
                            <strong>Find a job</strong>
                            <span>Apply to verified jobs and track every application.</span>
                        </label>
                        <label class="choice">
                            <input type="radio" name="role" value="hr" <?= $accountType === 'hr' ? 'checked' : '' ?>>
                            <strong>Hire for a company</strong>
                            <span>Post jobs and review applicants with your HR team.</span>
                        </label>
                    </div>
                    <?= field_error($errors, 'role') ?>
                </div>

                <div class="<?= isset($errors['name']) ? 'has-error' : '' ?>">
                    <label for="name">Full name</label>
                    <input type="text" id="name" name="name" value="<?= old('name') ?>" autocomplete="name">
                    <?= field_error($errors, 'name') ?>
                </div>

                <div class="form-row">
                    <div class="<?= isset($errors['email']) ? 'has-error' : '' ?>">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" value="<?= old('email') ?>" autocomplete="email">
                        <?= field_error($errors, 'email') ?>
                    </div>
                    <div class="<?= isset($errors['phone']) ? 'has-error' : '' ?>">
                        <label for="phone">Phone number</label>
                        <input type="tel" id="phone" name="phone" value="<?= old('phone') ?>"
                            placeholder="08xxxxxxxxxx" autocomplete="tel">
                        <?= field_error($errors, 'phone') ?>
                    </div>
                </div>

                <div class="form-row">
                    <div class="<?= isset($errors['password']) ? 'has-error' : '' ?>">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" autocomplete="new-password">
                        <?php if (isset($errors['password'])): ?>
                            <?= field_error($errors, 'password') ?>
                        <?php else: ?>
                            <p class="hint">At least 8 characters, letters and numbers.</p>
                        <?php endif; ?>
                    </div>
                    <div class="<?= isset($errors['confirm']) ? 'has-error' : '' ?>">
                        <label for="confirm">Confirm password</label>
                        <input type="password" id="confirm" name="confirm" autocomplete="new-password">
                        <?= field_error($errors, 'confirm') ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Create account</button>
            </form>
        </div>
        <p class="auth-foot">Already have an account? <a href="login.php">Log in</a></p>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
