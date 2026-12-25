<?php
// بحث فوري عن المرضى — يعيد JSON (AJAX)
require_once __DIR__ . '/includes/functions.php';
require_role(['admin', 'reception', 'doctor']);

$q = trim($_GET['q'] ?? '');
header('Content-Type: application/json; charset=utf-8');
if ($q === '') {
    $stmt = $pdo->query('SELECT id, full_name, gender, phone, blood_type FROM patients ORDER BY id DESC LIMIT 10');
} else {
    $stmt = $pdo->prepare(
        'SELECT id, full_name, gender, phone, blood_type FROM patients
          WHERE full_name LIKE ? OR phone LIKE ? OR id = ? ORDER BY full_name LIMIT 20'
    );
    $stmt->execute(["%$q%", "%$q%", is_numeric($q) ? (int)$q : 0]);
}
$rows = array_map(function ($p) {
    return [
        'id' => (int)$p['id'],
        'full_name' => htmlspecialchars($p['full_name'], ENT_QUOTES, 'UTF-8'),
        'gender' => $p['gender'],
        'phone' => htmlspecialchars($p['phone'], ENT_QUOTES, 'UTF-8'),
        'blood_type' => $p['blood_type'] ? htmlspecialchars($p['blood_type'], ENT_QUOTES, 'UTF-8') : null,
    ];
}, $stmt->fetchAll());
echo json_encode($rows, JSON_UNESCAPED_UNICODE);
