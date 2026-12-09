<?php
// Any logged-in account may pass; guests go to the login page
include_once __DIR__ . '/session.php';

if ($role === 'guest') {
    header('Location: login.php');
    exit;
}
