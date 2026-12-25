<?php
// التقارير: فترة زمنية + طبيب — إيرادات ومواعيد وحالات + تصدير CSV وطباعة
require_once __DIR__ . '/includes/layout.php';
require_role(['admin', 'reception']);

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to'] ?? date('Y-m-d');
$doctorId = (int)($_GET['doctor_id'] ?? 0);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to = date('Y-m-d');
if ($from > $to) [$from, $to] = [$to, $from];

$doctorWhere = $doctorId ? ' AND a.doctor_id = ?' : '';
$doctorParams = $doctorId ? [$doctorId] : [];

// ملخص المواعيد حسب الحالة
$stmt = $pdo->prepare(
    "SELECT a.status, COUNT(*) AS c FROM appointments a
      WHERE a.appointment_date BETWEEN ? AND ? $doctorWhere GROUP BY a.status"
);
$stmt->execute(array_merge([$from, $to], $doctorParams));
$byStatus = [];
foreach ($stmt->fetchAll() as $row) $byStatus[$row['status']] = (int)$row['c'];
$totalAppts = array_sum($byStatus);

// الإيرادات (مدفوعات فعلية) والفواتير الصادرة في الفترة
$invDoctorWhere = $doctorId ? ' AND i.doctor_id = ?' : '';
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN invoices i ON i.id=p.invoice_id
      WHERE DATE(p.paid_at) BETWEEN ? AND ? $invDoctorWhere"
);
$stmt->execute(array_merge([$from, $to], $doctorParams));
$revenue = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS c, COALESCE(SUM(i.total),0) AS total,
            SUM(i.status='paid') AS paid_c, SUM(i.status='unpaid') AS unpaid_c, SUM(i.status='partial') AS partial_c
       FROM invoices i WHERE DATE(i.issued_at) BETWEEN ? AND ? $invDoctorWhere"
);
$stmt->execute(array_merge([$from, $to], $doctorParams));
$invoiceStats = $stmt->fetch();

// أداء كل طبيب
$stmt = $pdo->prepare(
    "SELECT u.full_name, s.name AS specialty,
            COUNT(DISTINCT a.id) AS appts,
            SUM(a.status='completed') AS completed,
            COALESCE((SELECT SUM(p.amount) FROM payments p JOIN invoices i2 ON i2.id=p.invoice_id
                       WHERE i2.doctor_id=d.id AND DATE(p.paid_at) BETWEEN ? AND ?),0) AS revenue
       FROM doctors d JOIN users u ON u.id=d.user_id JOIN specialties s ON s.id=d.specialty_id
       LEFT JOIN appointments a ON a.doctor_id=d.id AND a.appointment_date BETWEEN ? AND ?
      GROUP BY d.id ORDER BY revenue DESC"
);
$stmt->execute([$from, $to, $from, $to]);
$byDoctor = $stmt->fetchAll();

// تفاصيل يومية
$stmt = $pdo->prepare(
    "SELECT a.appointment_date AS day, COUNT(*) AS appts,
            SUM(a.status='completed') AS completed,
            COALESCE((SELECT SUM(p.amount) FROM payments p JOIN invoices i ON i.id=p.invoice_id
                       WHERE DATE(p.paid_at)=a.appointment_date
                       " . ($doctorId ? 'AND i.doctor_id = ?' : '') . "),0) AS revenue
       FROM appointments a
      WHERE a.appointment_date BETWEEN ? AND ? $doctorWhere
      GROUP BY a.appointment_date ORDER BY a.appointment_date"
);
$stmt->execute(array_merge($doctorParams, [$from, $to], $doctorParams));
$daily = $stmt->fetchAll();

// تصدير CSV (مع BOM حتى يقرأ Excel العربية صحيحة)
if (($_GET['export'] ?? '') === 'csv') {
    audit($pdo, 'export', 'reports', null, "تصدير تقرير CSV من $from إلى $to");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="shifa-report-' . $from . '-' . $to . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['تقرير عيادة شفاء', "من $from إلى $to"]);
    fputcsv($out, []);
    fputcsv($out, ['اليوم', 'المواعيد', 'المكتملة', 'الإيرادات']);
    foreach ($daily as $d) fputcsv($out, [$d['day'], $d['appts'], $d['completed'], $d['revenue']]);
    fputcsv($out, []);
    fputcsv($out, ['الطبيب', 'التخصص', 'المواعيد', 'المكتملة', 'الإيرادات']);
    foreach ($byDoctor as $d) fputcsv($out, [$d['full_name'], $d['specialty'], $d['appts'], $d['completed'] ?? 0, $d['revenue']]);
    fputcsv($out, []);
    fputcsv($out, ['إجمالي المواعيد', $totalAppts, 'إجمالي الإيرادات', $revenue]);
    fclose($out);
    exit;
}

$doctors = $pdo->query(
    "SELECT d.id, u.full_name FROM doctors d JOIN users u ON u.id=d.user_id ORDER BY u.full_name"
)->fetchAll();

page_header('التقارير', 'reports');
?>
<form method="get" class="filters card no-print">
  <div class="field"><label>من تاريخ</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div class="field"><label>إلى تاريخ</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <div class="field"><label>الطبيب</label>
    <select name="doctor_id">
      <option value="0">كل الأطباء</option>
      <?php foreach ($doctors as $d): ?>
        <option value="<?= (int)$d['id'] ?>" <?= $doctorId === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['full_name']) ?></option>
      <?php endforeach; ?>
    </select></div>
  <button class="btn" type="submit">عرض التقرير</button>
  <a class="btn btn-ghost" href="reports.php?from=<?= e($from) ?>&to=<?= e($to) ?>&doctor_id=<?= $doctorId ?>&export=csv">⬇️ تصدير CSV</a>
  <button class="btn btn-ghost" type="button" onclick="window.print()">🖨️ طباعة</button>
  <span class="hint">اختصارات:
    <a href="reports.php?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">اليوم</a> ·
    <a href="reports.php?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>">هذا الشهر</a> ·
    <a href="reports.php?from=<?= date('Y-01-01') ?>&to=<?= date('Y-m-d') ?>">هذه السنة</a>
  </span>
</form>

<div class="stats">
  <div class="stat"><div class="num"><?= $totalAppts ?></div><div class="lbl">مواعيد الفترة</div></div>
  <div class="stat"><div class="num"><?= (int)($byStatus['completed'] ?? 0) ?></div><div class="lbl">كشوفات مكتملة</div></div>
  <div class="stat"><div class="num"><?= money($revenue) ?></div><div class="lbl">إيرادات محصلة</div></div>
  <div class="stat"><div class="num"><?= (int)$invoiceStats['c'] ?></div><div class="lbl">فواتير صادرة (<?= money($invoiceStats['total']) ?>)</div></div>
  <div class="stat"><div class="num"><?= (int)($byStatus['cancelled'] ?? 0) + (int)($byStatus['no_show'] ?? 0) ?></div><div class="lbl">ملغي / لم يحضر</div></div>
</div>

<div class="grid-2">
  <div class="card">
    <h2>المواعيد حسب الحالة</h2>
    <div class="table-wrap"><table>
      <tr><th>الحالة</th><th>العدد</th><th>النسبة</th></tr>
      <?php foreach (['scheduled','waiting','in_exam','completed','cancelled','no_show'] as $st): ?>
      <tr>
        <td><span class="badge badge-<?= $st ?>"><?= status_label($st) ?></span></td>
        <td><?= (int)($byStatus[$st] ?? 0) ?></td>
        <td><?= $totalAppts ? number_format(($byStatus[$st] ?? 0) / $totalAppts * 100, 1) : 0 ?>%</td>
      </tr>
      <?php endforeach; ?>
    </table></div>
    <h2 style="margin-top:20px">حالة الفواتير</h2>
    <div class="table-wrap"><table>
      <tr><th>مدفوعة</th><th>جزئيًا</th><th>غير مدفوعة</th></tr>
      <tr><td><?= (int)$invoiceStats['paid_c'] ?></td><td><?= (int)$invoiceStats['partial_c'] ?></td><td><?= (int)$invoiceStats['unpaid_c'] ?></td></tr>
    </table></div>
  </div>

  <div class="card">
    <h2>أداء الأطباء</h2>
    <div class="table-wrap"><table>
      <tr><th>الطبيب</th><th>التخصص</th><th>مواعيد</th><th>مكتملة</th><th>إيرادات</th></tr>
      <?php foreach ($byDoctor as $d): ?>
      <tr>
        <td><?= e($d['full_name']) ?></td><td><?= e($d['specialty']) ?></td>
        <td><?= (int)$d['appts'] ?></td><td><?= (int)($d['completed'] ?? 0) ?></td>
        <td><?= money($d['revenue']) ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div>
  </div>
</div>

<div class="card">
  <h2>التفاصيل اليومية</h2>
  <?php if (!$daily): ?><p class="hint">لا توجد مواعيد في هذه الفترة.</p><?php else: ?>
  <div class="table-wrap"><table>
    <tr><th>اليوم</th><th>المواعيد</th><th>المكتملة</th><th>الإيرادات المحصلة</th></tr>
    <?php foreach ($daily as $d): ?>
    <tr><td><?= e($d['day']) ?></td><td><?= (int)$d['appts'] ?></td>
        <td><?= (int)($d['completed'] ?? 0) ?></td><td><?= money($d['revenue']) ?></td></tr>
    <?php endforeach; ?>
  </table></div><?php endif; ?>
</div>
<?php page_footer(); ?>
