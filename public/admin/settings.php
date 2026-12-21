<?php
/** StudioHub — Manager/Admin: system settings (currency) + integration status */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_manager_or_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $currency = trim((string) ($_POST['currency'] ?? ''));
    if ($currency !== '') {
        db_exec('INSERT INTO SETTINGS (SettingKey, SettingValue) VALUES (\'currency\', ?) ON DUPLICATE KEY UPDATE SettingValue = ?', [$currency, $currency]);
        audit_log((int) $user['UserID'], 'SETTINGS_UPDATED', 'SETTINGS', 'currency');
        set_flash('success', 'تم حفظ الإعدادات');
    }
    redirect(url('admin/settings.php'));
}

$config = require_once __DIR__ . '/../../config/config.php';

$pageTitle = 'إعدادات النظام';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container-narrow">
    <div class="page-header"><h1 class="page-title">إعدادات النظام</h1></div>
    <div class="card mb-3">
      <h3>عام</h3>
      <form method="post" class="mt-2">
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label">العملة الافتراضية</label>
          <input class="form-input" name="currency" value="<?= e(setting('currency', 'ر.ي')) ?>">
        </div>
        <button class="btn btn-primary" type="submit">حفظ</button>
      </form>
    </div>
    <div class="card">
      <h3>حالات التكامل</h3>
      <div class="detail-list mt-2">
        <div class="detail-row"><span class="detail-label">تخزين البيانات</span><span class="detail-value"><span class="badge badge-success">MySQL/MariaDB — حقيقي</span></span></div>
        <div class="detail-row"><span class="detail-label">بوابة الدفع</span><span class="detail-value"><span class="badge <?= $config['payment']['gatewayEnabled'] ? 'badge-success' : 'badge-warning' ?>"><?= $config['payment']['gatewayEnabled'] ? 'مفعّلة' : 'دفع تجريبي داخل النظام' ?></span></span></div>
        <div class="detail-row"><span class="detail-label">SMS</span><span class="detail-value"><span class="badge <?= $config['sms']['enabled'] ? 'badge-success' : 'badge-neutral' ?>"><?= $config['sms']['enabled'] ? 'مفعّل' : 'غير متصل — إشعارات داخلية فقط' ?></span></span></div>
        <div class="detail-row"><span class="detail-label">البريد الإلكتروني</span><span class="detail-value"><span class="badge <?= $config['email']['enabled'] ? 'badge-success' : 'badge-neutral' ?>"><?= $config['email']['enabled'] ? 'مفعّل' : 'غير متصل' ?></span></span></div>
      </div>
      <p class="small muted mt-2">لتفعيل بوابة دفع أو SMS حقيقية، عدّل config/config.php بالقيم الحقيقية.</p>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
