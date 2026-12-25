<?php
// قائمة الأطباء
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    require_role(['admin']);
    $id = (int)($_POST['id'] ?? 0);
    try {
        $pdo->prepare('DELETE FROM doctors WHERE id=?')->execute([$id]);
        audit($pdo, 'delete', 'doctors', $id, 'حذف طبيب');
        flash('success', 'تم حذف الطبيب.');
    } catch (PDOException $e) {
        flash('error', 'لا يمكن حذف طبيب له مواعيد أو سجلات — عطّله بدلًا من حذفه من صفحة التعديل.');
    }
    redirect('doctors.php');
}

$doctors = $pdo->query(
    "SELECT d.*, u.full_name, u.username, s.name AS specialty,
            (SELECT COUNT(*) FROM appointments a WHERE a.doctor_id=d.id AND a.appointment_date=CURDATE()
              AND a.status NOT IN ('cancelled')) AS today_count
       FROM doctors d JOIN users u ON u.id=d.user_id JOIN specialties s ON s.id=d.specialty_id
      ORDER BY u.full_name"
)->fetchAll();
$schedules = $pdo->query('SELECT * FROM doctor_schedules ORDER BY day_of_week')->fetchAll();
$dayNames = ['الأحد','الاثنين','الثلاثاء','الأربعاء','الخميس','الجمعة','السبت'];
$scheduleByDoctor = [];
foreach ($schedules as $s) {
    $scheduleByDoctor[$s['doctor_id']][] = $dayNames[(int)$s['day_of_week']] . ' '
        . date('H:i', strtotime($s['start_time'])) . '–' . date('H:i', strtotime($s['end_time']));
}

page_header('الأطباء', 'doctors');
?>
<div class="toolbar">
  <span class="spacer"></span>
  <?php if ($user['role'] === 'admin'): ?><a class="btn" href="doctor_form.php">➕ طبيب جديد</a><?php endif; ?>
</div>
<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>الطبيب</th><th>التخصص</th><th>رسوم الكشف</th><th>الغرفة</th><th>مواعيد اليوم</th><th>جدول العمل</th><th>الحالة</th><th>إجراءات</th></tr></thead>
  <tbody>
  <?php foreach ($doctors as $d): ?>
    <tr>
      <td><strong><?= e($d['full_name']) ?></strong><br><small dir="ltr"><?= e($d['username']) ?></small></td>
      <td><?= e($d['specialty']) ?></td>
      <td><?= money($d['consultation_fee']) ?></td>
      <td><?= e($d['room_number'] ?: '—') ?></td>
      <td><?= (int)$d['today_count'] ?></td>
      <td><small><?= e(implode('، ', $scheduleByDoctor[$d['id']] ?? ['—'])) ?></small></td>
      <td><?= $d['is_active'] ? '<span class="badge badge-paid">فعّال</span>' : '<span class="badge badge-unpaid">معطّل</span>' ?></td>
      <td style="white-space:nowrap">
        <a class="btn btn-small btn-ghost" href="appointments.php?doctor_id=<?= (int)$d['id'] ?>">مواعيده</a>
        <?php if ($user['role'] === 'admin'): ?>
          <a class="btn btn-small btn-ghost" href="doctor_form.php?id=<?= (int)$d['id'] ?>">تعديل</a>
          <form method="post" style="display:inline" data-confirm="حذف هذا الطبيب؟">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
            <button class="btn btn-small btn-danger" type="submit">حذف</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
<?php page_footer(); ?>
