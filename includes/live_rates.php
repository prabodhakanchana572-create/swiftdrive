<?php
/**
 * SwiftDrive Rentals - Live Rates JSON API
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$db_file = __DIR__ . '/../config/db.php';
if (file_exists($db_file)) {
    @clearstatcache(true, $db_file);
    require_once $db_file;
}
require_once __DIR__ . '/rental_calculator.php';

$merged_rates = function_exists('swiftdrive_load_merged_rates')
    ? swiftdrive_load_merged_rates(true)
    : [
        'free_km_per_day'       => (float)SWIFTDRIVE_FREE_KM_PER_DAY,
        'extra_km_rate_lkr'     => (float)SWIFTDRIVE_EXTRA_KM_RATE_LKR,
        'fuel_penalty_per_pct'  => (float)SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR,
        'grace_period_mins'     => (int)SWIFTDRIVE_GRACE_PERIOD_MINS,
        'late_penalty_per_hour' => (float)SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR,
        'super_cdw_daily_lkr'   => (float)SWIFTDRIVE_SUPER_CDW_DAILY_LKR,
        'deposit_rate_pct'      => (float)SWIFTDRIVE_DEPOSIT_RATE_PCT,
    ];

$updated_at = time();
if (function_exists('has_db_connection') && has_db_connection()) {
    $row = db_fetch_one("SELECT UNIX_TIMESTAMP(updated_at) AS ts FROM rate_settings WHERE id = 1 LIMIT 1");
    if ($row && !empty($row['ts'])) {
        $updated_at = (int)$row['ts'];
    } elseif (file_exists($db_file)) {
        $updated_at = (int)filemtime($db_file);
    }
} elseif (file_exists($db_file)) {
    $updated_at = (int)filemtime($db_file);
}

echo json_encode([
    'ok' => true,
    'source' => (function_exists('has_db_connection') && has_db_connection()) ? 'db.rate_settings' : 'defaults',
    'updated_at' => $updated_at,
    'rates' => [
        'free_km_per_day'           => (float)$merged_rates['free_km_per_day'],
        'extra_km_rate_lkr'         => (float)$merged_rates['extra_km_rate_lkr'],
        'fuel_penalty_per_pct_lkr'  => (float)$merged_rates['fuel_penalty_per_pct'],
        'grace_period_mins'         => (int)$merged_rates['grace_period_mins'],
        'late_penalty_per_hour_lkr' => (float)$merged_rates['late_penalty_per_hour'],
        'super_cdw_per_day_lkr'     => (float)$merged_rates['super_cdw_daily_lkr'],
        'deposit_rate_pct'          => (float)$merged_rates['deposit_rate_pct'],
    ],
]);
