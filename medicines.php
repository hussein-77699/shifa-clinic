<?php
// إدارة الأدوية (CRUD) — تظهر في قائمة الوصفة الطبية
require_once __DIR__ . '/includes/layout.php';
require_role(['admin', 'doctor']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            flash('error', 'اسم الدواء مطلوب.');
        } else {
            $data = [$name, trim($_POST['generic_name'] ?? '') ?: null,
                     trim($_POST['form'] ?? '') ?: null, trim($_POST['strength'] ?? '') ?: null,
                     trim($_POST['description'] ?? '') ?: null, isset($_POST['is_active']) ? 1 : 0];
            try {
                if ($id) {
                    $pdo->prepare('UPDATE medicines SET name=?, generic_name=?, form=?, strength=?, description=?, is_active=? WHERE id=?')
                        ->execute(array_merge($data, [$id]));
                    audit($pdo, 'update', 'medicines', $id, 'تعديل دواء: ' . $name);
                    flash('success', 'تم تحديث الدواء.');
                } else {
                    $pdo->prepare('INSERT INTO medicines (name, generic_name, form, strength, description, is_active) VALUES (?,?,?,?,?,?)')
                        ->execute($data);
                    audit($pdo, 'create', 'medicines', (int)$pdo->lastInsertId(), 'إضافة دواء: ' . $name);
                    flash('success', 'تمت إضافة الدواء.');
                }
            } catch (PDOException $e) {
                flash('error', 'يوجد دواء بهذا الاسم أصلًا.');
            }
        }
    } elseif ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM medicines WHERE id=?')->execute([$id]);
            audit($pdo, 'delete', 'medicines', $id, 'حذف دواء');
            flash('success', 'تم حذف الدواء.');
        } catch (PDOException $e) {
            flash('error', 'لا يمكن حذف دواء مستخدم في وصفات سابقة — عطّله بدلًا من ذلك.');
        }
    }
    redirect('medicines.php');
}

$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
if ($editId) {
    $stmt = $pdo->prepare('SELECT * FROM medicines WHERE id=?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch();
}
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $stmt = $pdo->prepare('SELECT * FROM medicines WHERE name LIKE ? OR generic_name LIKE ? ORDER BY name');
    $stmt->execute(["%$q%", "%$q%"]);
} else {
    $stmt = $pdo->query('SELECT * FROM medicines ORDER BY name');
}
$medicines = $stmt->fetchAll();

page_header('الأدوية', 'medicines');
?>
<div class="grid-2">
  <div class="card">
    <h2><?= $edit ? 'تعديل دواء' : 'إضافة دواء' ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editId ?>">
      <div class="field"><label>الاسم التجاري *</label>
        <input name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
      <div class="field"><label>الاسم العلمي</label>
        <input name="generic_name" value="<?= e($edit['generic_name'] ?? '') ?>"></div>
      <div class="row">
        <div class="field"><label>الشكل</label>
          <select name="form">
            <?php foreach (['أقراص','كبسولات','شراب','حقن','مرهم','قطرات','بخاخ'] as $f): ?>
              <option <?= ($edit['form'] ?? '') === $f ? 'selected' : '' ?>><?= $f ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label>التركيز</label>
          <input name="strength" value="<?= e($edit['strength'] ?? '') ?>" placeholder="500mg"></div>
      </div>
      <div class="field"><label>الوصف / الاستخدام</label>
        <input name="description" value="<?= e($edit['description'] ?? '') ?>"></div>
      <div class="field"><label>
        <input type="checkbox" name="is_active" value="1" style="width:auto" <?= ($edit['is_active'] ?? 1) ? 'checked' : '' ?>>
        فعّال (يظهر في الوصفات)</label></div>
      <button class="btn" type="submit"><?= $edit ? 'حفظ' : 'إضافة' ?></button>
      <?php if ($edit): ?><a class="btn btn-ghost" href="medicines.php">إلغاء</a><?php endif; ?>
    </form>
  </div>
  <div class="card">
    <h2>قائمة الأدوية (<?= count($medicines) ?>)</h2>
    <form method="get" class="filters" style="margin-bottom:12px">
      <div class="field" style="flex:1"><input name="q" value="<?= e($q) ?>" placeholder="🔎 بحث بالاسم التجاري أو العلمي"></div>
      <button class="btn btn-ghost" type="submit">بحث</button>
    </form>
    <div class="table-wrap"><table>
      <tr><th>الدواء</th><th>العلمي</th><th>الشكل</th><th>الحالة</th><th>إجراءات</th></tr>
      <?php foreach ($medicines as $m): ?>
      <tr>
        <td><strong><?= e($m['name']) ?></strong> <?= e($m['strength']) ?></td>
        <td><?= e($m['generic_name'] ?: '—') ?></td>
        <td><?= e($m['form'] ?: '—') ?></td>
        <td><?= $m['is_active'] ? '<span class="badge badge-paid">فعّال</span>' : '<span class="badge badge-unpaid">معطّل</span>' ?></td>
        <td style="white-space:nowrap">
          <a class="btn btn-small btn-ghost" href="medicines.php?edit=<?= (int)$m['id'] ?>">تعديل</a>
          <form method="post" style="display:inline" data-confirm="حذف هذا الدواء؟">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <button class="btn btn-small btn-danger" type="submit">حذف</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table></div>
  </div>
</div>
<?php page_footer(); ?>
