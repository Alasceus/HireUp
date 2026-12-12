<?php
include_once 'includes/session.php';

// Search and filters come from the URL (GET): it only reads data, so a search can be bookmarked and shared
$q = trim($_GET['q'] ?? '');
$category = $_GET['category'] ?? '';
$city = $_GET['city'] ?? '';
$type = $_GET['type'] ?? '';
$mode = $_GET['mode'] ?? '';
$salary = $_GET['salary'] ?? '';
$fresh = isset($_GET['fresh']) ? 1 : 0;
$disability = isset($_GET['disability']) ? 1 : 0;
$sort = $_GET['sort'] ?? 'newest';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$categories = mysqli_fetch_all(mysqli_query($conn, 'SELECT category_id, name FROM categories ORDER BY name'), MYSQLI_ASSOC);
$cities = mysqli_fetch_all(mysqli_query($conn, "SELECT DISTINCT j.city FROM jobs j JOIN companies c ON c.company_id = j.company_id
    WHERE " . VISIBLE_JOB . " ORDER BY j.city"), MYSQLI_ASSOC);
$salaryOptions = [
    3000000 => 'Rp 3 million+',
    5000000 => 'Rp 5 million+',
    8000000 => 'Rp 8 million+',
    10000000 => 'Rp 10 million+',
];

// One fixed WHERE for every search. "(? = '' OR ...)" means: an empty filter matches every job.
$where = VISIBLE_JOB . "
    AND (? = '' OR j.title LIKE ? OR c.name LIKE ? OR j.requirements LIKE ?)
    AND (? = '' OR j.category_id = ?)
    AND (? = '' OR j.city = ?)
    AND (? = '' OR j.job_type = ?)
    AND (? = '' OR j.work_mode = ?)
    AND (? = '' OR j.salary_max >= ?)
    AND (? = 0 OR j.is_fresh_grad = 1)
    AND (? = 0 OR j.is_disability_friendly = 1)";
$like = '%' . $q . '%';

// How many jobs match (for "63 jobs found" and the page links)
$query = mysqli_prepare($conn, "SELECT COUNT(*) AS total
    FROM jobs j JOIN companies c ON c.company_id = j.company_id WHERE $where");
mysqli_stmt_bind_param($query, 'ssssssssssssssii', $q, $like, $like, $like, $category, $category, $city, $city,
    $type, $type, $mode, $mode, $salary, $salary, $fresh, $disability);
mysqli_stmt_execute($query);
$total = mysqli_fetch_assoc(mysqli_stmt_get_result($query))['total'];
$pages = max(1, ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

// One page of results; the sort is picked from two fixed options, never typed into the SQL
$orderBy = $sort === 'salary' ? 'j.salary_max DESC' : 'j.created_at DESC';
$query = mysqli_prepare($conn, "SELECT j.job_id, j.title, j.job_type, j.work_mode, j.city,
        j.salary_min, j.salary_max, j.is_fresh_grad, j.is_disability_friendly, j.has_bpjs, j.created_at,
        c.company_id, c.name AS company_name, c.is_verified
    FROM jobs j JOIN companies c ON c.company_id = j.company_id
    WHERE $where ORDER BY $orderBy LIMIT ? OFFSET ?");
mysqli_stmt_bind_param($query, 'ssssssssssssssiiii', $q, $like, $like, $like, $category, $category, $city, $city,
    $type, $type, $mode, $mode, $salary, $salary, $fresh, $disability, $perPage, $offset);
mysqli_stmt_execute($query);
$jobs = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

$stats = response_stats($conn);

// A link to another page (or sort) that keeps the current filters
function jobs_url($changes)
{
    return 'jobs.php?' . http_build_query(array_merge($_GET, $changes));
}

$title = 'Find jobs';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Find a job</h1>
    </div>

    <form class="filters" method="GET" action="jobs.php">
        <div class="filters-main">
            <input type="search" name="q" value="<?= e($q) ?>"
                placeholder="Job title, skill or company" aria-label="Keyword">
            <select name="category" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= $c['category_id'] ?>" <?= $category == $c['category_id'] ? 'selected' : '' ?>>
                        <?= e($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="city" aria-label="City">
                <option value="">All cities</option>
                <?php foreach ($cities as $c): ?>
                    <option value="<?= e($c['city']) ?>" <?= $city === $c['city'] ? 'selected' : '' ?>>
                        <?= e($c['city']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="salary" aria-label="Minimum salary">
                <option value="">Any salary</option>
                <?php foreach ($salaryOptions as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $salary == $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filters-more">
            <select name="type" aria-label="Job type">
                <option value="">Any job type</option>
                <?php foreach ($jobTypes as $t): ?>
                    <option value="<?= $t ?>" <?= $type === $t ? 'selected' : '' ?>><?= $t ?></option>
                <?php endforeach; ?>
            </select>
            <select name="mode" aria-label="Work mode">
                <option value="">Onsite, hybrid or remote</option>
                <?php foreach ($workModes as $m): ?>
                    <option value="<?= $m ?>" <?= $mode === $m ? 'selected' : '' ?>><?= $m ?></option>
                <?php endforeach; ?>
            </select>
            <label class="check">
                <input type="checkbox" name="fresh" value="1" <?= $fresh ? 'checked' : '' ?>>
                Fresh-grad friendly
            </label>
            <label class="check">
                <input type="checkbox" name="disability" value="1" <?= $disability ? 'checked' : '' ?>>
                Disability friendly
            </label>
            <div class="filters-actions">
                <a href="jobs.php" class="btn btn-ghost">Clear</a>
                <button type="submit" class="btn btn-primary">Apply filters</button>
            </div>
        </div>
    </form>

    <div class="result-bar">
        <span><strong><?= $total ?></strong> job<?= $total == 1 ? '' : 's' ?> found</span>
        <span class="sort-links">
            Sort by
            <?php if ($sort !== 'salary'): ?>
                <strong>Newest</strong>
                <a href="<?= e(jobs_url(['sort' => 'salary', 'page' => 1])) ?>">Highest salary</a>
            <?php else: ?>
                <a href="<?= e(jobs_url(['sort' => 'newest', 'page' => 1])) ?>">Newest</a>
                <strong>Highest salary</strong>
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
                <?php if ($page > 1): ?><a href="<?= e(jobs_url(['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
                <?php for ($p = 1; $p <= $pages; $p++): ?>
                    <?php if ($p === $page): ?>
                        <span class="current"><?= $p ?></span>
                    <?php else: ?>
                        <a href="<?= e(jobs_url(['page' => $p])) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $pages): ?><a href="<?= e(jobs_url(['page' => $page + 1])) ?>">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
