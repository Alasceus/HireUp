<?php
include_once __DIR__ . '/login_required.php';

if ($role !== 'seeker') {
    header('Location: index.php');
    exit;
}
