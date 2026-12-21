<?php
/**
 * StudioHub — 1.0 Login page
 * Input: username+password -> Process 1.0 (password_verify) -> Output: session
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (current_user()) redirect(role_home(current_user()['Role']));

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $user = attempt_login($username, $password);
    if ($user) {
        set_flash('success', 'مرحباً ' . $user['FullName'] . '!');
        redirect(role_home($user['Role']));
    }
    $error = 'اسم المستخدم أو كلمة المرور غير صحيحة';
}

$demoAccounts = [
    ['عميل', 'client@studiohub.demo'],
    ['موظف استقبال', 'frontdesk@studiohub.demo'],
    ['مصور', 'photographer@studiohub.demo'],
    ['مدير الاستوديو', 'manager@studiohub.demo'],
    ['مدير النظام', 'admin@studiohub.demo'],
];
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>تسجيل الدخول — StudioHub</title>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<div class="login-page">
  <div class="card login-card">
    <div class="login-logo">
      <div class="logo-text">StudioHub</div>
      <div class="logo-sub">تسجيل الدخول إلى حسابك</div>
    </div>
    <?php if ($error): ?><div class="form-error" style="margin-bottom:12px;"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label">اسم المستخدم (البريد)</label>
        <input class="form-input" name="username" type="text" dir="ltr" required style="text-align:left;" value="<?= e($_POST['username'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">كلمة المرور</label>
        <input class="form-input" name="password" type="password" dir="ltr" required style="text-align:left;">
      </div>
      <button class="btn btn-primary btn-block btn-lg" type="submit">تسجيل الدخول</button>
    </form>
    <p class="text-center mt-2 muted small">ليس لديك حساب؟ <a href="<?= e(url('register.php')) ?>">أنشئ حساباً جديداً</a></p>
    <div class="demo-accounts">
      <div class="demo-accounts-title">حسابات تجريبية — كلمة المرور: <span dir="ltr">demo1234</span></div>
      <?php foreach ($demoAccounts as [$label, $username]): ?>
      <div class="demo-account-chip" onclick="document.querySelector('[name=username]').value='<?= e($username) ?>';document.querySelector('[name=password]').value='demo1234';">
        <span class="demo-account-role"><?= e($label) ?></span>
        <span class="demo-account-email" dir="ltr"><?= e($username) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="text-center mt-2"><a href="<?= e(url('index.php')) ?>" class="muted small">← العودة للرئيسية</a></p>
  </div>
</div>
</body>
</html>
