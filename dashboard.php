<?php
include 'includes/login_required.php';

// One address for every role; each role gets its own view
if ($role === 'hr' && !$companyId) {
    redirect('company_setup.php');
}

$title = 'Dashboard';
include 'includes/header.php';

if ($role === 'seeker') {
    include 'views/dashboard_seeker.php';
} elseif ($role === 'hr') {
    include 'views/dashboard_hr.php';
} else {
    include 'views/dashboard_admin.php';
}

include 'includes/footer.php';
