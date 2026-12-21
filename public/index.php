<?php
/**
 * StudioHub — Public landing page
 * Presents studios/packages/photographers from REAL database data.
 * Inputs: catalogue data -> Process 2.0 -> Output: public catalogue view
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../modules/notification.php';

$user = current_user();
$studios = db_all("SELECT * FROM STUDIO WHERE Status = 'Available' ORDER BY StudioID");
$packages = db_all('SELECT * FROM PACKAGE WHERE IsActive = 1 ORDER BY BasePrice');
$photographers = db_all(
    'SELECT p.*, s.SpecialtyTitle FROM PHOTOGRAPHER p
     LEFT JOIN SPECIALTY s ON s.SpecialtyID = p.SpecialtyID
     WHERE p.Status = \'Active\' ORDER BY p.PhotographerID'
);

$pageTitle = 'الرئيسية';
require_once __DIR__ . '/../views/header.php';
?>
<div class="hero">
  <div class="container">
    <span class="hero-badge">✦ نظام معلومات استوديو التصوير</span>
    <h1>StudioHub</h1>
    <p>نظام حجز وإدارة جلسات التصوير — استوديوهات احترافية، مصورون متميزون، وتجربة حجز متكاملة.</p>
    <div class="btn-group" style="justify-content:center;">
      <?php if ($user): ?>
        <a class="btn btn-primary btn-lg" href="<?= e(role_home($user['Role'])) ?>">لوحة تحكمك</a>
      <?php else: ?>
        <a class="btn btn-primary btn-lg" href="<?= e(url('register.php')) ?>">أنشئ حسابك</a>
        <a class="btn btn-outline-light btn-lg" href="<?= e(url('login.php')) ?>">تسجيل الدخول</a>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="section">
  <div class="container">
    <div class="section-title">
      <h2>استوديوهاتنا</h2>
      <p>استوديوهات مجهزة بأحدث المعدات — من قاعدة البيانات مباشرة</p>
      <span class="sample-label mt-1">بيانات تجريبية — قابلة للتعديل من لوحة الإدارة</span>
    </div>
    <div class="grid grid-3">
      <?php foreach ($studios as $s): ?>
      <div class="studio-card">
        <div class="card-banner banner-<?= e(strtolower($s['Category'])) ?>">
          <?= $s['Category'] === 'Portrait' ? '📸' : ($s['Category'] === 'Video' ? '🎬' : '📦') ?>
        </div>
        <div class="card-body">
          <div class="flex-between">
            <h3><?= e($s['StudioName']) ?></h3>
            <span class="badge badge-gold"><?= e(studio_category_label($s['Category'])) ?></span>
          </div>
          <p class="muted small"><?= e(number_format((float) $s['AreaSqM'])) ?> م²</p>
          <p class="card-price"><?= money($s['HourlyRate']) ?> <span class="currency">/ ساعة</span></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="section" style="background:var(--bg-charcoal);">
  <div class="container">
    <div class="section-title">
      <h2>الباقات</h2>
      <p>اختر الباقة التي تناسبك</p>
    </div>
    <div class="grid grid-3">
      <?php foreach ($packages as $p): ?>
      <div class="package-card">
        <div class="card-body">
          <h3 class="text-gold"><?= e($p['PackageName']) ?></h3>
          <div class="detail-list mt-2">
            <div class="detail-row"><span class="detail-label">المدة</span><span class="detail-value"><?= e($p['DurationHours']) ?> ساعة</span></div>
            <div class="detail-row"><span class="detail-label">الصور المعدلة</span><span class="detail-value"><?= e($p['EditedPhotosCount']) ?> صورة</span></div>
          </div>
          <p class="card-price mt-2"><?= money($p['BasePrice']) ?></p>
          <a class="btn btn-primary btn-block mt-2" href="<?= e($user ? url('client/book.php') : url('register.php')) ?>">احجز الآن</a>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="section">
  <div class="container">
    <div class="section-title">
      <h2>مصورونا</h2>
      <p>نخبة من المصورين المحترفين</p>
      <span class="sample-label mt-1">بيانات تجريبية</span>
    </div>
    <div class="grid grid-3">
      <?php foreach ($photographers as $ph): ?>
      <div class="photographer-card">
        <div class="card-body">
          <div class="flex-center" style="flex-direction:column; gap:8px;">
            <div style="width:64px;height:64px;border-radius:50%;background:var(--gold);color:#1e1a10;display:flex;align-items:center;justify-content:center;font-size:1.6rem;font-weight:700;"><?= e(mb_substr($ph['FullName'], 0, 1)) ?></div>
            <h3><?= e($ph['FullName']) ?></h3>
            <span class="badge badge-neutral"><?= e($ph['SpecialtyTitle'] ?? '') ?></span>
          </div>
          <div class="detail-list mt-2">
            <div class="detail-row"><span class="detail-label">الخبرة</span><span class="detail-value"><?= e($ph['ExperienceYears']) ?> سنوات</span></div>
            <div class="detail-row"><span class="detail-label">السعر بالساعة</span><span class="detail-value"><?= money($ph['HourlyRate']) ?></span></div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../views/footer.php'; ?>
