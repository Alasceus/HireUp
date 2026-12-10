<?php
include_once 'includes/admin_only.php';

// Delete an account (DELETE). Never: yourself, another admin, or a company owner (the company would lose its owner).
// A seeker's profile, applications and saved jobs go with it (ON DELETE CASCADE).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $query = mysqli_prepare($conn, "DELETE FROM users WHERE user_id = ? AND role <> 'admin'
        AND user_id NOT IN (SELECT owner_id FROM companies WHERE owner_id IS NOT NULL)");
    mysqli_stmt_bind_param($query, 'i', $_POST['user_id']);
    mysqli_stmt_execute($query);
    if (mysqli_stmt_affected_rows($query) > 0) {
        header('Location: admin_users.php?msg=deleted');
    } else {
        header('Location: admin_users.php?msg=not_deleted');
    }
    exit;
}

// Search and role filter come from the URL (GET)
$q = trim($_GET['q'] ?? '');
$roleFilter = $_GET['role'] ?? '';
$like = '%' . $q . '%';

$query = mysqli_prepare($conn, "SELECT u.user_id, u.name, u.email, u.phone, u.role, u.created_at, c.name AS company_name,
        (SELECT COUNT(*) FROM companies o WHERE o.owner_id = u.user_id) AS owns_company,
        (SELECT COUNT(*) FROM applications a WHERE a.user_id = u.user_id) AS applications
    FROM users u LEFT JOIN companies c ON c.company_id = u.company_id
    WHERE (? = '' OR u.name LIKE ? OR u.email LIKE ?)
      AND (? = '' OR u.role = ?)
    ORDER BY u.created_at DESC
    LIMIT 100");
mysqli_stmt_bind_param($query, 'sssss', $q, $like, $like, $roleFilter, $roleFilter);
mysqli_stmt_execute($query);
$users = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$roleLabels = ['seeker' => 'Job seeker', 'hr' => 'Company HR', 'admin' => 'Admin'];
$success = ($_GET['msg'] ?? '') === 'deleted' ? 'Account deleted.' : '';
$error = ($_GET['msg'] ?? '') === 'not_deleted' ? 'This account can\'t be deleted (admin or company owner).' : '';

$title = 'Users';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Users</h1>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form class="filters" method="GET" action="admin_users.php">
        <div class="filters-more">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name or email" aria-label="Search">
            <select name="role" aria-label="Role">
                <option value="">All roles</option>
                <?php foreach ($roleLabels as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $roleFilter === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <div class="filters-actions">
                <a href="admin_users.php" class="btn btn-ghost">Clear</a>
                <button type="submit" class="btn btn-primary">Search</button>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead><tr><th>Name</th><th>Role</th><th>Company</th><th>Joined</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><strong><?= e($u['name']) ?></strong><div class="small muted"><?= e($u['email']) ?></div></td>
                        <td>
                            <?= $roleLabels[$u['role']] ?>
                            <?php if ($u['owns_company']): ?><span class="chip chip-brand">Owner</span><?php endif; ?>
                        </td>
                        <td class="small"><?= $u['company_name'] ? e($u['company_name']) : '<span class="muted">None</span>' ?></td>
                        <td class="small"><?= format_date($u['created_at']) ?></td>
                        <td class="row-actions">
                            <?php if ($u['role'] !== 'admin' && !$u['owns_company']): ?>
                                <?php
                                $confirm = 'Delete ' . $u['name'] . '?';
                                if ($u['applications']) {
                                    $confirm .= ' Their ' . $u['applications'] . ' application(s) will be deleted too.';
                                }
                                ?>
                                <form method="POST" action="admin_users.php" data-confirm="<?= e($confirm) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (count($users) === 100): ?>
        <p class="hint mt-sm">Showing the newest 100. Search to narrow it down.</p>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
