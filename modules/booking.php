<?php
/**
 * StudioHub — 3.0 Booking Management (DFD Level-1 process)
 * Inputs:  booking requests, catalogue data
 * Processes: availability search, conflict check, hold, confirm, cancel
 * Outputs: bookings, QR e-ticket refs, notifications
 * All writes run inside TRANSACTIONS with SELECT ... FOR UPDATE
 * so concurrent requests cannot double-book.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

const HOLD_MINUTES = 15;
const DEPOSIT_PERCENT = 0.30;

// ----------------------------------------------------------------
// Shared pricing — ONE function for all money calculations (rule 2)
// TotalAmount = Package.BasePrice
//             + Photographer.HourlyRate × Package.DurationHours
//             + Σ (Equipment.DailyRate × Quantity)
// ----------------------------------------------------------------
function compute_quote(int $packageId, int $photographerId, array $equipmentLines = []): array
{
    $pkg = db_one('SELECT * FROM PACKAGE WHERE PackageID = ?', [$packageId]);
    if (!$pkg) throw new RuntimeException('الباقة غير موجودة');
    $photo = db_one('SELECT * FROM PHOTOGRAPHER WHERE PhotographerID = ?', [$photographerId]);
    if (!$photo) throw new RuntimeException('المصور غير موجود');

    $lines = [];
    $lines[] = ['label' => 'الباقة: ' . $pkg['PackageName'] . ' (الأساسي)', 'amount' => (float) $pkg['BasePrice']];
    $photoFee = (float) $photo['HourlyRate'] * (float) $pkg['DurationHours'];
    $lines[] = [
        'label' => sprintf('أتعاب المصور: %s × %s ساعة', money_text($photo['HourlyRate']), $pkg['DurationHours']),
        'amount' => $photoFee,
    ];

    $equipmentTotal = 0.0;
    foreach ($equipmentLines as $line) {
        $eqId = (int) ($line['equipmentId'] ?? 0);
        $qty = max(0, (int) ($line['quantity'] ?? 0));
        if ($qty === 0) continue;
        $eq = db_one('SELECT * FROM EQUIPMENT WHERE EquipmentID = ?', [$eqId]);
        if (!$eq) continue;
        $fee = (float) $eq['DailyRate'] * $qty;
        $equipmentTotal += $fee;
        $lines[] = ['label' => $eq['ItemName'] . ' × ' . $qty, 'amount' => $fee];
    }

    $total = (float) $pkg['BasePrice'] + $photoFee + $equipmentTotal;
    return [
        'lines' => $lines,
        'basePrice' => (float) $pkg['BasePrice'],
        'photoFee' => $photoFee,
        'equipmentTotal' => $equipmentTotal,
        'total' => $total,
        'durationHours' => (float) $pkg['DurationHours'],
    ];
}

function min_deposit(float $total): float
{
    return (float) ceil($total * DEPOSIT_PERCENT);
}

// ----------------------------------------------------------------
// Conflict detection (rule 1) — must run INSIDE the transaction
// with FOR UPDATE on studio/photographer/equipment rows.
// Back-to-back sessions (end = next start) are allowed.
// ----------------------------------------------------------------
function find_conflicts(int $studioId, int $photographerId, string $date,
    string $startTime, string $endTime, ?int $excludeBookingId = null,
    array $equipmentLines = []): array
{
    $conflicts = [];
    $exclude = $excludeBookingId ?? -1;

    $active = db_all(
        "SELECT * FROM BOOKING
         WHERE SessionDate = ? AND Status IN ('Pending','Confirmed','CheckedIn')
         AND BookingID <> ?",
        [$date, $exclude]
    );

    foreach ($active as $b) {
        if ($b['Status'] === 'Pending' && $b['HoldExpiresAt']) {
            if (strtotime($b['HoldExpiresAt']) <= time()) continue; // expired hold, ignored
        }
        if (!time_overlaps($startTime, $endTime, $b['StartTime'], $b['EndTime'])) continue;

        if ((int) $b['StudioID'] === $studioId) {
            $conflicts[] = 'الاستوديو محجوز في هذا الوقت (حجز #' . $b['BookingID'] . ')';
        }
        if ((int) $b['PhotographerID'] === $photographerId) {
            $conflicts[] = 'المصور مرتبط بحجز آخر في هذا الوقت (حجز #' . $b['BookingID'] . ')';
        }
    }

    // Equipment quantity across overlapping bookings
    $requested = [];
    foreach ($equipmentLines as $l) {
        $id = (int) ($l['equipmentId'] ?? 0);
        $requested[$id] = ($requested[$id] ?? 0) + max(0, (int) ($l['quantity'] ?? 0));
    }
    foreach ($requested as $eqId => $qty) {
        if ($qty <= 0) continue;
        $eq = db_one('SELECT * FROM EQUIPMENT WHERE EquipmentID = ? FOR UPDATE', [$eqId]);
        if (!$eq) {
            $conflicts[] = 'معدة غير موجودة';
            continue;
        }
        $reserved = 0;
        foreach ($active as $b) {
            if ($b['Status'] === 'Pending' && $b['HoldExpiresAt'] && strtotime($b['HoldExpiresAt']) <= time()) continue;
            if (!time_overlaps($startTime, $endTime, $b['StartTime'], $b['EndTime'])) continue;
            $row = db_one(
                'SELECT COALESCE(SUM(Quantity),0) c FROM BOOKING_EQUIPMENT WHERE BookingID = ? AND EquipmentID = ?',
                [$b['BookingID'], $eqId]
            );
            $reserved += (int) ($row['c'] ?? 0);
        }
        if ($reserved + $qty > (int) $eq['TotalQty']) {
            $conflicts[] = sprintf('الكمية المطلوبة من "%s" تتجاوز المتوفر. المتاح: %d من %d',
                $eq['ItemName'], (int) $eq['TotalQty'] - $reserved, (int) $eq['TotalQty']);
        }
    }

    return $conflicts;
}

// ----------------------------------------------------------------
// Hold expiration (rule 3)
// ----------------------------------------------------------------
function expire_expired_holds(): int
{
    $expired = db_all(
        "SELECT * FROM BOOKING
         WHERE Status = 'Pending' AND HoldExpiresAt IS NOT NULL AND HoldExpiresAt <= NOW()"
    );
    $count = 0;
    foreach ($expired as $b) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            // lock the booking row
            db_one('SELECT BookingID FROM BOOKING WHERE BookingID = ? FOR UPDATE', [$b['BookingID']]);
            db_exec(
                "UPDATE BOOKING SET Status = 'Cancelled', CancelReason = 'انتهت مهلة الحجز', HoldExpiresAt = NULL
                 WHERE BookingID = ? AND Status = 'Pending'",
                [$b['BookingID']]
            );
            audit_log(null, 'HOLD_EXPIRED', 'BOOKING', (string) $b['BookingID']);
            notify_client((int) $b['ClientID'], (int) $b['BookingID'],
                'انتهت مهلة الحجز وتم تحرير الموعد. يمكنك إنشاء حجز جديد.');
            $pdo->commit();
            $count++;
        } catch (Throwable $e) {
            $pdo->rollBack();
        }
    }
    return $count;
}

// ----------------------------------------------------------------
// Create booking — Pending + 15-min hold (rule 3)
// Runs in a transaction; conflict check inside with FOR UPDATE.
// ----------------------------------------------------------------
function create_booking(array $input, int $createdBy): array
{
    $studioId = (int) $input['studioId'];
    $packageId = (int) $input['packageId'];
    $photographerId = (int) $input['photographerId'];
    $date = $input['sessionDate'];
    $startTime = $input['startTime'];
    $endTime = $input['endTime'];
    $equipmentLines = $input['equipmentLines'] ?? [];
    $clientId = (int) $input['clientId'];

    if (time_to_minutes($endTime) <= time_to_minutes($startTime)) {
        return ['ok' => false, 'error' => 'وقت النهاية يجب أن يكون بعد وقت البداية'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock studio & photographer rows to serialize concurrent bookings
        $studio = db_one('SELECT * FROM STUDIO WHERE StudioID = ? FOR UPDATE', [$studioId]);
        if (!$studio) throw new RuntimeException('الاستوديو غير موجود');
        if ($studio['Status'] !== 'Available') throw new RuntimeException('الاستوديو غير متاح حالياً (تحت الصيانة)');

        $photo = db_one('SELECT * FROM PHOTOGRAPHER WHERE PhotographerID = ? FOR UPDATE', [$photographerId]);
        if (!$photo) throw new RuntimeException('المصور غير موجود');

        // Photographer must have a schedule covering the time
        $schedules = db_all(
            'SELECT * FROM PHOTOGRAPHER_SCHEDULE
             WHERE PhotographerID = ? AND WorkDate = ? AND IsAvailable = 1',
            [$photographerId, $date]
        );
        $covered = false;
        foreach ($schedules as $s) {
            if (time_to_minutes($s['StartTime']) <= time_to_minutes($startTime)
                && time_to_minutes($s['EndTime']) >= time_to_minutes($endTime)) {
                $covered = true;
                break;
            }
        }
        if (!$covered) throw new RuntimeException('المصور غير متاح في هذا الوقت حسب جدوله');

        // Conflict check inside the transaction
        $conflicts = find_conflicts($studioId, $photographerId, $date, $startTime, $endTime, null, $equipmentLines);
        if ($conflicts) throw new RuntimeException($conflicts[0]);

        // Pricing
        $quote = compute_quote($packageId, $photographerId, $equipmentLines);

        $holdExpires = date('Y-m-d H:i:s', time() + HOLD_MINUTES * 60);
        $bookingId = db_insert(
            'INSERT INTO BOOKING
             (ClientID, StudioID, PackageID, PhotographerID, SessionDate, StartTime, EndTime,
              TotalAmount, Status, HoldExpiresAt, CreatedBy)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'Pending\', ?, ?)',
            [$clientId, $studioId, $packageId, $photographerId, $date, $startTime, $endTime,
             $quote['total'], $holdExpires, $createdBy]
        );

        foreach ($equipmentLines as $line) {
            $eqId = (int) ($line['equipmentId'] ?? 0);
            $qty = (int) ($line['quantity'] ?? 0);
            if ($qty <= 0) continue;
            $eq = db_one('SELECT * FROM EQUIPMENT WHERE EquipmentID = ?', [$eqId]);
            db_insert(
                'INSERT INTO BOOKING_EQUIPMENT (BookingID, EquipmentID, Quantity, RentalFee) VALUES (?, ?, ?, ?)',
                [$bookingId, $eqId, $qty, (float) $eq['DailyRate'] * $qty]
            );
        }

        // 1:1 session delivery placeholder
        db_insert(
            'INSERT INTO SESSION_DELIVERY (BookingID, DeliveryStatus) VALUES (?, \'Editing\')',
            [$bookingId]
        );

        audit_log($createdBy, 'BOOKING_CREATED', 'BOOKING', (string) $bookingId);
        notify_client($clientId, $bookingId,
            'تم حجز موعدك مؤقتاً. أكمل الدفع خلال 15 دقيقة لتأكيد الحجز. رقم الحجز: #' . $bookingId);

        $pdo->commit();
        return ['ok' => true, 'bookingId' => $bookingId, 'quote' => $quote];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

// ----------------------------------------------------------------
// Confirm booking (rule 4) — requires deposit >= 30%
// ----------------------------------------------------------------
function confirm_booking(int $bookingId, int $confirmedBy): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ? FOR UPDATE', [$bookingId]);
        if (!$b) throw new RuntimeException('الحجز غير موجود');
        if ($b['Status'] === 'Pending' && $b['HoldExpiresAt'] && strtotime($b['HoldExpiresAt']) <= time()) {
            throw new RuntimeException('انتهت مهلة الحجز. أنشئ حجزاً جديداً.');
        }
        if ($b['Status'] !== 'Pending') throw new RuntimeException('الحجز غير في حالة انتظار');

        $deposit = (float) (db_one(
            "SELECT COALESCE(SUM(Amount),0) c FROM PAYMENT WHERE BookingID = ? AND PaymentType = 'Deposit'",
            [$bookingId]
        )['c'] ?? 0);
        $required = min_deposit((float) $b['TotalAmount']);
        if ($deposit < $required) {
            throw new RuntimeException(sprintf(
                'الدفع المقدم أقل من 30%%. المطلوب %s والموجود %s',
                money_text($required), money_text($deposit)
            ));
        }

        // Final conflict re-check before confirming
        $conflicts = find_conflicts(
            (int) $b['StudioID'], (int) $b['PhotographerID'], $b['SessionDate'],
            $b['StartTime'], $b['EndTime'], $bookingId
        );
        if ($conflicts) throw new RuntimeException($conflicts[0]);

        $qrRef = 'SH-' . strtoupper(bin2hex(random_bytes(5)));
        db_exec(
            "UPDATE BOOKING SET Status = 'Confirmed', QRCodeRef = ?, HoldExpiresAt = NULL WHERE BookingID = ?",
            [$qrRef, $bookingId]
        );
        audit_log($confirmedBy, 'BOOKING_CONFIRMED', 'BOOKING', (string) $bookingId);
        notify_client((int) $b['ClientID'], $bookingId,
            'تم تأكيد حجزك! رمز الدخول: ' . $qrRef . '. نراك في موعدك.');

        $pdo->commit();
        return ['ok' => true, 'qrRef' => $qrRef];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

// ----------------------------------------------------------------
// Cancellation with refund policy (rule 6)
// >=48h = 100%, 24–48h = 50%, <24h = 0% of amounts actually paid
// ----------------------------------------------------------------
function refund_preview(array $booking): array
{
    $hoursLeft = hours_until($booking['SessionDate'], $booking['StartTime']);
    $percent = $hoursLeft >= 48 ? 1.0 : ($hoursLeft >= 24 ? 0.5 : 0.0);
    $paid = (float) (db_one(
        "SELECT COALESCE(SUM(CASE WHEN PaymentType = 'Refund' THEN -Amount ELSE Amount END),0) c
         FROM PAYMENT WHERE BookingID = ?",
        [$booking['BookingID']]
    )['c'] ?? 0);
    return [
        'hoursLeft' => $hoursLeft,
        'percent' => $percent,
        'paid' => $paid,
        'refund' => (float) round($paid * $percent),
    ];
}

function cancel_booking(int $bookingId, string $reason, int $by): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ? FOR UPDATE', [$bookingId]);
        if (!$b) throw new RuntimeException('الحجز غير موجود');
        if ($b['Status'] === 'Cancelled') throw new RuntimeException('الحجز ملغي مسبقاً');
        if ($b['Status'] === 'Completed') throw new RuntimeException('لا يمكن إلغاء حجز مكتمل');
        if ($b['Status'] === 'Pending' && $b['HoldExpiresAt'] && strtotime($b['HoldExpiresAt']) <= time()) {
            throw new RuntimeException('انتهت مهلة الحجز مسبقاً');
        }

        $preview = refund_preview($b);
        db_exec(
            "UPDATE BOOKING SET Status = 'Cancelled', CancelReason = ?, HoldExpiresAt = NULL WHERE BookingID = ?",
            [$reason !== '' ? $reason : 'إلغاء من قبل العميل', $bookingId]
        );

        $refundId = null;
        if ($preview['refund'] > 0) {
            $refundId = db_insert(
                'INSERT INTO PAYMENT (BookingID, PaymentType, Method, Amount, ReceiptNo, RecordedBy)
                 VALUES (?, \'Refund\', \'Cash\', ?, ?, ?)',
                [$bookingId, $preview['refund'], 'RFP-' . strtoupper(bin2hex(random_bytes(4))), $by]
            );
            notify_client((int) $b['ClientID'], $bookingId,
                'تم إلغاء حجزك وتم إصدار استرداد بمبلغ ' . money_text($preview['refund']) . '.');
        } else {
            notify_client((int) $b['ClientID'], $bookingId,
                'تم إلغاء حجزك. لا يوجد مبلغ مسترد حسب سياسة الإلغاء.');
        }
        audit_log($by, 'BOOKING_CANCELLED', 'BOOKING', (string) $bookingId);

        $pdo->commit();
        return ['ok' => true, 'refund' => $preview['refund'], 'refundPaymentId' => $refundId];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/** Full booking details for views */
function get_booking_details(int $bookingId): ?array
{
    $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$bookingId]);
    if (!$b) return null;
    return [
        'booking' => $b,
        'client' => db_one('SELECT * FROM CLIENT WHERE ClientID = ?', [$b['ClientID']]),
        'studio' => db_one('SELECT * FROM STUDIO WHERE StudioID = ?', [$b['StudioID']]),
        'package' => db_one('SELECT * FROM PACKAGE WHERE PackageID = ?', [$b['PackageID']]),
        'photographer' => db_one('SELECT * FROM PHOTOGRAPHER WHERE PhotographerID = ?', [$b['PhotographerID']]),
        'equipment' => db_all(
            'SELECT be.*, eq.ItemName, eq.DailyRate FROM BOOKING_EQUIPMENT be
             JOIN EQUIPMENT eq ON eq.EquipmentID = be.EquipmentID WHERE be.BookingID = ?',
            [$bookingId]
        ),
        'payments' => db_all('SELECT * FROM PAYMENT WHERE BookingID = ? ORDER BY PaidAt', [$bookingId]),
        'delivery' => db_one('SELECT * FROM SESSION_DELIVERY WHERE BookingID = ?', [$bookingId]),
        'review' => db_one('SELECT * FROM REVIEW WHERE BookingID = ?', [$bookingId]),
    ];
}
