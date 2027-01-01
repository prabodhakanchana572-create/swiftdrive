<?php
/**
 * SwiftDrive Rentals - Rental Days & Return Settlement Calculator
 */

$swiftdrive_db_file = __DIR__ . '/../config/db.php';
if (file_exists($swiftdrive_db_file)) {
    require_once $swiftdrive_db_file;
}

$swiftdrive_active_rates = function_exists('swiftdrive_load_merged_rates')
    ? swiftdrive_load_merged_rates(true)
    : [];

if (!defined('SWIFTDRIVE_FREE_KM_PER_DAY')) define('SWIFTDRIVE_FREE_KM_PER_DAY', (float)($swiftdrive_active_rates['free_km_per_day'] ?? 110.0));
if (!defined('SWIFTDRIVE_EXTRA_KM_RATE_LKR')) define('SWIFTDRIVE_EXTRA_KM_RATE_LKR', (float)($swiftdrive_active_rates['extra_km_rate_lkr'] ?? 60.0));
if (!defined('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR')) define('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR', (float)($swiftdrive_active_rates['fuel_penalty_per_pct'] ?? 350.0));
if (!defined('SWIFTDRIVE_GRACE_PERIOD_MINS')) define('SWIFTDRIVE_GRACE_PERIOD_MINS', (int)($swiftdrive_active_rates['grace_period_mins'] ?? 60));
if (!defined('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR')) define('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR', (float)($swiftdrive_active_rates['late_penalty_per_hour'] ?? 1500.0));
if (!defined('SWIFTDRIVE_SUPER_CDW_DAILY_LKR')) define('SWIFTDRIVE_SUPER_CDW_DAILY_LKR', (float)($swiftdrive_active_rates['super_cdw_daily_lkr'] ?? 2500.0));
if (!defined('SWIFTDRIVE_DEPOSIT_RATE_PCT')) define('SWIFTDRIVE_DEPOSIT_RATE_PCT', (float)($swiftdrive_active_rates['deposit_rate_pct'] ?? 20.0));

if (!function_exists('swiftdrive_current_rate')) {
    function swiftdrive_current_rate(string $key, $fallback) {
        return $GLOBALS['SWIFTDRIVE_ACTIVE_RATES'][$key] ?? $fallback;
    }
}

if (!function_exists('swiftdrive_is_ev_vehicle')) {
    function swiftdrive_is_ev_vehicle(array $input): bool {
        if (!empty($input['is_ev'])) {
            return true;
        }
        $fuel = strtolower(trim((string)($input['fuel_type'] ?? '')));
        $cat = strtolower(trim((string)($input['category'] ?? '')));
        $model = strtolower(trim((string)($input['vehicle_name'] ?? $input['model'] ?? '')));
        if (in_array($fuel, ['ev', 'electric', 'battery', 'bev'], true)) {
            return true;
        }
        if (in_array($cat, ['ev', 'electric'], true)) {
            return true;
        }
        return (bool)preg_match('/\b(ev|electric|tesla|leaf|ioniq|taycan)\b/i', $model);
    }
}

if (!function_exists('swiftdrive_compute_booking_days')) {
    function swiftdrive_compute_booking_days(string $pickup_date, string $return_date, int $fallback_days = 1): int {
        $p_raw = trim($pickup_date);
        $r_raw = trim($return_date);

        if ($p_raw !== '' && $r_raw !== '') {
            $p_dt = date_create($p_raw);
            $r_dt = date_create($r_raw);
            if ($p_dt !== false && $r_dt !== false) {
                $p_day = date_create($p_dt->format('Y-m-d'));
                $r_day = date_create($r_dt->format('Y-m-d'));
                if ($p_day !== false && $r_day !== false) {
                    $diff = (int)$p_day->diff($r_day)->format('%r%a');
                    if ($diff >= 0) {
                        return max(1, $diff);
                    }
                }
            }
        }
        return max(1, $fallback_days);
    }
}

if (!function_exists('swiftdrive_scheduled_return_datetime')) {
    function swiftdrive_scheduled_return_datetime(string $return_date, string $return_time = ''): string {
        $d = substr(trim($return_date), 0, 10);
        if ($d === '') {
            $d = date('Y-m-d');
        }
        return $d . ' 18:00:00';
    }
}

if (!function_exists('swiftdrive_parse_timestamp')) {
    function swiftdrive_parse_timestamp(string $value): ?int {
        $v = trim($value);
        if ($v === '' || $v === '0000-00-00' || $v === '0000-00-00 00:00:00') {
            return null;
        }
        $tz = new DateTimeZone('Asia/Colombo');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $v .= ' 18:00:00';
        }
        $dt = date_create($v, $tz);
        if ($dt === false) {
            $ts = strtotime($v);
            return ($ts === false) ? null : $ts;
        }
        return $dt->getTimestamp();
    }
}

if (!function_exists('swiftdrive_calculate_return_settlement')) {
    function swiftdrive_calculate_return_settlement(array $input): array {
        $is_ev = swiftdrive_is_ev_vehicle($input);

        $pickup_odo = max(0, (int)($input['pickup_odometer'] ?? 0));
        $return_odo_raw = $input['return_odometer'] ?? null;
        $has_return_odo = ($return_odo_raw !== null && $return_odo_raw !== '' && (int)$return_odo_raw > 0);
        $return_odo = $has_return_odo ? max(0, (int)$return_odo_raw) : $pickup_odo;

        $days = max(1, (int)($input['rental_days'] ?? 1));

        $free_km_per_day = isset($input['free_km_per_day'])
            ? max(0.0, (float)$input['free_km_per_day'])
            : (float)swiftdrive_current_rate('free_km_per_day', SWIFTDRIVE_FREE_KM_PER_DAY);
        $extra_km_rate = isset($input['extra_km_rate_lkr'])
            ? max(0.0, (float)$input['extra_km_rate_lkr'])
            : (float)swiftdrive_current_rate('extra_km_rate_lkr', SWIFTDRIVE_EXTRA_KM_RATE_LKR);
        $fuel_rate = $is_ev
            ? 0.0
            : (isset($input['fuel_penalty_per_pct_lkr'])
                ? max(0.0, (float)$input['fuel_penalty_per_pct_lkr'])
                : (float)swiftdrive_current_rate('fuel_penalty_per_pct', SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR));
        $grace_mins = isset($input['grace_period_mins'])
            ? max(0, (int)$input['grace_period_mins'])
            : (int)swiftdrive_current_rate('grace_period_mins', SWIFTDRIVE_GRACE_PERIOD_MINS);
        $late_rate = isset($input['late_penalty_per_hour_lkr'])
            ? max(0.0, (float)$input['late_penalty_per_hour_lkr'])
            : (float)swiftdrive_current_rate('late_penalty_per_hour', SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR);

        $odo_warning = null;
        if ($has_return_odo && $return_odo < $pickup_odo) {
            $odo_warning = 'Return odometer is lower than pickup odometer; extra KM set to 0.';
            $driven_km = 0;
        } else {
            $driven_km = $has_return_odo ? max(0, $return_odo - $pickup_odo) : 0;
        }

        $allowed_km = (int)round($days * $free_km_per_day);
        $extra_km = max(0, $driven_km - $allowed_km);
        $mileage_charge = round($extra_km * $extra_km_rate, 2);

        $fuel_pickup = max(0, min(100, (int)($input['fuel_level_pickup'] ?? 100)));
        $fuel_return_raw = $input['fuel_level_return'] ?? $fuel_pickup;
        $fuel_return = max(0, min(100, (int)$fuel_return_raw));
        $fuel_shortage = $is_ev ? 0 : max(0, $fuel_pickup - $fuel_return);
        $fuel_charge = $is_ev ? 0.0 : round($fuel_shortage * $fuel_rate, 2);

        $late_mins = 0.0;
        $billable_mins = 0.0;
        $late_hours = 0.0;
        $late_penalty = 0.0;

        $sched_ts = swiftdrive_parse_timestamp((string)($input['scheduled_return_at'] ?? ''));
        $actual_ts = swiftdrive_parse_timestamp((string)($input['actual_return_at'] ?? ''));

        if ($sched_ts !== null && $actual_ts !== null && $actual_ts > $sched_ts) {
            $late_mins = ($actual_ts - $sched_ts) / 60.0;
            $billable_mins = $late_mins;
            $late_hours = (float)ceil($billable_mins / 60.0);
            $late_penalty = round($late_hours * $late_rate, 2);
        }

        $damage = max(0.0, round((float)($input['damage_penalty_lkr'] ?? 0.0), 2));
        $extra_total = round($mileage_charge + $fuel_charge + $late_penalty + $damage, 2);

        $base_amount = isset($input['base_amount']) && $input['base_amount'] !== '' && $input['base_amount'] !== null
            ? max(0.0, (float)$input['base_amount'])
            : (isset($input['daily_rate_lkr']) ? max(0.0, (float)$input['daily_rate_lkr'] * $days) : 0.0);

        return [
            'is_ev' => $is_ev,
            'mileage' => [
                'pickup_odometer' => $pickup_odo,
                'return_odometer' => $has_return_odo ? $return_odo : null,
                'driven_km' => $driven_km,
                'allowed_km' => $allowed_km,
                'extra_km' => $extra_km,
                'charge_lkr' => $mileage_charge,
                'warning' => $odo_warning,
            ],
            'fuel' => [
                'exempt_ev' => $is_ev,
                'pickup_pct' => $fuel_pickup,
                'return_pct' => $fuel_return,
                'shortage_pct' => $fuel_shortage,
                'charge_lkr' => $fuel_charge,
            ],
            'late' => [
                'late_minutes' => round($late_mins, 1),
                'billable_minutes' => round($billable_mins, 1),
                'billable_hours' => $late_hours,
                'penalty_lkr' => $late_penalty,
            ],
            'damage_penalty_lkr' => $damage,
            'extra_total_lkr' => $extra_total,
            'base_amount_lkr' => round($base_amount, 2),
            'estimated_total_lkr' => round($base_amount + $extra_total, 2),
        ];
    }
}

if (!function_exists('swiftdrive_compute_fuel_shortage_penalty')) {
    /**
     * Computes fuel shortage percentage and LKR penalty using the active merged rate
     * (EV vehicles are exempt from fuel shortage penalties).
     */
    function swiftdrive_compute_fuel_shortage_penalty(
        int $pickup_pct,
        int $return_pct,
        bool $is_ev = false,
        ?float $rate_per_pct = null
    ): array {
        $p = max(0, min(100, $pickup_pct));
        $r = max(0, min(100, $return_pct));
        if ($is_ev) {
            return ['shortage_pct' => 0, 'rate_per_pct' => 0.0, 'penalty_lkr' => 0.0];
        }
        $rate = $rate_per_pct !== null
            ? max(0.0, $rate_per_pct)
            : (float)swiftdrive_current_rate('fuel_penalty_per_pct', SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR);
        $shortage = max(0, $p - $r);
        return [
            'shortage_pct' => $shortage,
            'rate_per_pct' => $rate,
            'penalty_lkr'  => round($shortage * $rate, 2),
        ];
    }
}
