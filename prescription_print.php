<?php
// وصفة طبية قابلة للطباعة
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception', 'doctor', 'patient']);

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT pr.*, p.full_name AS patient_name, p.gender, p.birth_date, p.allergies,
            u.full_name AS doctor_name, s.name AS specialty, d.room_number,
            r.diagnosis
       FROM prescriptions pr
       JOIN patients p ON p.id=pr.patient_id
       JOIN doctors d ON d.id=pr.doctor_id
       JOIN users u ON u.id=d.user_id
       JOIN specialties s ON s.id=d.specialty_id
       JOIN medical_records r ON r.id=pr.medical_record_id
      WHERE pr.id = ?"
);
$stmt->execute([$id]);
$presc = $stmt->fetch();
if (!$presc) { flash('error', 'الوصفة غير موجودة.'); redirect('index.php'); }
if ($user['role'] === 'patient' && (int)$presc['patient_id'] !== current_patient_id($pdo)) {
    http_response_code(403); exit('غير مصرّح.');
}
$items = $pdo->prepare(
    'SELECT pi.*, m.name, m.strength, m.form FROM prescription_items pi
       JOIN medicines m ON m.id=pi.medicine_id WHERE pi.prescription_id=?'
);
$items->execute([$id]);
$items = $items->fetchAll();

page_header('وصفة طبية #' . $id, 'appointments');
?>
<div class="toolbar no-print">
  <button class="btn" onclick="window.print()">🖨️ طباعة الوصفة</button>
  <a class="btn btn-ghost" href="patient_view.php?id=<?= (int)$presc['patient_id'] ?>">ملف المريض</a>
</div>
<div class="print-sheet">
  <div class="clinic-head">
    <h1>🩺 عيادة شفاء الطبية</h1>
    <div><?= e($presc['doctor_name']) ?> — <?= e($presc['specialty']) ?><?= $presc['room_number'] ? ' — غرفة ' . e($presc['room_number']) : '' ?></div>
  </div>
  <dl class="dl">
    <div><dt>المريض</dt><dd><?= e($presc['patient_name']) ?> (<?= $presc['gender'] === 'male' ? 'ذكر' : 'أنثى' ?>، <?= e(age_from_birthdate($presc['birth_date'])) ?>)</dd></div>
    <div><dt>التاريخ</dt><dd><?= e(date('Y-m-d', strtotime($presc['created_at']))) ?></dd></div>
    <div><dt>التشخيص</dt><dd><?= e($presc['diagnosis']) ?></dd></div>
    <div><dt>الحساسية</dt><dd><?= e($presc['allergies'] ?: 'لا يوجد') ?></dd></div>
  </dl>
  <h2 style="color:var(--teal-dark)">℞ الأدوية</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>#</th><th>الدواء</th><th>الجرعة</th><th>التكرار</th><th>المدة</th><th>ملاحظة</th></tr></thead>
    <tbody>
    <?php foreach ($items as $i => $it): ?>
      <tr>
        <td><?= $i + 1 ?></td>
        <td><strong><?= e($it['name']) ?></strong> <?= e($it['strength']) ?> — <?= e($it['form']) ?></td>
        <td><?= e($it['dosage']) ?></td>
        <td><?= e($it['frequency']) ?></td>
        <td><?= e($it['duration']) ?></td>
        <td><?= e($it['notes'] ?: '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($presc['instructions']): ?>
    <p><strong>تعليمات:</strong> <?= e($presc['instructions']) ?></p>
  <?php endif; ?>
  <p style="margin-top:36px">توقيع الطبيب: ____________________</p>
</div>
<?php page_footer(); ?>
