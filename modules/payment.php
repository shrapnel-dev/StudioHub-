<?php
/**
 * StudioHub — 4.0 Payments & Refunds (DFD process)
 * Inputs: payment requests (deposit/balance/refund)
 * Process: record PAYMENT rows with receipt numbers, inside transactions
 * Outputs: receipts, updated balances
 * NOTE: Card/Wallet are labelled "دفع تجريبي داخل النظام" — no external gateway.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/booking.php';

function record_payment(int $bookingId, string $type, string $method, float $amount, int $recordedBy): array
{
    if ($amount <= 0) return ['ok' => false, 'error' => 'المبلغ يجب أن يكون أكبر من صفر'];
    if (!in_array($type, ['Deposit', 'Balance', 'Refund'], true)) {
        return ['ok' => false, 'error' => 'نوع الدفع غير صالح'];
    }
    if (!in_array($method, ['Card', 'Wallet', 'Cash'], true)) {
        return ['ok' => false, 'error' => 'طريقة الدفع غير صالحة'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $b = db_one('SELECT * FROM BOOKING WHERE BookingID = ? FOR UPDATE', [$bookingId]);
        if (!$b) throw new RuntimeException('الحجز غير موجود');

        $receiptNo = 'RCP-' . strtoupper(bin2hex(random_bytes(4)));
        $paymentId = db_insert(
            'INSERT INTO PAYMENT (BookingID, PaymentType, Method, Amount, ReceiptNo, RecordedBy)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$bookingId, $type, $method, $amount, $receiptNo, $recordedBy]
        );
        audit_log($recordedBy, 'PAYMENT_RECORDED', 'PAYMENT', (string) $paymentId);
        $pdo->commit();
        return ['ok' => true, 'paymentId' => $paymentId, 'receiptNo' => $receiptNo];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function total_paid(int $bookingId): float
{
    $row = db_one(
        "SELECT COALESCE(SUM(CASE WHEN PaymentType = 'Refund' THEN -Amount ELSE Amount END),0) c
         FROM PAYMENT WHERE BookingID = ?",
        [$bookingId]
    );
    return (float) ($row['c'] ?? 0);
}

function paid_of_type(int $bookingId, string $type): float
{
    $row = db_one(
        'SELECT COALESCE(SUM(Amount),0) c FROM PAYMENT WHERE BookingID = ? AND PaymentType = ?',
        [$bookingId, $type]
    );
    return (float) ($row['c'] ?? 0);
}
