<?php
include_once __DIR__ . '/login_required.php';

if ($role !== 'hr') {
    flash('error', 'That page is only for company HR accounts.');
    redirect('index.php');
}

// An HR account without a company (new, or removed by the owner) must create or join one first
if (!$companyId && basename($_SERVER['PHP_SELF']) !== 'company_setup.php') {
    redirect('company_setup.php');
}
