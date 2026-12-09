<!-- Searching only reads data, so the form uses GET: the result page can be bookmarked and shared -->
<form class="search-bar" method="GET" action="jobs.php">
    <input type="search" name="q" placeholder="Job title, skill or company" aria-label="Keyword">
    <select name="city" aria-label="City">
        <option value="">All cities</option>
        <?php foreach ($cities as $c): ?>
            <option value="<?= e($c['city']) ?>"><?= e($c['city']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-primary">Search jobs</button>
</form>

<div class="quick-links">
    <a href="jobs.php?fresh=1">Fresh-grad friendly</a>
    <a href="jobs.php?type=Internship">Internships</a>
    <a href="jobs.php?mode=Remote">Remote</a>
    <a href="jobs.php?disability=1">Disability friendly</a>
</div>
