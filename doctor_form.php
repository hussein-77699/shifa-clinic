<?php
// إضافة / تعديل طبيب: ربطه بمستخدم وتخصص + جدول عمله الأسبوعي
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin']);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$doctor = null;
$doctorSchedule = [];
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM doctors WHERE id=?');
    $stmt->execute([$id]);
    $doctor = $stmt->fetch();
    if (!$doctor) { flash('error', 'الطبيب غير موجود.'); redirect('doctors.php'); }
    $stmt = $pdo->prepare('SELECT * FROM doctor_schedules WHERE doctor_id=?');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll() as $s) $doctorSchedule[(int)$s['day_of_week']] = $s;
}

// مستخدمون بدور طبيب غير مرتبطين بطبيب آخر
$doctorUsers = $pdo->prepare(
    "SELECT u.id, u.full_name, u.username FROM users u
      WHERE u.role='doctor' AND u.is_active=1
        AND (u.id NOT IN (SELECT user_id FROM doctors) OR u.id = ?)
      ORDER BY u.full_name"
);
$doctorUsers->execute([$doctor['user_id'] ?? 0]);
$doctorUsers = $doctorUsers->fetchAll();
$specialties = $pdo->query('SELECT * FROM specialties ORDER BY name')->fetchAll();
$dayNames = ['الأحد','الاثنين','الثلاثاء','الأربعاء','الخميس','الجمعة','السبت'];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $userId = (int)($_POST['user_id'] ?? 0);
    $specialtyId = (int)($_POST['specialty_id'] ?? 0);
    $fee = (float)($_POST['consultation_fee'] ?? 0);
    $room = trim($_POST['room_number'] ?? '') ?: null;
    $bio = trim($_POST['bio'] ?? '') ?: null;
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    if (!$userId) $errors[] = 'اختر حساب المستخدم (أنشئه أولًا من صفحة المستخدمين بدور «طبيب»).';
    if (!$specialtyId) $errors[] = 'اختر التخصص.';
    if ($fee < 0) $errors[] = 'رسوم الكشف لا يمكن أن تكون سالبة.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            if ($id) {
                $pdo->prepare('UPDATE doctors SET user_id=?, specialty_id=?, consultation_fee=?, room_number=?, bio=?, is_active=? WHERE id=?')
                    ->execute([$userId, $specialtyId, $fee, $room, $bio, $isActive, $id]);
            } else {
                $pdo->prepare('INSERT INTO doctors (user_id, specialty_id, consultation_fee, room_number, bio, is_active) VALUES (?,?,?,?,?,?)')
                    ->execute([$userId, $specialtyId, $fee, $room, $bio, $isActive]);
                $id = (int)$pdo->lastInsertId();
            }
            // إعادة بناء جدول العمل من الأيام المحددة
            $pdo->prepare('DELETE FROM doctor_schedules WHERE doctor_id=?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time) VALUES (?,?,?,?)');
            foreach (($_POST['days'] ?? []) as $day) {
                $day = (int)$day;
                $start = $_POST['start_time'][$day] ?? '09:00';
                $end   = $_POST['end_time'][$day] ?? '14:00';
                if (preg_match('/^\d{2}:\d{2}$/', $start) && preg_match('/^\d{2}:\d{2}$/', $end) && $end > $start) {
                    $ins->execute([$id, $day, $start . ':00', $end . ':00']);
                }
            }
            $pdo->commit();
            audit($pdo, $doctor ? 'update' : 'create', 'doctors', $id, 'حفظ بيانات طبيب');
            flash('success', 'تم حفظ بيانات الطبيب وجدول عمله.');
            redirect('doctors.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'فشل الحفظ: ' . $e->getMessage();
        }
    }
}

page_header($id ? 'تعديل طبيب' : 'طبيب جديد', 'doctors');
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="card">
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row">
    <div class="field"><label>حساب المستخدم (دور: طبيب) *</label>
      <select name="user_id" required>
        <option value="">— اختر المستخدم —</option>
        <?php foreach ($doctorUsers as $u): ?>
          <option value="<?= (int)$u['id'] ?>" <?= (int)($doctor['user_id'] ?? 0) === (int)$u['id'] ? 'selected' : '' ?>>
            <?= e($u['full_name']) ?> (<?= e($u['username']) ?>)</option>
        <?php endforeach; ?>
      </select>
      <span class="hint">لا يوجد حساب؟ <a href="user_form.php">أنشئ مستخدمًا</a> بدور «طبيب» أولًا.</span>
    </div>
    <div class="field"><label>التخصص *</label>
      <select name="specialty_id" required>
        <option value="">— اختر التخصص —</option>
        <?php foreach ($specialties as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= (int)($doctor['specialty_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="row">
    <div class="field"><label>رسوم الكشف</label>
      <input name="consultation_fee" type="number" min="0" step="0.01" value="<?= e($doctor['consultation_fee'] ?? 3000) ?>"></div>
    <div class="field"><label>رقم الغرفة</label>
      <input name="room_number" value="<?= e($doctor['room_number'] ?? '') ?>"></div>
  </div>
  <div class="field"><label>نبذة</label>
    <input name="bio" value="<?= e($doctor['bio'] ?? '') ?>" placeholder="مثال: استشاري — خبرة 12 سنة"></div>
  <div class="field">
    <label><input type="checkbox" name="is_active" value="1" style="width:auto"
      <?= ($doctor['is_active'] ?? 1) ? 'checked' : '' ?>> طبيب فعّال (يظهر في حجز المواعيد)</label>
  </div>

  <h3>🕐 جدول العمل الأسبوعي</h3>
  <div class="table-wrap"><table>
    <tr><th>يعمل؟</th><th>اليوم</th><th>من</th><th>إلى</th></tr>
    <?php for ($day = 0; $day < 7; $day++): $s = $doctorSchedule[$day] ?? null; ?>
    <tr>
      <td><input type="checkbox" name="days[]" value="<?= $day ?>" style="width:auto" <?= $s ? 'checked' : '' ?>></td>
      <td><?= e($dayNames[$day]) ?></td>
      <td><input type="time" name="start_time[<?= $day ?>]" value="<?= $s ? e(substr($s['start_time'],0,5)) : '09:00' ?>"></td>
      <td><input type="time" name="end_time[<?= $day ?>]" value="<?= $s ? e(substr($s['end_time'],0,5)) : '14:00' ?>"></td>
    </tr>
    <?php endfor; ?>
  </table></div>
  <p style="margin-top:16px">
    <button class="btn" type="submit">حفظ الطبيب</button>
    <a class="btn btn-ghost" href="doctors.php">إلغاء</a>
  </p>
</form>
</div>
<?php page_footer(); ?>
