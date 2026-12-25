<?php
// قائمة المرضى: بحث خادمي + بحث فوري AJAX + ترقيم + حذف
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception', 'doctor']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    require_role(['admin', 'reception']);
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare('DELETE FROM patients WHERE id = ?')->execute([$id]);
    audit($pdo, 'delete', 'patients', $id, 'حذف مريض');
    flash('success', 'تم حذف المريض وكل بياناته المرتبطة.');
    redirect('patients.php');
}

$q = trim($_GET['q'] ?? '');
$where = '';
$params = [];
if ($q !== '') {
    $where = 'WHERE full_name LIKE ? OR phone LIKE ? OR id = ?';
    $params = ["%$q%", "%$q%", is_numeric($q) ? (int)$q : 0];
}
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM patients $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
[$page, $offset, $pages] = pagination($total, 10);

$stmt = $pdo->prepare("SELECT * FROM patients $where ORDER BY id DESC LIMIT 10 OFFSET $offset");
$stmt->execute($params);
$patients = $stmt->fetchAll();

page_header('المرضى', 'patients');
?>
<div class="toolbar">
  <form method="get" class="filters" style="flex:1">
    <div class="field" style="flex:1;min-width:220px">
      <input id="patientSearch" name="q" value="<?= e($q) ?>" placeholder="🔎 ابحث بالاسم أو رقم الهاتف أو الرقم… (بحث فوري)">
    </div>
    <button class="btn btn-ghost" type="submit">بحث</button>
  </form>
  <?php if ($user['role'] !== 'doctor'): ?>
    <a class="btn" href="patient_form.php">➕ مريض جديد</a>
  <?php endif; ?>
</div>

<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>#</th><th>الاسم</th><th>الجنس</th><th>الهاتف</th><th>فصيلة الدم</th><th>إجراءات</th></tr></thead>
  <tbody id="patientRows">
  <?php if (!$patients): ?>
    <tr><td colspan="6" style="text-align:center">لا يوجد مرضى مطابقون.</td></tr>
  <?php endif; ?>
  <?php foreach ($patients as $p): ?>
    <tr>
      <td><?= (int)$p['id'] ?></td>
      <td><a href="patient_view.php?id=<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?></a></td>
      <td><?= $p['gender'] === 'male' ? 'ذكر' : 'أنثى' ?></td>
      <td dir="ltr"><?= e($p['phone']) ?></td>
      <td><?= e($p['blood_type'] ?: '—') ?></td>
      <td>
        <a class="btn btn-small btn-ghost" href="patient_view.php?id=<?= (int)$p['id'] ?>">الملف</a>
        <?php if ($user['role'] !== 'doctor'): ?>
          <a class="btn btn-small btn-ghost" href="appointment_form.php?patient_id=<?= (int)$p['id'] ?>">حجز موعد</a>
          <a class="btn btn-small btn-ghost" href="patient_form.php?id=<?= (int)$p['id'] ?>">تعديل</a>
          <form method="post" style="display:inline" data-confirm="حذف المريض نهائيًا مع مواعيده وفواتيره؟">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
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
