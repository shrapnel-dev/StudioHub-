<?php
/** StudioHub — Front Desk: search bookings by phone / QR ref / booking id */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/booking.php';
require_once __DIR__ . '/../../modules/payment.php';
require_once __DIR__ . '/../../modules/delivery.php';

$user = require_role('frontdesk', 'admin');

$results = null;
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    // by phone
    $clientIds = array_column(db_all('SELECT ClientID FROM CLIENT WHERE Phone LIKE ?', ['%' . $q . '%']), 'ClientID');
    $results = [];
    if ($clientIds) {
        $placeholders = implode(',', array_fill(0, count($clientIds), '?'));
        $results = db_all("SELECT * FROM BOOKING WHERE ClientID IN ($placeholders) ORDER BY SessionDate DESC", $clientIds);
    }
    // by QR ref or booking id
    $more = db_all(
        'SELECT * FROM BOOKING WHERE QRCodeRef LIKE ? OR BookingID = ?',
        ['%' . $q . '%', is_numeric($q) ? (int) $q : -1]
    );
    $existingIds = array_map('intval', array_column($results, 'BookingID'));
    foreach ($more as $b) {
        if (!in_array((int) $b['BookingID'], $existingIds, true)) $results[] = $b;
    }
}

$pageTitle = 'بحث الحجوزات';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container-narrow">
    <div class="page-header"><h1 class="page-title">🔍 بحث الحجوزات</h1></div>
    <div class="card">
      <form method="get">
        <div class="form-group">
          <label class="form-label">ابحث برقم الهاتف أو رمز QR أو رقم الحجز</label>
          <input class="form-input" name="q" dir="ltr" style="text-align:left;" value="<?= e($q) ?>" placeholder="7XXXXXXXX أو SH-XXXX أو رقم الحجز">
        </div>
        <button class="btn btn-primary btn-block" type="submit">بحث</button>
      </form>
      <?php if ($results !== null): ?>
        <div class="divider"></div>
        <?php if (!$results): ?>
          <div class="empty-state"><div class="empty-icon">🔍</div><h3>لا نتائج</h3><p>لم نجد حجوزات مطابقة</p></div>
        <?php endif; ?>
        <?php foreach ($results as $b): ?>
          <?php
          $client = db_one('SELECT * FROM CLIENT WHERE ClientID = ?', [$b['ClientID']]);
          $studio = db_one('SELECT * FROM STUDIO WHERE StudioID = ?', [$b['StudioID']]);
          ?>
          <div class="schedule-day">
            <div class="schedule-day-header">
              <div>
                <strong><?= e($client['FullName'] ?? '') ?></strong>
                <div class="muted small" dir="ltr"><?= e($client['Phone'] ?? '') ?></div>
                <div class="small"><?= e($studio['StudioName'] ?? '') ?> — <?= e(fmt_date($b['SessionDate'])) ?> <?= e(fmt_time($b['StartTime'])) ?></div>
                <div class="muted small" dir="ltr">#<?= (int) $b['BookingID'] ?> <?= $b['QRCodeRef'] ? '· ' . e($b['QRCodeRef']) : '' ?></div>
              </div>
              <div><?= booking_status_badge($b['Status']) ?></div>
            </div>
            <div class="btn-group">
              <button class="btn btn-sm btn-outline" onclick="document.getElementById('d-<?= (int) $b['BookingID'] ?>').showModal()">تفاصيل</button>
              <?php if ($b['Status'] === 'Confirmed' && $b['QRCodeRef']): ?>
              <form method="post" action="<?= e(url('frontdesk/today.php')) ?>" style="display:inline;">
                <?= csrf_field() ?><input type="hidden" name="action" value="checkin"><input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
                <button class="btn btn-sm btn-success" type="submit">✓ حضور</button>
              </form>
              <?php endif; ?>
            </div>
          </div>
          <dialog id="d-<?= (int) $b['BookingID'] ?>" class="modal">
            <?php $d = get_booking_details((int) $b['BookingID']); ?>
            <div class="modal-header"><span class="modal-title">حجز #<?= (int) $b['BookingID'] ?></span>
              <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
            <div class="modal-body">
              <div class="detail-list">
                <div class="detail-row"><span class="detail-label">العميل</span><span class="detail-value"><?= e($d['client']['FullName']) ?> (<?= e($d['client']['Phone']) ?>)</span></div>
                <div class="detail-row"><span class="detail-label">الاستوديو</span><span class="detail-value"><?= e($d['studio']['StudioName']) ?></span></div>
                <div class="detail-row"><span class="detail-label">الباقة</span><span class="detail-value"><?= e($d['package']['PackageName']) ?></span></div>
                <div class="detail-row"><span class="detail-label">المصور</span><span class="detail-value"><?= e($d['photographer']['FullName']) ?></span></div>
                <div class="detail-row"><span class="detail-label">الإجمالي</span><span class="detail-value"><?= money($b['TotalAmount']) ?></span></div>
                <div class="detail-row"><span class="detail-label">المدفوع</span><span class="detail-value"><?= money(total_paid((int) $b['BookingID'])) ?></span></div>
                <div class="detail-row"><span class="detail-label">الحالة</span><span class="detail-value"><?= booking_status_badge($b['Status']) ?></span></div>
              </div>
              <?php if ($b['QRCodeRef']): ?>
              <div class="text-center mt-2"><div class="qr-box"><canvas data-qr="<?= e('STUDIOHUB|' . $b['QRCodeRef'] . '|' . $b['BookingID']) ?>" data-size="120"></canvas></div>
                <div class="qr-ref" dir="ltr"><?= e($b['QRCodeRef']) ?></div></div>
              <?php endif; ?>
            </div>
            <div class="modal-footer"><button class="btn btn-outline" onclick="this.closest('dialog').close()">إغلاق</button></div>
          </dialog>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
