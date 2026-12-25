<?php
// لوحة التحكم: إحصائيات حقيقية من قاعدة البيانات حسب الدور
require_once __DIR__ . '/includes/layout.php';
$user = require_login();
$role = $user['role'];
$doctorId  = current_doctor_id($pdo);
$patientId = current_patient_id($pdo);

// ---- إحصائيات عامة ----
$todayAppts = $pdo->query("SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE() AND status NOT IN ('cancelled')")->fetchColumn();
$totalPatients = $pdo->query('SELECT COUNT(*) FROM patients')->fetchColumn();
$waitingNow = $pdo->query("SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE() AND status = 'waiting'")->fetchColumn();
$todayRevenue = $pdo->query('SELECT COALESCE(SUM(amount),0) FROM payments WHERE DATE(paid_at) = CURDATE()')->fetchColumn();
$unpaidInvoices = $pdo->query("SELECT COUNT(*) FROM invoices WHERE status != 'paid'")->fetchColumn();

// ---- إحصائيات الطبيب ----
$myToday = $myWaiting = $myCompletedMonth = 0;
if ($doctorId) {
    $q = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND appointment_date=CURDATE() AND status NOT IN ('cancelled')");
    $q->execute([$doctorId]); $myToday = $q->fetchColumn();
    $q = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND appointment_date=CURDATE() AND status='waiting'");
    $q->execute([$doctorId]); $myWaiting = $q->fetchColumn();
    $q = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND status='completed' AND MONTH(appointment_date)=MONTH(CURDATE()) AND YEAR(appointment_date)=YEAR(CURDATE())");
    $q->execute([$doctorId]); $myCompletedMonth = $q->fetchColumn();
}

// ---- بيانات الرسم البياني: آخر 7 أيام (مواعيد + إيرادات) ----
$chart = [];
$dayNames = ['الأحد','الاثنين','الثلاثاء','الأربعاء','الخميس','الجمعة','السبت'];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    if ($role === 'doctor' && $doctorId) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date=? AND doctor_id=? AND status NOT IN ('cancelled')");
        $q->execute([$date, $doctorId]);
        $r = $pdo->prepare('SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN invoices i ON i.id=p.invoice_id WHERE DATE(p.paid_at)=? AND i.doctor_id=?');
        $r->execute([$date, $doctorId]);
    } elseif ($role === 'patient' && $patientId) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date=? AND patient_id=? AND status NOT IN ('cancelled')");
        $q->execute([$date, $patientId]);
        $r = $pdo->prepare('SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN invoices i ON i.id=p.invoice_id WHERE DATE(p.paid_at)=? AND i.patient_id=?');
        $r->execute([$date, $patientId]);
    } else {
        $q = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date=? AND status NOT IN ('cancelled')");
        $q->execute([$date]);
        $r = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE DATE(paid_at)=?');
        $r->execute([$date]);
    }
    $chart[] = [
        'label' => $dayNames[(int)date('w', strtotime($date))],
        'appointments' => (int)$q->fetchColumn(),
        'revenue' => (float)$r->fetchColumn(),
    ];
}

// ---- قائمة اليوم (استقبال/مدير: الكل — طبيب: مرضاه — مريض: مواعيده القادمة) ----
if ($role === 'patient' && $patientId) {
    $stmt = $pdo->prepare(
        "SELECT a.*, d.id AS doc_id, u.full_name AS doctor_name, s.name AS specialty
           FROM appointments a JOIN doctors d ON d.id=a.doctor_id
           JOIN users u ON u.id=d.user_id JOIN specialties s ON s.id=d.specialty_id
          WHERE a.patient_id=? AND a.appointment_date>=CURDATE() AND a.status NOT IN ('cancelled')
          ORDER BY a.appointment_date, a.appointment_time LIMIT 8"
    );
    $stmt->execute([$patientId]);
} elseif ($role === 'doctor' && $doctorId) {
    $stmt = $pdo->prepare(
        "SELECT a.*, p.full_name AS patient_name FROM appointments a
           JOIN patients p ON p.id=a.patient_id
          WHERE a.doctor_id=? AND a.appointment_date=CURDATE() AND a.status NOT IN ('cancelled')
          ORDER BY a.appointment_time"
    );
    $stmt->execute([$doctorId]);
} else {
    $stmt = $pdo->query(
        "SELECT a.*, p.full_name AS patient_name, u.full_name AS doctor_name
           FROM appointments a JOIN patients p ON p.id=a.patient_id
           JOIN doctors d ON d.id=a.doctor_id JOIN users u ON u.id=d.user_id
          WHERE a.appointment_date=CURDATE() AND a.status NOT IN ('cancelled')
          ORDER BY a.appointment_time"
    );
}
$todayList = $stmt->fetchAll();

page_header('لوحة التحكم — مرحبًا ' . $user['full_name'], 'dashboard');
?>

<?php if ($role === 'admin' || $role === 'reception'): ?>
<div class="stats">
  <div class="stat"><div class="num"><?= (int)$todayAppts ?></div><div class="lbl">مواعيد اليوم</div></div>
  <div class="stat"><div class="num"><?= (int)$waitingNow ?></div><div class="lbl">في الانتظار الآن</div></div>
  <div class="stat"><div class="num"><?= (int)$totalPatients ?></div><div class="lbl">إجمالي المرضى</div></div>
  <div class="stat"><div class="num"><?= money($todayRevenue) ?></div><div class="lbl">إيرادات اليوم</div></div>
  <div class="stat"><div class="num"><?= (int)$unpaidInvoices ?></div><div class="lbl">فواتير غير مسددة</div></div>
</div>
<?php elseif ($role === 'doctor'): ?>
<div class="stats">
  <div class="stat"><div class="num"><?= (int)$myToday ?></div><div class="lbl">مواعيدي اليوم</div></div>
  <div class="stat"><div class="num"><?= (int)$myWaiting ?></div><div class="lbl">بانتظاري الآن</div></div>
  <div class="stat"><div class="num"><?= (int)$myCompletedMonth ?></div><div class="lbl">كشوفات مكتملة هذا الشهر</div></div>
</div>
<?php else: ?>
<div class="stats">
  <div class="stat"><div class="num"><?= count($todayList) ?></div><div class="lbl">مواعيدي القادمة</div></div>
</div>
<?php endif; ?>

<div class="grid-2">
  <div class="card">
    <h2><?= $role === 'patient' ? 'مواعيدي القادمة' : ($role === 'doctor' ? 'قائمة مرضاي اليوم' : 'مواعيد اليوم') ?></h2>
    <?php if (!$todayList): ?>
      <p class="hint">لا توجد مواعيد.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>الوقت</th><th><?= $role === 'patient' ? 'الطبيب' : 'المريض' ?></th>
          <?php if ($role !== 'doctor' && $role !== 'patient'): ?><th>الطبيب</th><?php endif; ?>
          <th>الحالة</th><th></th></tr>
      <?php foreach ($todayList as $a): ?>
      <tr>
        <td><?= e(date('H:i', strtotime($a['appointment_time']))) ?><?= $role === 'patient' ? '<br><small>' . e($a['appointment_date']) . '</small>' : '' ?></td>
        <td><?= e($role === 'patient' ? $a['doctor_name'] . ' (' . $a['specialty'] . ')' : $a['patient_name']) ?></td>
        <?php if ($role !== 'doctor' && $role !== 'patient'): ?><td><?= e($a['doctor_name']) ?></td><?php endif; ?>
        <td><span class="badge badge-<?= e($a['status']) ?>"><?= e(status_label($a['status'])) ?></span></td>
        <td>
          <?php if ($role === 'doctor' && $a['status'] !== 'completed'): ?>
            <a class="btn btn-small" href="visit.php?appointment_id=<?= (int)$a['id'] ?>">بدء الكشف</a>
          <?php elseif ($role !== 'patient'): ?>
            <a class="btn btn-small btn-ghost" href="patient_view.php?id=<?= (int)$a['patient_id'] ?>">الملف</a>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>آخر 7 أيام — المواعيد والإيرادات</h2>
    <canvas class="chart" id="chart"></canvas>
    <script>window.CHART_DATA = <?= json_encode($chart, JSON_UNESCAPED_UNICODE) ?>;</script>
  </div>
</div>

<?php page_footer(); ?>
