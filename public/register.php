<?php
/**
 * StudioHub — 1.0 Client registration
 * Input: account data -> Process 1.0 (validate + password_hash + transaction)
 * Output: new USER_ACCOUNT + CLIENT rows
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../modules/auth.php';

if (current_user()) redirect(role_home(current_user()['Role']));

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $password = (string) ($_POST['password'] ?? '');
    if ($password !== (string) ($_POST['password2'] ?? '')) {
        $error = 'كلمات المرور غير متطابقة';
    } else {
        $result = register_client($_POST);
        if ($result['ok']) {
            attempt_login(trim((string) $_POST['username']), $password);
            set_flash('success', 'تم إنشاء حسابك بنجاح! مرحباً بك في StudioHub');
            redirect(url('client/bookings.php'));
        }
        $error = $result['error'];
    }
}
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>حساب جديد — StudioHub</title>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<div class="login-page">
  <div class="card login-card" style="max-width:520px;">
    <div class="login-logo">
      <div class="logo-text">حساب جديد</div>
      <div class="logo-sub">أنشئ حساب عميل في StudioHub</div>
    </div>
    <?php if ($error): ?><div class="form-error" style="margin-bottom:12px;"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label">الاسم الكامل <span class="req">*</span></label>
        <input class="form-input" name="fullName" required value="<?= e($_POST['fullName'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">رقم الهاتف <span class="req">*</span></label>
        <input class="form-input" name="phone" dir="ltr" required style="text-align:left;" value="<?= e($_POST['phone'] ?? '') ?>" placeholder="7XXXXXXXX">
      </div>
      <div class="form-group">
        <label class="form-label">اسم المستخدم (البريد) <span class="req">*</span></label>
        <input class="form-input" name="username" type="email" dir="ltr" required style="text-align:left;" value="<?= e($_POST['username'] ?? '') ?>">
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">كلمة المرور <span class="req">*</span></label>
          <input class="form-input" name="password" type="password" dir="ltr" required minlength="6" style="text-align:left;">
        </div>
        <div class="form-group">
          <label class="form-label">تأكيد كلمة المرور <span class="req">*</span></label>
          <input class="form-input" name="password2" type="password" dir="ltr" required minlength="6" style="text-align:left;">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group"><label class="form-label">المدينة</label><input class="form-input" name="city" value="<?= e($_POST['city'] ?? '') ?>"></div>
        <div class="form-group"><label class="form-label">الحي</label><input class="form-input" name="district" value="<?= e($_POST['district'] ?? '') ?>"></div>
      </div>
      <div class="form-group">
        <label class="form-label">البريد الإلكتروني (اختياري)</label>
        <input class="form-input" name="email" type="email" dir="ltr" style="text-align:left;" value="<?= e($_POST['email'] ?? '') ?>">
      </div>
      <button class="btn btn-primary btn-block btn-lg" type="submit">إنشاء الحساب</button>
    </form>
    <p class="text-center mt-2 muted small">لديك حساب؟ <a href="<?= e(url('login.php')) ?>">سجّل الدخول</a></p>
  </div>
</div>
</body>
</html>
