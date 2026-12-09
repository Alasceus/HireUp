<?php
include 'includes/session.php';

// Search and filters come from the URL (GET): reading only, so results can be bookmarked and shared
$q = trim($_GET['q'] ?? '');
$category = (int) ($_GET['category'] ?? 0);
$city = trim($_GET['city'] ?? '');
$type = $_GET['type'] ?? '';
$mode = $_GET['mode'] ?? '';
$minSalary = (int) ($_GET['salary'] ?? 0);
$fresh = isset($_GET['fresh']);
$disability = isset($_GET['disability']);
$sort = ($_GET['sort'] ?? '') === 'salary' ? 'salary' : 'newest';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$categories = mysqli_fetch_all(mysqli_query($conn, 'SELECT category_id, name FROM categories ORDER BY name'), MYSQLI_ASSOC);
$cities = mysqli_fetch_all(mysqli_query($conn, "SELECT DISTINCT j.city FROM jobs j JOIN companies c ON c.company_id = j.company_id
    WHERE " . VISIBLE_JOB . " ORDER BY j.city"), MYSQLI_ASSOC);
$salaryOptions = [3000000 => 'Rp 3 million+', 5000000 => 'Rp 5 million+', 8000000 => 'Rp 8 million+', 10000000 => 'Rp 10 million+'];

// Build the WHERE part step by step; every value goes in as a ? placeholder (no SQL injection)
$where = [VISIBLE_JOB];
$types = '';
$params = [];

if ($q !== '') {
    $where[] = '(j.title LIKE ? OR j.description LIKE ? OR c.name LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'sss';
    array_push($params, $like, $like, $like);
}
if ($category > 0) {
    $where[] = 'j.category_id = ?';
    $types .= 'i';
    $params[] = $category;
}
if ($city !== '') {
    $where[] = 'j.city = ?';
    $types .= 's';
    $params[] = $city;
}
if (in_array($type, JOB_TYPES)) {
    $where[] = 'j.job_type = ?';
    $types .= 's';
    $params[] = $type;
}
if (in_array($mode, WORK_MODES)) {
    $where[] = 'j.work_mode = ?';
    $types .= 's';
    $params[] = $mode;
}
if (isset($salaryOptions[$minSalary])) {
    // a job qualifies if its range reaches the chosen amount
    $where[] = 'j.salary_max >= ?';
    $types .= 'i';
    $params[] = $minSalary;
}
if ($fresh) {
    $where[] = 'j.is_fresh_grad = 1';
}
if ($disability) {
    $where[] = 'j.is_disability_friendly = 1';
}
$whereSql = implode(' AND ', $where);

// Total matches, for the result count and the page links
$query = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM jobs j JOIN companies c ON c.company_id = j.company_id WHERE $whereSql");
if ($params) {
    mysqli_stmt_bind_param($query, $types, ...$params);
}
mysqli_stmt_execute($query);
$total = mysqli_fetch_assoc(mysqli_stmt_get_result($query))['total'];
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);

// One page of results
$orderBy = $sort === 'salary' ? 'j.salary_max DESC, j.created_at DESC' : 'j.created_at DESC';
$query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.job_type, j.work_mode, j.city, j.salary_min, j.salary_max, j.is_fresh_grad,
        j.is_disability_friendly, j.has_bpjs, j.created_at, c.company_id, c.name AS company_name, c.is_verified
    FROM jobs j JOIN companies c ON c.company_id = j.company_id
    WHERE $whereSql ORDER BY $orderBy LIMIT ? OFFSET ?");
$offset = ($page - 1) * $perPage;
$pageTypes = $types . 'ii';
$pageParams = array_merge($params, [$perPage, $offset]);
mysqli_stmt_bind_param($query, $pageTypes, ...$pageParams);
mysqli_stmt_execute($query);
$jobs = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$stats = response_stats($conn);

// Page links keep the current filters and only change the page number
function page_url($number)
{
    return 'jobs.php?' . http_build_query(array_merge($_GET, ['page' => $number]));
}

$title = 'Find jobs';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Find a job</h1>
        <p>Every job here comes from a company our admin has verified, and every job shows its salary range.</p>
    </div>

    <form class="filters" method="get" action="jobs.php">
        <div class="filters-main">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Job title, skill or company" aria-label="Keyword">
            <select name="category" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= $c['category_id'] ?>" <?= $category === (int) $c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="city" aria-label="City">
                <option value="">All cities</option>
                <?php foreach ($cities as $c): ?>
                    <option value="<?= e($c['city']) ?>" <?= $city === $c['city'] ? 'selected' : '' ?>><?= e($c['city']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="salary" aria-label="Minimum salary">
                <option value="">Any salary</option>
                <?php foreach ($salaryOptions as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $minSalary === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filters-more">
            <select name="type" aria-label="Job type">
                <option value="">Any job type</option>
                <?php foreach (JOB_TYPES as $t): ?>
                    <option value="<?= $t ?>" <?= $type === $t ? 'selected' : '' ?>><?= $t ?></option>
                <?php endforeach; ?>
            </select>
            <select name="mode" aria-label="Work mode">
                <option value="">Onsite, hybrid or remote</option>
                <?php foreach (WORK_MODES as $m): ?>
                    <option value="<?= $m ?>" <?= $mode === $m ? 'selected' : '' ?>><?= $m ?></option>
                <?php endforeach; ?>
            </select>
            <label class="check"><input type="checkbox" name="fresh" value="1" <?= $fresh ? 'checked' : '' ?>> Fresh-grad friendly</label>
            <label class="check"><input type="checkbox" name="disability" value="1" <?= $disability ? 'checked' : '' ?>> Disability friendly</label>
            <div class="filters-actions">
                <a href="jobs.php" class="btn btn-ghost">Clear</a>
                <button type="submit" class="btn btn-primary">Apply filters</button>
            </div>
        </div>
    </form>

    <div class="result-bar">
        <span><strong><?= $total ?></strong> job<?= $total == 1 ? '' : 's' ?> found</span>
        <span>
            Sort:
            <?php if ($sort === 'newest'): ?>
                <strong>Newest</strong> · <a href="<?= e('jobs.php?' . http_build_query(array_merge($_GET, ['sort' => 'salary', 'page' => 1]))) ?>">Highest salary</a>
            <?php else: ?>
                <a href="<?= e('jobs.php?' . http_build_query(array_merge($_GET, ['sort' => 'newest', 'page' => 1]))) ?>">Newest</a> · <strong>Highest salary</strong>
            <?php endif; ?>
        </span>
    </div>

    <?php if (!$jobs): ?>
        <div class="card empty">
            <h3>No jobs match these filters</h3>
            <p>Try fewer filters, or another city or category.</p>
            <a href="jobs.php" class="btn btn-ghost">Clear all filters</a>
        </div>
    <?php else: ?>
        <div class="job-list">
            <?php foreach ($jobs as $job): ?>
                <?php include 'views/job_card.php'; ?>
            <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pagination" aria-label="Pages">
                <?php if ($page > 1): ?><a href="<?= e(page_url($page - 1)) ?>">Previous</a><?php endif; ?>
                <?php for ($p = 1; $p <= $pages; $p++): ?>
                    <?php if ($p === $page): ?>
                        <span class="current"><?= $p ?></span>
                    <?php else: ?>
                        <a href="<?= e(page_url($p)) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $pages): ?><a href="<?= e(page_url($page + 1)) ?>">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
