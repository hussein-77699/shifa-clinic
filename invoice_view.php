<?php
// عرض فاتورة + تسجيل دفعة + طباعة
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception', 'patient']);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT i.*, p.full_name AS patient_name, p.phone AS patient_phone,
            u.full_name AS doctor_name
       FROM invoices i JOIN patients p ON p.id=i.patient_id
       LEFT JOIN doctors d ON d.id=i.doctor_id
       LEFT JOIN users u ON u.id=d.user_id
      WHERE i.id = ?"
);
$stmt->execute([$id]);
$invoice = $stmt->fetch();
if (!$invoice) { flash('error', 'الفاتورة غير موجودة.'); redirect('invoices.php'); }
if ($user['role'] === 'patient' && (int)$invoice['patient_id'] !== current_patient_id($pdo)) {
    http_response_code(403); exit('غير مصرّح.');
}

// تسجيل دفعة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'pay') {
    csrf_check();
    require_role(['admin', 'reception']);
    $amount = (float)($_POST['amount'] ?? 0);
    $method = in_array($_POST['method'] ?? '', ['cash','card','transfer'], true) ? $_POST['method'] : 'cash';
    $paidStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?');
    $paidStmt->execute([$id]);
    $remaining = (float)$invoice['total'] - (float)$paidStmt->fetchColumn();
    if ($amount <= 0) {
        flash('error', 'أدخل مبلغًا أكبر من صفر.');
    } elseif ($amount > $remaining + 0.001) {
        flash('error', 'المبلغ أكبر من المتبقي (' . money($remaining) . ').');
    } else {
        $pdo->prepare('INSERT INTO payments (invoice_id, amount, method, notes, received_by) VALUES (?,?,?,?,?)')
            ->execute([$id, $amount, $method, trim($_POST['notes'] ?? '') ?: null, $user['id']]);
        refresh_invoice_status($pdo, $id);
        audit($pdo, 'payment', 'invoices', $id, 'تسجيل دفعة ' . money($amount));
        flash('success', 'تم تسجيل الدفعة.');
    }
    redirect('invoice_view.php?id=' . $id);
}

$items = $pdo->prepare('SELECT * FROM invoice_items WHERE invoice_id=?');
$items->execute([$id]); $items = $items->fetchAll();
$payments = $pdo->prepare(
    'SELECT pay.*, u.full_name AS receiver FROM payments pay
       LEFT JOIN users u ON u.id=pay.received_by WHERE pay.invoice_id=? ORDER BY pay.paid_at'
);
$payments->execute([$id]); $payments = $payments->fetchAll();
$paidTotal = array_sum(array_column($payments, 'amount'));
$remaining = max(0, (float)$invoice['total'] - $paidTotal);
$methodLabels = ['cash' => 'نقدًا', 'card' => 'بطاقة', 'transfer' => 'تحويل'];

page_header('فاتورة #' . $id, 'invoices');
?>
<div class="toolbar no-print">
  <button class="btn" onclick="window.print()">🖨️ طباعة الفاتورة</button>
  <a class="btn btn-ghost" href="invoices.php">كل الفواتير</a>
  <a class="btn btn-ghost" href="patient_view.php?id=<?= (int)$invoice['patient_id'] ?>">ملف المريض</a>
</div>

<div class="print-sheet">
  <div class="clinic-head">
    <h1>🩺 عيادة شفاء الطبية</h1>
    <div>فاتورة رقم <?= $id ?> — <?= e(date('Y-m-d H:i', strtotime($invoice['issued_at']))) ?></div>
  </div>
  <dl class="dl">
    <div><dt>المريض</dt><dd><?= e($invoice['patient_name']) ?></dd></div>
    <div><dt>الهاتف</dt><dd dir="ltr"><?= e($invoice['patient_phone']) ?></dd></div>
    <div><dt>الطبيب</dt><dd><?= e($invoice['doctor_name'] ?: '—') ?></dd></div>
    <div><dt>الحالة</dt><dd><span class="badge badge-<?= e($invoice['status']) ?>"><?= e(status_label($invoice['status'])) ?></span></dd></div>
  </dl>
  <div class="table-wrap" style="margin-top:16px"><table>
    <thead><tr><th>البند</th><th>الكمية</th><th>سعر الوحدة</th><th>الإجمالي</th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr><td><?= e($it['description']) ?></td><td><?= (int)$it['quantity'] ?></td>
          <td><?= money($it['unit_price']) ?></td><td><?= money($it['line_total']) ?></td></tr>
    <?php endforeach; ?>
      <tr><td colspan="3">المجموع الفرعي</td><td><?= money($invoice['subtotal']) ?></td></tr>
      <?php if ((float)$invoice['discount'] > 0): ?>
      <tr><td colspan="3">الخصم</td><td>− <?= money($invoice['discount']) ?></td></tr>
      <?php endif; ?>
      <tr class="total-row"><td colspan="3">الإجمالي المستحق</td><td><?= money($invoice['total']) ?></td></tr>
      <tr><td colspan="3">المدفوع</td><td><?= money($paidTotal) ?></td></tr>
      <tr class="total-row"><td colspan="3">المتبقي</td><td><?= money($remaining) ?></td></tr>
    </tbody>
  </table></div>
</div>

<div class="grid-2 no-print" style="margin-top:18px">
  <div class="card">
    <h2>💵 المدفوعات</h2>
    <?php if (!$payments): ?><p class="hint">لا توجد مدفوعات بعد.</p><?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>التاريخ</th><th>المبلغ</th><th>الطريقة</th><th>استلمها</th></tr>
      <?php foreach ($payments as $pay): ?>
      <tr>
        <td><?= e(date('Y-m-d H:i', strtotime($pay['paid_at']))) ?></td>
        <td><?= money($pay['amount']) ?></td>
        <td><?= e($methodLabels[$pay['method']] ?? $pay['method']) ?></td>
        <td><?= e($pay['receiver'] ?: '—') ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div><?php endif; ?>
  </div>

  <?php if ($user['role'] !== 'patient' && $remaining > 0): ?>
  <div class="card">
    <h2>➕ تسجيل دفعة</h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="pay">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="field"><label>المبلغ (المتبقي: <?= money($remaining) ?>)</label>
        <input name="amount" type="number" min="0.01" step="0.01" max="<?= e($remaining) ?>" value="<?= e($remaining) ?>" required></div>
      <div class="field"><label>طريقة الدفع</label>
        <select name="method">
          <option value="cash">نقدًا</option><option value="card">بطاقة</option><option value="transfer">تحويل</option>
        </select></div>
      <div class="field"><label>ملاحظة</label><input name="notes"></div>
      <button class="btn" type="submit">تسجيل الدفعة</button>
    </form>
  </div>
  <?php elseif ($remaining <= 0): ?>
  <div class="card empty-state"><h2>✅ الفاتورة مسددة بالكامل</h2></div>
  <?php endif; ?>
</div>
<?php page_footer(); ?>
