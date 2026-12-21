<?php
/** StudioHub — Front Desk: QR check-in (5.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/delivery.php';

$user = require_role('frontdesk', 'admin');

$error = null;
$success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $result = check_in_by_qr((string) ($_POST['qr'] ?? ''), (int) $user['UserID']);
    if ($result['ok']) {
        $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$result['bookingId']]);
        $client = db_one('SELECT * FROM CLIENT WHERE ClientID = ?', [$b['ClientID']]);
        $success = 'تم تسجيل حضور ' . ($client['FullName'] ?? '') . ' بنجاح!';
    } else {
        $error = $result['error'];
    }
}

$todayConfirmed = db_all(
    "SELECT b.*, c.FullName FROM BOOKING b JOIN CLIENT c ON c.ClientID = b.ClientID
     WHERE b.SessionDate = ? AND b.Status = 'Confirmed' AND b.QRCodeRef IS NOT NULL ORDER BY b.StartTime",
    [today_str()]
);

$pageTitle = 'تسجيل حضور بـ QR';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container-narrow">
    <div class="page-header"><h1 class="page-title">📷 تسجيل الحضور بـ QR</h1><p class="page-subtitle">أدخل رمز QRCodeRef من تذكرة العميل</p></div>
    <?php if ($error): ?><div class="form-error mb-2" style="padding:12px;background:var(--danger-light);border-radius:var(--radius-sm);">⚠ <?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="form-error mb-2" style="padding:12px;background:var(--success-light);color:var(--success);border-radius:var(--radius-sm);">✓ <?= e($success) ?></div><?php endif; ?>
    <div class="card">
      <form method="post">
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label">رمز الحجز (QRCodeRef)</label>
          <input class="form-input" name="qr" dir="ltr" style="text-align:left;font-family:monospace;" placeholder="SH-XXXXXXXXXX" required>
        </div>
        <button class="btn btn-primary btn-block btn-lg" type="submit">تسجيل الحضور</button>
      </form>
      <div class="divider"></div>
      <h4>حجوزات مؤكدة اليوم (اضغط للتعبئة)</h4>
      <div class="mt-2">
        <?php if (!$todayConfirmed): ?><p class="muted small">لا حجوزات مؤكدة اليوم</p><?php endif; ?>
        <?php foreach ($todayConfirmed as $b): ?>
        <div class="demo-account-chip" onclick="document.querySelector('[name=qr]').value='<?= e($b['QRCodeRef']) ?>'">
          <span class="demo-account-role"><?= e($b['FullName']) ?></span>
          <span class="demo-account-email" dir="ltr"><?= e($b['QRCodeRef']) ?> · <?= e(fmt_time($b['StartTime'])) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
