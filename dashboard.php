<?php
include_once 'includes/login_required.php';

// HR without a company must set one up first
if ($role === 'hr' && !$companyId) {
    header('Location: company_setup.php');
    exit;
}

// Success message after a redirect (?msg=...)
$messages = [
    'registered' => 'Welcome to HireUp! Start by browsing jobs.',
    'company_created' => 'Company created. An admin will verify it before your jobs become public.',
    'company_joined' => 'You joined the company.',
];
$success = $messages[$_GET['msg'] ?? ''] ?? '';

// One address for every role; each role gets its own view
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
