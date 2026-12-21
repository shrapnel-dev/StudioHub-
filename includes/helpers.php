<?php
/**
 * StudioHub — Presentation helpers (escaping, formatting, flow control)
 */

declare(strict_types=1);

/** HTML escape — used on EVERY output (accepts DB-native int/float/string/null) */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $publicDir = realpath(__DIR__ . '/../public');
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        if ($publicDir && $docRoot && str_starts_with($publicDir, $docRoot)) {
            $base = rtrim(str_replace('\\', '/', substr($publicDir, strlen($docRoot))), '/');
        } else {
            $base = '';
        }
    }
    return $base . '/' . ltrim($path, '/');
}

/** Flash messages */
function flash(string $key, ?string $value = null): ?string
{
    if ($value === null) {
        $msg = $_SESSION['flash'][$key] ?? null;
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
    $_SESSION['flash'][$key] = $value;
    return null;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][$type] = $message;
}

/** Money formatting — numbers LTR-safe inside RTL text */
function money($amount): string
{
    $currency = setting('currency', 'ر.ي');
    $num = number_format((float) $amount, 0);
    return '<span class="num" dir="ltr">' . e($num) . '</span> ' . e($currency);
}

function money_text($amount): string
{
    $currency = setting('currency', 'ر.ي');
    return number_format((float) $amount, 0) . ' ' . $currency;
}

/** Arabic date/time formatting (no intl dependency) */
function arabic_month(int $m): string
{
    return [
        1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو',
        'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر',
    ][$m] ?? (string) $m;
}

function arabic_weekday(int $dow): string
{
    // DateTime::w: 0=Sunday .. 6=Saturday
    return ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'][$dow] ?? '';
}

function fmt_date(?string $date): string
{
    if (!$date) return '—';
    $ts = strtotime($date);
    if ($ts === false) return $date;
    return date('d', $ts) . ' ' . arabic_month((int) date('m', $ts)) . ' ' . date('Y', $ts);
}

function fmt_date_short(?string $date): string
{
    if (!$date) return '—';
    $ts = strtotime($date);
    return $ts === false ? $date : date('Y-m-d', $ts);
}

function fmt_weekday(?string $date): string
{
    if (!$date) return '—';
    $ts = strtotime($date);
    return $ts === false ? $date : arabic_weekday((int) date('w', $ts));
}

function fmt_time(?string $time): string
{
    if (!$time) return '—';
    [$h, $m] = array_pad(explode(':', $time), 2, '0');
    $h = (int) $h;
    $period = $h < 12 ? 'ص' : 'م';
    $h12 = $h % 12 ?: 12;
    return sprintf('%d:%02d %s', $h12, (int) $m, $period);
}

function fmt_datetime(?string $dt): string
{
    if (!$dt) return '—';
    $ts = strtotime($dt);
    if ($ts === false) return $dt;
    return fmt_date(date('Y-m-d', $ts)) . ' — ' . fmt_time(date('H:i', $ts));
}

/** Status badge maps */
function booking_status_badge(string $status): string
{
    $map = [
        'Pending'   => ['قيد الانتظار', 'status-pending'],
        'Confirmed' => ['مؤكد', 'status-confirmed'],
        'CheckedIn' => ['تم الحضور', 'status-checkedin'],
        'Completed' => ['مكتمل', 'status-completed'],
        'Cancelled' => ['ملغي', 'status-cancelled'],
    ];
    [$ar, $cls] = $map[$status] ?? [$status, 'badge-neutral'];
    return '<span class="badge ' . $cls . '">' . e($ar) . '</span>';
}

function delivery_status_badge(string $status): string
{
    $map = [
        'Editing'   => ['قيد التحرير', 'badge-warning'],
        'Ready'     => ['جاهز', 'badge-success'],
        'Delivered' => ['تم التسليم', 'badge-info'],
    ];
    [$ar, $cls] = $map[$status] ?? [$status, 'badge-neutral'];
    return '<span class="badge ' . $cls . '">' . e($ar) . '</span>';
}

function role_label(string $role): string
{
    return [
        'client'       => 'عميل',
        'frontdesk'    => 'موظف استقبال',
        'photographer' => 'مصور',
        'manager'      => 'مدير الاستوديو',
        'admin'        => 'مدير النظام',
    ][$role] ?? $role;
}

function payment_type_label(string $t): string
{
    return ['Deposit' => 'دفعة مقدمة', 'Balance' => 'الرصيد المتبقي', 'Refund' => 'استرداد'][$t] ?? $t;
}

function payment_method_label(string $m): string
{
    return ['Card' => 'بطاقة', 'Wallet' => 'محفظة', 'Cash' => 'نقداً'][$m] ?? $m;
}

function studio_category_label(string $c): string
{
    return ['Portrait' => 'بورتريه', 'Video' => 'فيديو / كروما', 'Product' => 'منتجات'][$c] ?? $c;
}

function equipment_category_label(string $c): string
{
    return ['Lighting' => 'إضاءة', 'Lens' => 'عدسات', 'Backdrop' => 'خلفيات'][$c] ?? $c;
}

function time_to_minutes(string $t): int
{
    [$h, $m] = array_map('intval', explode(':', $t));
    return $h * 60 + $m;
}

function minutes_to_time(int $mins): string
{
    return sprintf('%02d:%02d', intdiv($mins, 60), $mins % 60);
}

/** Back-to-back allowed: end == start is NOT overlap */
function time_overlaps(string $startA, string $endA, string $startB, string $endB): bool
{
    return time_to_minutes($startA) < time_to_minutes($endB)
        && time_to_minutes($startB) < time_to_minutes($endA);
}

function today_str(): string
{
    return date('Y-m-d');
}

function add_days(string $date, int $days): string
{
    return date('Y-m-d', strtotime($date . ' +' . $days . ' days'));
}

function hours_until(string $date, string $time): float
{
    $target = new DateTime($date . ' ' . $time);
    $now = new DateTime('now');
    return ($target->getTimestamp() - $now->getTimestamp()) / 3600;
}

/** Star rating display */
function stars(int $rating): string
{
    $out = '<span class="star-display">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= '<span class="star ' . ($i <= $rating ? '' : 'empty') . '">★</span>';
    }
    return $out . '</span>';
}
