<?php
// قائمة الفواتير مع فلترة بالحالة وبحث
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception', 'patient']);
$patientId = current_patient_id($pdo);

$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$where = [];
$params = [];
if ($user['role'] === 'patient') { $where[] = 'i.patient_id = ?'; $params[] = $patientId; }
if (in_array($status, ['unpaid','partial','paid'], true)) { $where[] = 'i.status = ?'; $params[] = $status; }
if ($q !== '') { $where[] = '(p.full_name LIKE ? OR i.id = ?)'; $params[] = "%$q%"; $params[] = is_numeric($q) ? (int)$q : 0; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM invoices i JOIN patients p ON p.id=i.patient_id $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
[$page, $offset, $pages] = pagination($total, 12);

$stmt = $pdo->prepare(
    "SELECT i.*, p.full_name AS patient_name, COALESCE(SUM(pay.amount),0) AS paid
       FROM invoices i JOIN patients p ON p.id=i.patient_id
       LEFT JOIN payments pay ON pay.invoice_id=i.id
       $whereSql GROUP BY i.id ORDER BY i.issued_at DESC LIMIT 12 OFFSET $offset"
);
$stmt->execute($params);
$invoices = $stmt->fetchAll();

page_header($user['role'] === 'patient' ? 'فواتيري' : 'الفواتير', 'invoices');
?>
<form method="get" class="filters card">
  <div class="field"><label>بحث (اسم المريض أو رقم الفاتورة)</label>
    <input name="q" value="<?= e($q) ?>"></div>
  <div class="field"><label>الحالة</label>
    <select name="status">
      <option value="">كل الحالات</option>
      <?php foreach (['unpaid','partial','paid'] as $st): ?>
        <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= status_label($st) ?></option>
      <?php endforeach; ?>
    </select></div>
  <button class="btn btn-ghost" type="submit">فلترة</button>
</form>

<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>#</th><th>المريض</th><th>التاريخ</th><th>الإجمالي</th><th>المدفوع</th><th>المتبقي</th><th>الحالة</th><th></th></tr></thead>
  <tbody>
  <?php if (!$invoices): ?><tr><td colspan="8" style="text-align:center">لا توجد فواتير مطابقة.</td></tr><?php endif; ?>
  <?php foreach ($invoices as $inv): ?>
    <tr>
      <td><?= (int)$inv['id'] ?></td>
      <td><?= e($inv['patient_name']) ?></td>
      <td><?= e(date('Y-m-d', strtotime($inv['issued_at']))) ?></td>
      <td><?= money($inv['total']) ?></td>
      <td><?= money($inv['paid']) ?></td>
      <td><?= money(max(0, $inv['total'] - $inv['paid'])) ?></td>
      <td><span class="badge badge-<?= e($inv['status']) ?>"><?= e(status_label($inv['status'])) ?></span></td>
      <td><a class="btn btn-small btn-ghost" href="invoice_view.php?id=<?= (int)$inv['id'] ?>">عرض / دفع</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?= pagination_links($page, $pages) ?>
</div>
<?php page_footer(); ?>
