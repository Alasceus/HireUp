<?php
include_once 'includes/guest_only.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if ($email === '') {
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($password === '') {
        $errors['password'] = 'Password is required.';
    }

    if (empty($errors)) {
        $query = mysqli_prepare($conn, 'SELECT user_id, name, password, role, company_id FROM users WHERE email = ?');
        mysqli_stmt_bind_param($query, 's', $email);
        mysqli_stmt_execute($query);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

        // Same message for "no such email" and "wrong password", so nobody can guess which emails exist
        if (!$user || !password_verify($password, $user['password'])) {
            $errors['login'] = 'Email or password is wrong.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['company_id'] = $user['company_id'];

            // Remember me: a random 64-character code, saved in the database and in a 7-day cookie
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                $query = mysqli_prepare($conn, 'UPDATE users SET remember_token = ? WHERE user_id = ?');
                mysqli_stmt_bind_param($query, 'si', $token, $user['user_id']);
                mysqli_stmt_execute($query);
                setcookie('remember', $token, time() + (7 * 24 * 60 * 60));
            }

            header('Location: dashboard.php');
            exit;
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

            <?php if (isset($errors['login'])): ?>
                <div class="alert alert-error"><?= e($errors['login']) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" class="form">
                <div class="<?= isset($errors['email']) ? 'has-error' : '' ?>">
                    <label for="email">Email</label>
                    <input type="text" id="email" name="email" value="<?= old('email') ?>">
                    <?= field_error($errors, 'email') ?>
                </div>

                <div class="<?= isset($errors['password']) ? 'has-error' : '' ?>">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password">
                    <?= field_error($errors, 'password') ?>
                </div>

                <label class="check">
                    <input type="checkbox" name="remember"> Remember me for 7 days
                </label>

                <button type="submit" class="btn btn-primary btn-block">Log in</button>
            </form>
        </div>
        <p class="auth-foot">New to HireUp? <a href="register.php">Create an account</a></p>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
