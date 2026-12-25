<?php
// الاتصال بقاعدة البيانات عبر PDO — Prepared Statements دائمًا
$config = require __DIR__ . '/../config/config.php';

try {
    $pdo = new PDO(
        'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
        $config['db_user'],
        $config['db_pass'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // استعلامات مجهزة حقيقية
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die('تعذر الاتصال بقاعدة البيانات. تأكد أن MySQL يعمل في XAMPP وأنك استوردت ملف database.sql من phpMyAdmin، أو افتح install.php للتثبيت.');
}
