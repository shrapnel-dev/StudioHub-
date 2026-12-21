<?php
/**
 * StudioHub — Client: my bookings (3.0/4.0/5.0 outputs)
 * Lists client bookings with statuses, hold countdowns,
 * cancel with refund preview, pay-pending, review, gallery links.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/booking.php';
require_once __DIR__ . '/../../modules/payment.php';
require_once __DIR__ . '/../../modules/delivery.php';

$user = require_role('client', 'admin');
$client = current_client();
if (!$client) { set_flash('error', 'بيانات العميل غير موجودة'); redirect(url('index.php')); }
$clientId = (int) $client['ClientID'];

// ---- POST actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $action = $_POST['action'] ?? '';
    $bookingId = (int) ($_POST['bookingId'] ?? 0);

    if ($action === 'cancel') {
        $result = cancel_booking($bookingId, (string) ($_POST['reason'] ?? ''), (int) $user['UserID']);
        set_flash($result['ok'] ? 'success' : 'error',
            $result['ok']
                ? ($result['refund'] > 0 ? 'تم الإلغاء وتم استرداد ' . money_text($result['refund']) : 'تم إلغاء الحجز')
                : $result['error']);
        redirect(url('client/bookings.php'));
    } elseif ($action === 'pay') {
        $amount = (float) ($_POST['amount'] ?? 0);
        $method = (string) ($_POST['method'] ?? 'Cash');
        $pay = record_payment($bookingId, 'Deposit', $method, $amount, (int) $user['UserID']);
        if (!$pay['ok']) { set_flash('error', $pay['error']); redirect(url('client/bookings.php')); }
        $conf = confirm_booking($bookingId, (int) $user['UserID']);
        set_flash($conf['ok'] ? 'success' : 'error', $conf['ok'] ? 'تم الدفع وتأكيد الحجز! 🎉' : $conf['error']);
        redirect(url('client/bookings.php'));
    } elseif ($action === 'review') {
        $result = add_review($bookingId, $clientId, (int) ($_POST['rating'] ?? 0), (string) ($_POST['comment'] ?? ''));
        set_flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'شكراً لتقييمك! ⭐' : $result['error']);
        redirect(url('client/bookings.php'));
    }
}

$statusFilter = $_GET['status'] ?? 'all';
$bookings = db_all('SELECT * FROM BOOKING WHERE ClientID = ? ORDER BY CreatedAt DESC', [$clientId]);
if ($statusFilter !== 'all') {
    $bookings = array_values(array_filter($bookings, fn($b) => $b['Status'] === $statusFilter));
}

$pageTitle = 'حجوزاتي';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header flex-between">
      <div><h1 class="page-title">حجوزاتي</h1><p class="page-subtitle">جميع حجوزاتك وحالاتها — من قاعدة البيانات</p></div>
      <a class="btn btn-primary" href="<?= e(url('client/book.php')) ?>">＋ حجز جديد</a>
    </div>

    <div class="tabs">
      <?php
      $filters = ['all' => 'الكل', 'Pending' => 'قيد الانتظار', 'Confirmed' => 'مؤكد', 'CheckedIn' => 'تم الحضور', 'Completed' => 'مكتمل', 'Cancelled' => 'ملغي'];
      foreach ($filters as $key => $label):
      ?>
      <a class="tab <?= $statusFilter === $key ? 'active' : '' ?>" href="<?= e(url('client/bookings.php?status=' . $key)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>

    <?php if (!$bookings): ?>
      <div class="card"><div class="empty-state">
        <div class="empty-icon">📭</div><h3>لا توجد حجوزات</h3>
        <p>لم تجد حجوزات في هذا التصنيف</p>
      </div></div>
    <?php endif; ?>

    <?php foreach ($bookings as $b): ?>
      <?php
      $studio = db_one('SELECT * FROM STUDIO WHERE StudioID = ?', [$b['StudioID']]);
      $pkg = db_one('SELECT * FROM PACKAGE WHERE PackageID = ?', [$b['PackageID']]);
      $photo = db_one('SELECT * FROM PHOTOGRAPHER WHERE PhotographerID = ?', [$b['PhotographerID']]);
      $paid = total_paid((int) $b['BookingID']);
      $delivery = db_one('SELECT * FROM SESSION_DELIVERY WHERE BookingID = ?', [$b['BookingID']]);
      $hasReview = (bool) db_one('SELECT ReviewID FROM REVIEW WHERE BookingID = ?', [$b['BookingID']]);
      $canCancel = in_array($b['Status'], ['Pending', 'Confirmed'], true);
      $canReview = $b['Status'] === 'Completed' && !$hasReview;
      $minDep = min_deposit((float) $b['TotalAmount']);
      $depositPaid = paid_of_type((int) $b['BookingID'], 'Deposit');
      ?>
      <div class="card mb-2">
        <div class="flex-between">
          <div>
            <h3><?= e($studio['StudioName'] ?? '') ?> <?= $b['IsSample'] ? '<span class="sample-label">بيانات تجريبية</span>' : '' ?></h3>
            <p class="muted small"><?= e($pkg['PackageName'] ?? '') ?> — مع <?= e($photo['FullName'] ?? '') ?></p>
            <p class="small mt-1">📅 <?= e(fmt_date($b['SessionDate'])) ?> &nbsp;🕐 <?= e(fmt_time($b['StartTime'])) ?> – <?= e(fmt_time($b['EndTime'])) ?></p>
            <p class="muted small" dir="ltr">#<?= (int) $b['BookingID'] ?></p>
          </div>
          <div style="text-align:left;">
            <?= booking_status_badge($b['Status']) ?>
            <div class="mt-1 font-bold"><?= money($b['TotalAmount']) ?></div>
            <div class="muted small">مدفوع: <?= money($paid) ?></div>
          </div>
        </div>

        <?php if ($b['Status'] === 'Pending' && $b['HoldExpiresAt']): ?>
          <div class="mt-2"><span class="countdown" data-hold="<?= e($b['HoldExpiresAt']) ?>">⏳ جارٍ التحديث...</span></div>
        <?php endif; ?>
        <?php if ($b['Status'] === 'Cancelled' && $b['CancelReason']): ?>
          <p class="text-danger small mt-2">سبب الإلغاء: <?= e($b['CancelReason']) ?></p>
        <?php endif; ?>

        <div class="btn-group mt-2">
          <button class="btn btn-sm btn-outline" onclick="document.getElementById('details-<?= (int) $b['BookingID'] ?>').showModal()">التفاصيل</button>
          <?php if ($b['Status'] === 'Pending' && $depositPaid < $minDep): ?>
            <button class="btn btn-sm btn-primary" onclick="document.getElementById('pay-<?= (int) $b['BookingID'] ?>').showModal()">إكمال الدفع</button>
          <?php endif; ?>
          <?php if ($canCancel): ?>
            <button class="btn btn-sm btn-danger" onclick="document.getElementById('cancel-<?= (int) $b['BookingID'] ?>').showModal()">إلغاء</button>
          <?php endif; ?>
          <?php if ($canReview): ?>
            <button class="btn btn-sm btn-success" onclick="document.getElementById('review-<?= (int) $b['BookingID'] ?>').showModal()">⭐ قيّم الجلسة</button>
          <?php endif; ?>
          <?php if ($delivery && in_array($delivery['DeliveryStatus'], ['Ready', 'Delivered'], true) && $delivery['GalleryURL']): ?>
            <a class="btn btn-sm btn-primary" href="<?= e($delivery['GalleryURL']) ?>" target="_blank" rel="noopener">🖼 معرض الصور</a>
          <?php endif; ?>
        </div>
      </div>

      <?php // ---- Details modal (native <dialog>) ---- ?>
      <dialog id="details-<?= (int) $b['BookingID'] ?>" class="modal" style="max-width:800px;">
        <?php $d = get_booking_details((int) $b['BookingID']); ?>
        <div class="modal-header"><span class="modal-title">تفاصيل الحجز #<?= (int) $b['BookingID'] ?></span>
          <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
        <div class="modal-body">
          <div class="row">
            <div>
              <h4 class="text-gold">الجلسة</h4>
              <div class="detail-list">
                <div class="detail-row"><span class="detail-label">الاستوديو</span><span class="detail-value"><?= e($d['studio']['StudioName']) ?></span></div>
                <div class="detail-row"><span class="detail-label">الباقة</span><span class="detail-value"><?= e($d['package']['PackageName']) ?></span></div>
                <div class="detail-row"><span class="detail-label">المصور</span><span class="detail-value"><?= e($d['photographer']['FullName']) ?></span></div>
                <div class="detail-row"><span class="detail-label">الموعد</span><span class="detail-value"><?= e(fmt_date($b['SessionDate'])) ?> <?= e(fmt_time($b['StartTime'])) ?></span></div>
                <div class="detail-row"><span class="detail-label">الحالة</span><span class="detail-value"><?= booking_status_badge($b['Status']) ?></span></div>
              </div>
              <?php if ($b['QRCodeRef']): ?>
              <div class="text-center mt-2">
                <div class="qr-box"><canvas data-qr="<?= e('STUDIOHUB|' . $b['QRCodeRef'] . '|' . $b['BookingID']) ?>" data-size="150"></canvas></div>
                <div class="qr-ref" dir="ltr"><?= e($b['QRCodeRef']) ?></div>
              </div>
              <?php endif; ?>
            </div>
            <div>
              <h4 class="text-gold">المعدات</h4>
              <div class="detail-list">
                <?php if (!$d['equipment']): ?><p class="muted small">لا معدات إضافية</p><?php endif; ?>
                <?php foreach ($d['equipment'] as $be): ?>
                <div class="detail-row"><span class="detail-label"><?= e($be['ItemName']) ?> × <?= e($be['Quantity']) ?></span><span class="detail-value"><?= money($be['RentalFee']) ?></span></div>
                <?php endforeach; ?>
              </div>
              <h4 class="text-gold mt-2">المدفوعات</h4>
              <div class="detail-list">
                <?php if (!$d['payments']): ?><p class="muted small">لا مدفوعات بعد</p><?php endif; ?>
                <?php foreach ($d['payments'] as $p): ?>
                <div class="detail-row">
                  <span class="detail-label"><?= e(payment_type_label($p['PaymentType'])) ?> — <?= e($p['ReceiptNo']) ?></span>
                  <span class="detail-value <?= $p['PaymentType'] === 'Refund' ? 'text-danger' : 'text-success' ?>">
                    <?= $p['PaymentType'] === 'Refund' ? '−' : '+' ?><?= money($p['Amount']) ?></span>
                </div>
                <?php endforeach; ?>
              </div>
              <?php if ($d['delivery'] && $d['delivery']['GalleryURL'] && in_array($d['delivery']['DeliveryStatus'], ['Ready', 'Delivered'], true)): ?>
                <a class="btn btn-primary btn-block mt-2" href="<?= e($d['delivery']['GalleryURL']) ?>" target="_blank" rel="noopener">🖼 فتح معرض الصور</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <div class="modal-footer"><button class="btn btn-outline" onclick="this.closest('dialog').close()">إغلاق</button></div>
      </dialog>

      <?php if ($b['Status'] === 'Pending' && $depositPaid < $minDep): ?>
      <dialog id="pay-<?= (int) $b['BookingID'] ?>" class="modal">
        <div class="modal-header"><span class="modal-title">إكمال الدفع المقدم</span>
          <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="pay">
          <input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
          <div class="modal-body">
            <p>الإجمالي: <strong><?= money($b['TotalAmount']) ?></strong></p>
            <p>المطلوب (30%): <strong><?= money($minDep) ?></strong> — مدفوع: <strong><?= money($depositPaid) ?></strong></p>
            <div class="form-group mt-2">
              <label class="form-label">مبلغ الدفعة الإضافية</label>
              <input class="form-input num" type="number" name="amount" dir="ltr" style="text-align:left;" value="<?= (int) ($minDep - $depositPaid) ?>" min="1" required>
            </div>
            <div class="form-group">
              <label class="form-label">طريقة الدفع</label>
              <select class="form-select" name="method">
                <option value="Cash">نقداً</option><option value="Card">بطاقة (تجريبي)</option><option value="Wallet">محفظة (تجريبي)</option>
              </select>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">إلغاء</button>
            <button class="btn btn-primary" type="submit">تسجيل الدفع وتأكيد</button>
          </div>
        </form>
      </dialog>
      <?php endif; ?>

      <?php if ($canCancel): ?>
      <?php $preview = refund_preview($b); ?>
      <dialog id="cancel-<?= (int) $b['BookingID'] ?>" class="modal">
        <div class="modal-header"><span class="modal-title">إلغاء الحجز</span>
          <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="cancel">
          <input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
          <div class="modal-body">
            <p>هل أنت متأكد من إلغاء هذا الحجز؟</p>
            <div class="quote-box mt-2">
              <div class="quote-line"><span class="quote-label">الوقت المتبقي</span><span class="quote-value"><?= $preview['hoursLeft'] > 0 ? e(number_format($preview['hoursLeft'], 1)) . ' ساعة' : 'انتهى الوقت' ?></span></div>
              <div class="quote-line"><span class="quote-label">نسبة الاسترداد</span><span class="quote-value"><?= e($preview['percent'] * 100) ?>%</span></div>
              <div class="quote-line"><span class="quote-label">المبلغ المدفوع</span><span class="quote-value"><?= money($preview['paid']) ?></span></div>
              <div class="quote-total"><span>مبلغ الاسترداد</span><span class="text-success"><?= money($preview['refund']) ?></span></div>
            </div>
            <p class="small muted mt-2">سياسة الإلغاء: ≥48 ساعة = 100%، 24–48 ساعة = 50%، أقل من 24 ساعة = 0%.</p>
            <div class="form-group mt-2">
              <label class="form-label">سبب الإلغاء</label>
              <input class="form-input" name="reason" value="إلغاء من قبل العميل">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">تراجع</button>
            <button class="btn btn-danger" type="submit">تأكيد الإلغاء</button>
          </div>
        </form>
      </dialog>
      <?php endif; ?>

      <?php if ($canReview): ?>
      <dialog id="review-<?= (int) $b['BookingID'] ?>" class="modal">
        <div class="modal-header"><span class="modal-title">تقييم الجلسة</span>
          <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="review">
          <input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
          <input type="hidden" name="rating" id="review-rating-<?= (int) $b['BookingID'] ?>" value="0">
          <div class="modal-body">
            <div class="form-group">
              <label class="form-label">التقييم</label>
              <div class="star-rating">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                <span class="star" data-value="<?= $i ?>" onclick="document.getElementById('review-rating-<?= (int) $b['BookingID'] ?>').value='<?= $i ?>';this.parentElement.querySelectorAll('.star').forEach(function(s){s.classList.toggle('filled', Number(s.dataset.value) <= <?= $i ?>})})">★</span>
                <?php endfor; ?>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">تعليقك</label>
              <textarea class="form-textarea" name="comment" placeholder="شاركنا تجربتك..."></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">إلغاء</button>
            <button class="btn btn-primary" type="submit">إرسال التقييم</button>
          </div>
        </form>
      </dialog>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
