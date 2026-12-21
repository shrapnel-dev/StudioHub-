<?php
/** StudioHub — Manager/Admin: dashboard with REAL computed indicators (7.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_manager_or_admin();

$bookings = db_all('SELECT * FROM BOOKING');
$payments = db_all('SELECT * FROM PAYMENT');
$active = array_filter($bookings, fn($b) => in_array($b['Status'], ['Pending', 'Confirmed', 'CheckedIn'], true));
$revenue = 0.0; $refunds = 0.0;
foreach ($payments as $p) {
    if ($p['PaymentType'] === 'Refund') $refunds += (float) $p['Amount'];
    else $revenue += (float) $p['Amount'];
}
$todayBookings = array_values(array_filter($bookings, fn($b) => $b['SessionDate'] === today_str() && $b['Status'] !== 'Cancelled'));

$pageTitle = 'لوحة التحكم';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header">
      <h1 class="page-title">لوحة التحكم</h1>
      <p class="page-subtitle">نظرة عامة — كل الأرقام محسوبة من قاعدة البيانات الفعلية</p>
    </div>
    <div class="grid grid-4 mb-3">
      <div class="card card-dark stat-card"><div class="stat-value"><?= count($bookings) ?></div><div class="stat-label">إجمالي الحجوزات</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--warning)"><?= count($active) ?></div><div class="stat-label">حجوزات نشطة</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)"><?= money($revenue) ?></div><div class="stat-label">الإيرادات</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--danger-light)"><?= money($refunds) ?></div><div class="stat-label">المستردات</div></div>
    </div>
    <div class="grid grid-4 mb-3">
      <div class="card card-dark stat-card"><div class="stat-value"><?= db_one('SELECT COUNT(*) c FROM STUDIO')['c'] ?></div><div class="stat-label">استوديوهات</div></div>
      <div class="card card-dark stat-card"><div class="stat-value"><?= db_one('SELECT COUNT(*) c FROM PHOTOGRAPHER')['c'] ?></div><div class="stat-label">مصورون</div></div>
      <div class="card card-dark stat-card"><div class="stat-value"><?= db_one('SELECT COUNT(*) c FROM CLIENT')['c'] ?></div><div class="stat-label">عملاء</div></div>
      <div class="card card-dark stat-card"><div class="stat-value"><?= count($todayBookings) ?></div><div class="stat-label">حجوزات اليوم</div></div>
    </div>
    <div class="row">
      <div class="card" style="flex:2;">
        <div class="card-title-row"><h3>حجوزات اليوم</h3><a class="btn btn-sm btn-outline" href="<?= e(url('admin/bookings.php')) ?>">إدارة الحجوزات</a></div>
        <?php if (!$todayBookings): ?><p class="muted">لا حجوزات اليوم</p><?php endif; ?>
        <?php foreach (array_slice($todayBookings, 0, 6) as $b): ?>
          <?php $c = db_one('SELECT FullName FROM CLIENT WHERE ClientID = ?', [$b['ClientID']]); ?>
          <div class="detail-row">
            <span class="detail-label"><?= e(fmt_time($b['StartTime'])) ?> — <?= e($c['FullName'] ?? '') ?></span>
            <span class="detail-value"><?= booking_status_badge($b['Status']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="card" style="flex:1;">
        <h3>إجراءات سريعة</h3>
        <div style="display:flex;flex-direction:column;gap:10px;margin-top:16px;">
          <a class="btn btn-primary btn-block" href="<?= e(url('admin/catalog.php')) ?>">إدارة الكتالوج</a>
          <a class="btn btn-outline btn-block" href="<?= e(url('admin/reports.php')) ?>">📊 التقارير</a>
          <a class="btn btn-outline btn-block" href="<?= e(url('admin/users.php')) ?>">👥 المستخدمين</a>
          <a class="btn btn-outline btn-block" href="<?= e(url('admin/audit.php')) ?>">📋 سجل التدقيق</a>
          <?php if ($user['Role'] === 'admin'): ?><a class="btn btn-outline btn-block" href="<?= e(url('admin/backup.php')) ?>">💾 نسخ احتياطي (SQL)</a><?php endif; ?>
        </div>
      </div>
    </div>
    <p class="small muted text-center mt-3"><span class="sample-label">بيانات تجريبية — قابلة للتعديل والحذف من شاشات الإدارة</span></p>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
