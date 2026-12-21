<?php
/** StudioHub — Client: account & app settings */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_role('client', 'admin');
$client = current_client();

$pageTitle = 'الإعدادات';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container-narrow">
    <div class="page-header"><h1 class="page-title">الإعدادات</h1></div>
    <div class="card mb-3">
      <h3>حسابك</h3>
      <div class="detail-list mt-2">
        <div class="detail-row"><span class="detail-label">الاسم</span><span class="detail-value"><?= e($client['FullName'] ?? '') ?></span></div>
        <div class="detail-row"><span class="detail-label">البريد</span><span class="detail-value" dir="ltr"><?= e($user['Username']) ?></span></div>
        <div class="detail-row"><span class="detail-label">الهاتف</span><span class="detail-value" dir="ltr"><?= e($client['Phone'] ?? '') ?></span></div>
        <div class="detail-row"><span class="detail-label">المدينة / الحي</span><span class="detail-value"><?= e(($client['City'] ?? '') . ' / ' . ($client['District'] ?? '')) ?></span></div>
      </div>
    </div>
    <div class="card">
      <h3>حالات التكامل</h3>
      <div class="detail-list mt-2">
        <div class="detail-row"><span class="detail-label">تخزين البيانات</span><span class="detail-value"><span class="badge badge-success">MySQL — قاعدة بيانات حقيقية</span></span></div>
        <div class="detail-row"><span class="detail-label">بوابة الدفع</span><span class="detail-value"><span class="badge badge-warning">دفع تجريبي داخل النظام</span></span></div>
        <div class="detail-row"><span class="detail-label">SMS / البريد</span><span class="detail-value"><span class="badge badge-neutral">غير متصل — إشعارات داخلية فقط</span></span></div>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
