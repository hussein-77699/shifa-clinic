<?php
// المواعيد: فلترة بالتاريخ/الطبيب/الحالة + تغيير الحالة + إلغاء
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception', 'doctor', 'patient']);
$doctorId  = current_doctor_id($pdo);
$patientId = current_patient_id($pdo);

// تغيير حالة موعد
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $apptId = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    // جلب الموعد للتحقق من الملكية
    $stmt = $pdo->prepare('SELECT * FROM appointments WHERE id = ?');
    $stmt->execute([$apptId]);
    $appt = $stmt->fetch();
    if (!$appt) { flash('error', 'الموعد غير موجود.'); redirect('appointments.php'); }
    if ($user['role'] === 'doctor' && (int)$appt['doctor_id'] !== $doctorId) {
        flash('error', 'هذا الموعد ليس من مواعيدك.'); redirect('appointments.php');
    }
    if ($user['role'] === 'patient' && (int)$appt['patient_id'] !== $patientId) {
        flash('error', 'هذا الموعد ليس لك.'); redirect('appointments.php');
    }

    if ($action === 'status') {
        $new = $_POST['status'] ?? '';
        $allowed = ['scheduled','waiting','in_exam','cancelled','no_show'];
        if ($user['role'] === 'patient') $allowed = ['cancelled'];
        if (!in_array($new, $allowed, true)) { flash('error', 'حالة غير صالحة.'); redirect('appointments.php'); }
        if ($appt['status'] === 'completed') { flash('error', 'الموعد مكتمل ولا يمكن تغيير حالته.'); redirect('appointments.php'); }
        $pdo->prepare('UPDATE appointments SET status=? WHERE id=?')->execute([$new, $apptId]);
        audit($pdo, 'status', 'appointments', $apptId, 'تغيير حالة موعد إلى: ' . status_label($new));
        flash('success', 'تم تحديث حالة الموعد إلى: ' . status_label($new));
    } elseif ($action === 'delete') {
        require_role(['admin', 'reception']);
        $pdo->prepare('DELETE FROM appointments WHERE id=?')->execute([$apptId]);
        audit($pdo, 'delete', 'appointments', $apptId, 'حذف موعد');
        flash('success', 'تم حذف الموعد.');
    }
    redirect('appointments.php?' . http_build_query(array_filter([
        'date' => $_POST['back_date'] ?? '', 'doctor_id' => $_POST['back_doctor'] ?? '', 'status' => $_POST['back_status'] ?? '',
    ])));
}

// الفلاتر
$date     = $_GET['date'] ?? date('Y-m-d');
$filterDoctor = (int)($_GET['doctor_id'] ?? 0);
$status   = $_GET['status'] ?? '';
$showAll  = isset($_GET['all']);

$where = [];
$params = [];
if (!$showAll && $date !== '') { $where[] = 'a.appointment_date = ?'; $params[] = $date; }
if ($status !== '') { $where[] = 'a.status = ?'; $params[] = $status; }
if ($user['role'] === 'doctor')  { $where[] = 'a.doctor_id = ?';  $params[] = $doctorId; }
elseif ($filterDoctor)           { $where[] = 'a.doctor_id = ?';  $params[] = $filterDoctor; }
if ($user['role'] === 'patient') { $where[] = 'a.patient_id = ?'; $params[] = $patientId; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM appointments a $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
[$page, $offset, $pages] = pagination($total, 12);

$stmt = $pdo->prepare(
    "SELECT a.*, p.full_name AS patient_name, p.phone AS patient_phone,
            u.full_name AS doctor_name, s.name AS specialty
       FROM appointments a
       JOIN patients p ON p.id=a.patient_id
       JOIN doctors d ON d.id=a.doctor_id
       JOIN users u ON u.id=d.user_id
       JOIN specialties s ON s.id=d.specialty_id
       $whereSql
      ORDER BY a.appointment_date DESC, a.appointment_time ASC
      LIMIT 12 OFFSET $offset"
);
$stmt->execute($params);
$appointments = $stmt->fetchAll();

$doctors = $pdo->query(
    "SELECT d.id, u.full_name, s.name AS specialty FROM doctors d
       JOIN users u ON u.id=d.user_id JOIN specialties s ON s.id=d.specialty_id
      WHERE d.is_active=1 ORDER BY u.full_name"
)->fetchAll();

page_header($user['role'] === 'patient' ? 'مواعيدي' : 'المواعيد', 'appointments');
?>
<div class="toolbar">
  <form method="get" class="filters">
    <div class="field"><label>التاريخ</label>
      <input type="date" name="date" value="<?= e($date) ?>"></div>
    <?php if ($user['role'] !== 'doctor'): ?>
    <div class="field"><label>الطبيب</label>
      <select name="doctor_id">
        <option value="0">كل الأطباء</option>
        <?php foreach ($doctors as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= $filterDoctor === (int)$d['id'] ? 'selected' : '' ?>>
            <?= e($d['full_name']) ?> — <?= e($d['specialty']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <?php endif; ?>
    <div class="field"><label>الحالة</label>
      <select name="status">
        <option value="">كل الحالات</option>
        <?php foreach (['scheduled','waiting','in_exam','completed','cancelled','no_show'] as $st): ?>
          <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= status_label($st) ?></option>
        <?php endforeach; ?>
      </select></div>
    <button class="btn btn-ghost" type="submit">فلترة</button>
    <a class="btn btn-ghost" href="appointments.php?all=1">عرض الكل</a>
  </form>
  <span class="spacer"></span>
  <?php if (in_array($user['role'], ['admin','reception'], true)): ?>
    <a class="btn" href="appointment_form.php">➕ حجز موعد</a>
  <?php endif; ?>
</div>

<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>التاريخ والوقت</th><th>المريض</th><th>الطبيب</th><th>سبب الزيارة</th><th>الحالة</th><th>إجراءات</th></tr></thead>
  <tbody>
  <?php if (!$appointments): ?>
    <tr><td colspan="6" style="text-align:center">لا توجد مواعيد مطابقة للفلتر.</td></tr>
  <?php endif; ?>
  <?php foreach ($appointments as $a): ?>
    <tr>
      <td><?= e($a['appointment_date']) ?><br><strong><?= e(date('H:i', strtotime($a['appointment_time']))) ?></strong></td>
      <td><?php if ($user['role'] !== 'patient'): ?>
            <a href="patient_view.php?id=<?= (int)$a['patient_id'] ?>"><?= e($a['patient_name']) ?></a>
          <?php else: ?><?= e($a['patient_name']) ?><?php endif; ?>
          <br><small dir="ltr"><?= e($a['patient_phone']) ?></small></td>
      <td><?= e($a['doctor_name']) ?><br><small><?= e($a['specialty']) ?></small></td>
      <td><?= e($a['reason'] ?: '—') ?></td>
      <td><span class="badge badge-<?= e($a['status']) ?>"><?= e(status_label($a['status'])) ?></span></td>
      <td style="white-space:nowrap">
        <?php if ($user['role'] === 'doctor' && !in_array($a['status'], ['completed','cancelled'], true)): ?>
          <a class="btn btn-small" href="visit.php?appointment_id=<?= (int)$a['id'] ?>">🩺 كشف</a>
        <?php endif; ?>
        <?php if (in_array($user['role'], ['admin','reception'], true) && $a['status'] !== 'completed'): ?>
          <a class="btn btn-small btn-ghost" href="appointment_form.php?id=<?= (int)$a['id'] ?>">تعديل</a>
        <?php endif; ?>
        <?php if ($a['status'] !== 'completed' && $a['status'] !== 'cancelled'): ?>
          <form method="post" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <input type="hidden" name="back_date" value="<?= e($date) ?>">
            <input type="hidden" name="back_doctor" value="<?= $filterDoctor ?>">
            <input type="hidden" name="back_status" value="<?= e($status) ?>">
            <select name="status" onchange="this.form.submit()" style="width:auto;padding:5px">
              <option value="">تغيير الحالة…</option>
              <?php if ($user['role'] !== 'patient'): ?>
                <option value="waiting">في الانتظار</option>
                <option value="in_exam">داخل الكشف</option>
                <option value="no_show">لم يحضر</option>
              <?php endif; ?>
              <option value="cancelled">إلغاء الموعد</option>
            </select>
          </form>
        <?php endif; ?>
        <?php if (in_array($user['role'], ['admin','reception'], true)): ?>
          <form method="post" style="display:inline" data-confirm="حذف هذا الموعد نهائيًا؟">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <button class="btn btn-small btn-danger" type="submit">حذف</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?= pagination_links($page, $pages) ?>
</div>
<?php page_footer(); ?>
