<?php
include_once 'includes/session.php';

// Empty the session and remove its cookie
$_SESSION = [];
setcookie(session_name(), '', time() - 3600, '/');

// Remove the "remember me" cookie
setcookie('user_id', '', time() - 3600);

session_destroy();

header('Location: index.php');
exit;
