<?php
include_once __DIR__ . '/db.php';
include_once __DIR__ . '/helpers.php';

// Own cookie name so HireUp never shares a session with other sites on localhost.
// HttpOnly: JavaScript can't read it. SameSite=Lax: other sites' forms don't send it.
session_name('HIREUP_SESSION');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

// Remember me: no session yet, but the browser still has our token cookie
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember'])) {
    $tokenHash = hash('sha256', $_COOKIE['remember']);
    $query = mysqli_prepare($conn, 'SELECT user_id FROM users WHERE remember_token_hash = ? AND remember_expires > NOW()');
    mysqli_stmt_bind_param($query, 's', $tokenHash);
    mysqli_stmt_execute($query);
    $found = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

    if ($found) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $found['user_id'];
    } else {
        forget_me($conn, null);
    }
}

// The session only remembers WHO you are. Role and company are read fresh every request,
// so an HR member removed from a company (or a deleted account) loses access right away.
$user = null;
if (isset($_SESSION['user_id'])) {
    $query = mysqli_prepare($conn, 'SELECT user_id, name, role, company_id FROM users WHERE user_id = ?');
    mysqli_stmt_bind_param($query, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($query);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($query));

    if (!$user) {
        unset($_SESSION['user_id']);
    }
}

$userId = $user['user_id'] ?? null;
$name = $user['name'] ?? '';
$role = $user['role'] ?? 'guest';
$companyId = $user['company_id'] ?? null;
