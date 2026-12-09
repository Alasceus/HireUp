<?php
include_once __DIR__ . '/login_required.php';

if ($role !== 'admin') {
    header('Location: index.php');
    exit;
}
