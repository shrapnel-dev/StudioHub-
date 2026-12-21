<?php
/** StudioHub — Front Desk: today's bookings (3.0/4.0/5.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/booking.php';
require_once __DIR__ . '/../../modules/payment.php';
require_once __DIR__ . '/../../modules/delivery.php';

$user = require_role('frontdesk', 'admin');

// Quick actions
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $action = $_POST['action'] ?? '';
    $bookingId = (int) ($_POST['bookingId'] ?? 0);
    if ($action === 'checkin') {
        $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$bookingId]);
        $result = $b && $b['QRCodeRef'] ? check_in_by_qr($b['QRCodeRef'], (int) $user['UserID']) : ['ok' => false, 'error' => 'لا يوجد رمز QR'];
        set_flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'تم تسجيل الحضور بنجاح!' : $result['error']);
    } elseif ($action === 'complete') {
        $result = complete_booking($bookingId, (int) $user['UserID']);
        set_flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'تم إكمال الجلسة.' : $result['error']);
    } elseif ($action === 'pay_confirm') {
        $amount = (float) ($_POST['amount'] ?? 0);
        $method = (string) ($_POST['method'] ?? 'Cash');
        $pay = record_payment($bookingId, 'Deposit', $method, $amount, (int) $user['UserID']);
        if (!$pay['ok']) { set_flash('error', $pay['error']); }
        else {
            $conf = confirm_booking($bookingId, (int) $user['UserID']);
            set_flash($conf['ok'] ? 'success' : 'error', $conf['ok'] ? 'تم الدفع وتأكيد الحجز! 🎉' : $conf['error']);
        }
    } elseif ($action === 'balance') {
        $amount = (float) ($_POST['amount'] ?? 0);
        $method = (string) ($_POST['method'] ?? 'Cash');
        $result = record_payment($bookingId, 'Balance', $method, $amount, (int) $user['UserID']);
        set_flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'تم تحصيل الرصيد بنجاح!' : $result['error']);
    }
    redirect(url('frontdesk/today.php'));
}

$today = today_str();
$bookings = db_all(
    "SELECT * FROM BOOKING WHERE SessionDate = ? AND Status <> 'Cancelled' ORDER BY StartTime",
    [$today]
);

$pageTitle = 'حجوزات اليوم';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header">
      <h1 class="page-title">حجوزات اليوم — <?= e(fmt_date($today)) ?></h1>
      <p class="page-subtitle">لوحة موظف الاستقبال</p>
    </div>
    <div class="btn-group mb-3">
      <a class="btn btn-primary" href="<?= e(url('frontdesk/walkin.php')) ?>">＋ حجز حضوري (Walk-in)</a>
      <a class="btn btn-outline-light" href="<?= e(url('frontdesk/checkin.php')) ?>">📷 تسجيل حضور بـ QR</a>
      <a class="btn btn-outline-light" href="<?= e(url('frontdesk/search.php')) ?>">🔍 بحث الحجوزات</a>
      <a class="btn btn-outline-light" href="<?= e(url('frontdesk/payments.php')) ?>">💳 المدفوعات</a>
    </div>

    <div class="card" style="padding:0;overflow:hidden;">
      <?php if (!$bookings): ?>
        <div class="empty-state"><div class="empty-icon">📅</div><h3>لا حجوزات اليوم</h3></div>
      <?php else: ?>
      <div class="table-wrap" style="border:none;">
        <table class="data-table">
          <thead><tr><th>الوقت</th><th>العميل</th><th>الاستوديو</th><th>المصور</th><th>الإجمالي</th><th>الحالة</th><th>إجراءات</th></tr></thead>
          <tbody>
          <?php foreach ($bookings as $b): ?>
            <?php
            $client = db_one('SELECT * FROM CLIENT WHERE ClientID = ?', [$b['ClientID']]);
            $studio = db_one('SELECT * FROM STUDIO WHERE StudioID = ?', [$b['StudioID']]);
            $photo = db_one('SELECT * FROM PHOTOGRAPHER WHERE PhotographerID = ?', [$b['PhotographerID']]);
            $paid = total_paid((int) $b['BookingID']);
            $remaining = (float) $b['TotalAmount'] - $paid;
            $minDep = min_deposit((float) $b['TotalAmount']);
            $depositPaid = paid_of_type((int) $b['BookingID'], 'Deposit');
            ?>
            <tr>
              <td class="num" dir="ltr"><?= e(fmt_time($b['StartTime'])) ?></td>
              <td><?= e($client['FullName'] ?? '') ?><div class="muted small" dir="ltr"><?= e($client['Phone'] ?? '') ?></div></td>
              <td><?= e($studio['StudioName'] ?? '') ?></td>
              <td><?= e($photo['FullName'] ?? '') ?></td>
              <td class="num"><?= money($b['TotalAmount']) ?></td>
              <td><?= booking_status_badge($b['Status']) ?>
                <?php if ($b['Status'] === 'Pending' && $b['HoldExpiresAt']): ?>
                  <div><span class="countdown" data-hold="<?= e($b['HoldExpiresAt']) ?>" style="font-size:0.75rem;">...</span></div>
                <?php endif; ?></td>
              <td><div class="table-actions">
                <?php if ($b['Status'] === 'Confirmed'): ?>
                  <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="checkin"><input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
                    <button class="btn btn-sm btn-success" type="submit">✓ حضور</button></form>
                <?php endif; ?>
                <?php if ($b['Status'] === 'Pending' && $depositPaid < $minDep): ?>
                  <button class="btn btn-sm btn-primary" onclick="document.getElementById('pay-<?= (int) $b['BookingID'] ?>').showModal()">دفع وتأكيد</button>
                <?php endif; ?>
                <?php if ($b['Status'] === 'CheckedIn'): ?>
                  <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
                    <button class="btn btn-sm btn-success" type="submit">✓ إكمال</button></form>
                <?php endif; ?>
                <?php if ($remaining > 0 && in_array($b['Status'], ['Confirmed', 'CheckedIn', 'Completed'], true)): ?>
                  <button class="btn btn-sm btn-outline" onclick="document.getElementById('bal-<?= (int) $b['BookingID'] ?>').showModal()">تحصيل <?= money($remaining) ?></button>
                <?php endif; ?>
              </div></td>
            </tr>

            <?php if ($b['Status'] === 'Pending' && $depositPaid < $minDep): ?>
            <dialog id="pay-<?= (int) $b['BookingID'] ?>" class="modal">
              <div class="modal-header"><span class="modal-title">دفع وتأكيد — حجز #<?= (int) $b['BookingID'] ?></span>
                <button class="modal-close" type="button" onclick="this.closest('dialog').close()">×</button></div>
              <form method="post"><?= csrf_field() ?>
                <input type="hidden" name="action" value="pay_confirm">
                <input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
                <div class="modal-body">
                  <p>المطلوب (30%): <strong><?= money($minDep) ?></strong> — مدفوع: <strong><?= money($depositPaid) ?></strong></p>
                  <div class="form-group mt-2"><label class="form-label">مبلغ الدفعة</label>
                    <input class="form-input num" type="number" name="amount" dir="ltr" style="text-align:left;" value="<?= (int) ($minDep - $depositPaid) ?>" min="1" required></div>
                  <div class="form-group"><label class="form-label">الطريقة</label>
                    <select class="form-select" name="method"><option value="Cash">نقداً</option><option value="Card">بطاقة (تجريبي)</option><option value="Wallet">محفظة (تجريبي)</option></select></div>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">إلغاء</button>
                  <button class="btn btn-primary" type="submit">تأكيد</button>
                </div>
              </form>
            </dialog>
            <?php endif; ?>

            <?php if ($remaining > 0 && in_array($b['Status'], ['Confirmed', 'CheckedIn', 'Completed'], true)): ?>
            <dialog id="bal-<?= (int) $b['BookingID'] ?>" class="modal">
              <div class="modal-header"><span class="modal-title">تحصيل الرصيد — حجز #<?= (int) $b['BookingID'] ?></span>
                <button class="modal-close" type="button" onclick="this.closest('dialog').close()">×</button></div>
              <form method="post"><?= csrf_field() ?>
                <input type="hidden" name="action" value="balance">
                <input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
                <div class="modal-body">
                  <p>المتبقي: <strong class="text-danger"><?= money($remaining) ?></strong></p>
                  <div class="form-group mt-2"><label class="form-label">المبلغ المستلم</label>
                    <input class="form-input num" type="number" name="amount" dir="ltr" style="text-align:left;" value="<?= (int) $remaining ?>" min="1" max="<?= (int) $remaining ?>" required></div>
                  <div class="form-group"><label class="form-label">الطريقة</label>
                    <select class="form-select" name="method"><option value="Cash">نقداً</option><option value="Card">بطاقة (تجريبي)</option><option value="Wallet">محفظة (تجريبي)</option></select></div>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">إلغاء</button>
                  <button class="btn btn-primary" type="submit">تحصيل</button>
                </div>
              </form>
            </dialog>
            <?php endif; ?>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
