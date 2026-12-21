<?php
/**
 * StudioHub — Bootstrap
 * Starts session, loads config + includes + all business-logic modules.
 * Every public page requires this first.
 *
 * Tier mapping:
 *   includes/  = infrastructure (DB, helpers, CSRF, auth guards)
 *   modules/   = business logic (DFD processes 1.0–7.0)
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';

// Business-logic tier (DFD Level-1 processes)
require_once __DIR__ . '/../modules/auth.php';         // 1.0 Authentication & Accounts
require_once __DIR__ . '/../modules/catalogue.php';    // 2.0 Catalogue Management
require_once __DIR__ . '/../modules/booking.php';      // 3.0 Booking Management
require_once __DIR__ . '/../modules/payment.php';      // 4.0 Payments & Refunds
require_once __DIR__ . '/../modules/delivery.php';     // 5.0 Session & Delivery
require_once __DIR__ . '/../modules/notification.php'; // 6.0 Notifications
require_once __DIR__ . '/../modules/reports.php';      // 7.0 Reports & Audit

// Auto-expire pending holds on each relevant request (business rule 3)
expire_expired_holds();
