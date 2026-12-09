<?php
// One shared database connection for every page (XAMPP default: user root, no password)
$conn = mysqli_connect('localhost', 'root', '', 'hireup');
mysqli_set_charset($conn, 'utf8mb4');
