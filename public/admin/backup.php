<?php
/**
 * StudioHub — Admin only: database backup export (SQL dump download)
 * Generates a SQL dump from the live database (structure note + all rows).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_role('admin'); // admin only

$tables = ['USER_ACCOUNT', 'CLIENT', 'STUDIO', 'PACKAGE', 'SPECIALTY', 'PHOTOGRAPHER',
    'PHOTOGRAPHER_SCHEDULE', 'EQUIPMENT', 'BOOKING', 'BOOKING_EQUIPMENT', 'PAYMENT',
    'SESSION_DELIVERY', 'REVIEW', 'NOTIFICATION', 'AUDIT_LOG', 'SETTINGS'];

header('Content-Type: application/sql; charset=utf8mb4');
header('Content-Disposition: attachment; filename="studiohub-backup-' . date('Y-m-d-His') . '.sql"');

echo "-- StudioHub database backup\n";
echo "-- Generated: " . date('Y-m-d H:i:s') . " by " . $user['Username'] . "\n";
echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

foreach ($tables as $table) {
    $rows = db_all("SELECT * FROM `$table`");
    if (!$rows) continue;
    $cols = array_keys($rows[0]);
    $colList = '`' . implode('`, `', $cols) . '`';
    echo "-- $table\n";
    foreach ($rows as $row) {
        $values = [];
        foreach ($row as $val) {
            $values[] = $val === null ? 'NULL' : db()->quote((string) $val);
        }
        echo "INSERT INTO `$table` ($colList) VALUES (" . implode(', ', $values) . ");\n";
    }
    echo "\n";
}

echo "SET FOREIGN_KEY_CHECKS=1;\n";
exit;
