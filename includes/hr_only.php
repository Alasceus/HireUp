<?php
include_once __DIR__ . '/login_required.php';

if ($role !== 'hr') {
    header('Location: index.php');
    exit;
}

// Re-read the company from the database: the owner may have removed this HR member since login
$query = mysqli_prepare($conn, 'SELECT company_id FROM users WHERE user_id = ?');
mysqli_stmt_bind_param($query, 'i', $userId);
mysqli_stmt_execute($query);
$companyId = mysqli_fetch_assoc(mysqli_stmt_get_result($query))['company_id'];
$_SESSION['company_id'] = $companyId;

// No company yet (new account, or removed): create or join one first
if (!$companyId && basename($_SERVER['PHP_SELF']) !== 'company_setup.php') {
    header('Location: company_setup.php');
    exit;
}
