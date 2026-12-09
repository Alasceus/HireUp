<?php
// Login and register are only for visitors who are not logged in
include_once __DIR__ . '/session.php';

if ($role !== 'guest') {
    header('Location: dashboard.php');
    exit;
}
