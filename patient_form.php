<?php
// إضافة / تعديل مريض + رفع صورة بتحقق من النوع والحجم
require_once __DIR__ . '/includes/layout.php';
$user = require_role(['admin', 'reception']);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$patient = null;
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM patients WHERE id = ?');
    $stmt->execute([$id]);
    $patient = $stmt->fetch();
    if (!$patient) { flash('error', 'المريض غير موجود.'); redirect('patients.php'); }
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $data = [
        'full_name' => trim($_POST['full_name'] ?? ''),
        'gender'    => in_array($_POST['gender'] ?? '', ['male','female'], true) ? $_POST['gender'] : 'male',
        'birth_date'=> $_POST['birth_date'] ?: null,
        'phone'     => trim($_POST['phone'] ?? ''),
        'email'     => trim($_POST['email'] ?? '') ?: null,
        'address'   => trim($_POST['address'] ?? '') ?: null,
        'blood_type'=> trim($_POST['blood_type'] ?? '') ?: null,
        'allergies' => trim($_POST['allergies'] ?? '') ?: null,
        'chronic_diseases' => trim($_POST['chronic_diseases'] ?? '') ?: null,
    ];
    if (mb_strlen($data['full_name']) < 3) $errors[] = 'الاسم الكامل مطلوب (3 أحرف على الأقل).';
    if (!preg_match('/^[0-9+\s-]{7,20}$/', $data['phone'])) $errors[] = 'رقم الهاتف غير صالح.';
    if ($data['email'] && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'البريد الإلكتروني غير صالح.';
    if ($data['birth_date'] && $data['birth_date'] > date('Y-m-d')) $errors[] = 'تاريخ الميلاد لا يمكن أن يكون في المستقبل.';

    // رفع الصورة (اختياري): نوع حقيقي عبر finfo + حجم أقصى 2MB + اسم عشوائي
    $photoPath = $patient['photo_path'] ?? null;
    if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['photo'];
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if ($file['error'] !== UPLOAD_ERR_OK)      $errors[] = 'حدث خطأ أثناء رفع الصورة.';
        elseif ($file['size'] > 2 * 1024 * 1024)   $errors[] = 'حجم الصورة أكبر من 2 ميجابايت.';
        elseif (!isset($allowed[$mime]))           $errors[] = 'نوع الصورة غير مسموح (JPG/PNG/WEBP فقط).';
        else {
            $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
            if (move_uploaded_file($file['tmp_name'], __DIR__ . '/uploads/photos/' . $name)) {
                $photoPath = 'uploads/photos/' . $name;
            } else {
                $errors[] = 'تعذر حفظ الصورة — تأكد من صلاحيات مجلد uploads.';
            }
        }
    }

    if (!$errors) {
        if ($id) {
            $stmt = $pdo->prepare(
                'UPDATE patients SET full_name=?, gender=?, birth_date=?, phone=?, email=?, address=?,
                        blood_type=?, allergies=?, chronic_diseases=?, photo_path=? WHERE id=?'
            );
            $stmt->execute(array_merge(array_values($data), [$photoPath, $id]));
            audit($pdo, 'update', 'patients', $id, 'تعديل بيانات مريض: ' . $data['full_name']);
            flash('success', 'تم تحديث بيانات المريض.');
            redirect('patient_view.php?id=' . $id);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO patients (full_name, gender, birth_date, phone, email, address,
                        blood_type, allergies, chronic_diseases, photo_path, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute(array_merge(array_values($data), [$photoPath, $user['id']]));
            $newId = (int)$pdo->lastInsertId();
            audit($pdo, 'create', 'patients', $newId, 'إضافة مريض: ' . $data['full_name']);
            flash('success', 'تمت إضافة المريض بنجاح.');
            redirect('patient_view.php?id=' . $newId);
        }
    }
    $patient = array_merge($patient ?? [], $data);
}

page_header($id ? 'تعديل مريض' : 'مريض جديد', 'patients');
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="card">
<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="row">
    <div class="field"><label>الاسم الكامل *</label>
      <input name="full_name" required value="<?= e($patient['full_name'] ?? '') ?>"></div>
    <div class="field"><label>الجنس</label>
      <select name="gender">
        <option value="male" <?= ($patient['gender'] ?? '') === 'male' ? 'selected' : '' ?>>ذكر</option>
        <option value="female" <?= ($patient['gender'] ?? '') === 'female' ? 'selected' : '' ?>>أنثى</option>
      </select></div>
  </div>
  <div class="row">
    <div class="field"><label>تاريخ الميلاد</label>
      <input type="date" name="birth_date" max="<?= date('Y-m-d') ?>" value="<?= e($patient['birth_date'] ?? '') ?>"></div>
    <div class="field"><label>رقم الهاتف *</label>
      <input name="phone" required dir="ltr" value="<?= e($patient['phone'] ?? '') ?>" placeholder="77xxxxxxx"></div>
  </div>
  <div class="row">
    <div class="field"><label>البريد الإلكتروني</label>
      <input type="email" name="email" dir="ltr" value="<?= e($patient['email'] ?? '') ?>"></div>
    <div class="field"><label>فصيلة الدم</label>
      <select name="blood_type">
        <option value="">— غير معروفة —</option>
        <?php foreach (['O+','O-','A+','A-','B+','B-','AB+','AB-'] as $bt): ?>
          <option <?= ($patient['blood_type'] ?? '') === $bt ? 'selected' : '' ?>><?= $bt ?></option>
        <?php endforeach; ?>
      </select></div>
  </div>
  <div class="field"><label>العنوان</label>
    <input name="address" value="<?= e($patient['address'] ?? '') ?>"></div>
  <div class="row">
    <div class="field"><label>الحساسية</label>
      <input name="allergies" value="<?= e($patient['allergies'] ?? '') ?>" placeholder="مثال: البنسلين"></div>
    <div class="field"><label>أمراض مزمنة</label>
      <input name="chronic_diseases" value="<?= e($patient['chronic_diseases'] ?? '') ?>" placeholder="مثال: السكري"></div>
  </div>
  <div class="field"><label>صورة المريض (اختياري، حتى 2MB)</label>
    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></div>
  <button class="btn" type="submit"><?= $id ? 'حفظ التعديلات' : 'إضافة المريض' ?></button>
  <a class="btn btn-ghost" href="patients.php">إلغاء</a>
</form>
</div>
<?php page_footer(); ?>
