<?php
/**
 * StudioHub — 6.0 Notifications (DFD process)
 * Inputs: system events (booking held/confirmed/cancelled, refund, gallery ready)
 * Process: create in-app notifications + mark read
 * Outputs: in-app notification list for the client.
 * HONEST LIMIT: no SMS/email provider is configured — Channel is always 'InApp'.
 * Never claim SMS/email was sent.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

function notifications_for_client(int $clientId): array
{
    return db_all(
        'SELECT * FROM NOTIFICATION WHERE ClientID = ? ORDER BY SentAt DESC',
        [$clientId]
    );
}

function unread_notifications_count(int $clientId): int
{
    $row = db_one(
        'SELECT COUNT(*) c FROM NOTIFICATION WHERE ClientID = ? AND IsRead = 0',
        [$clientId]
    );
    return (int) ($row['c'] ?? 0);
}

function mark_notification_read(int $notificationId, int $clientId): void
{
    db_exec(
        'UPDATE NOTIFICATION SET IsRead = 1 WHERE NotificationID = ? AND ClientID = ?',
        [$notificationId, $clientId]
    );
}

function mark_all_notifications_read(int $clientId): void
{
    db_exec('UPDATE NOTIFICATION SET IsRead = 1 WHERE ClientID = ?', [$clientId]);
}
