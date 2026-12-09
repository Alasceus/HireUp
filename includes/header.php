<?php
include_once __DIR__ . '/session.php';

$title = $title ?? 'HireUp';
$current = basename($_SERVER['PHP_SELF']);
$roleLabels = ['seeker' => 'Job seeker', 'hr' => 'Company HR', 'admin' => 'Admin'];

// Top navigation links: [file, label], depending on the role
$links = [['jobs.php', 'Find jobs'], ['salaries.php', 'Salary insights']];
if ($role === 'seeker') {
    $links[] = ['dashboard.php', 'Dashboard'];
    $links[] = ['applications.php', 'Applications'];
    $links[] = ['saved.php', 'Saved'];
    $links[] = ['profile.php', 'Profile'];
} elseif ($role === 'hr') {
    $links[] = ['dashboard.php', 'Dashboard'];
    $links[] = ['manage_jobs.php', 'Jobs'];
    $links[] = ['company_edit.php', 'Company'];
} elseif ($role === 'admin') {
    $links[] = ['dashboard.php', 'Dashboard'];
    $links[] = ['admin_companies.php', 'Companies'];
    $links[] = ['admin_reports.php', 'Reports'];
    $links[] = ['admin_users.php', 'Users'];
    $links[] = ['admin_categories.php', 'Categories'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | HireUp</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<header class="topbar">
    <div class="container topbar-inner">
        <a href="index.php" class="brand">Hire<span>Up</span></a>

        <button class="nav-toggle" type="button">Menu</button>

        <nav class="site-nav">
            <div class="nav-links">
                <?php foreach ($links as $link): ?>
                    <a href="<?= $link[0] ?>" class="<?= $current === $link[0] ? 'active' : '' ?>"><?= $link[1] ?></a>
                <?php endforeach; ?>
            </div>

            <div class="nav-account">
                <?php if ($role === 'guest'): ?>
                    <a href="login.php" class="btn btn-ghost">Log in</a>
                    <a href="register.php" class="btn btn-primary">Sign up</a>
                <?php else: ?>
                    <span class="nav-user">
                        <span class="nav-user-name"><?= e($name) ?></span>
                        <span class="nav-user-role"><?= $roleLabels[$role] ?></span>
                    </span>
                    <a href="logout.php" class="btn btn-ghost">Log out</a>
                <?php endif; ?>
            </div>
        </nav>
    </div>
</header>

<?php if (!empty($success)): ?>
    <div class="container">
        <div class="alert alert-success"><?= e($success) ?></div>
    </div>
<?php endif; ?>

<main>
