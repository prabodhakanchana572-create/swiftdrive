<?php
/**
 * SwiftDrive Rentals - Fleet Manager Dashboard
 * Real-time Unit Increment / Decrement & Availability Control
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/image_helper.php';

require_role(['fleet_manager', 'staff', 'admin'], '../login.php');

$page_title = 'Fleet Manager - SwiftDrive Rentals';

function swiftdrive_detect_vehicle_cols(): array {
    $cols = [
        'has_units_available' => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'units_available'"),
        'has_avail_units'     => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'available_units'"),
        'has_total_units'     => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'total_units'"),
        'has_units'           => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'units'"),
        'has_available'       => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'available'"),
        'has_avail_status'    => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'availability_status'"),
        'has_status'          => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'status'"),
        'has_price_per_day'   => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'price_per_day'"),
        'has_daily_rate'      => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'daily_rate'"),
        'has_price_per_week'  => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'price_per_week'"),
        'has_weekly_rate'     => (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'weekly_rate'"),
    ];
    return $cols;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'restore_fuel_log') {
    if (verify_csrf_token($_POST['csrf_token'] ?? null) && has_db_connection()) {
        $log_id = (int)($_POST['fuel_log_id'] ?? 0);
        $log_row = db_fetch_one("SELECT id, booking_id, vehicle_id, restored_at FROM fuel_logs WHERE id = ?", "i", [$log_id]);
        if ($log_row && empty($log_row['restored_at'])) {
            $vid_target = (int)$log_row['vehicle_id'];
            db_execute("UPDATE fuel_logs SET restored_at = NOW(), log_type = 'return_check', fuel_pct = 100 WHERE id = ?", "i", [$log_id]);
            $v_row = db_fetch_one("SELECT * FROM vehicles WHERE id = ?", "i", [$vid_target]);
            if ($v_row) {
                $has_ua = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'units_available'");
                $has_au = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'available_units'");
                $has_av = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'available'");
                $has_tu = (bool)db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'total_units'");
                $cur_u = $has_ua ? (int)($v_row['units_available'] ?? 0) : ($has_au ? (int)($v_row['available_units'] ?? 0) : 0);
                $max_u = $has_tu ? (int)($v_row['total_units'] ?? 0) : 0;
                $next_u = $cur_u + 1;
                if ($max_u > 0 && $next_u > $max_u) {
                    $next_u = $max_u;
                }
                $sets = []; $types = ''; $params = [];
                if ($has_ua) { $sets[] = 'units_available = ?'; $types .= 'i'; $params[] = $next_u; }
                if ($has_au) { $sets[] = 'available_units = ?'; $types .= 'i'; $params[] = $next_u; }
                if ($has_av) { $sets[] = 'available = 1'; }
                if (!empty($sets)) {
                    $types .= 'i'; $params[] = $vid_target;
                    db_execute("UPDATE vehicles SET " . implode(', ', $sets) . " WHERE id = ?", $types, $params);
                }
                $v_label = trim((string)($v_row['make'] ?? '') . ' ' . (string)($v_row['model'] ?? ''));
                set_flash('success', "Restored {$v_label} to fleet inventory ({$next_u} unit(s) available). Row removed from Fleet Manager queue; Admin panel updated to Restored.");
            } else {
                set_flash('success', "Vehicle restored to fleet. Row removed from Fleet Manager queue; Admin panel updated to Restored.");
            }
        } else {
            set_flash('error', "Fuel log #{$log_id} was already restored.");
        }
    }
    header('Location: fleet_manage.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax']) && $_POST['ajax'] === '1') {
    header('Content-Type: application/json; charset=utf-8');

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid security token. Please refresh the page.']);
        exit;
    }

    if (!has_db_connection()) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Database connection unavailable.']);
        exit;
    }

    $v_id = (int)($_POST['vehicle_id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');

    if ($v_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid vehicle ID.']);
        exit;
    }

    $cols = swiftdrive_detect_vehicle_cols();
    $vehicle = db_fetch_one("SELECT * FROM vehicles WHERE id = ?", "i", [$v_id]);
    if (!$vehicle) {
        echo json_encode(['ok' => false, 'error' => 'Vehicle not found.']);
        exit;
    }

    $current_units = 0;
    if ($cols['has_units_available']) {
        $current_units = (int)($vehicle['units_available'] ?? 0);
    } elseif ($cols['has_avail_units']) {
        $current_units = (int)($vehicle['available_units'] ?? 0);
    } elseif ($cols['has_total_units']) {
        $current_units = (int)($vehicle['total_units'] ?? 0);
    } elseif ($cols['has_units']) {
        $current_units = (int)($vehicle['units'] ?? 0);
    }

    if ($action === 'adjust_units') {
        $delta = (int)($_POST['delta'] ?? 0);
        $set_exact = isset($_POST['exact_units']) && $_POST['exact_units'] !== '' ? (int)$_POST['exact_units'] : null;
        $new_units = ($set_exact !== null) ? max(0, $set_exact) : max(0, $current_units + $delta);

        $sets = [];
        $types = '';
        $params = [];

        if ($cols['has_units_available']) {
            $sets[] = 'units_available = ?';
            $types .= 'i';
            $params[] = $new_units;
        }
        if ($cols['has_avail_units']) {
            $sets[] = 'available_units = ?';
            $types .= 'i';
            $params[] = $new_units;
        }
        if ($cols['has_total_units']) {
            $cur_total = (int)($vehicle['total_units'] ?? $current_units);
            $new_total = max($new_units, $cur_total + $delta);
            $sets[] = 'total_units = ?';
            $types .= 'i';
            $params[] = $new_total;
        }
        if (!$cols['has_units_available'] && !$cols['has_avail_units'] && !$cols['has_total_units'] && $cols['has_units']) {
            $sets[] = 'units = ?';
            $types .= 'i';
            $params[] = $new_units;
        }

        $is_avail = $new_units > 0;
        $new_status = $is_avail ? 'available' : 'unavailable';

        if ($cols['has_available']) {
            $sets[] = 'available = ?';
            $types .= 'i';
            $params[] = $is_avail ? 1 : 0;
        }
        if ($cols['has_avail_status']) {
            $sets[] = 'availability_status = ?';
            $types .= 's';
            $params[] = $new_status;
        } elseif ($cols['has_status']) {
            $sets[] = 'status = ?';
            $types .= 's';
            $params[] = $new_status;
        }

        if (!empty($sets)) {
            $types .= 'i';
            $params[] = $v_id;
            db_execute("UPDATE vehicles SET " . implode(', ', $sets) . " WHERE id = ?", $types, $params);
        }

        $hold_row = db_fetch_one("
            SELECT COUNT(*) AS held_count
            FROM bookings
            WHERE vehicle_id = ? AND booking_status IN ('pending', 'confirmed', 'active')
        ", "i", [$v_id]);
        $held_units = (int)($hold_row['held_count'] ?? 0);
        $total_display = max($new_units + $held_units, (int)($vehicle['total_units'] ?? 0), $new_units);

        echo json_encode([
            'ok' => true,
            'vehicle_id' => $v_id,
            'units' => $new_units,
            'units_available' => $new_units,
            'total_units' => $total_display,
            'held_units' => $held_units,
            'available' => $is_avail ? 1 : 0,
            'status' => $new_status,
            'label' => $new_units . ' / ' . $total_display,
        ]);
        exit;
    }

    if ($action === 'toggle_status') {
        $cur_avail = $cols['has_available']
            ? ((int)($vehicle['available'] ?? 1) === 1)
            : (strtolower((string)($vehicle['availability_status'] ?? ($vehicle['status'] ?? 'available'))) === 'available');
        $next_avail = !$cur_avail;
        $new_units = $next_avail ? max(1, $current_units) : 0;
        $new_status = $next_avail ? 'available' : 'inactive';

        $sets = [];
        $types = '';
        $params = [];

        if ($cols['has_available']) {
            $sets[] = 'available = ?';
            $types .= 'i';
            $params[] = $next_avail ? 1 : 0;
        }
        if ($cols['has_units_available']) {
            $sets[] = 'units_available = ?';
            $types .= 'i';
            $params[] = $new_units;
        }
        if ($cols['has_avail_units']) {
            $sets[] = 'available_units = ?';
            $types .= 'i';
            $params[] = $new_units;
        }
        if ($cols['has_avail_status']) {
            $sets[] = 'availability_status = ?';
            $types .= 's';
            $params[] = $new_status;
        } elseif ($cols['has_status']) {
            $sets[] = 'status = ?';
            $types .= 's';
            $params[] = $new_status;
        }

        if (!empty($sets)) {
            $types .= 'i';
            $params[] = $v_id;
            db_execute("UPDATE vehicles SET " . implode(', ', $sets) . " WHERE id = ?", $types, $params);
        }

        $hold_row = db_fetch_one("
            SELECT COUNT(*) AS held_count
            FROM bookings
            WHERE vehicle_id = ? AND booking_status IN ('pending', 'confirmed', 'active')
        ", "i", [$v_id]);
        $held_units = (int)($hold_row['held_count'] ?? 0);
        $total_display = max($new_units + $held_units, (int)($vehicle['total_units'] ?? 0), $new_units);

        echo json_encode([
            'ok' => true,
            'vehicle_id' => $v_id,
            'units' => $new_units,
            'units_available' => $new_units,
            'total_units' => $total_display,
            'held_units' => $held_units,
            'available' => $next_avail ? 1 : 0,
            'status' => $new_status,
        ]);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
    exit;
}

$vehicles = [];
$active_holds_by_vehicle = [];
if (has_db_connection()) {
    $has_reports = (bool)db_fetch_one("SHOW TABLES LIKE 'vehicle_condition_reports'");
    if ($has_reports) {
        $vehicles = db_fetch_all("
            SELECT v.*, COUNT(r.id) AS inspection_count
            FROM vehicles v
            LEFT JOIN vehicle_condition_reports r ON r.vehicle_id = v.id
            GROUP BY v.id
            ORDER BY v.id ASC
        ");
    } else {
        $vehicles = db_fetch_all("SELECT v.*, 0 AS inspection_count FROM vehicles v ORDER BY v.id ASC");
    }

    $hold_rows = db_fetch_all("
        SELECT vehicle_id, COUNT(*) AS held_count
        FROM bookings
        WHERE booking_status IN ('pending', 'confirmed', 'active')
        GROUP BY vehicle_id
    ");
    if (is_array($hold_rows)) {
        foreach ($hold_rows as $hr) {
            $active_holds_by_vehicle[(int)($hr['vehicle_id'] ?? 0)] = (int)($hr['held_count'] ?? 0);
        }
    }
}

$fuel_logs = [];
if (has_db_connection()) {
    $has_fl = (bool)db_fetch_one("SHOW TABLES LIKE 'fuel_logs'");
    if ($has_fl) {
        $has_rest = (bool)db_fetch_one("SHOW COLUMNS FROM fuel_logs LIKE 'restored_at'");
        $where_sql = $has_rest ? "WHERE fl.restored_at IS NULL" : "";
        $fuel_logs = db_fetch_all("
            SELECT fl.id, fl.vehicle_id, fl.log_type, fl.liters, fl.station_or_note, fl.created_at,
                   v.make, v.model, v.registration_number
            FROM fuel_logs fl
            JOIN vehicles v ON fl.vehicle_id = v.id
            {$where_sql}
            ORDER BY fl.id DESC
            LIMIT 25
        ") ?: [];
    }
}

$csrf_token = function_exists('csrf_token') ? csrf_token() : ($_SESSION['csrf_token'] ?? '');

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.fleet-mgr-card {
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #ffffff;
    box-shadow: 0 8px 24px rgba(15, 59, 87, 0.05);
    overflow: hidden;
}
.unit-stepper {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 999px;
    padding: 3px 6px;
}
.unit-stepper .btn-step {
    width: 30px;
    height: 30px;
    min-width: 30px;
    padding: 0;
    border-radius: 50% !important;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    line-height: 1;
    flex-shrink: 0;
}
.unit-count-badge {
    min-width: 68px;
    text-align: center;
    font-weight: 700;
    font-size: 0.85rem;
    color: #0f3b57;
}
.status-pill-available {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}
.status-pill-unavailable,
.status-pill-inactive {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}
.toast-live {
    position: fixed;
    bottom: 24px;
    right: 24px;
    z-index: 1080;
    min-width: 260px;
}
</style>

<main class="main-content py-4">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-3 border-bottom">
            <div>
                <span class="badge bg-primary-subtle text-primary border px-3 py-1 rounded-pill small fw-bold mb-1">FLEET MANAGEMENT</span>
                <h1 class="fw-bold mb-1" style="color: #0f3b57;">Vehicle Inventory &amp; Live Availability</h1>
                <p class="text-secondary mb-0">Increase or decrease vehicle units with real-time updates reflected across the fleet listing.</p>
            </div>
            <div class="mt-3 mt-md-0 d-flex gap-2">
                <?php if (has_role('admin')): ?>
                    <a href="admin.php" class="btn btn-outline-danger rounded-pill px-3"><i class="bi bi-speedometer2 me-1"></i> Super Admin</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="fleet-mgr-card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Vehicle</th>
                            <th>Category</th>
                            <th>Daily / Weekly Rate</th>
                            <th class="text-center">Units</th>
                            <th class="text-center">Inspections</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vehicles as $v): ?>
                            <?php
                                $vid = (int)($v['id'] ?? 0);
                                $held_units = (int)($active_holds_by_vehicle[$vid] ?? 0);

                                if (isset($v['units_available'])) {
                                    $units = max(0, (int)$v['units_available']);
                                } elseif (isset($v['available_units'])) {
                                    $units = max(0, (int)$v['available_units']);
                                } elseif (isset($v['total_units'])) {
                                    $units = max(0, (int)$v['total_units']);
                                } else {
                                    $units = 0;
                                }

                                $total_fleet_units = max(
                                    $units + $held_units,
                                    isset($v['total_units']) ? (int)$v['total_units'] : 0,
                                    $units
                                );

                                $db_avail_flag = isset($v['available']) ? ((int)$v['available'] === 1) : true;
                                $raw_status = strtolower((string)($v['availability_status'] ?? ($v['status'] ?? '')));
                                if (!$db_avail_flag || $raw_status === 'inactive') {
                                    $status = 'inactive';
                                    $is_avail = false;
                                } elseif ($units > 0) {
                                    $status = 'available';
                                    $is_avail = true;
                                } else {
                                    $status = 'unavailable';
                                    $is_avail = false;
                                }

                                $img_src = swiftdrive_resolve_image_src((string)($v['image_url'] ?? ''), ['make' => $v['make'] ?? '', 'model' => $v['model'] ?? ''], '../');
                                $daily = (float)($v['price_per_day'] ?? ($v['daily_rate'] ?? 0));
                                $weekly = isset($v['price_per_week']) && (float)$v['price_per_week'] > 0
                                    ? (float)$v['price_per_week']
                                    : (isset($v['weekly_rate']) && (float)$v['weekly_rate'] > 0 ? (float)$v['weekly_rate'] : ($daily * 6));
                            ?>
                            <tr data-vehicle-id="<?= $vid ?>">
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <img src="<?= htmlspecialchars($img_src) ?>"
                                             alt="<?= htmlspecialchars(($v['make'] ?? '') . ' ' . ($v['model'] ?? '')) ?>"
                                             style="width: 68px; height: 46px; object-fit: cover;"
                                             class="rounded-3 border bg-light"
                                             onerror="this.onerror=null;this.src='../assets/images/fleet/suzuki-alto.jpeg';">
                                        <div>
                                            <div class="fw-bold text-dark">
                                                <?= htmlspecialchars(($v['make'] ?? '') . ' ' . ($v['model'] ?? '')) ?>
                                                <?php if (!empty($v['year'])): ?>
                                                    (<?= (int)$v['year'] ?>)
                                                <?php endif; ?>
                                            </div>
                                            <div class="small text-secondary">
                                                <?= htmlspecialchars(($v['transmission'] ?? 'Automatic') . ' • ' . ($v['fuel_type'] ?? 'Hybrid') . ' • ' . ((int)($v['seats'] ?? 5)) . ' Seats') ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="badge bg-light text-dark border text-uppercase"><?= htmlspecialchars((string)($v['category'] ?? 'Fleet')) ?></span></td>
                                <td>
                                    <div class="fw-bold text-dark">LKR <?= number_format($daily, 0) ?>/day</div>
                                    <div class="small text-muted">LKR <?= number_format($weekly, 0) ?>/wk</div>
                                </td>
                                <td class="text-center">
                                    <div class="unit-stepper mx-auto">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger btn-step btn-unit-delta"
                                                data-vehicle-id="<?= $vid ?>"
                                                data-delta="-1"
                                                title="Decrease 1 unit"
                                                <?= $units <= 0 ? 'disabled' : '' ?>>&minus;</button>
                                        <span class="unit-count-badge" id="units-label-<?= $vid ?>" data-total="<?= $total_fleet_units ?>">
                                            <?= $units ?> / <?= $total_fleet_units ?>
                                        </span>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-success btn-step btn-unit-delta"
                                                data-vehicle-id="<?= $vid ?>"
                                                data-delta="1"
                                                title="Increase 1 unit">+</button>
                                    </div>
                                    <?php if ($held_units > 0): ?>
                                        <div class="small text-muted mt-1"><?= $held_units ?> booked</div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-info-subtle text-info border"><?= (int)($v['inspection_count'] ?? 0) ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge rounded-pill px-3 py-2 <?= $is_avail ? 'status-pill-available' : 'status-pill-inactive' ?>"
                                          id="status-badge-<?= $vid ?>">
                                        <i class="bi <?= $is_avail ? 'bi-check-circle' : 'bi-x-circle' ?> me-1"></i>
                                        <?= $is_avail ? 'Available' : ucfirst($status) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button type="button"
                                            class="btn btn-sm <?= $is_avail ? 'btn-outline-secondary' : 'btn-outline-success' ?> rounded-pill px-3 btn-toggle-status"
                                            data-vehicle-id="<?= $vid ?>"
                                            id="toggle-btn-<?= $vid ?>">
                                        <?= $is_avail ? 'Mark Inactive' : 'Mark Available' ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="fleet-mgr-card mt-4 p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h4 class="fw-bold mb-0" style="color: #0f3b57;">Pending Vehicle Restore Queue</h4>
                    <div class="small text-muted">Fleet Manager view (no receipt costs). Restoring a vehicle returns it to service and automatically removes the row here; Admin panel records it as <strong>Restored</strong>.</div>
                </div>
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill">Pending: <?= count($fuel_logs) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Vehicle Model</th>
                            <th>Reg #</th>
                            <th>Liters</th>
                            <th>Depot Note</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($fuel_logs)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">No vehicles waiting for restore.</td></tr>
                        <?php else: ?>
                            <?php foreach ($fuel_logs as $fl): ?>
                                <tr>
                                    <td class="fw-semibold"><?= htmlspecialchars($fl['make'] . ' ' . $fl['model']) ?></td>
                                    <td class="font-monospace small"><?= htmlspecialchars($fl['registration_number']) ?></td>
                                    <td><?= $fl['liters'] !== null ? number_format((float)$fl['liters'], 1) . ' L' : '&mdash;' ?></td>
                                    <?php
                                        $raw_note = (string)($fl['station_or_note'] ?? '');
                                        $clean_note = preg_replace('/\s*\(Reg:\s*[^\|\)]+(?:\s*\|\s*([^\)]+))?\)/i', ' ($1)', $raw_note);
                                        $clean_note = preg_replace('/\s*\(\s*\)/', '', (string)$clean_note);
                                        $clean_note = trim((string)$clean_note);
                                    ?>
                                    <td class="small text-muted"><?= htmlspecialchars($clean_note) ?></td>
                                    <td class="text-end">
                                        <form method="POST" action="fleet_manage.php" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="restore_fuel_log">
                                            <input type="hidden" name="fuel_log_id" value="<?= (int)$fl['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-success rounded-pill px-3">Restore Vehicle</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="d-flex justify-content-end mt-4">
            <a href="../fleet.php" class="btn btn-outline-primary rounded-pill px-3"><i class="bi bi-car-front me-1"></i> View Public Fleet</a>
        </div>
    </div>
</main>

<div id="liveToast" class="toast-live alert alert-success shadow rounded-4 py-2 px-3 d-none mb-0" role="status"></div>

<script>
(() => {
    const csrfToken = <?= json_encode($csrf_token) ?>;
    const toast = document.getElementById('liveToast');
    let toastTimer = null;

    function showToast(msg, isError = false) {
        if (!toast) return;
        toast.className = 'toast-live alert shadow rounded-4 py-2 px-3 mb-0 ' + (isError ? 'alert-danger' : 'alert-success');
        toast.textContent = msg;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.add('d-none'), 2400);
    }

    function applyVehicleUI(vid, units, status, totalUnits = null) {
        const unitsLabel = document.getElementById('units-label-' + vid);
        const statusBadge = document.getElementById('status-badge-' + vid);
        const toggleBtn = document.getElementById('toggle-btn-' + vid);
        const row = document.querySelector('tr[data-vehicle-id="' + vid + '"]');
        const minusBtn = row ? row.querySelector('.btn-unit-delta[data-delta="-1"]') : null;

        if (unitsLabel) {
            const curTotal = totalUnits !== null ? Number(totalUnits) : Math.max(Number(unitsLabel.dataset.total || units), Number(units));
            unitsLabel.dataset.total = String(curTotal);
            unitsLabel.textContent = units + ' / ' + curTotal;
        }
        if (minusBtn) {
            minusBtn.disabled = units <= 0;
        }
        const isAvail = (status === 'available' && units > 0);
        if (statusBadge) {
            statusBadge.className = 'badge rounded-pill px-3 py-2 ' + (isAvail ? 'status-pill-available' : 'status-pill-inactive');
            statusBadge.innerHTML = '<i class="bi ' + (isAvail ? 'bi-check-circle' : 'bi-x-circle') + ' me-1"></i> ' + (isAvail ? 'Available' : (status.charAt(0).toUpperCase() + status.slice(1)));
        }
        if (toggleBtn) {
            toggleBtn.className = 'btn btn-sm ' + (isAvail ? 'btn-outline-secondary' : 'btn-outline-success') + ' rounded-pill px-3 btn-toggle-status';
            toggleBtn.textContent = isAvail ? 'Mark Inactive' : 'Mark Available';
        }
    }

    async function postUpdate(payload) {
        const body = new URLSearchParams({
            ajax: '1',
            csrf_token: csrfToken,
            ...payload
        });
        const res = await fetch('fleet_manage.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
            body: body.toString()
        });
        return res.json();
    }

    document.querySelectorAll('.btn-unit-delta').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const vid = btn.dataset.vehicleId;
            const delta = btn.dataset.delta;
            btn.disabled = true;
            try {
                const data = await postUpdate({ action: 'adjust_units', vehicle_id: vid, delta });
                if (data.ok) {
                    applyVehicleUI(vid, Number(data.units), String(data.status), data.total_units !== undefined ? Number(data.total_units) : null);
                    showToast('Updated to ' + data.units + ' unit(s) — live across fleet.');
                } else {
                    showToast(data.error || 'Could not update units.', true);
                }
            } catch (_) {
                showToast('Network error updating units.', true);
            } finally {
                const label = document.getElementById('units-label-' + vid);
                const cur = label ? parseInt(label.textContent, 10) : 0;
                const row = document.querySelector('tr[data-vehicle-id="' + vid + '"]');
                const minusBtn = row ? row.querySelector('.btn-unit-delta[data-delta="-1"]') : null;
                const plusBtn = row ? row.querySelector('.btn-unit-delta[data-delta="1"]') : null;
                if (minusBtn) minusBtn.disabled = cur <= 0;
                if (plusBtn) plusBtn.disabled = false;
            }
        });
    });

    document.querySelectorAll('.btn-toggle-status').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const vid = btn.dataset.vehicleId;
            btn.disabled = true;
            try {
                const data = await postUpdate({ action: 'toggle_status', vehicle_id: vid });
                if (data.ok) {
                    applyVehicleUI(vid, Number(data.units), String(data.status), data.total_units !== undefined ? Number(data.total_units) : null);
                    showToast('Status changed to ' + String(data.status).toUpperCase());
                } else {
                    showToast(data.error || 'Could not toggle status.', true);
                }
            } catch (_) {
                showToast('Network error updating status.', true);
            } finally {
                btn.disabled = false;
            }
        });
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
