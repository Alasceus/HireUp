<?php
include_once 'includes/session.php';

// Forget the "remember me" code in the database and in the browser
if ($userId) {
    $query = mysqli_prepare($conn, 'UPDATE users SET remember_token = NULL WHERE user_id = ?');
    mysqli_stmt_bind_param($query, 'i', $userId);
    mysqli_stmt_execute($query);
}
setcookie('remember', '', time() - 3600);

// Empty the session and remove its cookie
$_SESSION = [];
setcookie(session_name(), '', time() - 3600, '/');
session_destroy();

header('Location: index.php');
exit;
