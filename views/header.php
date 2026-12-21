<?php
/**
 * StudioHub — Presentation tier: page header + navbar
 * Expects: $pageTitle (string), $user (?array)
 */
$user = $user ?? current_user();
$role = $user['Role'] ?? null;
$client = $role === 'client' ? current_client() : null;
$unread = $client ? unread_notifications_count((int) $client['ClientID']) : 0;

$navItems = match ($role) {
    'client' => [
        ['client/bookings.php', 'حجوزاتي'],
        ['client/book.php', 'حجز جديد'],
        ['client/notifications.php', 'الإشعارات' . ($unread ? " ($unread)" : '')],
        ['client/settings.php', 'الإعدادات'],
    ],
    'frontdesk' => [
        ['frontdesk/today.php', 'حجوزات اليوم'],
        ['frontdesk/walkin.php', 'حجز حضوري'],
        ['frontdesk/checkin.php', 'تسجيل حضور'],
        ['frontdesk/search.php', 'بحث'],
        ['frontdesk/payments.php', 'المدفوعات'],
    ],
    'photographer' => [
        ['photographer/sessions.php', 'جلساتي'],
        ['photographer/schedule.php', 'جدولي'],
        ['photographer/profile.php', 'ملفي'],
    ],
    'manager', 'admin' => [
        ['admin/dashboard.php', 'لوحة التحكم'],
        ['admin/catalog.php', 'الكتالوج'],
        ['admin/bookings.php', 'الحجوزات'],
        ['admin/payments.php', 'المدفوعات'],
        ['admin/reports.php', 'التقارير'],
        ['admin/audit.php', 'التدقيق'],
        ['admin/users.php', 'المستخدمين'],
        ['admin/settings.php', 'الإعدادات'],
    ],
    default => [],
};

$currentPage = basename($_SERVER['SCRIPT_NAME']);
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'StudioHub') ?> — StudioHub</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<nav class="navbar">
  <div class="navbar-brand" onclick="location.href='<?= e($user ? role_home($role) : url('index.php')) ?>'">
    <span class="logo-icon">📸</span> StudioHub
  </div>
  <button class="navbar-toggle" onclick="document.querySelector('.navbar-links').classList.toggle('open')">☰</button>
  <div class="navbar-links">
    <?php if (!$user): ?>
      <a class="navbar-link" href="<?= e(url('index.php')) ?>">الرئيسية</a>
      <a class="navbar-link" href="<?= e(url('login.php')) ?>">تسجيل الدخول</a>
      <a class="navbar-link" href="<?= e(url('register.php')) ?>">حساب جديد</a>
    <?php else: ?>
      <?php foreach ($navItems as [$href, $label]): ?>
        <a class="navbar-link <?= $currentPage === basename($href) ? 'active' : '' ?>"
           href="<?= e(url($href)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <div class="navbar-user">
        <div class="navbar-user-info">
          <div class="navbar-user-name"><?= e($user['FullName']) ?></div>
          <div class="navbar-user-role"><?= e(role_label($role)) ?></div>
        </div>
        <a class="btn btn-sm btn-outline-light" href="<?= e(url('logout.php')) ?>">خروج</a>
      </div>
    <?php endif; ?>
  </div>
</nav>
<?php foreach (['success', 'error', 'info'] as $ft): ?>
  <?php $msg = flash($ft); if ($msg): ?>
    <div class="container" style="margin-top:16px;">
      <div class="toast toast-<?= e($ft) ?>" style="position:static;max-width:none;">
        <span class="toast-message"><?= e($msg) ?></span>
      </div>
    </div>
  <?php endif; ?>
<?php endforeach; ?>
<main>
