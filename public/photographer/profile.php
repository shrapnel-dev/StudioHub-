<?php
/** StudioHub — Photographer: own profile + reviews */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_role('photographer', 'admin');
$photo = current_photographer();
if (!$photo) { set_flash('error', 'لم يتم ربط هذا الحساب بملف مصور'); redirect(url('index.php')); }

$spec = $photo['SpecialtyID'] ? db_one('SELECT * FROM SPECIALTY WHERE SpecialtyID = ?', [$photo['SpecialtyID']]) : null;
$reviews = db_all(
    'SELECT r.*, c.FullName FROM REVIEW r
     JOIN BOOKING b ON b.BookingID = r.BookingID
     JOIN CLIENT c ON c.ClientID = r.ClientID
     WHERE b.PhotographerID = ? ORDER BY r.CreatedAt DESC',
    [(int) $photo['PhotographerID']]
);
$avg = $reviews ? round(array_sum(array_column($reviews, 'Rating')) / count($reviews), 1) : null;

$pageTitle = 'ملفي الشخصي';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container-narrow">
    <div class="page-header"><h1 class="page-title">ملفي الشخصي</h1></div>
    <div class="card">
      <div class="flex-center" style="flex-direction:column;gap:8px;">
        <div style="width:80px;height:80px;border-radius:50%;background:var(--gold);color:#1e1a10;display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:700;"><?= e(mb_substr($photo['FullName'], 0, 1)) ?></div>
        <h2><?= e($photo['FullName']) ?></h2>
        <span class="badge badge-gold"><?= e($spec['SpecialtyTitle'] ?? '') ?></span>
      </div>
      <div class="detail-list mt-3">
        <div class="detail-row"><span class="detail-label">سنوات الخبرة</span><span class="detail-value"><?= e($photo['ExperienceYears']) ?></span></div>
        <div class="detail-row"><span class="detail-label">السعر بالساعة</span><span class="detail-value"><?= money($photo['HourlyRate']) ?></span></div>
        <div class="detail-row"><span class="detail-label">حالة الحساب</span><span class="detail-value"><?= $user['IsActive'] ? '<span class="badge badge-success">نشط</span>' : '<span class="badge badge-danger">غير نشط</span>' ?></span></div>
        <div class="detail-row"><span class="detail-label">التقييم المتوسط</span><span class="detail-value">⭐ <?= e((string) ($avg ?? '—')) ?> (<?= count($reviews) ?> تقييم)</span></div>
      </div>
      <?php if ($spec): ?><div class="mt-3"><h4 class="text-gold">نبذة عن التخصص</h4><p class="muted"><?= e($spec['Description']) ?></p></div><?php endif; ?>
    </div>
    <?php if ($reviews): ?>
    <div class="card mt-3">
      <h3>التقييمات الأخيرة</h3>
      <?php foreach (array_slice($reviews, 0, 5) as $r): ?>
      <div class="detail-row">
        <span><?= stars((int) $r['Rating']) ?></span>
        <span class="muted small"><?= e($r['FullName']) ?>: <?= e($r['Comment'] ?? '') ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
