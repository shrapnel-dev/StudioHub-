<?php
/**
 * StudioHub — Client: 4-step booking flow (3.0 Booking Management)
 * Step 1: studio+package+photographer+date/time
 * Step 2: equipment quantities
 * Step 3: itemized quote + deposit -> create booking (transaction) + payment + confirm
 * Step 4: confirmation with scannable QR e-ticket
 */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/booking.php';
require_once __DIR__ . '/../../modules/payment.php';

$user = require_role('client', 'admin');
$client = current_client();
if (!$client) { set_flash('error', 'بيانات العميل غير موجودة'); redirect(url('index.php')); }

if (!isset($_SESSION['booking_flow'])) {
    $_SESSION['booking_flow'] = ['step' => 1, 'equipment' => []];
}
$flow = &$_SESSION['booking_flow'];

$error = null;

// ---- Step transitions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $action = $_POST['action'] ?? '';

    if ($action === 'step1') {
        $flow['studioId'] = (int) ($_POST['studioId'] ?? 0);
        $flow['packageId'] = (int) ($_POST['packageId'] ?? 0);
        $flow['photographerId'] = (int) ($_POST['photographerId'] ?? 0);
        $flow['sessionDate'] = (string) ($_POST['sessionDate'] ?? '');
        $flow['startTime'] = (string) ($_POST['startTime'] ?? '');
        $flow['endTime'] = (string) ($_POST['endTime'] ?? '');
        if (!$flow['studioId'] || !$flow['packageId'] || !$flow['photographerId']
            || !$flow['sessionDate'] || !$flow['startTime'] || !$flow['endTime']) {
            $error = 'يرجى إكمال جميع حقول الخطوة الأولى';
        } elseif (time_to_minutes($flow['endTime']) <= time_to_minutes($flow['startTime'])) {
            $error = 'وقت النهاية يجب أن يكون بعد وقت البداية';
        } else {
            $conflicts = find_conflicts($flow['studioId'], $flow['photographerId'],
                $flow['sessionDate'], $flow['startTime'], $flow['endTime']);
            if ($conflicts) $error = $conflicts[0];
            else $flow['step'] = 2;
        }
    } elseif ($action === 'step2') {
        $flow['equipment'] = [];
        foreach ($_POST['qty'] ?? [] as $eqId => $qty) {
            $qty = (int) $qty;
            if ($qty > 0) $flow['equipment'][(int) $eqId] = $qty;
        }
        $flow['step'] = 3;
    } elseif ($action === 'back') {
        $flow['step'] = max(1, $flow['step'] - 1);
    } elseif ($action === 'submit') {
        // Step 3 -> create booking + deposit + confirm
        $deposit = (float) ($_POST['deposit'] ?? 0);
        $method = (string) ($_POST['method'] ?? 'Cash');

        $equipmentLines = [];
        foreach ($flow['equipment'] as $eqId => $qty) {
            $equipmentLines[] = ['equipmentId' => $eqId, 'quantity' => $qty];
        }

        $result = create_booking([
            'clientId' => (int) $client['ClientID'],
            'studioId' => $flow['studioId'],
            'packageId' => $flow['packageId'],
            'photographerId' => $flow['photographerId'],
            'sessionDate' => $flow['sessionDate'],
            'startTime' => $flow['startTime'],
            'endTime' => $flow['endTime'],
            'equipmentLines' => $equipmentLines,
        ], (int) $user['UserID']);

        if (!$result['ok']) {
            $error = $result['error'];
        } else {
            $bookingId = $result['bookingId'];
            $required = min_deposit((float) $result['quote']['total']);
            if ($deposit < $required) {
                set_flash('error', 'الدفعة المقدمة أقل من 30% المطلوبة (' . money_text($required) . '). الحجز معلق — أكمل الدفع من صفحة حجوزاتي قبل انتهاء المهلة.');
                unset($_SESSION['booking_flow']);
                redirect(url('client/bookings.php'));
            }
            record_payment($bookingId, 'Deposit', $method, $deposit, (int) $user['UserID']);
            $conf = confirm_booking($bookingId, (int) $user['UserID']);
            if (!$conf['ok']) {
                $error = $conf['error'];
            } else {
                $_SESSION['booking_flow']['confirmed'] = $bookingId;
                $_SESSION['booking_flow']['step'] = 4;
                set_flash('success', 'تم تأكيد حجزك بنجاح! 🎉');
            }
        }
    } elseif ($action === 'restart') {
        unset($_SESSION['booking_flow']);
        redirect(url('client/book.php'));
    }
}

$step = $flow['step'] ?? 1;
$studios = db_all("SELECT * FROM STUDIO WHERE Status = 'Available'");
$packages = db_all('SELECT * FROM PACKAGE WHERE IsActive = 1');
$photographers = db_all("SELECT * FROM PHOTOGRAPHER WHERE Status = 'Active'");
$equipment = db_all('SELECT * FROM EQUIPMENT ORDER BY Category, EquipmentID');

$pageTitle = 'حجز جلسة جديدة';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container-narrow">
    <div class="page-header"><h1 class="page-title">حجز جلسة جديدة</h1></div>

    <div class="steps">
      <?php
      $labels = [1 => 'اختيار الجلسة', 2 => 'المعدات', 3 => 'الفاتورة والدفع', 4 => 'التأكيد'];
      for ($i = 1; $i <= 4; $i++):
        $cls = $step === $i ? 'active' : ($step > $i ? 'done' : '');
      ?>
      <div class="step <?= $cls ?>">
        <div class="step-circle"><?= $step > $i ? '✓' : $i ?></div>
        <div class="step-label"><?= e($labels[$i]) ?></div>
      </div>
      <?php endfor; ?>
    </div>

    <?php if ($error): ?><div class="form-error mb-2" style="padding:12px;background:var(--danger-light);border-radius:var(--radius-sm);">⚠ <?= e($error) ?></div><?php endif; ?>

    <div class="card">
    <?php if ($step === 1): ?>
      <h3 class="mb-2">الخطوة 1: اختر تفاصيل الجلسة</h3>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="step1">
        <div class="form-group">
          <label class="form-label">الاستوديو <span class="req">*</span></label>
          <select class="form-select" name="studioId" required>
            <option value="">— اختر الاستوديو —</option>
            <?php foreach ($studios as $s): ?>
            <option value="<?= (int) $s['StudioID'] ?>" <?= ($flow['studioId'] ?? 0) == $s['StudioID'] ? 'selected' : '' ?>>
              <?= e($s['StudioName']) ?> (<?= e(studio_category_label($s['Category'])) ?>) — <?= money_text($s['HourlyRate']) ?>/ساعة
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">الباقة <span class="req">*</span></label>
          <select class="form-select" name="packageId" required>
            <option value="">— اختر الباقة —</option>
            <?php foreach ($packages as $p): ?>
            <option value="<?= (int) $p['PackageID'] ?>" <?= ($flow['packageId'] ?? 0) == $p['PackageID'] ? 'selected' : '' ?>>
              <?= e($p['PackageName']) ?> — <?= e($p['DurationHours']) ?> ساعة / <?= e($p['EditedPhotosCount']) ?> صورة — <?= money_text($p['BasePrice']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">المصور <span class="req">*</span></label>
          <select class="form-select" name="photographerId" required>
            <option value="">— اختر المصور —</option>
            <?php foreach ($photographers as $ph): ?>
            <option value="<?= (int) $ph['PhotographerID'] ?>" <?= ($flow['photographerId'] ?? 0) == $ph['PhotographerID'] ? 'selected' : '' ?>>
              <?= e($ph['FullName']) ?> — <?= money_text($ph['HourlyRate']) ?>/ساعة
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">التاريخ <span class="req">*</span></label>
            <input class="form-input" type="date" name="sessionDate" min="<?= e(today_str()) ?>" value="<?= e($flow['sessionDate'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">وقت البداية <span class="req">*</span></label>
            <input class="form-input" type="time" name="startTime" value="<?= e($flow['startTime'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">وقت النهاية <span class="req">*</span></label>
            <input class="form-input" type="time" name="endTime" value="<?= e($flow['endTime'] ?? '') ?>" required>
          </div>
        </div>
        <button class="btn btn-primary" type="submit">التالي: المعدات ←</button>
      </form>

    <?php elseif ($step === 2): ?>
      <h3 class="mb-2">الخطوة 2: أضف المعدات (اختياري)</h3>
      <p class="muted small mb-2">يمكنك تخطي هذه الخطوة إذا لم تحتج معدات إضافية.</p>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="step2">
        <?php $lastCat = null; foreach ($equipment as $eq): ?>
          <?php if ($eq['Category'] !== $lastCat): $lastCat = $eq['Category']; ?>
            <h4 class="mt-2 mb-1 text-gold"><?= e(equipment_category_label($eq['Category'])) ?></h4>
          <?php endif; ?>
          <div class="flex-between" style="padding:8px 0;border-bottom:1px solid var(--border);">
            <div>
              <strong><?= e($eq['ItemName']) ?></strong>
              <div class="muted small">المتوفر: <?= e($eq['TotalQty']) ?> — <?= money_text($eq['DailyRate']) ?>/يوم</div>
            </div>
            <input class="form-input num" type="number" name="qty[<?= (int) $eq['EquipmentID'] ?>]"
              dir="ltr" style="text-align:center;width:80px;" min="0" max="<?= (int) $eq['TotalQty'] ?>"
              value="<?= (int) ($flow['equipment'][$eq['EquipmentID']] ?? 0) ?>">
          </div>
        <?php endforeach; ?>
        <div class="btn-group mt-3">
          <button class="btn btn-outline" name="action" value="back" formnovalidate>→ رجوع</button>
          <button class="btn btn-primary" type="submit">التالي: الفاتورة ←</button>
        </div>
      </form>

    <?php elseif ($step === 3): ?>
      <?php
      $equipmentLines = [];
      foreach ($flow['equipment'] as $eqId => $qty) $equipmentLines[] = ['equipmentId' => $eqId, 'quantity' => $qty];
      $quote = compute_quote($flow['packageId'], $flow['photographerId'], $equipmentLines);
      $minDep = min_deposit($quote['total']);
      ?>
      <h3 class="mb-2">الخطوة 3: ملخص الفاتورة</h3>
      <div class="quote-box mb-3">
        <?php foreach ($quote['lines'] as $line): ?>
        <div class="quote-line">
          <span class="quote-label"><?= e($line['label']) ?></span>
          <span class="quote-value"><?= money($line['amount']) ?></span>
        </div>
        <?php endforeach; ?>
        <div class="quote-total"><span>الإجمالي</span><span><?= money($quote['total']) ?></span></div>
      </div>
      <div class="card card-gold mb-3">
        <h3>💳 الدفع المقدم (30%)</h3>
        <p>للتأكيد يجب دفع دفعة مقدمة لا تقل عن <strong><?= money($minDep) ?></strong>.</p>
        <p class="small">ملاحظة: الدفع داخل النظام تجريبي (دفع تجريبي داخل النظام) — لا بوابة دفع خارجية متصلة.</p>
      </div>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="submit">
        <div class="form-group">
          <label class="form-label">مبلغ الدفعة المقدمة</label>
          <input class="form-input num" type="number" name="deposit" dir="ltr" style="text-align:left;" min="<?= (int) $minDep ?>" value="<?= (int) $minDep ?>" required>
          <div class="form-help">الحد الأدنى: <?= money_text($minDep) ?></div>
        </div>
        <div class="form-group">
          <label class="form-label">طريقة الدفع</label>
          <select class="form-select" name="method">
            <option value="Cash">نقداً (في الاستقبال)</option>
            <option value="Card">بطاقة — دفع تجريبي داخل النظام</option>
            <option value="Wallet">محفظة — دفع تجريبي داخل النظام</option>
          </select>
        </div>
        <div class="btn-group mt-2">
          <button class="btn btn-outline" name="action" value="back" formnovalidate>→ رجوع</button>
          <button class="btn btn-primary" type="submit">تأكيد الحجز والدفع ←</button>
        </div>
      </form>

    <?php else: ?>
      <?php
      $bookingId = $flow['confirmed'] ?? null;
      $d = $bookingId ? get_booking_details($bookingId) : null;
      if (!$d): ?>
        <div class="empty-state"><h3>لا يوجد حجز مؤكد في هذه الجلسة</h3>
        <a class="btn btn-primary mt-2" href="<?= e(url('client/book.php')) ?>" onclick="event.preventDefault();this.closest('form')?.submit()">حجز جديد</a></div>
      <?php else:
        $b = $d['booking'];
        $qrText = 'STUDIOHUB|' . $b['QRCodeRef'] . '|' . $b['BookingID'];
      ?>
      <div class="text-center">
        <div style="font-size:3rem;">✅</div>
        <h2 class="text-success mt-1">تم تأكيد حجزك!</h2>
        <p class="muted">احتفظ بتذكرة الدخول الإلكترونية أدناه</p>
      </div>
      <div class="card card-gold mt-3 text-center">
        <h3 class="text-gold">تذكرة الدخول الإلكترونية</h3>
        <div class="qr-box mt-2">
          <canvas data-qr="<?= e($qrText) ?>" data-size="180" width="180" height="180"></canvas>
        </div>
        <div class="qr-ref" dir="ltr"><?= e($b['QRCodeRef']) ?></div>
        <div class="detail-list mt-3" style="text-align:right;">
          <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">الاستوديو</span><span class="detail-value"><?= e($d['studio']['StudioName']) ?></span></div>
          <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">التاريخ</span><span class="detail-value"><?= e(fmt_date($b['SessionDate'])) ?> — <?= e(fmt_time($b['StartTime'])) ?></span></div>
          <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">المصور</span><span class="detail-value"><?= e($d['photographer']['FullName']) ?></span></div>
          <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">الإجمالي</span><span class="detail-value"><?= money($b['TotalAmount']) ?></span></div>
          <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">الحالة</span><span class="detail-value"><?= booking_status_badge($b['Status']) ?></span></div>
        </div>
      </div>
      <div class="btn-group mt-3" style="justify-content:center;">
        <a class="btn btn-primary" href="<?= e(url('client/bookings.php')) ?>">حجوزاتي</a>
        <button class="btn btn-outline" onclick="window.print()">🖨 طباعة</button>
        <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="restart"><button class="btn btn-outline" type="submit">حجز آخر</button></form>
      </div>
      <?php endif; ?>
    <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
