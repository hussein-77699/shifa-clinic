<?php
// الزيارة الطبية: تشخيص + وصفة أدوية + فاتورة تلقائية — كلها في Transaction واحدة
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'doctor']);
$myDoctorId = current_doctor_id($pdo);

$apptId = (int)($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT a.*, p.full_name AS patient_name, p.gender, p.birth_date, p.blood_type,
            p.allergies, p.chronic_diseases,
            u.full_name AS doctor_name, s.name AS specialty, d.consultation_fee
       FROM appointments a
       JOIN patients p ON p.id=a.patient_id
       JOIN doctors d ON d.id=a.doctor_id
       JOIN users u ON u.id=d.user_id
       JOIN specialties s ON s.id=d.specialty_id
      WHERE a.id = ?"
);
$stmt->execute([$apptId]);
$appt = $stmt->fetch();
if (!$appt) { flash('error', 'الموعد غير موجود.'); redirect('appointments.php'); }
if ($user['role'] === 'doctor' && (int)$appt['doctor_id'] !== $myDoctorId) {
    flash('error', 'هذا الموعد ليس من مواعيدك.'); redirect('appointments.php');
}

// إن كانت الزيارة مكتملة أصلًا: عرض الملخص وروابط الطباعة
$stmt = $pdo->prepare('SELECT * FROM medical_records WHERE appointment_id = ?');
$stmt->execute([$apptId]);
$record = $stmt->fetch();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$record) {
    csrf_check();
    $symptoms  = trim($_POST['symptoms'] ?? '') ?: null;
    $diagnosis = trim($_POST['diagnosis'] ?? '');
    $notes     = trim($_POST['notes'] ?? '') ?: null;
    $instructions = trim($_POST['instructions'] ?? '') ?: null;
    $discount  = max(0, (float)($_POST['discount'] ?? 0));

    // أدوية الوصفة (صفوف متعددة من النموذج)
    $medIds = $_POST['medicine_id'] ?? [];
    $items = [];
    foreach ($medIds as $i => $medId) {
        $medId = (int)$medId;
        if (!$medId) continue;
        $items[] = [
            'medicine_id' => $medId,
            'dosage'    => trim($_POST['dosage'][$i] ?? '') ?: 'حسب إرشاد الطبيب',
            'frequency' => trim($_POST['frequency'][$i] ?? '') ?: 'مرة يوميًا',
            'duration'  => trim($_POST['duration'][$i] ?? '') ?: 'حتى المراجعة',
            'notes'     => trim($_POST['med_notes'][$i] ?? '') ?: null,
        ];
    }
    // بنود إضافية في الفاتورة (تحاليل/خدمات)
    $extraDesc = $_POST['extra_desc'] ?? [];
    $extras = [];
    foreach ($extraDesc as $i => $desc) {
        $desc = trim($desc);
        $price = (float)($_POST['extra_price'][$i] ?? 0);
        if ($desc === '' || $price <= 0) continue;
        $extras[] = ['description' => $desc, 'unit_price' => $price];
    }

    if ($diagnosis === '') $errors[] = 'التشخيص مطلوب لإنهاء الزيارة.';
    if ($discount > 0 && $discount > (float)$appt['consultation_fee'] + array_sum(array_column($extras, 'unit_price'))) {
        $errors[] = 'الخصم أكبر من إجمالي الفاتورة.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            // 1) السجل الطبي
            $pdo->prepare(
                'INSERT INTO medical_records (appointment_id, patient_id, doctor_id, symptoms, diagnosis, notes)
                 VALUES (?,?,?,?,?,?)'
            )->execute([$apptId, $appt['patient_id'], $appt['doctor_id'], $symptoms, $diagnosis, $notes]);
            $recordId = (int)$pdo->lastInsertId();

            // 2) الوصفة وبنودها
            $prescriptionId = null;
            if ($items) {
                $pdo->prepare(
                    'INSERT INTO prescriptions (medical_record_id, patient_id, doctor_id, instructions) VALUES (?,?,?,?)'
                )->execute([$recordId, $appt['patient_id'], $appt['doctor_id'], $instructions]);
                $prescriptionId = (int)$pdo->lastInsertId();
                $ins = $pdo->prepare(
                    'INSERT INTO prescription_items (prescription_id, medicine_id, dosage, frequency, duration, notes)
                     VALUES (?,?,?,?,?,?)'
                );
                foreach ($items as $it) {
                    $ins->execute([$prescriptionId, $it['medicine_id'], $it['dosage'], $it['frequency'], $it['duration'], $it['notes']]);
                }
            }

            // 3) الفاتورة: رسوم الكشف + البنود الإضافية − الخصم
            $subtotal = (float)$appt['consultation_fee'] + array_sum(array_column($extras, 'unit_price'));
            $total = max(0, $subtotal - $discount);
            $pdo->prepare(
                'INSERT INTO invoices (appointment_id, patient_id, doctor_id, subtotal, discount, total, status)
                 VALUES (?,?,?,?,?,?,?)'
            )->execute([$apptId, $appt['patient_id'], $appt['doctor_id'], $subtotal, $discount, $total, 'unpaid']);
            $invoiceId = (int)$pdo->lastInsertId();
            $insItem = $pdo->prepare(
                'INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, line_total) VALUES (?,?,1,?,?)'
            );
            $insItem->execute([$invoiceId, 'رسوم كشف — ' . $appt['specialty'], $appt['consultation_fee'], $appt['consultation_fee']]);
            foreach ($extras as $ex) {
                $insItem->execute([$invoiceId, $ex['description'], $ex['unit_price'], $ex['unit_price']]);
            }

            // 4) إكمال الموعد
            $pdo->prepare("UPDATE appointments SET status='completed' WHERE id=?")->execute([$apptId]);

            $pdo->commit();
            audit($pdo, 'visit', 'medical_records', $recordId,
                  'إنهاء زيارة المريض ' . $appt['patient_name'] . ' — فاتورة #' . $invoiceId);
            flash('success', 'اكتملت الزيارة: حُفظ التشخيص' . ($prescriptionId ? ' والوصفة' : '') . ' وأُنشئت الفاتورة #' . $invoiceId . '.');
            redirect('visit.php?appointment_id=' . $apptId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'فشل حفظ الزيارة ولم يُحفظ شيء (Transaction): ' . $e->getMessage();
        }
    }
}

// عند فتح موعد بانتظار الكشف: علّمه «داخل الكشف»
if (!$record && in_array($appt['status'], ['scheduled','waiting'], true) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $pdo->prepare("UPDATE appointments SET status='in_exam' WHERE id=?")->execute([$apptId]);
    $appt['status'] = 'in_exam';
}

$medicines = $pdo->query('SELECT * FROM medicines WHERE is_active=1 ORDER BY name')->fetchAll();

page_header('الكشف الطبي — ' . $appt['patient_name'], 'appointments');
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="card">
  <dl class="dl">
    <div><dt>المريض</dt><dd><?= e($appt['patient_name']) ?> (<?= $appt['gender'] === 'male' ? 'ذكر' : 'أنثى' ?>، <?= e(age_from_birthdate($appt['birth_date'])) ?>)</dd></div>
    <div><dt>فصيلة الدم</dt><dd><?= e($appt['blood_type'] ?: '—') ?></dd></div>
    <div><dt>⚠️ الحساسية</dt><dd><?= e($appt['allergies'] ?: 'لا يوجد') ?></dd></div>
    <div><dt>أمراض مزمنة</dt><dd><?= e($appt['chronic_diseases'] ?: 'لا يوجد') ?></dd></div>
    <div><dt>الطبيب</dt><dd><?= e($appt['doctor_name']) ?> — <?= e($appt['specialty']) ?></dd></div>
    <div><dt>الموعد</dt><dd><?= e($appt['appointment_date']) ?> <?= e(date('H:i', strtotime($appt['appointment_time']))) ?>
      — <span class="badge badge-<?= e($appt['status']) ?>"><?= e(status_label($appt['status'])) ?></span></dd></div>
    <div><dt>سبب الزيارة</dt><dd><?= e($appt['reason'] ?: '—') ?></dd></div>
    <div><dt>رسوم الكشف</dt><dd><?= money($appt['consultation_fee']) ?></dd></div>
  </dl>
</div>

<?php if ($record): ?>
  <?php
    $presc = $pdo->prepare('SELECT id FROM prescriptions WHERE medical_record_id=?');
    $presc->execute([$record['id']]); $prescId = $presc->fetchColumn();
    $inv = $pdo->prepare('SELECT id FROM invoices WHERE appointment_id=?');
    $inv->execute([$apptId]); $invoiceId = $inv->fetchColumn();
  ?>
  <div class="card">
    <h2>✅ زيارة مكتملة</h2>
    <p><strong>الأعراض:</strong> <?= e($record['symptoms'] ?: '—') ?></p>
    <p><strong>التشخيص:</strong> <?= e($record['diagnosis']) ?></p>
    <p><strong>ملاحظات:</strong> <?= e($record['notes'] ?: '—') ?></p>
    <p class="hint">تاريخ الزيارة: <?= e($record['visit_date']) ?></p>
    <?php if ($prescId): ?><a class="btn" target="_blank" href="prescription_print.php?id=<?= (int)$prescId ?>">💊 طباعة الوصفة</a><?php endif; ?>
    <?php if ($invoiceId): ?><a class="btn btn-ghost" href="invoice_view.php?id=<?= (int)$invoiceId ?>">🧾 عرض الفاتورة</a><?php endif; ?>
    <a class="btn btn-ghost" href="patient_view.php?id=<?= (int)$appt['patient_id'] ?>">ملف المريض</a>
  </div>
<?php else: ?>
<form method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="appointment_id" value="<?= $apptId ?>">
  <div class="card">
    <h2>🩺 التشخيص</h2>
    <div class="field"><label>الأعراض</label>
      <textarea name="symptoms" rows="2" placeholder="ما يشكو منه المريض…"><?= e($_POST['symptoms'] ?? '') ?></textarea></div>
    <div class="field"><label>التشخيص *</label>
      <textarea name="diagnosis" rows="2" required placeholder="تشخيص الطبيب…"><?= e($_POST['diagnosis'] ?? '') ?></textarea></div>
    <div class="field"><label>ملاحظات وخطة العلاج</label>
      <textarea name="notes" rows="2"><?= e($_POST['notes'] ?? '') ?></textarea></div>
  </div>

  <div class="card">
    <h2>💊 الوصفة الطبية</h2>
    <div class="table-wrap"><table>
      <thead><tr><th>الدواء</th><th>الجرعة</th><th>التكرار</th><th>المدة</th><th>ملاحظة</th><th></th></tr></thead>
      <tbody id="medRows">
        <tr class="template" style="display:none">
          <td><select name="medicine_id[]" disabled>
            <option value="">— اختر الدواء —</option>
            <?php foreach ($medicines as $m): ?>
              <option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?> <?= e($m['strength']) ?> (<?= e($m['form']) ?>)</option>
            <?php endforeach; ?>
          </select></td>
          <td><input name="dosage[]" disabled placeholder="قرص واحد"></td>
          <td><input name="frequency[]" disabled placeholder="3 مرات يوميًا"></td>
          <td><input name="duration[]" disabled placeholder="5 أيام"></td>
          <td><input name="med_notes[]" disabled placeholder="بعد الأكل"></td>
          <td><button type="button" class="btn btn-small btn-danger remove-row">✕</button></td>
        </tr>
        <tr>
          <td><select name="medicine_id[]">
            <option value="">— اختر الدواء —</option>
            <?php foreach ($medicines as $m): ?>
              <option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?> <?= e($m['strength']) ?> (<?= e($m['form']) ?>)</option>
            <?php endforeach; ?>
          </select></td>
          <td><input name="dosage[]" placeholder="قرص واحد"></td>
          <td><input name="frequency[]" placeholder="3 مرات يوميًا"></td>
          <td><input name="duration[]" placeholder="5 أيام"></td>
          <td><input name="med_notes[]" placeholder="بعد الأكل"></td>
          <td><button type="button" class="btn btn-small btn-danger remove-row">✕</button></td>
        </tr>
      </tbody>
    </table></div>
    <p><button type="button" class="btn btn-small btn-ghost" data-add-row="medRows">➕ إضافة دواء</button></p>
    <div class="field"><label>تعليمات عامة للمريض</label>
      <input name="instructions" placeholder="مثال: الراحة وشرب السوائل، مراجعة بعد أسبوع"></div>
  </div>

  <div class="card">
    <h2>🧾 الفاتورة (تُنشأ تلقائيًا)</h2>
    <p>رسوم الكشف: <strong><?= money($appt['consultation_fee']) ?></strong> — أضف خدمات إضافية إن وجدت:</p>
    <div class="table-wrap"><table>
      <thead><tr><th>الخدمة / التحليل</th><th>السعر</th><th></th></tr></thead>
      <tbody id="extraRows">
        <tr class="template" style="display:none">
          <td><input name="extra_desc[]" disabled placeholder="مثال: تحليل دم شامل"></td>
          <td><input name="extra_price[]" type="number" min="0" step="0.01" disabled placeholder="0"></td>
          <td><button type="button" class="btn btn-small btn-danger remove-row">✕</button></td>
        </tr>
      </tbody>
    </table></div>
    <p><button type="button" class="btn btn-small btn-ghost" data-add-row="extraRows">➕ إضافة بند</button></p>
    <div class="field" style="max-width:240px"><label>خصم (اختياري)</label>
      <input name="discount" type="number" min="0" step="0.01" value="0"></div>
  </div>

  <button class="btn" type="submit">✅ إنهاء الزيارة وحفظ الوصفة والفاتورة</button>
  <a class="btn btn-ghost" href="appointments.php">رجوع</a>
</form>
<?php endif; ?>
<?php page_footer(); ?>
