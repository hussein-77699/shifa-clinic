<?php
// حجز / تعديل موعد مع منع التعارض (PHP + قيد فريد في قاعدة البيانات)
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception']);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$appt = null;
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM appointments WHERE id = ?');
    $stmt->execute([$id]);
    $appt = $stmt->fetch();
    if (!$appt) { flash('error', 'الموعد غير موجود.'); redirect('appointments.php'); }
    if ($appt['status'] === 'completed') { flash('error', 'لا يمكن تعديل موعد مكتمل.'); redirect('appointments.php'); }
}

$patients = $pdo->query('SELECT id, full_name, phone FROM patients ORDER BY full_name')->fetchAll();
$doctors = $pdo->query(
    "SELECT d.id, u.full_name, s.name AS specialty, d.consultation_fee
       FROM doctors d JOIN users u ON u.id=d.user_id JOIN specialties s ON s.id=d.specialty_id
      WHERE d.is_active=1 ORDER BY u.full_name"
)->fetchAll();
$schedules = $pdo->query(
    'SELECT ds.*, u.full_name FROM doctor_schedules ds
       JOIN doctors d ON d.id=ds.doctor_id JOIN users u ON u.id=d.user_id
      ORDER BY ds.doctor_id, ds.day_of_week'
)->fetchAll();
$dayNames = ['الأحد','الاثنين','الثلاثاء','الأربعاء','الخميس','الجمعة','السبت'];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $doctorId  = (int)($_POST['doctor_id'] ?? 0);
    $date      = $_POST['appointment_date'] ?? '';
    $time      = $_POST['appointment_time'] ?? '';
    $reason    = trim($_POST['reason'] ?? '') ?: null;
    $status    = in_array($_POST['status'] ?? '', ['scheduled','waiting'], true) ? $_POST['status'] : 'scheduled';

    if (!$patientId) $errors[] = 'اختر المريض.';
    if (!$doctorId)  $errors[] = 'اختر الطبيب.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $errors[] = 'تاريخ غير صالح.';
    if (!preg_match('/^\d{2}:\d{2}$/', $time)) $errors[] = 'وقت غير صالح.';

    // فحص التعارض في PHP قبل الحفظ (رسالة واضحة للمستخدم)
    if (!$errors) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM appointments
              WHERE doctor_id=? AND appointment_date=? AND appointment_time=?
                AND status IN ('scheduled','waiting','in_exam','completed') AND id <> ?"
        );
        $stmt->execute([$doctorId, $date, $time . ':00', $id]);
        if ((int)$stmt->fetchColumn() > 0) {
            $errors[] = '⚠️ هذا الوقت محجوز أصلًا لهذا الطبيب. اختر وقتًا آخر.';
        }
    }

    if (!$errors) {
        try {
            if ($id) {
                $pdo->prepare(
                    'UPDATE appointments SET patient_id=?, doctor_id=?, appointment_date=?, appointment_time=?, reason=?, status=? WHERE id=?'
                )->execute([$patientId, $doctorId, $date, $time . ':00', $reason, $status, $id]);
                audit($pdo, 'update', 'appointments', $id, "تعديل موعد: $date $time");
                flash('success', 'تم تحديث الموعد.');
            } else {
                $pdo->prepare(
                    'INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, reason, status, created_by)
                     VALUES (?,?,?,?,?,?,?)'
                )->execute([$patientId, $doctorId, $date, $time . ':00', $reason, $status, $user['id']]);
                $id = (int)$pdo->lastInsertId();
                audit($pdo, 'create', 'appointments', $id, "حجز موعد: $date $time");
                flash('success', 'تم حجز الموعد بنجاح.');
            }
            redirect('appointments.php?date=' . urlencode($date));
        } catch (PDOException $e) {
            // قيد slot_key الفريد = خط الدفاع الأخير ضد التعارض
            if ((string)$e->getCode() === '23000') {
                $errors[] = '⚠️ تعارض في الموعد: الطبيب محجوز في هذا الوقت (رفضته قاعدة البيانات).';
            } else {
                throw $e;
            }
        }
    }
    $appt = ['patient_id'=>$patientId,'doctor_id'=>$doctorId,'appointment_date'=>$date,
             'appointment_time'=>$time,'reason'=>$reason,'status'=>$status];
}

$presetPatient = (int)($_GET['patient_id'] ?? ($appt['patient_id'] ?? 0));
page_header($id && ($_SERVER['REQUEST_METHOD'] !== 'POST' || $errors) && isset($_GET['id']) ? 'تعديل موعد' : 'حجز موعد جديد', 'appointments');
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="grid-2">
<div class="card">
<form method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="id" id="appointment_id" value="<?= $id ?>">
  <div class="field"><label>المريض *</label>
    <select name="patient_id" required>
      <option value="">— اختر المريض —</option>
      <?php foreach ($patients as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= $presetPatient === (int)$p['id'] ? 'selected' : '' ?>>
          <?= e($p['full_name']) ?> (<?= e($p['phone']) ?>)</option>
      <?php endforeach; ?>
    </select>
    <span class="hint">مريض جديد؟ <a href="patient_form.php">أضفه أولًا</a></span>
  </div>
  <div class="field"><label>الطبيب *</label>
    <select name="doctor_id" id="doctor_id" required>
      <option value="">— اختر الطبيب —</option>
      <?php foreach ($doctors as $d): ?>
        <option value="<?= (int)$d['id'] ?>" <?= (int)($appt['doctor_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
          <?= e($d['full_name']) ?> — <?= e($d['specialty']) ?> (<?= money($d['consultation_fee']) ?>)</option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="row">
    <div class="field"><label>التاريخ *</label>
      <input type="date" name="appointment_date" id="appointment_date" required
             value="<?= e($appt['appointment_date'] ?? date('Y-m-d')) ?>"></div>
    <div class="field"><label>الوقت *</label>
      <input type="time" name="appointment_time" id="appointment_time" required step="900"
             value="<?= e(isset($appt['appointment_time']) ? substr($appt['appointment_time'], 0, 5) : '09:00') ?>">
      <div class="availability" id="availability"></div>
    </div>
  </div>
  <div class="field"><label>سبب الزيارة</label>
    <input name="reason" value="<?= e($appt['reason'] ?? '') ?>" placeholder="مثال: ألم في الظهر"></div>
  <div class="field"><label>الحالة</label>
    <select name="status">
      <option value="scheduled" <?= ($appt['status'] ?? '') === 'scheduled' ? 'selected' : '' ?>>مجدول</option>
      <option value="waiting" <?= ($appt['status'] ?? '') === 'waiting' ? 'selected' : '' ?>>في الانتظار (وصل الآن)</option>
    </select>
  </div>
  <button class="btn" type="submit">حفظ الموعد</button>
  <a class="btn btn-ghost" href="appointments.php">إلغاء</a>
</form>
</div>

<div class="card">
  <h2>🕐 جداول عمل الأطباء</h2>
  <div class="table-wrap"><table>
    <tr><th>الطبيب</th><th>اليوم</th><th>من</th><th>إلى</th></tr>
    <?php foreach ($schedules as $s): ?>
    <tr>
      <td><?= e($s['full_name']) ?></td>
      <td><?= e($dayNames[(int)$s['day_of_week']]) ?></td>
      <td><?= e(date('H:i', strtotime($s['start_time']))) ?></td>
      <td><?= e(date('H:i', strtotime($s['end_time']))) ?></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
</div>
</div>
<?php page_footer(); ?>
