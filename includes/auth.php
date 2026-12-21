<?php
/**
 * StudioHub — 1.0 Authentication & Accounts (RBAC)
 * Server-side enforcement on every page/action.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

const ROLE_CLIENT       = 'client';
const ROLE_FRONTDESK    = 'frontdesk';
const ROLE_PHOTOGRAPHER = 'photographer';
const ROLE_MANAGER      = 'manager';
const ROLE_ADMIN        = 'admin';

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) return null;
    $user = db_one('SELECT * FROM USER_ACCOUNT WHERE UserID = ? AND IsActive = 1', [$_SESSION['user_id']]);
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function current_client(): ?array
{
    $user = current_user();
    if (!$user) return null;
    return db_one('SELECT * FROM CLIENT WHERE UserID = ?', [$user['UserID']]);
}

function current_photographer(): ?array
{
    $user = current_user();
    if (!$user) return null;
    return db_one('SELECT * FROM PHOTOGRAPHER WHERE UserID = ?', [$user['UserID']]);
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('error', 'يرجى تسجيل الدخول أولاً');
        redirect(url('login.php'));
    }
    return $user;
}

/** Server-side RBAC gate — blocks direct URL access too */
function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['Role'], $roles, true)) {
        http_response_code(403);
        set_flash('error', 'ليس لديك صلاحية الوصول إلى هذه الصفحة');
        redirect(url('index.php'));
    }
    return $user;
}

function require_manager_or_admin(): array
{
    return require_role(ROLE_MANAGER, ROLE_ADMIN);
}

function attempt_login(string $username, string $password): ?array
{
    $user = db_one('SELECT * FROM USER_ACCOUNT WHERE Username = ?', [$username]);
    if (!$user) return null;
    if (!$user['IsActive']) {
        set_flash('error', 'هذا الحساب غير مفعّل. تواصل مع مدير النظام.');
        return null;
    }
    if (!password_verify($password, $user['PasswordHash'])) return null;

    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['UserID'];
    audit_log($user['UserID'], 'LOGIN', 'USER_ACCOUNT', (string) $user['UserID']);
    return $user;
}

function logout_user(): void
{
    $user = current_user();
    if ($user) audit_log($user['UserID'], 'LOGOUT', 'USER_ACCOUNT', (string) $user['UserID']);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** 6.0 Notifications — in-app only */
function notify_client(int $clientId, ?int $bookingId, string $message): void
{
    db_insert(
        'INSERT INTO NOTIFICATION (ClientID, BookingID, Channel, MessageBody, DeliveryStatus, IsRead)
         VALUES (?, ?, \'InApp\', ?, \'Sent\', 0)',
        [$clientId, $bookingId, $message]
    );
}

/** 7.0 Audit log — control / feedback */
function audit_log(?int $userId, string $action, ?string $targetTable = null, ?string $recordId = null): void
{
    db_insert(
        'INSERT INTO AUDIT_LOG (UserID, Action, TargetTable, RecordID) VALUES (?, ?, ?, ?)',
        [$userId, $action, $targetTable, $recordId]
    );
}

/** Home route per role */
function role_home(string $role): string
{
    return match ($role) {
        ROLE_CLIENT       => url('client/bookings.php'),
        ROLE_FRONTDESK    => url('frontdesk/today.php'),
        ROLE_PHOTOGRAPHER => url('photographer/sessions.php'),
        ROLE_MANAGER,
        ROLE_ADMIN        => url('admin/dashboard.php'),
        default           => url('index.php'),
    };
}
