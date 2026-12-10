<?php
include_once 'includes/session.php';

// Optional filters (GET): city and job type; an empty filter matches every job
$city = $_GET['city'] ?? '';
$type = $_GET['type'] ?? '';

// Average range per category, calculated from every open job (possible because salary is required)
$query = mysqli_prepare($conn, "SELECT cat.category_id, cat.name, COUNT(*) AS jobs,
        AVG(j.salary_min) AS avg_min, AVG(j.salary_max) AS avg_max,
        MIN(j.salary_min) AS lowest, MAX(j.salary_max) AS highest
    FROM jobs j
    JOIN companies c ON c.company_id = j.company_id
    JOIN categories cat ON cat.category_id = j.category_id
    WHERE " . VISIBLE_JOB . "
      AND (? = '' OR j.city = ?)
      AND (? = '' OR j.job_type = ?)
    GROUP BY cat.category_id
    ORDER BY avg_max DESC");
mysqli_stmt_bind_param($query, 'ssss', $city, $city, $type, $type);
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
        <p>Monthly pay per category, from <?= $totalJobs ?> open jobs.</p>
    </div>

    <form class="filters" method="GET" action="salaries.php">
        <div class="filters-more">
            <select name="city" aria-label="City">
                <option value="">All cities</option>
                <?php foreach ($cities as $c): ?>
                    <option value="<?= e($c['city']) ?>" <?= $city === $c['city'] ? 'selected' : '' ?>>
                        <?= e($c['city']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="type" aria-label="Job type">
                <option value="">All job types</option>
                <?php foreach ($jobTypes as $t): ?>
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
                            <td><a href="jobs.php?category=<?= $row['category_id'] ?>"><?= e($row['name']) ?></a></td>
                            <td class="num"><?= $row['jobs'] ?></td>
                            <!-- averages rounded to the nearest Rp 100.000 so they read like real salary talk -->
                            <td class="num">
                                <strong><?= format_salary(round($row['avg_min'], -5), round($row['avg_max'], -5)) ?></strong>
                            </td>
                            <td class="range-cell">
                                <div class="range-track" title="Average lowest to average highest salary">
                                    <?php
                                    $left = percent($row['avg_min'], $scale);
                                    $width = percent($row['avg_max'] - $row['avg_min'], $scale);
                                    ?>
                                    <span class="range-fill" style="left: <?= $left ?>%; width: <?= $width ?>%"></span>
                                </div>
                            </td>
                            <td class="num muted"><?= format_salary($row['lowest'], $row['highest']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="hint mt-md">
            Typical range: the average lowest and highest pay. Internship and freelance pay are monthly amounts.
        </p>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
