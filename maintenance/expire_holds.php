<?php
/**
 * StudioHub — Maintenance script: expire pending holds (business rule 3)
 * Run via cron every minute, or manually:
 *   php maintenance/expire_holds.php
 * Expired holds are auto-cancelled with reason «انتهت مهلة الحجز»
 * and all resources (studio/photographer/equipment) are released.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$count = expire_expired_holds();
echo date('Y-m-d H:i:s') . " — expired holds: $count\n";
