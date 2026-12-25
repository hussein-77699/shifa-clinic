<?php
// إدارة التخصصات الطبية (CRUD)
require_once __DIR__ . '/includes/layout.php';
require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '') ?: null;
        if ($name === '') {
            flash('error', 'اسم التخصص مطلوب.');
        } else {
            try {
                if ($id) {
                    $pdo->prepare('UPDATE specialties SET name=?, description=? WHERE id=?')->execute([$name, $desc, $id]);
                    audit($pdo, 'update', 'specialties', $id, 'تعديل تخصص: ' . $name);
                    flash('success', 'تم تحديث التخصص.');
                } else {
                    $pdo->prepare('INSERT INTO specialties (name, description) VALUES (?,?)')->execute([$name, $desc]);
                    audit($pdo, 'create', 'specialties', (int)$pdo->lastInsertId(), 'إضافة تخصص: ' . $name);
                    flash('success', 'تمت إضافة التخصص.');
                }
            } catch (PDOException $e) {
                flash('error', 'يوجد تخصص بهذا الاسم أصلًا.');
            }
        }
    } elseif ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM specialties WHERE id=?')->execute([$id]);
            audit($pdo, 'delete', 'specialties', $id, 'حذف تخصص');
            flash('success', 'تم حذف التخصص.');
        } catch (PDOException $e) {
            flash('error', 'لا يمكن حذف تخصص مرتبط بأطباء.');
        }
    }
    redirect('specialties.php');
}

$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
if ($editId) {
    $stmt = $pdo->prepare('SELECT * FROM specialties WHERE id=?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch();
}
$specialties = $pdo->query(
    'SELECT s.*, COUNT(d.id) AS doctors_count FROM specialties s
       LEFT JOIN doctors d ON d.specialty_id=s.id GROUP BY s.id ORDER BY s.name'
)->fetchAll();

page_header('التخصصات الطبية', 'specialties');
?>
<div class="grid-2">
  <div class="card">
    <h2><?= $edit ? 'تعديل تخصص' : 'إضافة تخصص' ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editId ?>">
      <div class="field"><label>الاسم *</label>
        <input name="name" required value="<?= e($edit['name'] ?? '') ?>" placeholder="مثال: عيون"></div>
      <div class="field"><label>الوصف</label>
        <input name="description" value="<?= e($edit['description'] ?? '') ?>"></div>
      <button class="btn" type="submit"><?= $edit ? 'حفظ' : 'إضافة' ?></button>
      <?php if ($edit): ?><a class="btn btn-ghost" href="specialties.php">إلغاء</a><?php endif; ?>
    </form>
  </div>
  <div class="card">
    <h2>التخصصات الحالية</h2>
    <div class="table-wrap"><table>
      <tr><th>الاسم</th><th>الوصف</th><th>الأطباء</th><th>إجراءات</th></tr>
      <?php foreach ($specialties as $s): ?>
      <tr>
        <td><strong><?= e($s['name']) ?></strong></td>
        <td><?= e($s['description'] ?: '—') ?></td>
        <td><?= (int)$s['doctors_count'] ?></td>
        <td style="white-space:nowrap">
          <a class="btn btn-small btn-ghost" href="specialties.php?edit=<?= (int)$s['id'] ?>">تعديل</a>
          <form method="post" style="display:inline" data-confirm="حذف هذا التخصص؟">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <button class="btn btn-small btn-danger" type="submit">حذف</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table></div>
  </div>
</div>
<?php page_footer(); ?>
