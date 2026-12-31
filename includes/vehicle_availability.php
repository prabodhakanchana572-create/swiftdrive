<?php
/**
 * SwiftDrive Rentals - Vehicle Availability & Unit Adjustment Helper
 */

if (!function_exists('swiftdrive_adjust_vehicle_units')) {
    function swiftdrive_adjust_vehicle_units(int $vehicle_id, string $old_status, string $new_status): void {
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
            $delta = 1;  // Return/release 1 unit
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
        if ($exclude_booking_id > 0) {
            $row = db_fetch_one(
                "SELECT COUNT(*) AS cnt FROM bookings
                 WHERE vehicle_id = ?
                   AND id <> ?
                   AND booking_status IN ('pending', 'confirmed', 'active')
                   AND pickup_date <= ?
                   AND return_date >= ?",
                "iiss",
                [$vehicle_id, $exclude_booking_id, $r, $p]
            );
        } else {
            $row = db_fetch_one(
                "SELECT COUNT(*) AS cnt FROM bookings
                 WHERE vehicle_id = ?
                   AND booking_status IN ('pending', 'confirmed', 'active')
                   AND pickup_date <= ?
                   AND return_date >= ?",
                "iss",
                [$vehicle_id, $r, $p]
            );
        }
        return (int)($row['cnt'] ?? 0);
    }
}
