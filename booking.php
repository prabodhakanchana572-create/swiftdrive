<?php
/**
 * SwiftDrive Rentals - Vehicle Booking & Checkout
 * Negombo, Sri Lanka
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
if (file_exists(__DIR__ . '/includes/vehicle_availability.php')) {
    require_once __DIR__ . '/includes/vehicle_availability.php';
}
$helper_paths = [
    __DIR__ . '/includes/image_helper.php',
    __DIR__ . '/dashboards/image_helper.php',
];
foreach ($helper_paths as $hp) {
    if (file_exists($hp)) {
        require_once $hp;
        break;
    }
}

$is_checkout_page = true;
$page_title = 'Reserve Your Vehicle - SwiftDrive Rentals Checkout';

function resolve_booking_vehicle_image(string $raw_url, array $vehicle = []): string {
    if (function_exists('swiftdrive_resolve_image_src')) {
        return swiftdrive_resolve_image_src($raw_url, $vehicle, '');
    }
    $clean = ltrim(str_replace('\\', '/', trim($raw_url)), '/');
    return $clean !== '' ? $clean : 'assets/images/fleet/suzuki-alto.jpeg';
}

function swiftdrive_is_valid_ymd(string $date): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function swiftdrive_compute_rental_days(string $pickup_date, string $return_date): int {
    if (!swiftdrive_is_valid_ymd($pickup_date) || !swiftdrive_is_valid_ymd($return_date)) {
        return 1;
    }
    $p = DateTimeImmutable::createFromFormat('!Y-m-d', $pickup_date);
    $r = DateTimeImmutable::createFromFormat('!Y-m-d', $return_date);
    if (!$p || !$r || $r <= $p) {
        return 1;
    }
    return max(1, (int)$p->diff($r)->days);
}

/**
 * Counts overlapping bookings using half-open interval logic [pickup_date, return_date)
 * so same-day turnover (e.g., Booking A returns 2026-05-10, Booking B picks up 2026-05-10)
 * is allowed while true overlaps are blocked.
 */
function swiftdrive_count_booking_overlaps(int $vehicle_id, string $pickup_date, string $return_date): int {
    if (!has_db_connection() || $vehicle_id <= 0) {
        return 0;
    }
    if (!swiftdrive_is_valid_ymd($pickup_date) || !swiftdrive_is_valid_ymd($return_date)) {
        return 0;
    }

    // Normalize same-day rentals to 1 day window for overlap checks
    $effective_end = ($return_date <= $pickup_date)
        ? date('Y-m-d', strtotime($pickup_date . ' +1 day'))
        : $return_date;

    if (function_exists('swiftdrive_count_overlapping_bookings')) {
        $cnt = swiftdrive_count_overlapping_bookings($vehicle_id, $pickup_date, $effective_end);
        if (is_numeric($cnt)) {
            return (int)$cnt;
        }
    }

    $row = db_fetch_one(
        "SELECT COUNT(*) AS cnt
         FROM bookings
         WHERE vehicle_id = ?
           AND booking_status IN ('pending', 'confirmed', 'active')
           AND pickup_date < ?
           AND (CASE WHEN return_date <= pickup_date THEN DATE_ADD(pickup_date, INTERVAL 1 DAY) ELSE return_date END) > ?",
        "iss",
        [$vehicle_id, $effective_end, $pickup_date]
    );
    return (int)($row['cnt'] ?? 0);
}

$auth_user = is_logged_in() ? (current_user() ?? []) : [];
$session_uid = (int)($auth_user['id'] ?? 0);
if ($session_uid > 0 && has_db_connection()) {
    $db_user = db_fetch_one(
        "SELECT id, full_name, email, phone, driving_licence_number FROM users WHERE id = ? LIMIT 1",
        "i",
        [$session_uid]
    );
    if (is_array($db_user) && !empty($db_user)) {
        $auth_user = array_merge($auth_user, $db_user);
        $_SESSION['user']['full_name'] = (string)($db_user['full_name'] ?? ($auth_user['full_name'] ?? ''));
        $_SESSION['user']['email'] = (string)($db_user['email'] ?? ($auth_user['email'] ?? ''));
        if (!empty($db_user['driving_licence_number'])) {
            $_SESSION['user']['driving_licence_number'] = (string)$db_user['driving_licence_number'];
        }
    }
}

$prefill_name = trim((string)(
    $auth_user['full_name']
    ?? $auth_user['username']
    ?? $auth_user['name']
    ?? ''
));
$prefill_email = trim((string)($auth_user['email'] ?? ''));
$prefill_licence = trim((string)(
    $auth_user['driving_licence_number']
    ?? ($_SESSION['user_licence'] ?? '')
));

$vehicle_id = isset($_GET['vehicle_id']) ? (int)$_GET['vehicle_id'] : 2;
$pickup_date = trim((string)($_GET['pickup_date'] ?? date('Y-m-d', strtotime('+1 day'))));
$return_date = trim((string)($_GET['return_date'] ?? date('Y-m-d', strtotime('+4 days'))));
if (!swiftdrive_is_valid_ymd($pickup_date)) {
    $pickup_date = date('Y-m-d', strtotime('+1 day'));
}
if (!swiftdrive_is_valid_ymd($return_date)) {
    $return_date = date('Y-m-d', strtotime('+4 days'));
}

$branch_param = trim((string)($_GET['branch'] ?? 'Negombo City Branch'));
if (!in_array($branch_param, ['Negombo City Branch', 'BIA Bandaranaike International Airport'], true)) {
    $branch_param = 'Negombo City Branch';
}

$vehicle = null;
if (has_db_connection()) {
    $vehicle = db_fetch_one("SELECT * FROM vehicles WHERE id = ?", "i", [$vehicle_id]);
}

if (!$vehicle) {
    $fallback_vehicles = [
        1 => ['id'=>1, 'make'=>'Suzuki', 'model'=>'WagonR', 'category'=>'economy', 'transmission'=>'Automatic', 'fuel_type'=>'Hybrid', 'seats'=>4, 'price_per_day'=>6500.00, 'price_per_week'=>39000.00, 'image_url'=>'assets/images/fleet/suzuki-wagonr.jpeg', 'units_available'=>4],
        2 => ['id'=>2, 'make'=>'Toyota', 'model'=>'Corolla Axio', 'category'=>'economy', 'transmission'=>'Automatic', 'fuel_type'=>'Hybrid', 'seats'=>5, 'price_per_day'=>9500.00, 'price_per_week'=>57000.00, 'image_url'=>'assets/images/fleet/toyota-corolla-axio.jpeg', 'units_available'=>3],
        14 => ['id'=>14, 'make'=>'Suzuki', 'model'=>'Alto 800 LXi', 'category'=>'economy', 'transmission'=>'Manual', 'fuel_type'=>'Petrol', 'seats'=>4, 'price_per_day'=>5500.00, 'price_per_week'=>33000.00, 'image_url'=>'assets/images/fleet/suzuki-alto.jpeg', 'units_available'=>4],
        17 => ['id'=>17, 'make'=>'Land Rover', 'model'=>'Discovery', 'category'=>'luxury', 'transmission'=>'Automatic', 'fuel_type'=>'Diesel', 'seats'=>7, 'price_per_day'=>38000.00, 'price_per_week'=>228000.00, 'image_url'=>'assets/images/fleet/land-rover-discovery.jpeg', 'units_available'=>2],
        18 => ['id'=>18, 'make'=>'Tesla', 'model'=>'Model Y', 'category'=>'ev', 'transmission'=>'Automatic', 'fuel_type'=>'Electric', 'seats'=>5, 'price_per_day'=>26000.00, 'price_per_week'=>156000.00, 'image_url'=>'assets/images/fleet/tesla-model-y.jpeg', 'units_available'=>2],
    ];
    $vehicle = $fallback_vehicles[$vehicle_id] ?? $fallback_vehicles[2];
}

$vehicle_units = max(1, (int)($vehicle['units_available'] ?? $vehicle['available_units'] ?? 1));
$overlap_count = 0;
$has_conflict = false;
if (has_db_connection() && swiftdrive_is_valid_ymd($pickup_date) && swiftdrive_is_valid_ymd($return_date) && $return_date >= $pickup_date) {
    $overlap_count = swiftdrive_count_booking_overlaps((int)$vehicle['id'], $pickup_date, $return_date);
    $has_conflict = $overlap_count >= $vehicle_units;
}

$booked_ref_param = trim((string)($_GET['booked_ref'] ?? ''));
$booking_success = false;
$confirmed_ref = '';
$deposit_amount = 0.0;
$payment_status = 'unpaid';

if ($booked_ref_param !== '' && preg_match('/^SWD-\d{4}-[A-F0-9]{6}$/i', $booked_ref_param)) {
    $booking_success = true;
    $confirmed_ref = strtoupper($booked_ref_param);
    if (has_db_connection()) {
        $saved_b = db_fetch_one("SELECT booking_ref, total_amount, payment_status FROM bookings WHERE booking_ref = ? LIMIT 1", "s", [$confirmed_ref]);
        if ($saved_b) {
            $payment_status = (string)($saved_b['payment_status'] ?? 'unpaid');
            $deposit_amount = round((float)($saved_b['total_amount'] ?? 0) * 0.20, 2);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $redirect_target = 'booking.php?vehicle_id=' . (int)$vehicle['id'];

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: ' . $redirect_target, true, 303);
        exit;
    }

    $pickup_date = trim((string)($_POST['pickup_date'] ?? ''));
    $return_date = trim((string)($_POST['return_date'] ?? ''));
    $branch = trim((string)($_POST['pickup_branch'] ?? 'Negombo City Branch'));
    if (!in_array($branch, ['Negombo City Branch', 'BIA Bandaranaike International Airport'], true)) {
        $branch = 'Negombo City Branch';
    }
    $licence_no = trim((string)($_POST['driver_licence_number'] ?? ''));
    $driver_name = trim((string)($_POST['driver_name'] ?? ''));
    $driver_email = trim((string)($_POST['driver_email'] ?? ''));
    $payment_method = (string)($_POST['payment_method'] ?? 'pay_at_pickup');
    $super_cdw = isset($_POST['super_cdw']) ? 1 : 0;

    if ($driver_name === '') {
        $driver_name = $prefill_name;
    }
    if ($driver_email === '') {
        $driver_email = $prefill_email;
    }

    $errors = [];
    if (!swiftdrive_is_valid_ymd($pickup_date) || !swiftdrive_is_valid_ymd($return_date)) {
        $errors[] = 'Please select valid pick-up and return dates.';
    } elseif ($return_date < $pickup_date) {
        $errors[] = 'Return date cannot be earlier than pick-up date.';
    }
    if ($licence_no === '') {
        $errors[] = 'Please provide the main driver’s licence number.';
    }
    if ($driver_email === '' || !filter_var($driver_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid driver email address.';
    }
    if ($payment_method === 'simulate_failed_card') {
        $errors[] = 'Payment declined by issuing bank (simulated failed payment). No booking was created.';
    }

    if (empty($errors) && has_db_connection()) {
        $conn = function_exists('db_get_conn') ? db_get_conn() : null;
        $tx_started = false;
        if ($conn instanceof mysqli) {
            $tx_started = @$conn->begin_transaction();
        }

        try {
            $fresh_vehicle = db_fetch_one("SELECT * FROM vehicles WHERE id = ? FOR UPDATE", "i", [(int)$vehicle['id']]);
            $effective_units = max(1, (int)($fresh_vehicle['units_available'] ?? $fresh_vehicle['available_units'] ?? $vehicle_units));

            $overlap_count = swiftdrive_count_booking_overlaps((int)$vehicle['id'], $pickup_date, $return_date);
            if ($overlap_count >= $effective_units) {
                if ($tx_started && $conn instanceof mysqli) {
                    @$conn->rollback();
                }
                $errors[] = "Selected vehicle has no available units for {$pickup_date} to {$return_date} ({$overlap_count}/{$effective_units} booked). Please pick another date range.";
            } else {
                $session_user_id = is_logged_in() ? (int)(current_user()['id'] ?? 0) : 0;
                $user_id = $session_user_id;
                if ($user_id <= 0) {
                    $fallback_user = db_fetch_one("SELECT id FROM users ORDER BY id ASC LIMIT 1");
                    $user_id = (int)($fallback_user['id'] ?? 0);
                }

                if ($user_id <= 0) {
                    if ($tx_started && $conn instanceof mysqli) {
                        @$conn->rollback();
                    }
                    $errors[] = 'Please log in with a valid customer account before completing a booking.';
                } else {
                    $days = swiftdrive_compute_rental_days($pickup_date, $return_date);
                    $daily_rate = (float)($fresh_vehicle['price_per_day'] ?? $vehicle['price_per_day']) + ($super_cdw ? 2500.0 : 0.0);
                    $base_amount = round($days * $daily_rate, 2);
                    $total_amount = $base_amount;
                    $deposit_amount = round($total_amount * 0.20, 2);
                    $payment_status = ($payment_method === 'card_deposit_paid') ? 'paid' : 'unpaid';
                    $booking_ref = 'SWD-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));

                    // Inspect existing columns on bookings table
                    $col_rows = db_fetch_all("SELECT COLUMN_NAME AS column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'bookings'") ?: [];
                    $existing_cols = [];
                    foreach ($col_rows as $cr) {
                        $column_name = strtolower((string)($cr['column_name'] ?? $cr['COLUMN_NAME'] ?? ''));
                        if ($column_name !== '') {
                            $existing_cols[$column_name] = true;
                        }
                    }

                    // These columns are part of the core bookings schema and must
                    // always be inserted; metadata lookup is only for optional fields.
                    $cols = ['booking_ref', 'user_id', 'vehicle_id', 'pickup_branch', 'return_branch', 'pickup_date', 'return_date', 'total_days', 'daily_rate', 'total_amount', 'driver_licence_number', 'booking_status', 'payment_status'];
                    $placeholders = array_fill(0, count($cols), '?');
                    $types = 'siissssiddsss';
                    $params = [$booking_ref, $user_id, (int)$vehicle['id'], $branch, $branch, $pickup_date, $return_date, $days, $daily_rate, $total_amount, $licence_no, 'pending', $payment_status];

                    $add_optional_col = function (string $col, string $type, $val) use (&$cols, &$placeholders, &$types, &$params, $existing_cols) {
                        if (isset($existing_cols[strtolower($col)])) {
                            $cols[] = $col;
                            $placeholders[] = '?';
                            $types .= $type;
                            $params[] = $val;
                        }
                    };

                    $add_optional_col('base_amount', 'd', $base_amount);
                    $add_optional_col('deposit_amount', 'd', $deposit_amount);
                    $add_optional_col('payment_method', 's', $payment_method);

                    $insert_sql = "INSERT INTO bookings (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
                    $inserted = db_execute($insert_sql, $types, $params);

                    if ($inserted !== false) {
                        if (function_exists('swiftdrive_adjust_vehicle_units')) {
                            swiftdrive_adjust_vehicle_units((int)$vehicle['id'], 'none', 'pending');
                        }
                        if ($tx_started && $conn instanceof mysqli) {
                            @$conn->commit();
                        }
                        set_flash('success', "Booking confirmed! Reference: {$booking_ref} (20% refundable deposit: LKR " . number_format($deposit_amount, 0) . ")");
                        header('Location: booking.php?vehicle_id=' . (int)$vehicle['id'] . '&booked_ref=' . urlencode($booking_ref), true, 303);
                        exit;
                    } else {
                        $db_err = function_exists('db_last_error') ? db_last_error() : '';
                        if ($db_err === '' && $conn instanceof mysqli) {
                            $db_err = $conn->error;
                        }
                        if ($tx_started && $conn instanceof mysqli) {
                            @$conn->rollback();
                        }
                        error_log('SwiftDrive booking INSERT failed: ' . $db_err . ' | SQL: ' . $insert_sql);
                        $errors[] = 'Could not save booking due to a database error.' . ($db_err !== '' ? ' (' . htmlspecialchars($db_err) . ')' : ' Please try again.');
                    }
                }
            }
        } catch (Throwable $e) {
            if ($tx_started && $conn instanceof mysqli) {
                @$conn->rollback();
            }
            error_log('SwiftDrive booking exception: ' . $e->getMessage());
            $errors[] = 'Could not save booking due to a database error. (' . htmlspecialchars($e->getMessage()) . ')';
        }
    } elseif (empty($errors)) {
        $days = swiftdrive_compute_rental_days($pickup_date, $return_date);
        $daily_rate = (float)$vehicle['price_per_day'] + ($super_cdw ? 2500.0 : 0.0);
        $total_amount = $days * $daily_rate;
        $deposit_amount = round($total_amount * 0.20, 2);
        $booking_ref = 'SWD-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        set_flash('success', "Booking confirmed! Reference: {$booking_ref} (20% refundable deposit: LKR " . number_format($deposit_amount, 0) . ")");
        header('Location: booking.php?vehicle_id=' . (int)$vehicle['id'] . '&booked_ref=' . urlencode($booking_ref), true, 303);
        exit;
    }

    if (!empty($errors)) {
        set_flash('error', implode('<br>', $errors));
        header('Location: ' . $redirect_target, true, 303);
        exit;
    }
}

$init_days = swiftdrive_compute_rental_days($pickup_date, $return_date);
$init_total = $init_days * (float)$vehicle['price_per_day'];
$init_deposit = round($init_total * 0.20, 2);

require_once __DIR__ . '/includes/header.php';
?>
<main class="main-content py-4">
    <div class="container" style="max-width: 1080px;">
        <div class="mb-4">
            <a href="fleet.php" class="text-decoration-none d-inline-flex align-items-center text-secondary small fw-semibold mb-3">
                <i class="bi bi-arrow-left me-2"></i> Back to fleet
            </a>
            <h1 class="fw-bold mb-1" style="font-size: 2.2rem; color: #0f3b57;">Reserve your vehicle</h1>
            <p class="text-secondary mb-0">Confirm rental dates, Negombo/BIA branch, driver licence, and deposit option.</p>
        </div>

        <?php if ($booking_success): ?>
            <div class="card border-0 shadow-sm rounded-4 p-5 text-center bg-white my-4">
                <div class="mx-auto rounded-circle bg-success-subtle text-success p-3 d-flex align-items-center justify-content-center mb-3" style="width: 72px; height: 72px;">
                    <i class="bi bi-check2-circle fs-1"></i>
                </div>
                <h2 class="fw-bold text-dark mb-2">Reservation Confirmed!</h2>
                <p class="text-secondary mb-3">Payment status: <strong><?= htmlspecialchars(strtoupper($payment_status)) ?></strong> &bull; 20% Deposit: <strong>LKR <?= number_format($deposit_amount, 0) ?></strong></p>
                <div class="bg-light p-3 rounded-3 d-inline-block mx-auto mb-4 border">
                    <span class="text-muted small d-block">Booking Reference Number</span>
                    <strong class="fs-4 text-primary"><?= htmlspecialchars($confirmed_ref) ?></strong>
                </div>
                <div class="d-flex justify-content-center gap-3">
                    <a href="dashboards/customer.php" class="btn btn-primary px-4 py-2 rounded-pill">View in Customer Dashboard</a>
                    <a href="fleet.php" class="btn btn-outline-secondary px-4 py-2 rounded-pill">Browse More Vehicles</a>
                </div>
            </div>
        <?php else: ?>
            <form action="booking.php?vehicle_id=<?= (int)$vehicle['id'] ?>" method="POST" id="checkout_form">
                <?= csrf_field() ?>
                <input type="hidden" name="vehicle_id" id="vehicle_id" value="<?= (int)$vehicle['id'] ?>">
                <input type="hidden" name="pickup_branch" id="selected_branch_input" value="<?= htmlspecialchars($branch_param) ?>">

                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="checkout-step-card">
                            <div class="d-flex align-items-center mb-1">
                                <span class="step-num-badge">01</span>
                                <h3 class="step-card-title mb-0">Rental details</h3>
                            </div>
                            <p class="step-card-sub">Choose pick-up/return dates and Negombo or BIA branch.</p>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-secondary mb-1">Pickup date</label>
                                    <input type="date" class="form-control" id="pickup_date" name="pickup_date" value="<?= htmlspecialchars($pickup_date) ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-secondary mb-1">Return date</label>
                                    <input type="date" class="form-control" id="return_date" name="return_date" value="<?= htmlspecialchars($return_date) ?>" required>
                                </div>
                            </div>

                            <div class="booking-conflict-alert mb-3 <?= $has_conflict ? '' : 'd-none' ?>" id="booking_conflict_alert">
                                <div class="alert-icon"><i class="bi bi-exclamation-circle-fill"></i></div>
                                <div>
                                    <div class="alert-title">No units available for these dates</div>
                                    <p class="alert-text" id="booking_conflict_text">Choose different dates to avoid a double-booking conflict.</p>
                                </div>
                            </div>

                            <label class="form-label small fw-bold text-secondary mb-2">Pickup and return branch</label>
                            <div class="branch-picker-grid">
                                <div class="branch-radio-box <?= $branch_param === 'Negombo City Branch' ? 'selected' : '' ?>" data-branch="Negombo City Branch">
                                    <div class="branch-radio-content">
                                        <i class="bi bi-geo-alt-fill branch-icon"></i>
                                        <div>
                                            <div class="branch-name">Negombo</div>
                                            <div class="branch-subtext">City branch</div>
                                        </div>
                                    </div>
                                    <div class="branch-radio-indicator"></div>
                                </div>
                                <div class="branch-radio-box <?= $branch_param === 'BIA Bandaranaike International Airport' ? 'selected' : '' ?>" data-branch="BIA Bandaranaike International Airport">
                                    <div class="branch-radio-content">
                                        <i class="bi bi-airplane-fill branch-icon"></i>
                                        <div>
                                            <div class="branch-name">BIA</div>
                                            <div class="branch-subtext">Bandaranaike International Airport</div>
                                        </div>
                                    </div>
                                    <div class="branch-radio-indicator"></div>
                                </div>
                            </div>
                        </div>

                        <div class="checkout-step-card">
                            <div class="d-flex align-items-center mb-1">
                                <span class="step-num-badge">02</span>
                                <h3 class="step-card-title mb-0">Driver &amp; payment</h3>
                            </div>
                            <p class="step-card-sub">Licence verification, optional Super CDW, and deposit handling.</p>

                            <div class="mb-3">
                                <label for="driver_licence_number" class="form-label small fw-bold text-secondary">Driving licence number *</label>
                                <input type="text" class="form-control" id="driver_licence_number" name="driver_licence_number" value="<?= htmlspecialchars($_POST['driver_licence_number'] ?? $prefill_licence) ?>" placeholder="e.g. WP-B441902 or IDP" required>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-secondary">Full Name *</label>
                                    <input type="text" class="form-control" name="driver_name" value="<?= htmlspecialchars($_POST['driver_name'] ?? $prefill_name) ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-secondary">Email Address *</label>
                                    <input type="email" class="form-control" name="driver_email" value="<?= htmlspecialchars($_POST['driver_email'] ?? $prefill_email) ?>" required>
                                </div>
                            </div>

                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" id="super_cdw" name="super_cdw" value="1">
                                <label class="form-check-label small" for="super_cdw">
                                    Add <strong>Super CDW (Zero Excess)</strong> — +LKR 2,500 / day
                                </label>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-bold text-secondary">Deposit &amp; Payment Mode</label>
                                <select class="form-select" name="payment_method" id="payment_method">
                                    <option value="pay_at_pickup">Hold Booking — Pay 20% Deposit at Pickup</option>
                                    <option value="card_deposit_paid">Pay 20% Refundable Deposit Online Now</option>
                                    <option value="simulate_failed_card">Test Error Handling: Simulate Declined Card</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white sticky-top" style="top: 85px;">
                            <h5 class="fw-bold mb-3" style="color: #0f3b57;">Trip Summary</h5>
                            <div class="rounded-3 overflow-hidden bg-light p-2 mb-3 position-relative d-flex align-items-center justify-content-center" style="height: 160px;">
                                <?php $booking_img = resolve_booking_vehicle_image((string)($vehicle['image_url'] ?? ''), $vehicle); ?>
                                <img src="<?= htmlspecialchars($booking_img) ?>" alt="<?= htmlspecialchars($vehicle['make'] . ' ' . $vehicle['model']) ?>" class="w-100 h-100 object-fit-contain" onerror="this.onerror=null;this.src='assets/images/fleet/suzuki-alto.jpeg';">
                            </div>
                            <h4 class="fw-bold mb-1" id="selected_vehicle_title"><?= htmlspecialchars($vehicle['make'] . ' ' . $vehicle['model']) ?></h4>
                            <div class="text-muted small mb-3"><?= (int)$vehicle['seats'] ?> seats &bull; <?= htmlspecialchars($vehicle['transmission']) ?> &bull; <?= htmlspecialchars($vehicle['fuel_type']) ?></div>
                            <hr>
                            <div class="d-flex justify-content-between mb-2 small"><span>Daily Rate</span><strong id="summary_daily_rate">LKR <?= number_format((float)$vehicle['price_per_day'], 0) ?></strong></div>
                            <div class="d-flex justify-content-between mb-2 small"><span>Duration</span><strong id="summary_days"><?= $init_days ?> <?= $init_days === 1 ? 'Day' : 'Days' ?></strong></div>
                            <div class="d-flex justify-content-between mb-2 small"><span>Refundable Deposit (20%)</span><strong id="summary_deposit">LKR <?= number_format($init_deposit, 0) ?></strong></div>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <span class="fw-bold">Estimated Total</span>
                                <span class="fs-4 fw-bold text-primary" id="summary_total">LKR <?= number_format($init_total, 0) ?></span>
                            </div>
                            <button type="submit" class="btn btn-search-fleet w-100" id="btn_submit_booking" <?= $has_conflict ? 'disabled' : '' ?>>
                                <i class="bi bi-check2-circle fs-5"></i>
                                <span>Confirm Reservation</span>
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>
</main>

<script>
(() => {
    const BASE_DAILY_RATE = <?= (float)$vehicle['price_per_day'] ?>;
    const CDW_DAILY_ADD = 2500;
    const DEPOSIT_RATE = 0.20;
    const VEHICLE_ID = <?= (int)$vehicle['id'] ?>;
    const SERVER_CONFLICT = <?= $has_conflict ? 'true' : 'false' ?>;

    const pickupEl = document.getElementById('pickup_date');
    const returnEl = document.getElementById('return_date');
    const cdwEl = document.getElementById('super_cdw');
    const submitBtn = document.getElementById('btn_submit_booking');
    const conflictAlert = document.getElementById('booking_conflict_alert');
    const conflictText = document.getElementById('booking_conflict_text');

    const dailyDisplay = document.getElementById('summary_daily_rate');
    const daysDisplay = document.getElementById('summary_days');
    const depositDisplay = document.getElementById('summary_deposit');
    const totalDisplay = document.getElementById('summary_total');

    let availTimer = null;

    function parseUtcDate(val) {
        if (!val || !/^\d{4}-\d{2}-\d{2}$/.test(val)) return null;
        const [y, m, d] = val.split('-').map(Number);
        return Date.UTC(y, m - 1, d);
    }

    function setConflictState(isConflict, msg) {
        if (conflictAlert) {
            conflictAlert.classList.toggle('d-none', !isConflict);
        }
        if (conflictText && msg) {
            conflictText.textContent = msg;
        }
        if (submitBtn) {
            submitBtn.disabled = Boolean(isConflict);
        }
    }

    async function checkAvailabilityLive() {
        if (!pickupEl || !returnEl || !pickupEl.value || !returnEl.value) return;
        try {
            const url = `includes/api_fleet_availability.php?vehicle_id=${encodeURIComponent(VEHICLE_ID)}&pickup_date=${encodeURIComponent(pickupEl.value)}&return_date=${encodeURIComponent(returnEl.value)}`;
            const res = await fetch(url, { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (data && typeof data.available === 'boolean') {
                setConflictState(!data.available, data.message || 'Choose different dates to avoid a double-booking conflict.');
            }
        } catch (_) {
            // Keep server-rendered state if API is unreachable
        }
    }

    function recalcSummary() {
        if (!pickupEl || !returnEl) return;
        const pUtc = parseUtcDate(pickupEl.value);
        let rUtc = parseUtcDate(returnEl.value);
        if (pUtc === null || rUtc === null) return;

        if (rUtc < pUtc) {
            returnEl.value = pickupEl.value;
            rUtc = pUtc;
        }

        returnEl.min = pickupEl.value;

        const diffDays = Math.max(1, Math.round((rUtc - pUtc) / 86400000));
        const effectiveDaily = BASE_DAILY_RATE + (cdwEl && cdwEl.checked ? CDW_DAILY_ADD : 0);
        const total = Math.round(diffDays * effectiveDaily);
        const deposit = Math.round(total * DEPOSIT_RATE);

        if (dailyDisplay) dailyDisplay.textContent = 'LKR ' + effectiveDaily.toLocaleString('en-US');
        if (daysDisplay) daysDisplay.textContent = diffDays + (diffDays === 1 ? ' Day' : ' Days');
        if (depositDisplay) depositDisplay.textContent = 'LKR ' + deposit.toLocaleString('en-US');
        if (totalDisplay) totalDisplay.textContent = 'LKR ' + total.toLocaleString('en-US');

        clearTimeout(availTimer);
        availTimer = setTimeout(checkAvailabilityLive, 180);
    }

    document.querySelectorAll('.branch-radio-box').forEach(box => {
        box.addEventListener('click', () => {
            document.querySelectorAll('.branch-radio-box').forEach(b => b.classList.remove('selected'));
            box.classList.add('selected');
            const input = document.getElementById('selected_branch_input');
            if (input) input.value = box.dataset.branch || 'Negombo City Branch';
        });
    });

    ['change', 'input'].forEach(evt => {
        pickupEl?.addEventListener(evt, recalcSummary);
        returnEl?.addEventListener(evt, recalcSummary);
        cdwEl?.addEventListener(evt, recalcSummary);
    });

    if (SERVER_CONFLICT) {
        setConflictState(true, 'Choose different dates to avoid a double-booking conflict.');
    }

    document.addEventListener('DOMContentLoaded', recalcSummary);
    recalcSummary();
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
