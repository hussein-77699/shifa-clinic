<?php
// ============================================================
// دوال مساعدة: الجلسة، الحماية CSRF، الصلاحيات، سجل التدقيق
// ============================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';

/** تهريب المخرجات لمنع XSS */
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

/** رسالة تظهر مرة واحدة بعد إعادة التوجيه */
function flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_login(): array {
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    return $user;
}

/** السماح لأدوار محددة فقط — غير ذلك صفحة 403 */
function require_role(array $roles): array {
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>ممنوع</title>'
           . '<link rel="stylesheet" href="assets/css/style.css"></head><body>'
           . '<div class="container"><div class="card empty-state"><h2>403 — غير مصرّح</h2>'
           . '<p>حسابك الحالي (' . e(role_label($user['role'])) . ') لا يملك صلاحية فتح هذه الصفحة.</p>'
           . '<a class="btn" href="index.php">العودة إلى لوحة التحكم</a></div></div></body></html>');
    }
    return $user;
}

function role_label(string $role): string {
    return ['admin' => 'مدير', 'reception' => 'استقبال', 'doctor' => 'طبيب', 'patient' => 'مريض'][$role] ?? $role;
}

function status_label(string $status): string {
    return [
        'scheduled' => 'مجدول', 'waiting' => 'في الانتظار', 'in_exam' => 'داخل الكشف',
        'completed' => 'اكتمل', 'cancelled' => 'ملغي', 'no_show' => 'لم يحضر',
        'unpaid' => 'غير مدفوعة', 'partial' => 'مدفوعة جزئيًا', 'paid' => 'مدفوعة',
    ][$status] ?? $status;
}

// ---------- حماية CSRF لكل نموذج POST ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('انتهت صلاحية النموذج (CSRF). ارجع وحدّث الصفحة ثم حاول مجددًا.');
    }
}

// ---------- سجل التدقيق ----------
function audit(PDO $pdo, string $action, string $entity, ?int $entityId, string $details = ''): void {
    $user = current_user();
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, entity, entity_id, details, ip_address)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$user['id'] ?? null, $action, $entity, $entityId, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
}

// ---------- أدوات عامة ----------
function money($amount): string {
    global $config;
    return number_format((float)$amount, 2) . ' ' . $config['currency'];
}

function age_from_birthdate(?string $birthDate): string {
    if (!$birthDate) return '—';
    $diff = (new DateTime($birthDate))->diff(new DateTime('today'));
    return $diff->y . ' سنة';
}

/** رقم الطبيب المرتبط بالمستخدم الحالي (إن كان طبيبًا) */
function current_doctor_id(PDO $pdo): ?int {
    $user = current_user();
    if (!$user || $user['role'] !== 'doctor') return null;
    $stmt = $pdo->prepare('SELECT id FROM doctors WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

/** رقم المريض المرتبط بالمستخدم الحالي (إن كان مريضًا) */
function current_patient_id(PDO $pdo): ?int {
    $user = current_user();
    if (!$user || $user['role'] !== 'patient') return null;
    $stmt = $pdo->prepare('SELECT id FROM patients WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

/** ترقيم صفحات بسيط: يعيد [الصفحة الحالية، الإزاحة] */
function pagination(int $total, int $perPage = 10): array {
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    return [$page, ($page - 1) * $perPage, $pages];
}

function pagination_links(int $page, int $pages): string {
    if ($pages <= 1) return '';
    $query = $_GET;
    $html = '<nav class="pagination">';
    for ($i = 1; $i <= $pages; $i++) {
        $query['page'] = $i;
        $active = $i === $page ? ' class="active"' : '';
        $html .= '<a' . $active . ' href="?' . e(http_build_query($query)) . '">' . $i . '</a>';
    }
    return $html . '</nav>';
}

/** تحديث حالة الفاتورة بناء على مجموع المدفوعات */
function refresh_invoice_status(PDO $pdo, int $invoiceId): void {
    $stmt = $pdo->prepare(
        'SELECT i.total, COALESCE(SUM(p.amount),0) AS paid
           FROM invoices i LEFT JOIN payments p ON p.invoice_id = i.id
          WHERE i.id = ? GROUP BY i.id, i.total'
    );
    $stmt->execute([$invoiceId]);
    $row = $stmt->fetch();
    if (!$row) return;
    $status = 'unpaid';
    if ((float)$row['paid'] >= (float)$row['total'] && (float)$row['total'] > 0) $status = 'paid';
    elseif ((float)$row['paid'] > 0) $status = 'partial';
    $pdo->prepare('UPDATE invoices SET status = ? WHERE id = ?')->execute([$status, $invoiceId]);
}
