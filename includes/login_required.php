<?php
// Any logged-in account may pass; guests are sent to the login page
include_once __DIR__ . '/session.php';

if ($role === 'guest') {
    flash('info', 'Please log in to continue.');
    redirect('login.php');
}
