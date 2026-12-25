<?php
// سجل التدقيق — للمدير فقط
require_once __DIR__ . '/includes/layout.php';
require_role(['admin']);

$action = trim($_GET['action'] ?? '');
$where = '';
$params = [];
if ($action !== '') { $where = 'WHERE a.action = ?'; $params[] = $action; }

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
[$page, $offset, $pages] = pagination($total, 20);

$stmt = $pdo->prepare(
    "SELECT a.*, u.full_name, u.username FROM audit_logs a
       LEFT JOIN users u ON u.id=a.user_id $where
      ORDER BY a.created_at DESC, a.id DESC LIMIT 20 OFFSET $offset"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();
$actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

page_header('سجل التدقيق', 'audit');
?>
<form method="get" class="filters card">
  <div class="field"><label>نوع الإجراء</label>
    <select name="action">
      <option value="">كل الإجراءات</option>
      <?php foreach ($actions as $act): ?>
        <option value="<?= e($act) ?>" <?= $action === $act ? 'selected' : '' ?>><?= e($act) ?></option>
      <?php endforeach; ?>
    </select></div>
  <button class="btn btn-ghost" type="submit">فلترة</button>
  <span class="hint">إجمالي السجلات: <?= $total ?></span>
</form>

<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>الوقت</th><th>المستخدم</th><th>الإجراء</th><th>الكيان</th><th>التفاصيل</th><th>IP</th></tr></thead>
  <tbody>
  <?php if (!$logs): ?><tr><td colspan="6" style="text-align:center">لا توجد سجلات.</td></tr><?php endif; ?>
  <?php foreach ($logs as $log): ?>
    <tr>
      <td style="white-space:nowrap"><?= e($log['created_at']) ?></td>
      <td><?= e($log['full_name'] ?: 'النظام') ?><?= $log['username'] ? '<br><small dir="ltr">' . e($log['username']) . '</small>' : '' ?></td>
      <td><span class="badge"><?= e($log['action']) ?></span></td>
      <td><?= e($log['entity']) ?><?= $log['entity_id'] ? ' #' . (int)$log['entity_id'] : '' ?></td>
      <td><?= e($log['details'] ?: '—') ?></td>
      <td dir="ltr"><?= e($log['ip_address'] ?: '—') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?= pagination_links($page, $pages) ?>
</div>
<?php page_footer(); ?>
