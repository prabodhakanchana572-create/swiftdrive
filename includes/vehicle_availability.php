<?php
/**
 * SwiftDrive Rentals - Vehicle Availability & Unit Adjustment Helper
 */

if (!function_exists('swiftdrive_adjust_vehicle_units')) {
    function swiftdrive_adjust_vehicle_units(int $vehicle_id, string $old_status, string $new_status, bool $force_release_on_complete = false): void {
        if ($vehicle_id <= 0 || !function_exists('has_db_connection') || !has_db_connection()) {
            return;
        }

        $old_s = strtolower(trim($old_status));
        $new_s = strtolower(trim($new_status));
        if ($old_s === $new_s) {
            return;
        }

        $held_statuses = ['pending', 'confirmed', 'active'];
        $was_held = in_array($old_s, $held_statuses, true);
        $is_held  = in_array($new_s, $held_statuses, true);

        $delta = 0;
        if (!$was_held && $is_held) {
            $delta = -1; // Reserve 1 unit
        } elseif ($was_held && !$is_held) {
            if ($new_s === 'completed' && !$force_release_on_complete) {
                // Do not auto-increment vehicle inventory on Mark Returned;
                // Fleet Manager Restore Vehicle controls inventory release.
                $delta = 0;
            } else {
                $delta = 1;  // Release 1 unit (e.g. cancelled)
            }
        }

        if ($delta === 0) {
            return;
        }

        $vehicle = db_fetch_one("SELECT * FROM vehicles WHERE id = ?", "i", [$vehicle_id]);
        if (!$vehicle) {
            return;
        }

        $has_units_avail = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'units_available'");
        $has_avail_units = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'available_units'");
        $has_available   = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'available'");

        $cur = 0;
        if ($has_units_avail) {
            $cur = (int)($vehicle['units_available'] ?? 0);
        } elseif ($has_avail_units) {
            $cur = (int)($vehicle['available_units'] ?? 0);
        }

        $next = max(0, $cur + $delta);
        $sets = [];
        $types = '';
        $params = [];

        if ($has_units_avail) {
            $sets[] = 'units_available = ?';
            $types .= 'i';
            $params[] = $next;
        }
        if ($has_avail_units) {
            $sets[] = 'available_units = ?';
            $types .= 'i';
            $params[] = $next;
        }
        if ($has_available) {
            $sets[] = 'available = ?';
            $types .= 'i';
            $params[] = $next > 0 ? 1 : 0;
        }

        if (!empty($sets)) {
            $types .= 'i';
            $params[] = $vehicle_id;
            db_execute("UPDATE vehicles SET " . implode(', ', $sets) . " WHERE id = ?", $types, $params);
        }
    }
}


if (!function_exists('swiftdrive_count_overlapping_bookings')) {
    /**
     * Counts active/pending/confirmed bookings for a vehicle that overlap [pickup_date, return_date].
     * Prevents double-booking race conditions across overlapping rental windows.
     */
    function swiftdrive_count_overlapping_bookings(int $vehicle_id, string $pickup_date, string $return_date, int $exclude_booking_id = 0): int {
        if ($vehicle_id <= 0 || !function_exists('has_db_connection') || !has_db_connection()) {
            return 0;
        }
        $p = substr(trim($pickup_date), 0, 10);
        $r = substr(trim($return_date), 0, 10);
        if ($p === '' || $r === '') {
            return 0;
        }
        if ($r <= $p) {
            $r = date('Y-m-d', strtotime($p . ' +1 day'));
        }
        $sql = "SELECT COUNT(*) AS cnt FROM bookings
                WHERE vehicle_id = ?
                  AND booking_status IN ('pending', 'confirmed', 'active')
                  AND pickup_date < ?
                  AND (CASE WHEN return_date <= pickup_date THEN DATE_ADD(pickup_date, INTERVAL 1 DAY) ELSE return_date END) > ?";
        $params = [$vehicle_id, $r, $p];
        $types = 'iss';
        if ($exclude_booking_id > 0) {
            $sql .= " AND id <> ?";
            $params = [$vehicle_id, $r, $p, $exclude_booking_id];
            $types = 'issi';
        }
        $row = db_fetch_one($sql, $types, $params);
        return (int)($row['cnt'] ?? 0);
    }
}
