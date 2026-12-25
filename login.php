<?php
// تسجيل الدخول: جلسة + password_verify + حماية CSRF
require_once __DIR__ . '/includes/functions.php';

if (current_user()) redirect('index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int)$user['id'], 'username' => $user['username'],
            'full_name' => $user['full_name'], 'role' => $user['role'],
        ];
        audit($pdo, 'login', 'users', (int)$user['id'], 'تسجيل دخول ناجح');
        redirect('index.php');
    }
    $error = 'اسم المستخدم أو كلمة المرور غير صحيحة، أو الحساب موقوف.';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>تسجيل الدخول | شفاء</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <h1>🩺 شفاء</h1>
    <p class="sub">نظام إدارة عيادة طبية</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="login.php">
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">اسم المستخدم</label>
        <input id="username" name="username" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>">
      </div>
      <div class="field">
        <label for="password">كلمة المرور</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
      </div>
      <button class="btn" type="submit">دخول</button>
    </form>
    <div class="demo-box">
      <strong>حسابات تجريبية للعرض:</strong><br>
      مدير: <code>admin / admin123</code><br>
      استقبال: <code>reception / reception123</code><br>
      طبيب: <code>doctor / doctor123</code><br>
      مريض: <code>patient / patient123</code>
    </div>
  </div>
</div>
</body>
</html>
