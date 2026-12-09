<?php
// Admin pages only; other roles go back to the home page
include_once __DIR__ . '/login_required.php';

if ($role !== 'admin') {
    header('Location: index.php');
    exit;
}
