<?php
/** StudioHub — Photographer: my assigned sessions only (5.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/booking.php';
require_once __DIR__ . '/../../modules/delivery.php';

$user = require_role('photographer', 'admin');
$photo = current_photographer();
if (!$photo) { set_flash('error', 'لم يتم ربط هذا الحساب بملف مصور'); redirect(url('index.php')); }
$photoId = (int) $photo['PhotographerID'];

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $action = $_POST['action'] ?? '';
    $bookingId = (int) ($_POST['bookingId'] ?? 0);
    // verify ownership
    $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ? AND PhotographerID = ?', [$bookingId, $photoId]);
    if (!$b) { set_flash('error', 'هذه الجلسة غير مسندة إليك'); redirect(url('photographer/sessions.php')); }

    if ($action === 'notes') {
        save_session_notes($bookingId, (string) ($_POST['notes'] ?? ''), (int) $user['UserID']);
        set_flash('success', 'تم حفظ الملاحظات');
    } elseif ($action === 'gallery') {
        $url = trim((string) ($_POST['galleryUrl'] ?? ''));
        if (!preg_match('#^https?://#i', $url)) {
            set_flash('error', 'الرابط يجب أن يبدأ بـ http أو https');
        } else {
            $result = submit_gallery($bookingId, $url, (int) $user['UserID']);
            set_flash($result['ok'] ? 'success' : 'error',
                $result['ok'] ? ($result['status'] === 'Ready' ? 'تم إرسال المعرض — أصبح جاهزاً للعميل!' : 'تم تأكيد تسليم المعرض للعميل!') : $result['error']);
        }
    } elseif ($action === 'complete') {
        $result = complete_booking($bookingId, (int) $user['UserID']);
        set_flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'تم إكمال الجلسة. يمكن للعميل الآن تقييمها.' : $result['error']);
    }
    redirect(url('photographer/sessions.php'));
}

$sessions = db_all('SELECT * FROM BOOKING WHERE PhotographerID = ? ORDER BY SessionDate DESC, StartTime DESC', [$photoId]);

$pageTitle = 'جلساتي';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header">
      <h1 class="page-title">جلساتي — <?= e($photo['FullName']) ?></h1>
      <p class="page-subtitle">الجلسات المسندة إليك فقط</p>
    </div>
    <?php if (!$sessions): ?>
      <div class="card"><div class="empty-state"><div class="empty-icon">🎬</div><h3>لا جلسات مسندة</h3><p>ستظهر هنا الجلسات التي يحجزها العملاء معك</p></div></div>
    <?php endif; ?>
    <?php foreach ($sessions as $b): ?>
      <?php
      $client = db_one('SELECT * FROM CLIENT WHERE ClientID = ?', [$b['ClientID']]);
      $studio = db_one('SELECT * FROM STUDIO WHERE StudioID = ?', [$b['StudioID']]);
      $delivery = db_one('SELECT * FROM SESSION_DELIVERY WHERE BookingID = ?', [$b['BookingID']]);
      ?>
      <div class="card mb-2">
        <div class="flex-between">
          <div>
            <h3><?= e($client['FullName'] ?? '') ?> <span class="muted small">— <?= e($studio['StudioName'] ?? '') ?></span></h3>
            <p class="small mt-1">📅 <?= e(fmt_date($b['SessionDate'])) ?> &nbsp;🕐 <?= e(fmt_time($b['StartTime'])) ?> – <?= e(fmt_time($b['EndTime'])) ?></p>
            <p class="muted small" dir="ltr">📞 <?= e($client['Phone'] ?? '') ?></p>
          </div>
          <div><?= booking_status_badge($b['Status']) ?> <?= $delivery ? delivery_status_badge($delivery['DeliveryStatus']) : '' ?></div>
        </div>
        <div class="btn-group mt-2">
          <button class="btn btn-sm btn-outline" onclick="document.getElementById('s-<?= (int) $b['BookingID'] ?>').showModal()">تفاصيل الجلسة والتسليم</button>
          <?php if ($b['Status'] === 'CheckedIn'): ?>
          <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
            <button class="btn btn-sm btn-success" type="submit">✓ إكمال الجلسة</button></form>
          <?php endif; ?>
        </div>
      </div>

      <dialog id="s-<?= (int) $b['BookingID'] ?>" class="modal" style="max-width:800px;">
        <div class="modal-header"><span class="modal-title">جلسة <?= e(fmt_date($b['SessionDate'])) ?></span>
          <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
        <div class="modal-body">
          <div class="row">
            <div>
              <h4 class="text-gold">العميل والجلسة</h4>
              <div class="detail-list">
                <div class="detail-row"><span class="detail-label">العميل</span><span class="detail-value"><?= e($client['FullName'] ?? '') ?> (<?= e($client['Phone'] ?? '') ?>)</span></div>
                <div class="detail-row"><span class="detail-label">الاستوديو</span><span class="detail-value"><?= e($studio['StudioName'] ?? '') ?></span></div>
                <div class="detail-row"><span class="detail-label">الحضور</span><span class="detail-value"><?= $delivery && $delivery['CheckInTime'] ? e(fmt_datetime($delivery['CheckInTime'])) : 'لم يسجل' ?></span></div>
                <div class="detail-row"><span class="detail-label">حالة التسليم</span><span class="detail-value"><?= $delivery ? delivery_status_badge($delivery['DeliveryStatus']) : '—' ?></span></div>
              </div>
            </div>
            <div>
              <?php if ($delivery): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="notes">
                <input type="hidden" name="bookingId" value="<?= (int) $b['BookingID'] ?>">
                <div class="form-group">
                  <label class="form-label">ملاحظات الجلسة</label>
                  <textarea class="form-textarea" name="notes" placeholder="ملاحظاتك عن الجلسة..."><?= e($delivery['SessionNotes'] ?? '') ?></textarea>
                </div>
                <div class="form-group">
                  <label class="form-label">رابط معرض الصور</label>
                  <input class="form-input" name="galleryUrl" dir="ltr" style="text-align:left;" placeholder="https://..." value="<?= e($delivery['GalleryURL'] ?? '') ?>">
                  <div class="form-help">ارفع المعرض على أي خدمة استضافة والصق الرابط هنا.</div>
                </div>
                <div class="btn-group">
                  <button class="btn btn-outline btn-sm" name="action" value="notes" type="submit">حفظ الملاحظات</button>
                  <?php if (in_array($delivery['DeliveryStatus'], ['Editing', 'Ready'], true)): ?>
                  <button class="btn btn-primary btn-sm" name="action" value="gallery" type="submit">
                    <?= $delivery['DeliveryStatus'] === 'Editing' ? 'إرسال المعرض (يجعلها جاهزة)' : 'تأكيد التسليم للعميل' ?>
                  </button>
                  <?php endif; ?>
                </div>
              </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <div class="modal-footer"><button class="btn btn-outline" onclick="this.closest('dialog').close()">إغلاق</button></div>
      </dialog>
    <?php endforeach; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
