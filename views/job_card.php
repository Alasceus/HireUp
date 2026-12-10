<?php
// One job in a list. Needs $job (a row from a jobs + companies query) and $stats (from response_stats()).
$resp = response_label($stats[$job['company_id']] ?? null);
?>
<article class="job-card">
    <?= company_logo($job['company_id'], $job['company_name']) ?>

    <div>
        <h3><a href="job.php?id=<?= $job['job_id'] ?>"><?= e($job['title']) ?></a></h3>
        <div class="job-company">
            <a href="company.php?id=<?= $job['company_id'] ?>"><?= e($job['company_name']) ?></a>
            <?php if ($job['is_verified']): ?><span class="verified">Verified</span><?php endif; ?>
        </div>
        <div class="chips">
            <span class="chip"><?= e($job['job_type']) ?></span>
            <span class="chip"><?= e($job['work_mode']) ?></span>
            <span class="chip"><?= e($job['city']) ?></span>
            <?php if ($job['is_fresh_grad']): ?><span class="chip chip-brand">Fresh-grad friendly</span><?php endif; ?>
            <?php if ($job['is_disability_friendly']): ?>
                <span class="chip chip-info">Disability friendly</span>
            <?php endif; ?>
            <?php if ($job['has_bpjs']): ?><span class="chip chip-good">BPJS</span><?php endif; ?>
        </div>
    </div>

    <div class="job-side">
        <div class="salary"><?= format_salary($job['salary_min'], $job['salary_max']) ?><small>per month</small></div>
        <span class="response response-<?= $resp['level'] ?>"
            title="Share of applicants this company answered within 14 days, and how many days it usually takes">
            <?= e($resp['text']) ?>
        </span>
        <span class="job-foot">Posted <?= time_ago($job['created_at']) ?></span>
    </div>
</article>
