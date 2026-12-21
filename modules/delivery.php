<?php
/**
 * StudioHub — 5.0 Session & Delivery (DFD process)
 * Inputs: QR check-in, session notes, gallery URL, reviews
 * Process: check-in (transaction), notes, gallery status flow, review rules
 * Outputs: check-in timestamps, delivery status, notifications
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/booking.php';

/** QR check-in (rule 7) — transaction */
function check_in_by_qr(string $qrRef, int $checkedBy): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $b = db_one('SELECT * FROM BOOKING WHERE QRCodeRef = ? FOR UPDATE', [trim($qrRef)]);
        if (!$b) throw new RuntimeException('لم يتم العثور على حجز بهذا الرمز');
        if ($b['Status'] !== 'Confirmed') {
            throw new RuntimeException('الحجز ليس في حالة مؤكد (الحالة الحالية: ' . $b['Status'] . ')');
        }
        db_exec("UPDATE BOOKING SET Status = 'CheckedIn' WHERE BookingID = ?", [$b['BookingID']]);
        db_exec('UPDATE SESSION_DELIVERY SET CheckInTime = NOW() WHERE BookingID = ?', [$b['BookingID']]);
        audit_log($checkedBy, 'CHECK_IN', 'BOOKING', (string) $b['BookingID']);
        notify_client((int) $b['ClientID'], (int) $b['BookingID'], 'تم تسجيل حضورك. نتمنى لك جلسة موفقة!');
        $pdo->commit();
        return ['ok' => true, 'bookingId' => (int) $b['BookingID']];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function complete_booking(int $bookingId, int $by): array
{
    $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$bookingId]);
    if (!$b) return ['ok' => false, 'error' => 'الحجز غير موجود'];
    if ($b['Status'] !== 'CheckedIn') return ['ok' => false, 'error' => 'يجب تسجيل الحضور أولاً'];
    db_exec("UPDATE BOOKING SET Status = 'Completed' WHERE BookingID = ?", [$bookingId]);
    audit_log($by, 'BOOKING_COMPLETED', 'BOOKING', (string) $bookingId);
    return ['ok' => true];
}

function save_session_notes(int $bookingId, string $notes, int $by): void
{
    db_exec('UPDATE SESSION_DELIVERY SET SessionNotes = ? WHERE BookingID = ?', [$notes, $bookingId]);
    audit_log($by, 'SESSION_NOTES_SAVED', 'SESSION_DELIVERY', (string) $bookingId);
}

/** Gallery flow: Editing -> Ready -> Delivered (rule 8) */
function submit_gallery(int $bookingId, string $galleryUrl, int $by): array
{
    $d = db_one('SELECT * FROM SESSION_DELIVERY WHERE BookingID = ?', [$bookingId]);
    if (!$d) return ['ok' => false, 'error' => 'تسليم الجلسة غير موجود'];
    $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$bookingId]);

    $newStatus = match ($d['DeliveryStatus']) {
        'Editing' => 'Ready',
        'Ready' => 'Delivered',
        default => null,
    };
    if ($newStatus === null) return ['ok' => false, 'error' => 'تم تسليم المعرض مسبقاً'];

    db_exec('UPDATE SESSION_DELIVERY SET GalleryURL = ?, DeliveryStatus = ? WHERE BookingID = ?',
        [$galleryUrl, $newStatus, $bookingId]);
    audit_log($by, 'GALLERY_SUBMITTED', 'SESSION_DELIVERY', (string) $bookingId);
    if ($newStatus === 'Ready') {
        notify_client((int) $b['ClientID'], $bookingId, 'معرض صور جلستك أصبح جاهزاً! يمكنك مشاهدته من حسابك.');
    }
    return ['ok' => true, 'status' => $newStatus];
}

/** One review per completed booking (rule 9) */
function add_review(int $bookingId, int $clientId, int $rating, string $comment): array
{
    $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$bookingId]);
    if (!$b) return ['ok' => false, 'error' => 'الحجز غير موجود'];
    if ($b['Status'] !== 'Completed') return ['ok' => false, 'error' => 'يمكن التقييم بعد إكمال الحجز فقط'];
    if ((int) $b['ClientID'] !== $clientId) return ['ok' => false, 'error' => 'غير مصرح'];
    if ($rating < 1 || $rating > 5) return ['ok' => false, 'error' => 'التقييم يجب أن يكون بين 1 و5'];
    if (db_one('SELECT ReviewID FROM REVIEW WHERE BookingID = ?', [$bookingId])) {
        return ['ok' => false, 'error' => 'تم تقييم هذا الحجز مسبقاً'];
    }
    $id = db_insert(
        'INSERT INTO REVIEW (BookingID, ClientID, Rating, Comment) VALUES (?, ?, ?, ?)',
        [$bookingId, $clientId, $rating, $comment !== '' ? $comment : null]
    );
    audit_log($clientId, 'REVIEW_ADDED', 'REVIEW', (string) $id);
    return ['ok' => true, 'reviewId' => $id];
}
