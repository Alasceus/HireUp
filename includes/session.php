<?php
// Own session name, so HireUp never shares a login with other projects on localhost (like DocHelp)
session_name('HIREUP');
session_start();
include_once __DIR__ . '/db.php';
include_once __DIR__ . '/helpers.php';

// Remember me: the cookie holds a random code, not the user ID.
// Changing the cookie can't open someone else's account: only the database knows whose code it is.
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember'])) {
    $query = mysqli_prepare($conn, 'SELECT user_id, name, role, company_id FROM users WHERE remember_token = ?');
    mysqli_stmt_bind_param($query, 's', $_COOKIE['remember']);
    mysqli_stmt_execute($query);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

    if ($user) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['company_id'] = $user['company_id'];
    } else {
        setcookie('remember', '', time() - 3600);
    }
}

// Check the account again on every page: an admin may have deleted it, or the owner removed this HR member
if (isset($_SESSION['user_id'])) {
    $query = mysqli_prepare($conn, 'SELECT company_id FROM users WHERE user_id = ?');
    mysqli_stmt_bind_param($query, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($query);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

    if ($user) {
        $_SESSION['company_id'] = $user['company_id'];
    } else {
        $_SESSION = [];
    }
}

$userId = $_SESSION['user_id'] ?? null;
$name = $_SESSION['name'] ?? '';
$role = $_SESSION['role'] ?? 'guest';
$companyId = $_SESSION['company_id'] ?? null;
