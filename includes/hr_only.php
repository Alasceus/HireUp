<?php
include_once __DIR__ . '/login_required.php';

if ($role !== 'hr') {
    header('Location: index.php');
    exit;
}

// No company yet (new account, or removed): create or join one first
if (!$companyId && basename($_SERVER['PHP_SELF']) !== 'company_setup.php') {
    header('Location: company_setup.php');
    exit;
}
