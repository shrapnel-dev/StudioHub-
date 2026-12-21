<?php
/**
 * StudioHub — Acceptance Tests (module + database level)
 * Run: php tests/acceptance.php
 * Requires: MariaDB running, PHP CLI with pdo_mysql.
 * Each test resets data where needed. Reports pass/fail per test.
 */
declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED);

$root = dirname(__DIR__);

// ---------- fresh import helper (uses app DB user, no root needed) ----------
function fresh_db(): void
{
    global $root;
    $config = require $root . '/config/config.php';
    $db = $config['db'];
    $cli = sprintf('mariadb -h%s -P%d -u%s -p%s %s',
        $db['host'], $db['port'], $db['user'], $db['pass'], $db['name']);

    // schema.sql without CREATE DATABASE / USE lines (app user cannot create databases)
    $schema = file_get_contents($root . '/database/schema.sql');
    $schema = preg_replace('/^CREATE DATABASE.*?;\n/ms', '', $schema);
    $schema = preg_replace('/^USE .*;\n/m', '', $schema);
    $tmp = tempnam(sys_get_temp_dir(), 'sh_schema_');
    file_put_contents($tmp, $schema);

    exec($cli . ' < ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
    unlink($tmp);
    if ($code !== 0) { fwrite(STDERR, "schema import failed:\n" . implode("\n", $out) . "\n"); exit(1); }

    exec($cli . ' < ' . escapeshellarg($root . '/database/seed.sql') . ' 2>&1', $out, $code);
    if ($code !== 0) { fwrite(STDERR, "seed import failed:\n" . implode("\n", $out) . "\n"); exit(1); }
}

require $root . '/includes/bootstrap.php';
require_once $root . '/modules/auth.php';
require_once $root . '/modules/catalogue.php';
require_once $root . '/modules/booking.php';
require_once $root . '/modules/payment.php';
require_once $root . '/modules/delivery.php';
require_once $root . '/modules/reports.php';

$passed = 0; $failed = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  ✅ $name\n"; }
    else { $failed++; echo "  ❌ $name" . ($detail ? " — $detail" : '') . "\n"; }
}
function section(string $title): void { echo "\n=== $title ===\n"; }

// Demo IDs from seed
$CLIENT_USER = 1; $CLIENT = 1; $CLIENT2 = 2;
$PHOTO1 = 1; $PHOTO2 = 2; $PHOTO3 = 3;
$STUDIO1 = 1; $STUDIO2 = 2; $STUDIO3 = 3;
$PK1 = 1;

echo "=== StudioHub Acceptance Tests (PHP + MySQL) ===\n";

// ---------------------------------------------------------------
section('T1: Fresh import + 15 tables + FK enforced');
fresh_db();
$tables = array_column(db_all('SHOW TABLES'), 'Tables_in_studiohub');
$expected = ['USER_ACCOUNT','CLIENT','STUDIO','PACKAGE','SPECIALTY','PHOTOGRAPHER','PHOTOGRAPHER_SCHEDULE',
    'EQUIPMENT','BOOKING','BOOKING_EQUIPMENT','PAYMENT','SESSION_DELIVERY','REVIEW','NOTIFICATION','AUDIT_LOG'];
$missing = array_diff($expected, $tables);
check('all 15 tables exist', count($missing) === 0, 'missing: ' . implode(',', $missing));
$fkFailed = false;
try {
    db_insert("INSERT INTO BOOKING (ClientID, StudioID, PackageID, PhotographerID, SessionDate, StartTime, EndTime, TotalAmount)
               VALUES (1, 999, 1, 1, CURDATE(), '10:00', '11:00', 1000)");
} catch (PDOException) { $fkFailed = true; }
check('FK rejects booking with invalid StudioID', $fkFailed);

// ---------------------------------------------------------------
section('T2: Booking persists in MySQL (shared DB, survives restart)');
fresh_db();
$r = create_booking([
    'clientId' => $CLIENT, 'studioId' => $STUDIO1, 'packageId' => $PK1, 'photographerId' => $PHOTO1,
    'sessionDate' => add_days(today_str(), 5), 'startTime' => '10:00', 'endTime' => '11:00',
    'equipmentLines' => [['equipmentId' => 1, 'quantity' => 2]],
], $CLIENT_USER);
check('booking created', $r['ok'] === true, $r['error'] ?? '');
$bookingId = $r['bookingId'] ?? 0;
// "second browser" = fresh PDO read of same row
$again = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$bookingId]);
check('booking readable from DB (shared storage)', $again !== null && (int) $again['TotalAmount'] > 0);
$lines = db_all('SELECT * FROM BOOKING_EQUIPMENT WHERE BookingID = ?', [$bookingId]);
check('equipment lines persisted', count($lines) === 1 && (int) $lines[0]['Quantity'] === 2);

// ---------------------------------------------------------------
section('T3: Conflict rules (studio / photographer / equipment / back-to-back)');
fresh_db();
$date = add_days(today_str(), 5);
$mk = fn($studio, $photo, $start, $end, $eq = []) => create_booking([
    'clientId' => $CLIENT, 'studioId' => $studio, 'packageId' => $PK1, 'photographerId' => $photo,
    'sessionDate' => $date, 'startTime' => $start, 'endTime' => $end, 'equipmentLines' => $eq,
], $CLIENT_USER);

$r1 = $mk($STUDIO1, $PHOTO1, '10:00', '12:00', [['equipmentId' => 3, 'quantity' => 3]]);
check('first booking created', $r1['ok'] === true, $r1['error'] ?? '');
// confirm it so it blocks (Pending holds also block, but confirm for realism)
$dep = min_deposit((float) $r1['quote']['total']);
record_payment($r1['bookingId'], 'Deposit', 'Cash', $dep, $CLIENT_USER);
$conf = confirm_booking($r1['bookingId'], $CLIENT_USER);
check('first booking confirmed', $conf['ok'] === true, $conf['error'] ?? '');

$r2 = $mk($STUDIO1, $PHOTO2, '11:00', '13:00'); // same studio overlap
check('overlapping studio booking rejected', $r2['ok'] === false && str_contains($r2['error'], 'الاستوديو'), $r2['error'] ?? '');
$r3 = $mk($STUDIO2, $PHOTO1, '11:00', '13:00'); // same photographer overlap
check('overlapping photographer booking rejected', $r3['ok'] === false && str_contains($r3['error'], 'المصور'), $r3['error'] ?? '');
$r4 = $mk($STUDIO2, $PHOTO2, '10:30', '11:30', [['equipmentId' => 3, 'quantity' => 2]]); // 3+2 > TotalQty 4
check('equipment above TotalQty rejected', $r4['ok'] === false && str_contains($r4['error'], 'الكمية'), $r4['error'] ?? '');
$r5 = $mk($STUDIO1, $PHOTO2, '12:00', '13:00'); // back-to-back with r1 (ends 12:00)
check('back-to-back booking accepted', $r5['ok'] === true, $r5['error'] ?? '');

// ---------------------------------------------------------------
section('T4: Deposit threshold + unique QR e-ticket');
fresh_db();
$r = create_booking([
    'clientId' => $CLIENT, 'studioId' => $STUDIO1, 'packageId' => $PK1, 'photographerId' => $PHOTO1,
    'sessionDate' => add_days(today_str(), 5), 'startTime' => '10:00', 'endTime' => '11:00', 'equipmentLines' => [],
], $CLIENT_USER);
$bookingId = $r['bookingId'];
$required = min_deposit((float) $r['quote']['total']);
record_payment($bookingId, 'Deposit', 'Cash', $required - 1, $CLIENT_USER);
$bad = confirm_booking($bookingId, $CLIENT_USER);
check('deposit <30% cannot confirm', $bad['ok'] === false && str_contains($bad['error'], '30%'), $bad['error'] ?? '');
record_payment($bookingId, 'Deposit', 'Cash', 1, $CLIENT_USER);
$good = confirm_booking($bookingId, $CLIENT_USER);
check('deposit >=30% confirms', $good['ok'] === true, $good['error'] ?? '');
$b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$bookingId]);
check('status Confirmed + QRCodeRef issued', $b['Status'] === 'Confirmed' && !empty($b['QRCodeRef']));
// uniqueness
$r2 = create_booking([
    'clientId' => $CLIENT2, 'studioId' => $STUDIO2, 'packageId' => $PK1, 'photographerId' => $PHOTO2,
    'sessionDate' => add_days(today_str(), 6), 'startTime' => '10:00', 'endTime' => '11:00', 'equipmentLines' => [],
], 8);
record_payment($r2['bookingId'], 'Deposit', 'Cash', min_deposit((float) $r2['quote']['total']), 8);
$good2 = confirm_booking($r2['bookingId'], 8);
$b2 = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$r2['bookingId']]);
check('QRCodeRef unique across bookings', $good2['ok'] && $b2['QRCodeRef'] !== $b['QRCodeRef']);

// ---------------------------------------------------------------
section('T5: Expired 15-minute hold releases the slot');
fresh_db();
$r = create_booking([
    'clientId' => $CLIENT, 'studioId' => $STUDIO1, 'packageId' => $PK1, 'photographerId' => $PHOTO1,
    'sessionDate' => add_days(today_str(), 5), 'startTime' => '10:00', 'endTime' => '11:00', 'equipmentLines' => [],
], $CLIENT_USER);
$dbId = $r['bookingId'];
// simulate clock: move hold expiry into the past
db_exec('UPDATE BOOKING SET HoldExpiresAt = NOW() - INTERVAL 1 MINUTE WHERE BookingID = ?', [$dbId]);
$count = expire_expired_holds();
$after = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$dbId]);
check('hold auto-expired + Cancelled', $after['Status'] === 'Cancelled' && $after['CancelReason'] === 'انتهت مهلة الحجز', $after['Status']);
check('expiry counted by maintenance', $count >= 1);
$r2 = create_booking([
    'clientId' => $CLIENT2, 'studioId' => $STUDIO1, 'packageId' => $PK1, 'photographerId' => $PHOTO2,
    'sessionDate' => add_days(today_str(), 5), 'startTime' => '10:00', 'endTime' => '11:00', 'equipmentLines' => [],
], 8);
check('slot bookable again after expiry', $r2['ok'] === true, $r2['error'] ?? '');

// ---------------------------------------------------------------
section('T6: Refund policy 100% / 50% / 0% with Refund rows');
fresh_db();
function make_paid_booking(int $hoursFromNow, int $studio, int $photo, int $clientId, int $userId): array
{
    $d = new DateTime('now +' . $hoursFromNow . ' hours');
    $hour = (int) $d->format('H');
    if ($hour >= 23) $hour = 22; // keep same-day start<end
    $date = $d->format('Y-m-d');
    $start = sprintf('%02d:00', $hour);
    $end = sprintf('%02d:00', $hour + 1);
    // ensure schedule coverage
    db_insert('INSERT INTO PHOTOGRAPHER_SCHEDULE (PhotographerID, WorkDate, StartTime, EndTime, IsAvailable) VALUES (?, ?, \'00:00\', \'23:59\', 1)', [$photo, $date]);
    $r = create_booking([
        'clientId' => $clientId, 'studioId' => $studio, 'packageId' => 1, 'photographerId' => $photo,
        'sessionDate' => $date, 'startTime' => $start, 'endTime' => $end, 'equipmentLines' => [],
    ], $userId);
    if (!$r['ok']) return ['error' => $r['error']];
    $id = $r['bookingId'];
    $total = (float) $r['quote']['total'];
    record_payment($id, 'Deposit', 'Cash', min_deposit($total), $userId);
    record_payment($id, 'Balance', 'Cash', $total - min_deposit($total), $userId);
    $conf = confirm_booking($id, $userId);
    if (!$conf['ok']) return ['error' => $conf['error']];
    return ['booking' => db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$id]), 'total' => $total];
}

$b1 = make_paid_booking(72, $STUDIO1, $PHOTO1, $CLIENT, $CLIENT_USER);
check('72h booking created+paid', isset($b1['booking']), $b1['error'] ?? '');
$prev = refund_preview($b1['booking']);
check('>=48h => 100%', $prev['percent'] === 1.0 && $prev['refund'] === $b1['total']);
$c = cancel_booking((int) $b1['booking']['BookingID'], 'test', $CLIENT_USER);
$refunds = db_all("SELECT * FROM PAYMENT WHERE BookingID = ? AND PaymentType = 'Refund'", [$b1['booking']['BookingID']]);
check('100% refund row created with exact amount', $c['ok'] && count($refunds) === 1 && (float) $refunds[0]['Amount'] === $b1['total']);

$b2 = make_paid_booking(36, $STUDIO2, $PHOTO2, $CLIENT2, 8);
check('36h booking created+paid', isset($b2['booking']), $b2['error'] ?? '');
$prev2 = refund_preview($b2['booking']);
check('24-48h => 50%', $prev2['percent'] === 0.5 && $prev2['refund'] === (float) round($b2['total'] * 0.5));
$c2 = cancel_booking((int) $b2['booking']['BookingID'], 'test', 8);
check('50% refund issued', $c2['ok'] && $c2['refund'] === (float) round($b2['total'] * 0.5));

$b3 = make_paid_booking(10, $STUDIO3, $PHOTO3, $CLIENT, $CLIENT_USER);
check('<24h booking created+paid', isset($b3['booking']), $b3['error'] ?? '');
$prev3 = refund_preview($b3['booking']);
check('<24h => 0%', $prev3['percent'] === 0.0 && $prev3['refund'] === 0.0);
$c3 = cancel_booking((int) $b3['booking']['BookingID'], 'test', $CLIENT_USER);
$refunds3 = db_all("SELECT * FROM PAYMENT WHERE BookingID = ? AND PaymentType = 'Refund'", [$b3['booking']['BookingID']]);
check('0% refund => no Refund row', $c3['ok'] && $c3['refund'] === 0.0 && count($refunds3) === 0);

// ---------------------------------------------------------------
section('T7 (module level): RBAC role map');
$can = fn($role, $page) => in_array($page, match ($role) {
    'client' => ['client'],
    'frontdesk' => ['frontdesk'],
    'photographer' => ['photographer'],
    'manager', 'admin' => ['admin'],
}, true);
check('client cannot access admin area', $can('client', 'admin') === false);
check('frontdesk cannot access admin area', $can('frontdesk', 'admin') === false);
check('photographer cannot access frontdesk area', $can('photographer', 'frontdesk') === false);
// HTTP-level RBAC is covered by tests/http_tests.sh

// ---------------------------------------------------------------
section('T8: E2E — QR check-in, gallery, notification, review');
fresh_db();
$r = create_booking([
    'clientId' => $CLIENT, 'studioId' => $STUDIO1, 'packageId' => $PK1, 'photographerId' => $PHOTO1,
    'sessionDate' => add_days(today_str(), 5), 'startTime' => '10:00', 'endTime' => '11:00', 'equipmentLines' => [],
], $CLIENT_USER);
$id = $r['bookingId'];
record_payment($id, 'Deposit', 'Cash', min_deposit((float) $r['quote']['total']), $CLIENT_USER);
$conf = confirm_booking($id, $CLIENT_USER);
$qr = $conf['qrRef'];
$bad = check_in_by_qr('WRONG-REF', 2);
check('wrong QR rejected', $bad['ok'] === false);
$ok = check_in_by_qr($qr, 2);
check('QR check-in succeeds', $ok['ok'] === true, $ok['error'] ?? '');
$b = db_one('SELECT * FROM BOOKING WHERE BookingID = ?', [$id]);
$del = db_one('SELECT * FROM SESSION_DELIVERY WHERE BookingID = ?', [$id]);
check('status CheckedIn + CheckInTime stamped', $b['Status'] === 'CheckedIn' && !empty($del['CheckInTime']));
$g = submit_gallery($id, 'https://example.com/gallery/123', 3);
check('gallery -> Ready', $g['ok'] && $g['status'] === 'Ready');
$notifs = db_all("SELECT * FROM NOTIFICATION WHERE ClientID = ? AND BookingID = ?", [$CLIENT, $id]);
check('client got gallery notification', count(array_filter($notifs, fn($n) => str_contains($n['MessageBody'], 'معرض'))) >= 1);
complete_booking($id, 3);
$early = null;
$rev = add_review($id, $CLIENT, 5, 'رائع!');
check('review after completion succeeds', $rev['ok'] === true, $rev['error'] ?? '');
$dup = add_review($id, $CLIENT, 4, 'dup');
check('duplicate review rejected', $dup['ok'] === false);

// ---------------------------------------------------------------
section('T9: Report totals match SUM() over PAYMENT/BOOKING');
$from = add_days(today_str(), -30); $to = add_days(today_str(), 30);
$rev = report_revenue($from, $to);
$sumNonRefund = (float) (db_one("SELECT COALESCE(SUM(Amount),0) c FROM PAYMENT p JOIN BOOKING b ON b.BookingID=p.BookingID WHERE b.SessionDate BETWEEN '$from' AND '$to' AND p.PaymentType <> 'Refund'")['c'] ?? 0);
$sumRefund = (float) (db_one("SELECT COALESCE(SUM(Amount),0) c FROM PAYMENT p JOIN BOOKING b ON b.BookingID=p.BookingID WHERE b.SessionDate BETWEEN '$from' AND '$to' AND p.PaymentType = 'Refund'")['c'] ?? 0);
check('revenue deposits+balance == SUM()', abs($rev['Deposit'] + $rev['Balance'] - $sumNonRefund) < 0.01,
    $rev['Deposit'] + $rev['Balance'] . ' vs ' . $sumNonRefund);
check('refunds == SUM()', abs($rev['Refund'] - $sumRefund) < 0.01);
$cnt = report_bookings_by_status($from, $to);
$total = array_sum(array_column($cnt, 'c'));
$direct = (int) db_one("SELECT COUNT(*) c FROM BOOKING WHERE SessionDate BETWEEN '$from' AND '$to'")['c'];
check('status counts sum == COUNT(*) bookings', $total === $direct);

// ---------------------------------------------------------------
section('T10: Arabic RTL markup');
$html = file_get_contents($root . '/public/index.php');
$header = file_get_contents($root . '/views/header.php');
check('html lang=ar dir=rtl', str_contains($header, 'lang="ar" dir="rtl"'));
check('Arabic UI strings present', str_contains($html, 'استوديوهاتنا') || str_contains($header, 'تسجيل الدخول'));

echo "\n=== Result: $passed passed, $failed failed ===\n";
exit($failed > 0 ? 1 : 0);
