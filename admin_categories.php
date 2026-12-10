<?php
include_once 'includes/admin_only.php';

$errors = [];
$action = $_POST['action'] ?? '';

// Same name check for adding and renaming: required, short, and not used by another category
function category_error($conn, $categoryName, $ignoreId)
{
    if ($categoryName === '' || strlen($categoryName) > 60) {
        return 'Category name is required (max 60 characters).';
    }
    $query = mysqli_prepare($conn, 'SELECT category_id FROM categories WHERE name = ? AND category_id <> ?');
    mysqli_stmt_bind_param($query, 'si', $categoryName, $ignoreId);
    mysqli_stmt_execute($query);
    if (mysqli_fetch_assoc(mysqli_stmt_get_result($query))) {
        return 'A category with this name already exists.';
    }
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $categoryName = trim($_POST['name'] ?? '');

    if ($action === 'add') {
        $error = category_error($conn, $categoryName, 0);
        if ($error) {
            $errors['add'] = $error;
        } else {
            $query = mysqli_prepare($conn, 'INSERT INTO categories (name) VALUES (?)');
            mysqli_stmt_bind_param($query, 's', $categoryName);
            mysqli_stmt_execute($query);
            header('Location: admin_categories.php?msg=added');
            exit;
        }
    }

    if ($action === 'rename') {
        $id = $_POST['category_id'] ?? 0;
        $error = category_error($conn, $categoryName, $id);
        if ($error) {
            $errors['rename_' . $id] = $error;
        } else {
            $query = mysqli_prepare($conn, 'UPDATE categories SET name = ? WHERE category_id = ?');
            mysqli_stmt_bind_param($query, 'si', $categoryName, $id);
            mysqli_stmt_execute($query);
            header('Location: admin_categories.php?msg=renamed');
            exit;
        }
    }

    // Delete only a category no job uses (the database would refuse anyway: ON DELETE RESTRICT)
    if ($action === 'delete') {
        $query = mysqli_prepare($conn, 'SELECT COUNT(*) AS total FROM jobs WHERE category_id = ?');
        mysqli_stmt_bind_param($query, 'i', $_POST['category_id']);
        mysqli_stmt_execute($query);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($query))['total'] > 0) {
            header('Location: admin_categories.php?msg=in_use');
            exit;
        }
        $query = mysqli_prepare($conn, 'DELETE FROM categories WHERE category_id = ?');
        mysqli_stmt_bind_param($query, 'i', $_POST['category_id']);
        mysqli_stmt_execute($query);
        header('Location: admin_categories.php?msg=deleted');
        exit;
    }
}

$categories = mysqli_fetch_all(mysqli_query($conn, 'SELECT cat.category_id, cat.name, COUNT(j.job_id) AS jobs
    FROM categories cat LEFT JOIN jobs j ON j.category_id = cat.category_id
    GROUP BY cat.category_id ORDER BY cat.name'), MYSQLI_ASSOC);

$messages = [
    'added' => 'Category added.',
    'renamed' => 'Category renamed.',
    'deleted' => 'Category deleted.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';
$error = ($_GET['msg'] ?? '') === 'in_use' ? 'This category still has jobs, so it can\'t be deleted. Rename it instead.' : '';

$title = 'Categories';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Categories</h1>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="layout-side">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th class="num">Jobs</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td>
                                <?php $renameError = isset($errors['rename_' . $cat['category_id']]); ?>
                                <form method="POST" action="admin_categories.php" class="inline-form <?= $renameError ? 'has-error' : '' ?>">
                                    <input type="hidden" name="action" value="rename">
                                    <input type="hidden" name="category_id" value="<?= $cat['category_id'] ?>">
                                    <input type="text" name="name" value="<?= e($cat['name']) ?>" aria-label="Category name">
                                    <button type="submit" class="btn btn-ghost btn-sm">Rename</button>
                                </form>
                                <?= field_error($errors, 'rename_' . $cat['category_id']) ?>
                            </td>
                            <td class="num"><a href="jobs.php?category=<?= $cat['category_id'] ?>"><?= $cat['jobs'] ?></a></td>
                            <td class="row-actions">
                                <?php if ($cat['jobs'] == 0): ?>
                                    <form method="POST" action="admin_categories.php" data-confirm="Delete this category?">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="category_id" value="<?= $cat['category_id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <aside class="card">
            <h3 class="card-title">Add a category</h3>
            <form method="POST" action="admin_categories.php" class="form">
                <input type="hidden" name="action" value="add">
                <div class="<?= isset($errors['add']) ? 'has-error' : '' ?>">
                    <label for="name">Name</label>
                    <input type="text" id="name" name="name" value="<?= $action === 'add' ? old('name') : '' ?>">
                    <?= field_error($errors, 'add') ?>
                </div>
                <button type="submit" class="btn btn-primary">Add</button>
            </form>
        </aside>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
