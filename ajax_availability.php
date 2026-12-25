<?php
// فحص توفر موعد طبيب في تاريخ ووقت محددين — يعيد JSON (AJAX)
require_once __DIR__ . '/includes/functions.php';
require_role(['admin', 'reception', 'doctor']);

header('Content-Type: application/json; charset=utf-8');
$doctorId = (int)($_GET['doctor_id'] ?? 0);
$date     = $_GET['date'] ?? '';
$time     = $_GET['time'] ?? '';
$exclude  = (int)($_GET['exclude'] ?? 0);

if (!$doctorId || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}/', $time)) {
    echo json_encode(['available' => false, 'message' => 'اختر الطبيب والتاريخ والوقت أولًا.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM appointments
      WHERE doctor_id=? AND appointment_date=? AND appointment_time=?
        AND status IN ('scheduled','waiting','in_exam','completed') AND id <> ?"
);
$stmt->execute([$doctorId, $date, substr($time, 0, 5) . ':00', $exclude]);
$busy = (int)$stmt->fetchColumn() > 0;
echo json_encode([
    'available' => !$busy,
    'message' => $busy ? '❌ هذا الوقت محجوز لهذا الطبيب.' : '✅ الوقت متاح للحجز.',
], JSON_UNESCAPED_UNICODE);
