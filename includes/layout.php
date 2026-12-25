<?php
// قالب الصفحة: الترويسة + التنقل الجانبي حسب الدور + التذييل
require_once __DIR__ . '/functions.php';

function page_header(string $title, string $active = ''): void {
    $user = current_user();
    $role = $user['role'] ?? '';
    // روابط التنقل لكل دور
    $links = [
        ['index.php',        '🏠 لوحة التحكم', 'dashboard', ['admin','reception','doctor','patient']],
        ['appointments.php', '📅 المواعيد',    'appointments', ['admin','reception','doctor','patient']],
        ['patients.php',     '🧑‍🤝‍🧑 المرضى',   'patients', ['admin','reception','doctor']],
        ['doctors.php',      '🩺 الأطباء',     'doctors', ['admin','reception']],
        ['specialties.php',  '🏥 التخصصات',   'specialties', ['admin']],
        ['medicines.php',    '💊 الأدوية',     'medicines', ['admin','doctor']],
        ['invoices.php',     '🧾 الفواتير',    'invoices', ['admin','reception','patient']],
        ['reports.php',      '📊 التقارير',    'reports', ['admin','reception']],
        ['users.php',        '👤 المستخدمون',  'users', ['admin']],
        ['audit.php',        '🛡️ سجل التدقيق', 'audit', ['admin']],
    ];
    ?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | شفاء</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar no-print">
  <button class="menu-btn" id="menuBtn" aria-label="القائمة">☰</button>
  <a class="brand" href="index.php">🩺 شفاء <span>نظام إدارة عيادة طبية</span></a>
  <div class="topbar-user">
    <span><?= e($user['full_name'] ?? '') ?> <em>(<?= e(role_label($role)) ?>)</em></span>
    <a class="btn btn-small btn-outline" href="logout.php">تسجيل الخروج</a>
  </div>
</header>
<div class="layout">
  <aside class="sidebar no-print" id="sidebar">
    <nav>
      <?php foreach ($links as [$href, $label, $key, $roles]): ?>
        <?php if (in_array($role, $roles, true)): ?>
          <a href="<?= e($href) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  </aside>
  <main class="content">
    <?php if (!empty($_SESSION['flash'])): $f = $_SESSION['flash']; unset($_SESSION['flash']); ?>
      <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endif; ?>
    <h1 class="page-title"><?= e($title) ?></h1>
    <?php
}

function page_footer(): void {
    ?>
  </main>
</div>
<footer class="footer no-print">شفاء — مشروع جامعي يعمل محليًا على XAMPP (PHP + MySQL) دون إنترنت</footer>
<script src="assets/js/app.js"></script>
</body>
</html>
    <?php
}
