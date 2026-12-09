<?php
include 'includes/session.php';

// Optional filters (GET): city and job type
$city = trim($_GET['city'] ?? '');
$type = $_GET['type'] ?? '';

$where = [VISIBLE_JOB];
$types = '';
$params = [];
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
$whereSql = implode(' AND ', $where);

// Average range per category, calculated from every open job (possible because salary is required)
$query = mysqli_prepare($conn, "SELECT cat.category_id, cat.name, COUNT(*) AS jobs,
        AVG(j.salary_min) AS avg_min, AVG(j.salary_max) AS avg_max,
        MIN(j.salary_min) AS lowest, MAX(j.salary_max) AS highest
    FROM jobs j
    JOIN companies c ON c.company_id = j.company_id
    JOIN categories cat ON cat.category_id = j.category_id
    WHERE $whereSql
    GROUP BY cat.category_id
    ORDER BY avg_max DESC");
if ($params) {
    mysqli_stmt_bind_param($query, $types, ...$params);
}
mysqli_stmt_execute($query);
$rows = mysqli_fetch_all(mysqli_stmt_get_result($query), MYSQLI_ASSOC);

// The longest bar = the highest salary in the table; every bar is drawn relative to it
$scale = 0;
$totalJobs = 0;
foreach ($rows as $row) {
    $scale = max($scale, $row['highest']);
    $totalJobs += $row['jobs'];
}

$cities = mysqli_fetch_all(mysqli_query($conn, "SELECT DISTINCT j.city FROM jobs j JOIN companies c ON c.company_id = j.company_id
    WHERE " . VISIBLE_JOB . " ORDER BY j.city"), MYSQLI_ASSOC);

function percent($value, $scale)
{
    return $scale ? round($value / $scale * 100, 1) : 0;
}

$title = 'Salary insights';
include 'includes/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Salary insights</h1>
        <p>What jobs on HireUp pay per month, by category. Every job here must publish its salary range, so these numbers come straight from <?= $totalJobs ?> open jobs. No guessing.</p>
    </div>

    <form class="filters" method="get" action="salaries.php">
        <div class="filters-more">
            <select name="city" aria-label="City">
                <option value="">All cities</option>
                <?php foreach ($cities as $c): ?>
                    <option value="<?= e($c['city']) ?>" <?= $city === $c['city'] ? 'selected' : '' ?>><?= e($c['city']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="type" aria-label="Job type">
                <option value="">All job types</option>
                <?php foreach (JOB_TYPES as $t): ?>
                    <option value="<?= $t ?>" <?= $type === $t ? 'selected' : '' ?>><?= $t ?></option>
                <?php endforeach; ?>
            </select>
            <div class="filters-actions">
                <a href="salaries.php" class="btn btn-ghost">Clear</a>
                <button type="submit" class="btn btn-primary">Show</button>
            </div>
        </div>
    </form>

    <?php if (!$rows): ?>
        <div class="card empty">
            <h3>No open jobs for this combination</h3>
            <p>Try another city or job type.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th class="num">Open jobs</th>
                        <th class="num">Typical range</th>
                        <th class="range-cell">Range compared</th>
                        <th class="num">Lowest to highest</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><a href="jobs.php?category=<?= $row['category_id'] ?><?= $city !== '' ? '&city=' . urlencode($city) : '' ?>"><?= e($row['name']) ?></a></td>
                            <td class="num"><?= $row['jobs'] ?></td>
                            <!-- averages rounded to the nearest Rp 100.000 so they read like real salary talk -->
                            <td class="num"><strong><?= format_salary(round($row['avg_min'], -5), round($row['avg_max'], -5)) ?></strong></td>
                            <td class="range-cell">
                                <div class="range-track" title="Average lowest to average highest salary">
                                    <span class="range-fill" style="left: <?= percent($row['avg_min'], $scale) ?>%; width: <?= percent($row['avg_max'] - $row['avg_min'], $scale) ?>%"></span>
                                </div>
                            </td>
                            <td class="num muted"><?= format_salary($row['lowest'], $row['highest']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="hint" style="margin-top: 12px">Typical range = average of the lowest and highest pay posted in that category. Internship and freelance amounts are monthly allowances or usual monthly totals.</p>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
