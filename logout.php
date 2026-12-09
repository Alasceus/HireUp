<?php
include 'includes/session.php';

// Logging out changes state, so only a POST (from the button in the top bar) is accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
check_csrf();

// Forget the remember-me token (database + cookie), then end the session
forget_me($conn, $userId);
$_SESSION = [];
session_destroy();
setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/']);

// Start a clean session only to carry the goodbye message
session_start();
flash('info', 'You have been logged out.');
redirect('index.php');
