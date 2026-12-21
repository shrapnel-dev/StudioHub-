<?php
/**
 * StudioHub — 1.0 Authentication & Accounts (DFD process)
 * Register: input account data -> process validation+hash -> output new account.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

function register_client(array $input): array
{
    $fullName = trim($input['fullName'] ?? '');
    $phone = trim($input['phone'] ?? '');
    $username = trim($input['username'] ?? '');
    $password = $input['password'] ?? '';
    $email = trim($input['email'] ?? '');
    $city = trim($input['city'] ?? '');
    $district = trim($input['district'] ?? '');

    if ($fullName === '' || $phone === '' || $username === '' || $password === '') {
        return ['ok' => false, 'error' => 'جميع الحقول المطلوبة يجب تعبئتها'];
    }
    if (strlen($password) < 6) {
        return ['ok' => false, 'error' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل'];
    }
    if (db_one('SELECT UserID FROM USER_ACCOUNT WHERE Username = ?', [$username])) {
        return ['ok' => false, 'error' => 'اسم المستخدم مستخدم بالفعل'];
    }
    if (db_one('SELECT ClientID FROM CLIENT WHERE Phone = ?', [$phone])) {
        return ['ok' => false, 'error' => 'رقم الهاتف مسجّل بالفعل'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $userId = db_insert(
            'INSERT INTO USER_ACCOUNT (Username, PasswordHash, Role, FullName, IsActive)
             VALUES (?, ?, \'client\', ?, 1)',
            [$username, $hash, $fullName]
        );
        $clientId = db_insert(
            'INSERT INTO CLIENT (UserID, FullName, Phone, Email, City, District)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $fullName, $phone, $email !== '' ? $email : null, $city, $district]
        );
        audit_log($userId, 'REGISTER', 'USER_ACCOUNT', (string) $userId);
        $pdo->commit();
        return ['ok' => true, 'userId' => $userId, 'clientId' => $clientId];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'فشل إنشاء الحساب: ' . $e->getMessage()];
    }
}
