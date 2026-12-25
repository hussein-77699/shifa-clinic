<?php
// ============================================================
// مثبّت اختياري: ينشئ قاعدة البيانات ويستورد database.sql
// بديل عن الاستيراد اليدوي من phpMyAdmin.
// أمان: يرفض العمل إن كانت القاعدة مثبّتة أصلًا،
// واحذف هذا الملف بعد التثبيت الناجح.
// ============================================================
session_start();
$config = require __DIR__ . '/config/config.php';
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

$message = '';
$installed = false;
try {
    $root = new PDO(
        'mysql:host=' . $config['db_host'] . ';charset=utf8mb4',
        $config['db_user'], $config['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $stmt = $root->prepare(
        "SELECT COUNT(*) FROM information_schema.tables
          WHERE table_schema = ? AND table_name = 'users'"
    );
    $stmt->execute([$config['db_name']]);
    $installed = (int)$stmt->fetchColumn() > 0;
} catch (PDOException $e) {
    $message = 'تعذر الاتصال بـ MySQL. تأكد أن خدمتي Apache وMySQL تعملان في XAMPP، وأن إعدادات config/config.php صحيحة.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$installed && $message === '') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $message = 'انتهت صلاحية النموذج، حدّث الصفحة وحاول مجددًا.';
    } else {
        try {
            $sql = file_get_contents(__DIR__ . '/database.sql');
            $root->exec($sql); // ينشئ القاعدة والجداول والبيانات التجريبية
            $installed = true;
            $message = 'تم التثبيت بنجاح! احذف ملف install.php الآن ثم سجّل الدخول.';
        } catch (PDOException $e) {
            $message = 'فشل التثبيت: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>تثبيت شفاء</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="container" style="max-width:640px">
  <div class="card" style="margin-top:60px">
    <h2>🩺 تثبيت نظام «شفاء»</h2>
    <?php if ($message): ?>
      <div class="alert <?= $installed ? 'alert-success' : 'alert-error' ?>"><?= $message ?></div>
    <?php endif; ?>
    <?php if ($installed): ?>
      <p>قاعدة البيانات <strong><?= htmlspecialchars($config['db_name'], ENT_QUOTES, 'UTF-8') ?></strong> موجودة ومثبّتة.
      لن يعيد هذا المثبّت إنشاءها حتى لا تُفقد البيانات.</p>
      <p class="hint">⚠️ احذف ملف <code>install.php</code> من مجلد المشروع بعد التثبيت.</p>
      <a class="btn" href="login.php">الذهاب إلى تسجيل الدخول</a>
    <?php elseif ($message === ''): ?>
      <p>سيُنشئ هذا المثبّت قاعدة البيانات <strong><?= htmlspecialchars($config['db_name'], ENT_QUOTES, 'UTF-8') ?></strong>
      وجداولها والبيانات التجريبية من ملف <code>database.sql</code>.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <button class="btn" type="submit">ابدأ التثبيت</button>
      </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
