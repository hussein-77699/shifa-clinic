<?php
// إدارة المستخدمين (للمدير فقط)
require_once __DIR__ . '/includes/layout.php';
$me = require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    if ($id === (int)$me['id']) {
        flash('error', 'لا يمكنك حذف حسابك الحالي.');
    } else {
        try {
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
            audit($pdo, 'delete', 'users', $id, 'حذف مستخدم');
            flash('success', 'تم حذف المستخدم.');
        } catch (PDOException $e) {
            flash('error', 'لا يمكن حذف مستخدم مرتبط ببيانات — عطّل حسابه بدلًا من ذلك.');
        }
    }
    redirect('users.php');
}

$users = $pdo->query('SELECT * FROM users ORDER BY role, full_name')->fetchAll();
page_header('المستخدمون', 'users');
?>
<div class="toolbar"><span class="spacer"></span>
  <a class="btn" href="user_form.php">➕ مستخدم جديد</a></div>
<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>#</th><th>الاسم</th><th>اسم المستخدم</th><th>الدور</th><th>البريد</th><th>الهاتف</th><th>الحالة</th><th>إجراءات</th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= (int)$u['id'] ?></td>
      <td><strong><?= e($u['full_name']) ?></strong><?= (int)$u['id'] === (int)$me['id'] ? ' (أنت)' : '' ?></td>
      <td dir="ltr"><?= e($u['username']) ?></td>
      <td><span class="badge"><?= e(role_label($u['role'])) ?></span></td>
      <td dir="ltr"><?= e($u['email'] ?: '—') ?></td>
      <td dir="ltr"><?= e($u['phone'] ?: '—') ?></td>
      <td><?= $u['is_active'] ? '<span class="badge badge-paid">فعّال</span>' : '<span class="badge badge-unpaid">موقوف</span>' ?></td>
      <td style="white-space:nowrap">
        <a class="btn btn-small btn-ghost" href="user_form.php?id=<?= (int)$u['id'] ?>">تعديل</a>
        <?php if ((int)$u['id'] !== (int)$me['id']): ?>
        <form method="post" style="display:inline" data-confirm="حذف هذا المستخدم؟">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
          <button class="btn btn-small btn-danger" type="submit">حذف</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
<?php page_footer(); ?>
