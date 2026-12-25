<?php
// تنزيل مرفق مريض بعد التحقق من تسجيل الدخول والصلاحية
require_once __DIR__ . '/includes/functions.php';
$user = require_role(['admin', 'reception', 'doctor', 'patient']);

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM patient_attachments WHERE id=?');
$stmt->execute([$id]);
$att = $stmt->fetch();
if (!$att) { http_response_code(404); exit('المرفق غير موجود.'); }
if ($user['role'] === 'patient' && (int)$att['patient_id'] !== current_patient_id($pdo)) {
    http_response_code(403); exit('غير مصرّح.');
}
// اسم الملف المخزن عشوائي ومن قاعدة البيانات — لا نقبل مسارًا من المستخدم
$path = __DIR__ . '/uploads/attachments/' . basename($att['stored_name']);
if (!is_file($path)) { http_response_code(404); exit('الملف غير موجود على القرص.'); }

header('Content-Type: ' . $att['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . rawurlencode($att['original_name']) . '"');
readfile($path);
