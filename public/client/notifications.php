<?php
/** StudioHub — Client: in-app notifications (6.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/notification.php';

$user = require_role('client', 'admin');
$client = current_client();
if (!$client) redirect(url('index.php'));
$clientId = (int) $client['ClientID'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    if (($_POST['action'] ?? '') === 'read_all') mark_all_notifications_read($clientId);
    if (($_POST['action'] ?? '') === 'read_one') mark_notification_read((int) ($_POST['notificationId'] ?? 0), $clientId);
    redirect(url('client/notifications.php'));
}

$notifications = notifications_for_client($clientId);
$pageTitle = 'الإشعارات';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container-narrow">
    <div class="page-header flex-between">
      <div><h1 class="page-title">الإشعارات</h1><p class="page-subtitle">تحديثات حجوزاتك ومعرضك — داخل التطبيق فقط</p></div>
      <?php if ($notifications): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all">
        <button class="btn btn-sm btn-outline" type="submit">تحديد الكل كمقروء</button></form>
      <?php endif; ?>
    </div>
    <div class="card" style="padding:0;overflow:hidden;">
      <?php if (!$notifications): ?>
        <div class="empty-state"><div class="empty-icon">🔕</div><h3>لا إشعارات</h3><p>ستظهر هنا تحديثات حجوزاتك</p></div>
      <?php endif; ?>
      <?php foreach ($notifications as $n): ?>
      <form method="post" class="notif-item <?= $n['IsRead'] ? '' : 'unread' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="read_one">
        <input type="hidden" name="notificationId" value="<?= (int) $n['NotificationID'] ?>">
        <span class="notif-icon">🔔</span>
        <div class="notif-body">
          <div class="notif-message"><?= e($n['MessageBody']) ?></div>
          <div class="notif-time"><?= e(fmt_datetime($n['SentAt'])) ?> · <?= e($n['Channel']) ?> <?= !$n['IsRead'] ? '· <span class="text-gold">جديد</span>' : '' ?></div>
        </div>
        <?php if (!$n['IsRead']): ?><button class="btn btn-sm btn-outline" type="submit">مقروء</button><?php endif; ?>
      </form>
      <?php endforeach; ?>
    </div>
    <p class="small muted text-center mt-2">الإشعارات داخل التطبيق فقط (InApp) — لم يتم توصيل مزود SMS أو بريد إلكتروني.</p>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
