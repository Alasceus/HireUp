<?php
// Own session name, so HireUp never shares a login with other projects on localhost (like DocHelp)
session_name('HIREUP');
session_start();
include_once __DIR__ . '/db.php';
include_once __DIR__ . '/helpers.php';

// Remember me: log the user back in from the cookie
if (!isset($_SESSION['user_id']) && isset($_COOKIE['user_id'])) {
    $query = mysqli_prepare($conn, 'SELECT user_id, name, role, company_id FROM users WHERE user_id = ?');
    mysqli_stmt_bind_param($query, 'i', $_COOKIE['user_id']);
    mysqli_stmt_execute($query);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

    if ($user) {
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['company_id'] = $user['company_id'];
    } else {
        setcookie('user_id', '', time() - 3600);
    }
}

$userId = $_SESSION['user_id'] ?? null;
$name = $_SESSION['name'] ?? '';
$role = $_SESSION['role'] ?? 'guest';
$companyId = $_SESSION['company_id'] ?? null;
