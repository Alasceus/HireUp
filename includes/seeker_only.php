<?php
include_once __DIR__ . '/login_required.php';

if ($role !== 'seeker') {
    flash('error', 'That page is only for job seekers.');
    redirect('index.php');
}
