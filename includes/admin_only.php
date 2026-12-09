<?php
include_once __DIR__ . '/login_required.php';

if ($role !== 'admin') {
    flash('error', 'That page is only for admins.');
    redirect('index.php');
}
