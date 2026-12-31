<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/vehicle_availability.php';

$pickup = trim((string)($_GET['pickup_date'] ?? $_GET['pickup'] ?? ''));
$return = trim((string)($_GET['return_date'] ?? $_GET['return'] ?? ''));
$vehicles = [];
if (has_db_connection()) {
    $has_units_avail = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'units_available'");
    $has_avail_units = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'available_units'");
    $has_total_units = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'total_units'");
    $has_available   = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'available'");

    $units_expr = $has_units_avail ? 'v.units_available' : ($has_avail_units ? 'v.available_units' : ($has_total_units ? 'v.total_units' : '0'));
    $avail_expr = $has_available ? 'v.available' : '1';

    $rows = db_fetch_all("
        SELECT v.id, v.make, v.model, v.registration_number, v.category,
               {$units_expr} AS units_available,
               {$avail_expr} AS available,
               COALESCE(b.held_count, 0) AS held_count
        FROM vehicles v
        LEFT JOIN (
            SELECT vehicle_id, COUNT(*) AS held_count
            FROM bookings
            WHERE booking_status IN ('pending', 'confirmed', 'active')
            GROUP BY vehicle_id
        ) b ON b.vehicle_id = v.id
        ORDER BY v.id ASC
    ");

    if (is_array($rows)) {
        foreach ($rows as $r) {
            $units = max(0, (int)($r['units_available'] ?? 0));
            $avail_flag = ((int)($r['available'] ?? 1) === 1);
            $held = (int)($r['held_count'] ?? 0);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $pickup) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $return) && $return >= $pickup) {
                $held = swiftdrive_count_overlapping_bookings((int)$r['id'], $pickup, $return);
            }
            $vehicles[] = [
                'id'                  => (int)$r['id'],
                'make'                => (string)$r['make'],
                'model'               => (string)$r['model'],
                'registration_number' => (string)$r['registration_number'],
                'category'            => (string)$r['category'],
                'units_available'     => $units,
                'available_units'     => $units,
                'total_units'         => max($units + $held, $units),
                'held_count'          => $held,
                'available'           => $avail_flag ? 1 : 0,
                'availability_status' => ($avail_flag && $units > 0) ? 'available' : ($avail_flag ? 'unavailable' : 'inactive'),
            ];
        }
    }
}

echo json_encode(['ok' => true, 'vehicles' => $vehicles]);
