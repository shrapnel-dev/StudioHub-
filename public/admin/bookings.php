<?php
/** StudioHub — Manager/Admin: all bookings management (3.0/4.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/booking.php';
require_once __DIR__ . '/../../modules/payment.php';

$user = require_manager_or_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $action = $_POST['action'] ?? '';
    $bookingId = (int) ($_POST['bookingId'] ?? 0);
    if ($action === 'cancel') {
        $result = cancel_booking($bookingId, (string) ($_POST['reason'] ?? 'إلغاء من الإدارة'), (int) $user['UserID']);
        set_flash($result['ok'] ? 'success' : 'error',
            $result['ok'] ? ($result['refund'] > 0 ? 'تم الإلغاء والاسترداد: ' . money_text($result['refund']) : 'تم الإلغاء') : $result['error']);
    } elseif ($action === 'delete') {
        // hard delete of a completed/cancelled booking + dependents
        $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$bookingId]);
        if ($b && in_array($b['Status'], ['Completed', 'Cancelled'], true)) {
            db_exec('DELETE FROM BOOKING WHERE BookingID = ?', [$bookingId]); // cascades
            audit_log((int) $user['UserID'], 'BOOKING_DELETED', 'BOOKING', (string) $bookingId);
            set_flash('success', 'تم حذف الحجز');
        } else {
            set_flash('error', 'يمكن حذف الحجوزات المكتملة أو الملغاة فقط');
        }
    }
    redirect(url('admin/bookings.php'));
}

$statusFilter = $_GET['status'] ?? 'all';
$bookings = db_all('SELECT * FROM BOOKING ORDER BY CreatedAt DESC');
if ($statusFilter !== 'all') {
    $bookings = array_values(array_filter($bookings, fn($b) => $b['Status'] === $statusFilter));
}

$pageTitle = 'إدارة الحجوزات';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header"><h1 class="page-title">إدارة الحجوزات</h1></div>
    <div class="tabs">
      <?php
      $filters = ['all' => 'الكل', 'Pending' => 'قيد الانتظار', 'Confirmed' => 'مؤكد', 'CheckedIn' => 'تم الحضور', 'Completed' => 'مكتمل', 'Cancelled' => 'ملغي'];
      foreach ($filters as $key => $label): ?>
      <a class="tab <?= $statusFilter === $key ? 'active' : '' ?>" href="<?= e(url('admin/bookings.php?status=' . $key)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="card" style="padding:0;overflow:hidden;">
      <?php if (!$bookings): ?><div class="empty-state"><div class="empty-icon">📭</div><h3>لا حجوزات</h3></div><?php endif; ?>
      <?php if ($bookings): ?>
      <div class="table-wrap" style="border:none;">
        <table class="data-table">
          <thead><tr><th>رقم الحجز</th><th>العميل</th><th>الاستوديو</th><th>الموعد</th><th>الإجمالي</th><th>الحالة</th><th>إجراءات</th></tr></thead>
          <tbody>
          <?php foreach ($bookings as $b): ?>
            <?php
            $client = db_one('SELECT * FROM CLIENT WHERE ClientID = ?', [$b['ClientID']]);
            $studio = db_one('SELECT * FROM STUDIO WHERE StudioID = ?', [$b['StudioID']]);
            ?>
            <tr>
              <td dir="ltr" class="num small">#<?= (int) $b['BookingID'] ?> <?= $b['IsSample'] ? '<span class="sample-label">تجريبي</span>' : '' ?></td>
              <td><?= e($client['FullName'] ?? '') ?></td>
              <td><?= e($studio['StudioName'] ?? '') ?></td>
              <td class="small"><?= e(fmt_date_short($b['SessionDate'])) ?><br><?= e(fmt_time($b['StartTime'])) ?></td>
              <td class="num"><?= money($b['TotalAmount']) ?></td>
              <td><?= booking_status_badge($b['Status']) ?></td>
              <td><div class="table-actions">
                <button class="btn btn-sm btn-outline" onclick="document.getElementById('ad-<?= (int) $b['BookingID'] ?>').showModal()">تفاصيل</button>
                <?php if (!in_array($b['Status'], ['Cancelled', 'Completed'], true)): ?>
                <button class="btn btn-sm btn-danger" onclick="document.getElementById('cancel-<?= (int) $b['BookingID'] ?>').showModal()">إلغاء</button>
                <?php else: ?>
                <form method="post" style="display:inline;" onsubmit="return confirm('حذف الحجز نهائياً؟ لا يمكن التراجع.')">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
                  <button class="btn btn-sm btn-outline" type="submit">حذف</button>
                </form>
                <?php endif; ?>
              </div></td>
            </tr>

            <dialog id="ad-<?= (int) $b['BookingID'] ?>" class="modal">
              <?php $d = get_booking_details((int) $b['BookingID']); ?>
              <div class="modal-header"><span class="modal-title">حجز #<?= (int) $b['BookingID'] ?></span>
                <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
              <div class="modal-body">
                <div class="detail-list">
                  <div class="detail-row"><span class="detail-label">العميل</span><span class="detail-value"><?= e($d['client']['FullName']) ?> (<?= e($d['client']['Phone']) ?>)</span></div>
                  <div class="detail-row"><span class="detail-label">الاستوديو</span><span class="detail-value"><?= e($d['studio']['StudioName']) ?></span></div>
                  <div class="detail-row"><span class="detail-label">الباقة</span><span class="detail-value"><?= e($d['package']['PackageName']) ?></span></div>
                  <div class="detail-row"><span class="detail-label">المصور</span><span class="detail-value"><?= e($d['photographer']['FullName']) ?></span></div>
                  <div class="detail-row"><span class="detail-label">الموعد</span><span class="detail-value"><?= e(fmt_date($b['SessionDate'])) ?> <?= e(fmt_time($b['StartTime'])) ?></span></div>
                  <div class="detail-row"><span class="detail-label">الإجمالي</span><span class="detail-value"><?= money($b['TotalAmount']) ?></span></div>
                  <div class="detail-row"><span class="detail-label">الحالة</span><span class="detail-value"><?= booking_status_badge($b['Status']) ?></span></div>
                  <?php if ($b['QRCodeRef']): ?><div class="detail-row"><span class="detail-label">QR</span><span class="detail-value" dir="ltr"><?= e($b['QRCodeRef']) ?></span></div><?php endif; ?>
                </div>
                <h4 class="text-gold mt-2">المدفوعات</h4>
                <div class="detail-list">
                  <?php if (!$d['payments']): ?><p class="muted small">لا مدفوعات</p><?php endif; ?>
                  <?php foreach ($d['payments'] as $p): ?>
                  <div class="detail-row"><span class="detail-label"><?= e(payment_type_label($p['PaymentType'])) ?> — <?= e($p['ReceiptNo']) ?></span><span class="detail-value"><?= money($p['Amount']) ?></span></div>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="modal-footer"><button class="btn btn-outline" onclick="this.closest('dialog').close()">إغلاق</button></div>
            </dialog>

            <?php if (!in_array($b['Status'], ['Cancelled', 'Completed'], true)): ?>
            <dialog id="cancel-<?= (int) $b['BookingID'] ?>" class="modal">
              <div class="modal-header"><span class="modal-title">إلغاء الحجز #<?= (int) $b['BookingID'] ?></span>
                <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
                <div class="modal-body">
                  <?php $preview = refund_preview($b); ?>
                  <p>نسبة الاسترداد: <strong><?= e($preview['percent'] * 100) ?>%</strong> — مبلغ الاسترداد: <strong class="text-success"><?= money($preview['refund']) ?></strong></p>
                  <div class="form-group mt-2"><label class="form-label">سبب الإلغاء</label>
                    <input class="form-input" name="reason" value="إلغاء من الإدارة"></div>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">تراجع</button>
                  <button class="btn btn-danger" type="submit">تأكيد الإلغاء</button>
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
