<?php
// ملف المريض: بياناته + مواعيده + زياراته ووصفاته + فواتيره + مرفقاته
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception', 'doctor', 'patient']);

$id = (int)($_GET['id'] ?? 0);
if ($user['role'] === 'patient') {
    $id = current_patient_id($pdo) ?? 0; // المريض يرى ملفه فقط
}
$stmt = $pdo->prepare('SELECT * FROM patients WHERE id = ?');
$stmt->execute([$id]);
$patient = $stmt->fetch();
if (!$patient) { flash('error', 'المريض غير موجود.'); redirect('index.php'); }

// رفع مرفق تحليل/أشعة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    csrf_check();
    require_role(['admin', 'reception', 'doctor']);
    $file = $_FILES['attachment'] ?? null;
    $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        flash('error', 'اختر ملفًا صالحًا للرفع.');
    } elseif ($file['size'] > 5 * 1024 * 1024) {
        flash('error', 'حجم الملف أكبر من 5 ميجابايت.');
    } else {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset($allowed[$mime])) {
            flash('error', 'نوع الملف غير مسموح (صورة أو PDF فقط).');
        } else {
            $stored = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
            if (move_uploaded_file($file['tmp_name'], __DIR__ . '/uploads/attachments/' . $stored)) {
                $pdo->prepare(
                    'INSERT INTO patient_attachments (patient_id, original_name, stored_name, mime_type, file_size, uploaded_by)
                     VALUES (?,?,?,?,?,?)'
                )->execute([$id, $file['name'], $stored, $mime, $file['size'], $user['id']]);
                audit($pdo, 'upload', 'patient_attachments', $id, 'رفع مرفق للمريض: ' . $file['name']);
                flash('success', 'تم رفع المرفق.');
            } else {
                flash('error', 'تعذر حفظ الملف — تحقق من صلاحيات مجلد uploads.');
            }
        }
    }
    redirect('patient_view.php?id=' . $id);
}

$appointments = $pdo->prepare(
    "SELECT a.*, u.full_name AS doctor_name, s.name AS specialty
       FROM appointments a JOIN doctors d ON d.id=a.doctor_id
       JOIN users u ON u.id=d.user_id JOIN specialties s ON s.id=d.specialty_id
      WHERE a.patient_id=? ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT 15"
);
$appointments->execute([$id]);
$appointments = $appointments->fetchAll();

$records = $pdo->prepare(
    "SELECT r.*, u.full_name AS doctor_name, p.id AS prescription_id
       FROM medical_records r JOIN doctors d ON d.id=r.doctor_id
       JOIN users u ON u.id=d.user_id
       LEFT JOIN prescriptions p ON p.medical_record_id=r.id
      WHERE r.patient_id=? ORDER BY r.visit_date DESC LIMIT 15"
);
$records->execute([$id]);
$records = $records->fetchAll();

$invoices = $pdo->prepare(
    "SELECT i.*, COALESCE(SUM(p.amount),0) AS paid FROM invoices i
       LEFT JOIN payments p ON p.invoice_id=i.id
      WHERE i.patient_id=? GROUP BY i.id ORDER BY i.issued_at DESC LIMIT 15"
);
$invoices->execute([$id]);
$invoices = $invoices->fetchAll();

$attachments = $pdo->prepare('SELECT * FROM patient_attachments WHERE patient_id=? ORDER BY created_at DESC');
$attachments->execute([$id]);
$attachments = $attachments->fetchAll();

page_header('ملف المريض', 'patients');
?>
<div class="card">
  <div class="profile-head">
    <?php if ($patient['photo_path']): ?>
      <img class="avatar" src="<?= e($patient['photo_path']) ?>" alt="صورة المريض">
    <?php else: ?>
      <div class="avatar" style="display:flex;align-items:center;justify-content:center;font-size:38px">🧑</div>
    <?php endif; ?>
    <div style="flex:1">
      <h2 style="margin:0"><?= e($patient['full_name']) ?></h2>
      <span class="hint">رقم الملف: <?= (int)$patient['id'] ?> — مسجل منذ <?= e(date('Y-m-d', strtotime($patient['created_at']))) ?></span>
    </div>
    <?php if ($user['role'] !== 'patient'): ?>
      <a class="btn" href="appointment_form.php?patient_id=<?= $id ?>">📅 حجز موعد</a>
      <?php if ($user['role'] !== 'doctor'): ?>
        <a class="btn btn-ghost" href="patient_form.php?id=<?= $id ?>">تعديل</a>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <hr style="border:0;border-top:1px solid var(--line);margin:16px 0">
  <dl class="dl">
    <div><dt>الجنس / العمر</dt><dd><?= $patient['gender'] === 'male' ? 'ذكر' : 'أنثى' ?> — <?= e(age_from_birthdate($patient['birth_date'])) ?></dd></div>
    <div><dt>الهاتف</dt><dd dir="ltr"><?= e($patient['phone']) ?></dd></div>
    <div><dt>البريد</dt><dd dir="ltr"><?= e($patient['email'] ?: '—') ?></dd></div>
    <div><dt>فصيلة الدم</dt><dd><?= e($patient['blood_type'] ?: '—') ?></dd></div>
    <div><dt>العنوان</dt><dd><?= e($patient['address'] ?: '—') ?></dd></div>
    <div><dt>الحساسية</dt><dd><?= e($patient['allergies'] ?: 'لا يوجد') ?></dd></div>
    <div><dt>أمراض مزمنة</dt><dd><?= e($patient['chronic_diseases'] ?: 'لا يوجد') ?></dd></div>
  </dl>
</div>

<div class="grid-2">
  <div class="card">
    <h2>📅 المواعيد</h2>
    <?php if (!$appointments): ?><p class="hint">لا توجد مواعيد بعد.</p><?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>التاريخ</th><th>الطبيب</th><th>الحالة</th><th></th></tr>
      <?php foreach ($appointments as $a): ?>
      <tr>
        <td><?= e($a['appointment_date']) ?><br><small><?= e(date('H:i', strtotime($a['appointment_time']))) ?></small></td>
        <td><?= e($a['doctor_name']) ?><br><small><?= e($a['specialty']) ?></small></td>
        <td><span class="badge badge-<?= e($a['status']) ?>"><?= e(status_label($a['status'])) ?></span></td>
        <td><?php if ($user['role'] === 'doctor' && $a['status'] !== 'completed' && $a['status'] !== 'cancelled'): ?>
          <a class="btn btn-small" href="visit.php?appointment_id=<?= (int)$a['id'] ?>">كشف</a><?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div><?php endif; ?>
  </div>

  <div class="card">
    <h2>🩺 الزيارات والتشخيصات</h2>
    <?php if (!$records): ?><p class="hint">لا توجد زيارات مسجلة.</p><?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>التاريخ</th><th>الطبيب</th><th>التشخيص</th><th></th></tr>
      <?php foreach ($records as $r): ?>
      <tr>
        <td><?= e(date('Y-m-d', strtotime($r['visit_date']))) ?></td>
        <td><?= e($r['doctor_name']) ?></td>
        <td><?= e(mb_strimwidth($r['diagnosis'], 0, 60, '…')) ?></td>
        <td><?php if ($r['prescription_id']): ?>
          <a class="btn btn-small btn-ghost" href="prescription_print.php?id=<?= (int)$r['prescription_id'] ?>" target="_blank">💊 الوصفة</a>
        <?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div><?php endif; ?>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <h2>🧾 الفواتير</h2>
    <?php if (!$invoices): ?><p class="hint">لا توجد فواتير.</p><?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>#</th><th>الإجمالي</th><th>المدفوع</th><th>الحالة</th><th></th></tr>
      <?php foreach ($invoices as $inv): ?>
      <tr>
        <td><?= (int)$inv['id'] ?></td>
        <td><?= money($inv['total']) ?></td>
        <td><?= money($inv['paid']) ?></td>
        <td><span class="badge badge-<?= e($inv['status']) ?>"><?= e(status_label($inv['status'])) ?></span></td>
        <td><a class="btn btn-small btn-ghost" href="invoice_view.php?id=<?= (int)$inv['id'] ?>">عرض</a></td>
      </tr>
      <?php endforeach; ?>
    </table></div><?php endif; ?>
  </div>

  <div class="card">
    <h2>📎 مرفقات (تحاليل / أشعة)</h2>
    <?php if (!$attachments): ?><p class="hint">لا توجد مرفقات.</p><?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>الملف</th><th>الحجم</th><th>التاريخ</th><th></th></tr>
      <?php foreach ($attachments as $att): ?>
      <tr>
        <td><?= e($att['original_name']) ?></td>
        <td><?= number_format($att['file_size'] / 1024, 1) ?> KB</td>
        <td><?= e(date('Y-m-d', strtotime($att['created_at']))) ?></td>
        <td><a class="btn btn-small btn-ghost" href="attachment.php?id=<?= (int)$att['id'] ?>">تنزيل</a></td>
      </tr>
      <?php endforeach; ?>
    </table></div><?php endif; ?>
    <?php if ($user['role'] !== 'patient'): ?>
    <form method="post" enctype="multipart/form-data" style="margin-top:14px">
      <?= csrf_field() ?><input type="hidden" name="action" value="upload">
      <div class="field"><label>رفع مرفق جديد (صورة/PDF حتى 5MB)</label>
        <input type="file" name="attachment" accept="image/jpeg,image/png,image/webp,application/pdf" required></div>
      <button class="btn btn-small" type="submit">رفع</button>
    </form>
    <?php endif; ?>
  </div>
</div>
<?php page_footer(); ?>
