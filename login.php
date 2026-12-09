<?php
include 'includes/guest_only.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '') {
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($password === '') {
        $errors['password'] = 'Password is required.';
    }

    if (!$errors) {
        $query = mysqli_prepare($conn, 'SELECT user_id, name, password FROM users WHERE email = ?');
        mysqli_stmt_bind_param($query, 's', $email);
        mysqli_stmt_execute($query);
        $found = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

        // Same message for "no such email" and "wrong password", so nobody can probe which emails exist
        if (!$found || !password_verify($password, $found['password'])) {
            $errors['login'] = 'Email or password is wrong.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $found['user_id'];

            if (isset($_POST['remember'])) {
                remember_me($conn, $found['user_id']);
            }

            flash('success', 'Welcome back, ' . $found['name'] . '.');
            redirect('dashboard.php');
        }
    }
}

$title = 'Log in';
include 'includes/header.php';
?>

<div class="container">
    <div class="auth">
        <div class="card">
            <h1>Log in to HireUp</h1>
            <p class="muted">Job seekers, company HR and admins all log in here.</p>

            <?php if (isset($errors['login'])): ?>
                <div class="alert alert-error"><?= e($errors['login']) ?></div>
            <?php endif; ?>

            <form method="post" class="form" novalidate>
                <?= csrf_field() ?>

                <div class="<?= isset($errors['email']) ? 'has-error' : '' ?>">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= old('email') ?>" autocomplete="email">
                    <?= field_error($errors, 'email') ?>
                </div>

                <div class="<?= isset($errors['password']) ? 'has-error' : '' ?>">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" autocomplete="current-password">
                    <?= field_error($errors, 'password') ?>
                </div>

                <label class="check">
                    <input type="checkbox" name="remember" value="1" <?= isset($_POST['remember']) ? 'checked' : '' ?>>
                    Remember me for 7 days
                </label>

                <button type="submit" class="btn btn-primary btn-block">Log in</button>
            </form>
        </div>
        <p class="auth-foot">New to HireUp? <a href="register.php">Create an account</a></p>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
