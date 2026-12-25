<?php
require_once __DIR__ . '/includes/functions.php';
if (current_user()) {
    audit($pdo, 'logout', 'users', (int)current_user()['id'], 'تسجيل خروج');
}
$_SESSION = [];
session_destroy();
redirect('login.php');
