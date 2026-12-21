<?php
/**
 * StudioHub — Configuration template
 * Copy this file to config.php and fill in your own values.
 * NEVER commit config.php with real credentials.
 */

return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'studiohub',
        'user' => 'studiohub',
        'pass' => 'CHANGE_ME',
    ],

    // Payment gateway credentials — NOT configured by default.
    // Card/Wallet payments are labelled «دفع تجريبي داخل النظام» until
    // real credentials are provided here.
    'payment' => [
        'gatewayEnabled' => false,
        'gatewayKey' => '',
        'gatewaySecret' => '',
    ],

    // SMS / Email provider — NOT configured by default.
    // Notifications are in-app only (Channel = InApp).
    'sms' => [
        'enabled' => false,
        'apiKey' => '',
    ],
    'email' => [
        'enabled' => false,
        'smtpHost' => '',
    ],
];
