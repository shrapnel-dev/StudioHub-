<?php
/**
 * StudioHub — 7.0 Reports & Audit (DFD process)
 * Inputs: stored bookings/payments/catalogue data
 * Process: aggregate queries with date-range filter
 * Outputs: management information reports for decision-making.
 * All numbers computed from real data — no hard-coded values.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

function report_bookings_by_status(string $from, string $to): array
{
    return db_all(
        "SELECT Status, COUNT(*) c FROM BOOKING
         WHERE SessionDate BETWEEN ? AND ? GROUP BY Status",
        [$from, $to]
    );
}

function report_revenue(string $from, string $to): array
{
    // Payments joined to bookings by session date range
    $rows = db_all(
        'SELECT p.PaymentType, COALESCE(SUM(p.Amount),0) total
         FROM PAYMENT p JOIN BOOKING b ON b.BookingID = p.BookingID
         WHERE b.SessionDate BETWEEN ? AND ?
         GROUP BY p.PaymentType',
        [$from, $to]
    );
    $out = ['Deposit' => 0.0, 'Balance' => 0.0, 'Refund' => 0.0];
    foreach ($rows as $r) $out[$r['PaymentType']] = (float) $r['total'];
    $out['net'] = $out['Deposit'] + $out['Balance'] - $out['Refund'];
    return $out;
}

function report_studio_utilization(string $from, string $to): array
{
    $days = max(1, (int) ((strtotime($to) - strtotime($from)) / 86400) + 1);
    $studios = db_all('SELECT * FROM STUDIO');
    $out = [];
    foreach ($studios as $s) {
        $row = db_one(
            "SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(EndTime, StartTime))/3600),0) hours
             FROM BOOKING WHERE StudioID = ? AND SessionDate BETWEEN ? AND ?
             AND Status <> 'Cancelled'",
            [$s['StudioID'], $from, $to]
        );
        $hours = (float) ($row['hours'] ?? 0);
        $out[] = [
            'studio' => $s,
            'hours' => $hours,
            // assumed 10 bookable hours/day
            'pct' => min(100, (int) round($hours / ($days * 10) * 100)),
        ];
    }
    return $out;
}

function report_equipment_usage(string $from, string $to): array
{
    return db_all(
        'SELECT eq.EquipmentID, eq.ItemName,
                COALESCE(SUM(be.Quantity),0) qty,
                COALESCE(SUM(be.RentalFee),0) revenue
         FROM EQUIPMENT eq
         LEFT JOIN BOOKING_EQUIPMENT be ON be.EquipmentID = eq.EquipmentID
         LEFT JOIN BOOKING b ON b.BookingID = be.BookingID
           AND b.SessionDate BETWEEN ? AND ?
         GROUP BY eq.EquipmentID, eq.ItemName
         HAVING qty > 0
         ORDER BY revenue DESC',
        [$from, $to]
    );
}

function report_photographer_workload(string $from, string $to): array
{
    return db_all(
        "SELECT ph.PhotographerID, ph.FullName,
                COUNT(b.BookingID) sessions,
                COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(b.EndTime, b.StartTime))/3600),0) hours
         FROM PHOTOGRAPHER ph
         LEFT JOIN BOOKING b ON b.PhotographerID = ph.PhotographerID
           AND b.SessionDate BETWEEN ? AND ? AND b.Status <> 'Cancelled'
         GROUP BY ph.PhotographerID, ph.FullName
         HAVING sessions > 0
         ORDER BY hours DESC",
        [$from, $to]
    );
}

function report_cancellation_rate(string $from, string $to): array
{
    $row = db_one(
        "SELECT COUNT(*) total,
                SUM(Status = 'Cancelled') cancelled
         FROM BOOKING WHERE SessionDate BETWEEN ? AND ?",
        [$from, $to]
    );
    $total = (int) ($row['total'] ?? 0);
    $cancelled = (int) ($row['cancelled'] ?? 0);
    return [
        'total' => $total,
        'cancelled' => $cancelled,
        'rate' => $total > 0 ? round($cancelled / $total * 100, 1) : 0,
    ];
}

function audit_log_recent(int $limit = 200): array
{
    return db_all(
        'SELECT a.*, u.FullName, u.Username FROM AUDIT_LOG a
         LEFT JOIN USER_ACCOUNT u ON u.UserID = a.UserID
         ORDER BY a.CreatedAt DESC LIMIT ' . $limit
    );
}
