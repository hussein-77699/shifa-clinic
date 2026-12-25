<?php
// إضافة / تعديل مستخدم — كلمة المرور تُخزن بـ password_hash فقط
require_once __DIR__ . '/includes/layout.php';
require_role(['admin']);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$user = null;
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id=?');
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) { flash('error', 'المستخدم غير موجود.'); redirect('users.php'); }
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $role = in_array($_POST['role'] ?? '', ['admin','reception','doctor','patient'], true) ? $_POST['role'] : 'reception';
    $email = trim($_POST['email'] ?? '') ?: null;
    $phone = trim($_POST['phone'] ?? '') ?: null;
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $password = $_POST['password'] ?? '';

    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) $errors[] = 'اسم المستخدم: أحرف إنجليزية وأرقام فقط (3 على الأقل).';
    if (mb_strlen($fullName) < 3) $errors[] = 'الاسم الكامل مطلوب.';
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'البريد الإلكتروني غير صالح.';
    if (!$id && strlen($password) < 6) $errors[] = 'كلمة المرور 6 أحرف على الأقل.';
    if ($id && $password !== '' && strlen($password) < 6) $errors[] = 'كلمة المرور الجديدة 6 أحرف على الأقل.';

    if (!$errors) {
        try {
            if ($id) {
                if ($password !== '') {
                    $pdo->prepare('UPDATE users SET username=?, full_name=?, role=?, email=?, phone=?, is_active=?, password_hash=? WHERE id=?')
                        ->execute([$username, $fullName, $role, $email, $phone, $isActive, password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    $pdo->prepare('UPDATE users SET username=?, full_name=?, role=?, email=?, phone=?, is_active=? WHERE id=?')
                        ->execute([$username, $fullName, $role, $email, $phone, $isActive, $id]);
                }
                audit($pdo, 'update', 'users', $id, 'تعديل مستخدم: ' . $username);
                flash('success', 'تم تحديث المستخدم.');
            } else {
                $pdo->prepare('INSERT INTO users (username, password_hash, full_name, role, email, phone, is_active) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, $role, $email, $phone, $isActive]);
                audit($pdo, 'create', 'users', (int)$pdo->lastInsertId(), 'إضافة مستخدم: ' . $username . ' (' . role_label($role) . ')');
                flash('success', 'تمت إضافة المستخدم.');
            }
            redirect('users.php');
        } catch (PDOException $e) {
            $errors[] = 'اسم المستخدم مستخدم أصلًا، اختر اسمًا آخر.';
        }
    }
    $user = array_merge($user ?? [], ['username'=>$username,'full_name'=>$fullName,'role'=>$role,
                                      'email'=>$email,'phone'=>$phone,'is_active'=>$isActive]);
}

page_header($id ? 'تعديل مستخدم' : 'مستخدم جديد', 'users');
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="card">
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row">
    <div class="field"><label>الاسم الكامل *</label>
      <input name="full_name" required value="<?= e($user['full_name'] ?? '') ?>"></div>
    <div class="field"><label>اسم المستخدم *</label>
      <input name="username" required dir="ltr" value="<?= e($user['username'] ?? '') ?>"></div>
  </div>
  <div class="row">
    <div class="field"><label>الدور</label>
      <select name="role">
        <?php foreach (['admin','reception','doctor','patient'] as $r): ?>
          <option value="<?= $r ?>" <?= ($user['role'] ?? '') === $r ? 'selected' : '' ?>><?= role_label($r) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="hint">لإضافة طبيب: أنشئ المستخدم بدور «طبيب» ثم اربطه من صفحة الأطباء.</span>
    </div>
    <div class="field"><label><?= $id ? 'كلمة مرور جديدة (اتركها فارغة للإبقاء على الحالية)' : 'كلمة المرور *' ?></label>
      <input name="password" type="password" dir="ltr" <?= $id ? '' : 'required' ?>></div>
  </div>
  <div class="row">
    <div class="field"><label>البريد الإلكتروني</label>
      <input name="email" type="email" dir="ltr" value="<?= e($user['email'] ?? '') ?>"></div>
    <div class="field"><label>الهاتف</label>
      <input name="phone" dir="ltr" value="<?= e($user['phone'] ?? '') ?>"></div>
  </div>
  <div class="field"><label>
    <input type="checkbox" name="is_active" value="1" style="width:auto" <?= ($user['is_active'] ?? 1) ? 'checked' : '' ?>>
    حساب فعّال</label></div>
  <button class="btn" type="submit">حفظ</button>
  <a class="btn btn-ghost" href="users.php">إلغاء</a>
</form>
</div>
<?php page_footer(); ?>
