<?php
// One shared database connection for every page (XAMPP default: user root, no password).
// 127.0.0.1 instead of localhost: localhost tries IPv6 first, which adds about 2 seconds per page here.
$conn = mysqli_connect('127.0.0.1', 'root', '', 'hireup');
mysqli_set_charset($conn, 'utf8mb4');
