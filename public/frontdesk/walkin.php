<?php
/** StudioHub — Front Desk: walk-in booking (3.0/4.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/booking.php';
require_once __DIR__ . '/../../modules/payment.php';

$user = require_role('frontdesk', 'admin');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $pkg = db_one('SELECT * FROM PACKAGE WHERE PackageID = ?', [(int) ($_POST['packageId'] ?? 0)]);
    $quote = $pkg ? compute_quote((int) $pkg['PackageID'], (int) ($_POST['photographerId'] ?? 0), []) : null;
    $minDep = $quote ? min_deposit($quote['total']) : 0;
    $deposit = isset($_POST['deposit']) && $_POST['deposit'] !== '' ? (float) $_POST['deposit'] : $minDep;

    if ($quote && $deposit < $minDep) {
        $error = 'الدفعة المقدمة أقل من 30% المطلوب: ' . money_text($minDep);
    } else {
        $result = create_booking([
            'clientId' => (int) ($_POST['clientId'] ?? 0),
            'studioId' => (int) ($_POST['studioId'] ?? 0),
            'packageId' => (int) ($_POST['packageId'] ?? 0),
            'photographerId' => (int) ($_POST['photographerId'] ?? 0),
            'sessionDate' => (string) ($_POST['sessionDate'] ?? ''),
            'startTime' => (string) ($_POST['startTime'] ?? ''),
            'endTime' => (string) ($_POST['endTime'] ?? ''),
            'equipmentLines' => [],
        ], (int) $user['UserID']);

        if (!$result['ok']) {
            $error = $result['error'];
        } else {
            $bookingId = $result['bookingId'];
            record_payment($bookingId, 'Deposit', (string) ($_POST['method'] ?? 'Cash'), $deposit, (int) $user['UserID']);
            $conf = confirm_booking($bookingId, (int) $user['UserID']);
            if ($conf['ok']) {
                set_flash('success', 'تم إنشاء الحجز وتأكيده! رمز QR: ' . $conf['qrRef']);
                redirect(url('frontdesk/today.php'));
            }
            $error = $conf['error'];
        }
    }
}

$clients = db_all('SELECT * FROM CLIENT ORDER BY FullName');
$studios = db_all("SELECT * FROM STUDIO WHERE Status = 'Available'");
$packages = db_all('SELECT * FROM PACKAGE WHERE IsActive = 1');
$photographers = db_all("SELECT * FROM PHOTOGRAPHER WHERE Status = 'Active'");

$pageTitle = 'حجز حضوري';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container-narrow">
    <div class="page-header"><h1 class="page-title">حجز حضوري (Walk-in)</h1><p class="page-subtitle">إنشاء حجز لعميل حاضر في الاستوديو</p></div>
    <?php if ($error): ?><div class="form-error mb-2" style="padding:12px;background:var(--danger-light);border-radius:var(--radius-sm);">⚠ <?= e($error) ?></div><?php endif; ?>
    <div class="card">
      <form method="post">
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label">العميل <span class="req">*</span></label>
          <select class="form-select" name="clientId" required>
            <option value="">— اختر العميل —</option>
            <?php foreach ($clients as $c): ?>
            <option value="<?= (int) $c['ClientID'] ?>"><?= e($c['FullName']) ?> — <span dir="ltr"><?= e($c['Phone']) ?></span></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">الاستوديو <span class="req">*</span></label>
            <select class="form-select" name="studioId" required>
              <option value="">— اختر —</option>
              <?php foreach ($studios as $s): ?><option value="<?= (int) $s['StudioID'] ?>"><?= e($s['StudioName']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">الباقة <span class="req">*</span></label>
            <select class="form-select" name="packageId" required>
              <option value="">— اختر —</option>
              <?php foreach ($packages as $p): ?><option value="<?= (int) $p['PackageID'] ?>"><?= e($p['PackageName']) ?> (<?= e($p['DurationHours']) ?>س)</option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">المصور <span class="req">*</span></label>
          <select class="form-select" name="photographerId" required>
            <option value="">— اختر —</option>
            <?php foreach ($photographers as $ph): ?><option value="<?= (int) $ph['PhotographerID'] ?>"><?= e($ph['FullName']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label">التاريخ <span class="req">*</span></label>
            <input class="form-input" type="date" name="sessionDate" min="<?= e(today_str()) ?>" value="<?= e(today_str()) ?>" required></div>
          <div class="form-group"><label class="form-label">البداية <span class="req">*</span></label>
            <input class="form-input" type="time" name="startTime" required></div>
          <div class="form-group"><label class="form-label">النهاية <span class="req">*</span></label>
            <input class="form-input" type="time" name="endTime" required></div>
        </div>
        <div class="form-group">
          <label class="form-label">الدفع المقدم (30% على الأقل)</label>
          <input class="form-input num" type="number" name="deposit" dir="ltr" style="text-align:left;" placeholder="اتركه فارغاً لحساب 30% تلقائياً">
        </div>
        <div class="form-group">
          <label class="form-label">طريقة الدفع</label>
          <select class="form-select" name="method"><option value="Cash">نقداً</option><option value="Card">بطاقة (تجريبي)</option><option value="Wallet">محفظة (تجريبي)</option></select>
        </div>
        <div class="btn-group">
          <a class="btn btn-outline" href="<?= e(url('frontdesk/today.php')) ?>">إلغاء</a>
          <button class="btn btn-primary" type="submit">إنشاء الحجز وتأكيد</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
