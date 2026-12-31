<?php
/**
 * SwiftDrive Rentals - Super Admin Control Panel
 * KPI Analytics, Booking Management, Fleet Units, Rates & Reviews Overview
 */

require_once __DIR__ . '/../config/db.php';
if (file_exists(__DIR__ . '/../includes/vehicle_availability.php')) { require_once __DIR__ . '/../includes/vehicle_availability.php'; }
require_once __DIR__ . '/../includes/auth.php';

$calc_path = __DIR__ . '/../includes/rental_calculator.php';
if (file_exists($calc_path)) {
    require_once $calc_path;
}

$rates_override_file = __DIR__ . '/../config/rates_override.php';

require_role(['admin'], '../login.php');

$page_title = 'Super Admin Dashboard - SwiftDrive Rentals';
$flash_msg = '';
$flash_type = 'success';
$rates_just_saved = false;

function swiftdrive_admin_has_table(string $table): bool {
    $row = db_fetch_one(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1",
        "s",
        [$table]
    );
    return (bool)$row;
}

function swiftdrive_admin_has_col(string $table, string $col): bool {
    $row = db_fetch_one(
        "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1",
        "ss",
        [$table, $col]
    );
    return (bool)$row;
}

$current_rates = function_exists('swiftdrive_load_merged_rates')
    ? swiftdrive_load_merged_rates(true)
    : [
        'free_km_per_day'        => defined('SWIFTDRIVE_FREE_KM_PER_DAY') ? (float)SWIFTDRIVE_FREE_KM_PER_DAY : 150.0,
        'extra_km_rate_lkr'      => defined('SWIFTDRIVE_EXTRA_KM_RATE_LKR') ? (float)SWIFTDRIVE_EXTRA_KM_RATE_LKR : 65.0,
        'fuel_penalty_per_pct'   => defined('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR') ? (float)SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR : 350.0,
        'grace_period_mins'      => defined('SWIFTDRIVE_GRACE_PERIOD_MINS') ? (int)SWIFTDRIVE_GRACE_PERIOD_MINS : 30,
        'late_penalty_per_hour'  => defined('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR') ? (float)SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR : 1200.0,
        'super_cdw_daily_lkr'    => defined('SWIFTDRIVE_SUPER_CDW_DAILY_LKR') ? (float)SWIFTDRIVE_SUPER_CDW_DAILY_LKR : 2500.0,
        'deposit_rate_pct'       => defined('SWIFTDRIVE_DEPOSIT_RATE_PCT') ? (float)SWIFTDRIVE_DEPOSIT_RATE_PCT : 20.0,
    ];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_db_connection()) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flash_msg = 'Invalid security token. Please refresh and try again.';
        $flash_type = 'danger';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'update_booking_status') {
            $booking_id = (int)($_POST['booking_id'] ?? 0);
            $new_status = strtolower(trim((string)($_POST['booking_status'] ?? 'pending')));
            $allowed = ['pending', 'confirmed', 'active', 'completed', 'cancelled'];
            if ($booking_id > 0 && in_array($new_status, $allowed, true)) {
                $existing = db_fetch_one("SELECT id, vehicle_id, booking_status FROM bookings WHERE id = ?", "i", [$booking_id]);
                if ($existing) {
                    $old_status = strtolower((string)($existing['booking_status'] ?? 'pending'));
                    $vehicle_id = (int)($existing['vehicle_id'] ?? 0);
                    db_execute("UPDATE bookings SET booking_status = ? WHERE id = ?", "si", [$new_status, $booking_id]);
                    if ($vehicle_id > 0 && function_exists('swiftdrive_adjust_vehicle_units')) {
                        swiftdrive_adjust_vehicle_units($vehicle_id, $old_status, $new_status);
                    }
                    $flash_msg = "Booking #{$booking_id} updated to " . strtoupper($new_status) . " and fleet units synced.";
                }
            }
        } elseif ($action === 'delete_booking') {
            $booking_id = (int)($_POST['booking_id'] ?? 0);
            if ($booking_id > 0) {
                $existing = db_fetch_one("SELECT id, vehicle_id, booking_status FROM bookings WHERE id = ?", "i", [$booking_id]);
                db_execute("DELETE FROM bookings WHERE id = ?", "i", [$booking_id]);
                if ($existing && (int)($existing['vehicle_id'] ?? 0) > 0 && function_exists('swiftdrive_adjust_vehicle_units')) {
                    swiftdrive_adjust_vehicle_units((int)$existing['vehicle_id'], (string)($existing['booking_status'] ?? 'pending'), 'cancelled');
                }
                $flash_msg = "Booking #{$booking_id} deleted and fleet units synced.";
                $flash_type = 'warning';
            }
        } elseif ($action === 'adjust_vehicle_units') {
            $vehicle_id = (int)($_POST['vehicle_id'] ?? 0);
            $delta = (int)($_POST['delta'] ?? 0);
            if ($vehicle_id > 0 && $delta !== 0) {
                $v = db_fetch_one("SELECT * FROM vehicles WHERE id = ?", "i", [$vehicle_id]);
                if ($v) {
                    $has_units_avail = swiftdrive_admin_has_col('vehicles', 'units_available');
                    $has_avail_units = swiftdrive_admin_has_col('vehicles', 'available_units');
                    $has_available   = swiftdrive_admin_has_col('vehicles', 'available');
                    $cur = $has_units_avail ? (int)($v['units_available'] ?? 0) : (int)($v['available_units'] ?? 0);
                    $next_units = max(0, $cur + $delta);

                    $sets = [];
                    $types = '';
                    $params = [];
                    if ($has_units_avail) { $sets[] = 'units_available = ?'; $types .= 'i'; $params[] = $next_units; }
                    if ($has_avail_units) { $sets[] = 'available_units = ?'; $types .= 'i'; $params[] = $next_units; }
                    if ($has_available)   { $sets[] = 'available = ?';       $types .= 'i'; $params[] = $next_units > 0 ? 1 : 0; }
                    if (!empty($sets)) {
                        $types .= 'i';
                        $params[] = $vehicle_id;
                        db_execute("UPDATE vehicles SET " . implode(', ', $sets) . " WHERE id = ?", $types, $params);
                    }
                    $flash_msg = "Updated vehicle #{$vehicle_id} to {$next_units} available unit(s).";
                }
            }
        } elseif ($action === 'mark_inquiry_read') {
            $inq_id = (int)($_POST['inquiry_id'] ?? 0);
            if ($inq_id > 0 && swiftdrive_admin_has_table('inquiries')) {
                if (swiftdrive_admin_has_col('inquiries', 'status')) {
                    db_execute("UPDATE inquiries SET status = 'read' WHERE id = ?", "i", [$inq_id]);
                } elseif (swiftdrive_admin_has_col('inquiries', 'is_read')) {
                    db_execute("UPDATE inquiries SET is_read = 1 WHERE id = ?", "i", [$inq_id]);
                }
                $flash_msg = "Inquiry #{$inq_id} marked as read.";
            }
        } elseif ($action === 'toggle_review_approval') {
            $rev_id = (int)($_POST['review_id'] ?? 0);
            if ($rev_id > 0 && swiftdrive_admin_has_table('reviews') && swiftdrive_admin_has_col('reviews', 'is_approved')) {
                db_execute("UPDATE reviews SET is_approved = CASE WHEN is_approved = 1 THEN 0 ELSE 1 END WHERE id = ?", "i", [$rev_id]);
                $flash_msg = "Review #{$rev_id} approval status updated.";
            }
        } elseif ($action === 'delete_review') {
            $rev_id = (int)($_POST['review_id'] ?? 0);
            if ($rev_id > 0 && swiftdrive_admin_has_table('reviews')) {
                db_execute("DELETE FROM reviews WHERE id = ?", "i", [$rev_id]);
                $flash_msg = "Review #{$rev_id} deleted.";
                $flash_type = 'warning';
            }
        } elseif ($action === 'update_latest_rates') {
            $rates_payload = [
                'free_km_per_day'       => $_POST['free_km_per_day'] ?? $current_rates['free_km_per_day'],
                'extra_km_rate_lkr'     => $_POST['extra_km_rate_lkr'] ?? $current_rates['extra_km_rate_lkr'],
                'fuel_penalty_per_pct'  => $_POST['fuel_penalty_per_pct'] ?? $current_rates['fuel_penalty_per_pct'],
                'grace_period_mins'     => $_POST['grace_period_mins'] ?? $current_rates['grace_period_mins'],
                'late_penalty_per_hour' => $_POST['late_penalty_per_hour'] ?? $current_rates['late_penalty_per_hour'],
                'super_cdw_daily_lkr'   => $_POST['super_cdw_daily_lkr'] ?? $current_rates['super_cdw_daily_lkr'],
                'deposit_rate_pct'      => $_POST['deposit_rate_pct'] ?? $current_rates['deposit_rate_pct'],
            ];

            $saved_db = function_exists('swiftdrive_save_merged_rates')
                ? swiftdrive_save_merged_rates($rates_payload)
                : false;

            if ($saved_db) {
                if (file_exists($rates_override_file)) {
                    @unlink($rates_override_file);
                }
                $current_rates = function_exists('swiftdrive_load_merged_rates')
                    ? swiftdrive_load_merged_rates(true)
                    : $current_rates;
                $flash_msg = 'Latest rental & penalty rates saved to MySQL (rate_settings) and synced live.';
                $rates_just_saved = true;
            } else {
                $flash_msg = 'Could not save rates to database: ' . db_last_error();
                $flash_type = 'danger';
            }
        }
    }
}

$kpis = [
    'total_revenue'      => 0.0,
    'pending_revenue'    => 0.0,
    'penalty_revenue'    => 0.0,
    'total_bookings'     => 0,
    'active_bookings'    => 0,
    'pending_bookings'   => 0,
    'available_units'    => 0,
    'total_vehicles'     => 0,
    'total_users'        => 0,
    'new_inquiries'      => 0,
    'avg_rating'         => 0.0,
];

$bookings = [];
$vehicles = [];
$category_stats = [];
$inquiries = [];
$reviews = [];

if (has_db_connection()) {
    $has_units_avail = swiftdrive_admin_has_col('vehicles', 'units_available');
    $has_avail_units = swiftdrive_admin_has_col('vehicles', 'available_units');
    $has_available   = swiftdrive_admin_has_col('vehicles', 'available');
    $units_expr      = $has_units_avail ? 'COALESCE(v.units_available, 0)' : ($has_avail_units ? 'COALESCE(v.available_units, 0)' : '0');
    $avail_expr      = $has_available ? 'COALESCE(v.available, 1)' : '1';

    $rev_row = db_fetch_one("
        SELECT
            COALESCE(SUM(CASE WHEN payment_status = 'paid' OR booking_status IN ('completed', 'active') THEN total_amount ELSE 0 END), 0) AS realized_rev,
            COALESCE(SUM(CASE WHEN booking_status = 'pending' AND payment_status != 'paid' THEN total_amount ELSE 0 END), 0) AS pipeline_rev,
            COALESCE(SUM(COALESCE(mileage_charge_lkr, 0) + COALESCE(fuel_charge_lkr, 0) + COALESCE(late_penalty_lkr, 0)), 0) AS penalty_rev,
            COUNT(*) AS total_cnt,
            SUM(CASE WHEN booking_status = 'active' THEN 1 ELSE 0 END) AS active_cnt,
            SUM(CASE WHEN booking_status = 'pending' THEN 1 ELSE 0 END) AS pending_cnt
        FROM bookings
    ");
    if ($rev_row) {
        $kpis['total_revenue']    = (float)$rev_row['realized_rev'];
        $kpis['pending_revenue']  = (float)$rev_row['pipeline_rev'];
        $kpis['penalty_revenue']  = (float)$rev_row['penalty_rev'];
        $kpis['total_bookings']   = (int)$rev_row['total_cnt'];
        $kpis['active_bookings']  = (int)$rev_row['active_cnt'];
        $kpis['pending_bookings'] = (int)$rev_row['pending_cnt'];
    }

    $veh_summary = db_fetch_one("
        SELECT COUNT(*) AS veh_cnt,
               COALESCE(SUM(CASE WHEN {$avail_expr} = 1 THEN {$units_expr} ELSE 0 END), 0) AS avail_units
        FROM vehicles v
    ");
    if ($veh_summary) {
        $kpis['total_vehicles']  = (int)$veh_summary['veh_cnt'];
        $kpis['available_units'] = (int)$veh_summary['avail_units'];
    }

    $usr_summary = db_fetch_one("SELECT COUNT(*) AS usr_cnt FROM users");
    if ($usr_summary) {
        $kpis['total_users'] = (int)$usr_summary['usr_cnt'];
    }

    $bookings = db_fetch_all("
        SELECT b.*,
               u.full_name AS customer_name,
               u.email AS customer_email,
               v.make, v.model, v.registration_number, v.category
        FROM bookings b
        LEFT JOIN users u ON u.id = b.user_id
        LEFT JOIN vehicles v ON v.id = b.vehicle_id
        ORDER BY b.id DESC
    ") ?: [];

    $vehicles = db_fetch_all("
        SELECT id, make, model, year, category, registration_number, price_per_day,
               {$avail_expr} AS available,
               {$units_expr} AS units_available
        FROM vehicles v
        ORDER BY id ASC
    ") ?: [];

    $category_stats = db_fetch_all("
        SELECT v.category,
               COUNT(DISTINCT v.id) AS models,
               COALESCE(SUM(CASE WHEN {$avail_expr} = 1 THEN {$units_expr} ELSE 0 END), 0) AS units_left,
               COALESCE(SUM(bv.booking_volume), 0) AS booking_volume
        FROM vehicles v
        LEFT JOIN (
            SELECT vehicle_id, COALESCE(SUM(total_amount), 0) AS booking_volume
            FROM bookings
            WHERE booking_status != 'cancelled'
            GROUP BY vehicle_id
        ) bv ON bv.vehicle_id = v.id
        GROUP BY v.category
        ORDER BY booking_volume DESC, v.category ASC
    ") ?: [];

    if (swiftdrive_admin_has_table('inquiries')) {
        $has_status = swiftdrive_admin_has_col('inquiries', 'status');
        $has_is_read = swiftdrive_admin_has_col('inquiries', 'is_read');
        if ($has_status) {
            $inq_cnt = db_fetch_one("SELECT COUNT(*) AS cnt FROM inquiries WHERE status = 'new' OR status = '' OR status IS NULL");
        } elseif ($has_is_read) {
            $inq_cnt = db_fetch_one("SELECT COUNT(*) AS cnt FROM inquiries WHERE COALESCE(is_read, 0) = 0");
        } else {
            $inq_cnt = db_fetch_one("SELECT COUNT(*) AS cnt FROM inquiries");
        }
        $kpis['new_inquiries'] = (int)($inq_cnt['cnt'] ?? 0);
        $inquiries = db_fetch_all("SELECT * FROM inquiries ORDER BY id DESC LIMIT 6") ?: [];
        foreach ($inquiries as &$inq) {
            if (!isset($inq['full_name']) || $inq['full_name'] === '') {
                $inq['full_name'] = (string)($inq['name'] ?? 'Customer');
            }
            if (!isset($inq['subject']) || $inq['subject'] === '') {
                $inq['subject'] = 'General Inquiry';
            }
            if (!isset($inq['status']) || $inq['status'] === '') {
                $inq['status'] = !empty($inq['is_read']) ? 'read' : 'new';
            }
        }
        unset($inq);
    }

    if (swiftdrive_admin_has_table('reviews')) {
        $has_rev_app = swiftdrive_admin_has_col('reviews', 'is_approved');
        $rev_avg = $has_rev_app
            ? db_fetch_one("SELECT COALESCE(AVG(rating), 0) AS avg_r FROM reviews WHERE is_approved = 1")
            : db_fetch_one("SELECT COALESCE(AVG(rating), 0) AS avg_r FROM reviews");
        $kpis['avg_rating'] = round((float)($rev_avg['avg_r'] ?? 0), 1);
        $reviews = db_fetch_all("
            SELECT r.*, u.full_name AS reviewer_name, v.make, v.model
            FROM reviews r
            LEFT JOIN users u ON u.id = r.user_id
            LEFT JOIN vehicles v ON v.id = r.vehicle_id
            ORDER BY r.id DESC
            LIMIT 8
        ") ?: [];
    }
}

$csrf_token = function_exists('csrf_token') ? csrf_token() : ($_SESSION['csrf_token'] ?? '');
require_once __DIR__ . '/../includes/header.php';
?>

<style>
.admin-kpi-card {
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #ffffff;
    box-shadow: 0 8px 24px rgba(15, 59, 87, 0.05);
    padding: 1.25rem;
    height: 100%;
}
.admin-panel-card {
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #ffffff;
    box-shadow: 0 8px 24px rgba(15, 59, 87, 0.05);
    overflow: hidden;
}
.kpi-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
}
</style>

<main class="main-content py-4">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-3 border-bottom">
            <div>
                <span class="badge bg-danger rounded-pill px-3 py-1 small fw-bold mb-1">SUPER ADMIN</span>
                <h1 class="fw-bold mb-1" style="color: #0f3b57;">Admin Control Panel</h1>
                <p class="text-secondary mb-0">Revenue analytics, booking lifecycle, latest rates, customer inquiries, reviews, and live fleet stock.</p>
            </div>
            <div class="mt-3 mt-md-0 d-flex flex-wrap gap-2">
                <a href="staff.php" class="btn btn-outline-primary rounded-pill px-3">Staff Desk</a>
                <a href="fleet_manage.php" class="btn btn-outline-secondary rounded-pill px-3">Fleet Manager</a>
                <a href="../fleet.php" class="btn btn-primary rounded-pill px-3">Public Fleet</a>
            </div>
        </div>

        <?php if ($flash_msg !== ''): ?>
            <div class="alert alert-<?= htmlspecialchars($flash_type) ?> rounded-4 shadow-sm mb-4">
                <?= htmlspecialchars($flash_msg) ?>
            </div>
        <?php endif; ?>

        <!-- KPI Row -->
        <div class="row g-3 mb-4">
            <div class="col-md-6 col-xl-3">
                <div class="admin-kpi-card">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="text-secondary small fw-semibold text-uppercase">Total Revenue</span>
                        <span class="kpi-icon bg-success-subtle text-success"><i class="bi bi-cash-stack"></i></span>
                    </div>
                    <div class="fs-4 fw-bold" style="color: #0f3b57;">LKR <?= number_format($kpis['total_revenue'], 0) ?></div>
                    <div class="small text-muted mt-1">
                        Pipeline: LKR <?= number_format($kpis['pending_revenue'], 0) ?> &bull; Fees: LKR <?= number_format($kpis['penalty_revenue'], 0) ?>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="admin-kpi-card">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="text-secondary small fw-semibold text-uppercase">Bookings</span>
                        <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-calendar2-check"></i></span>
                    </div>
                    <div class="fs-4 fw-bold" style="color: #0f3b57;"><?= $kpis['total_bookings'] ?></div>
                    <div class="small text-muted mt-1">
                        <?= $kpis['active_bookings'] ?> active &bull; <?= $kpis['pending_bookings'] ?> pending
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="admin-kpi-card">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="text-secondary small fw-semibold text-uppercase">Available Fleet Units</span>
                        <span class="kpi-icon bg-info-subtle text-info"><i class="bi bi-car-front-fill"></i></span>
                    </div>
                    <div class="fs-4 fw-bold" style="color: #0f3b57;"><?= $kpis['available_units'] ?></div>
                    <div class="small text-muted mt-1">Across <?= $kpis['total_vehicles'] ?> vehicle models</div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="admin-kpi-card">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="text-secondary small fw-semibold text-uppercase">Users &amp; Engagement</span>
                        <span class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-people-fill"></i></span>
                    </div>
                    <div class="fs-4 fw-bold" style="color: #0f3b57;"><?= $kpis['total_users'] ?> Users</div>
                    <div class="small text-muted mt-1">
                        <?= $kpis['new_inquiries'] ?> new inquiries &bull; <?= $kpis['avg_rating'] ?>&#9733; avg rating
                    </div>
                </div>
            </div>
        </div>

        <!-- Latest Rental & Penalty Rates (Live Update) -->
        <div class="admin-panel-card mb-4 p-4" id="latest-rates">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                <div>
                    <h2 class="h5 fw-bold mb-0" style="color: #0f3b57;">Latest Rental &amp; Penalty Rates</h2>
                    <div class="small text-muted">Active rates used for mileage, fuel, late return penalties, CDW, and deposits</div>
                </div>
                <span class="badge bg-success-subtle text-success border px-3 py-2 rounded-pill">
                    DB Override Active (rate_settings #1)
                </span>
            </div>

            <form method="POST" class="row g-3 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="action" value="update_latest_rates">

                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">Free KM / Day</label>
                    <input type="number" step="0.5" min="0" name="free_km_per_day" class="form-control" value="<?= htmlspecialchars((string)$current_rates['free_km_per_day']) ?>">
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">Extra KM Rate (LKR)</label>
                    <input type="number" step="0.5" min="0" name="extra_km_rate_lkr" class="form-control" value="<?= htmlspecialchars((string)$current_rates['extra_km_rate_lkr']) ?>">
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">Fuel Penalty / % (LKR)</label>
                    <input type="number" step="0.5" min="0" name="fuel_penalty_per_pct" class="form-control" value="<?= htmlspecialchars((string)$current_rates['fuel_penalty_per_pct']) ?>">
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">Grace Period (Mins)</label>
                    <input type="number" step="1" min="0" name="grace_period_mins" class="form-control" value="<?= htmlspecialchars((string)$current_rates['grace_period_mins']) ?>">
                </div>
                <div class="col-sm-6 col-md-4">
                    <label class="form-label small fw-semibold">Late Penalty / Hr (LKR)</label>
                    <input type="number" step="50" min="0" name="late_penalty_per_hour" class="form-control" value="<?= htmlspecialchars((string)$current_rates['late_penalty_per_hour']) ?>">
                </div>
                <div class="col-sm-6 col-md-4">
                    <label class="form-label small fw-semibold">Super CDW / Day (LKR)</label>
                    <input type="number" step="50" min="0" name="super_cdw_daily_lkr" class="form-control" value="<?= htmlspecialchars((string)$current_rates['super_cdw_daily_lkr']) ?>">
                </div>
                <div class="col-sm-6 col-md-4">
                    <label class="form-label small fw-semibold">Deposit Rate (%)</label>
                    <input type="number" step="0.5" min="0" max="100" name="deposit_rate_pct" class="form-control" value="<?= htmlspecialchars((string)$current_rates['deposit_rate_pct']) ?>">
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary rounded-pill px-4">
                        <i class="bi bi-arrow-repeat me-1"></i> Update Latest Rates
                    </button>
                </div>
            </form>
        </div>

        <!-- Category Revenue & Utilization -->
        <div class="admin-panel-card mb-4 p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 fw-bold mb-0" style="color: #0f3b57;">Category Revenue &amp; Stock Breakdown</h2>
                <span class="small text-muted">Excludes cancelled bookings</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Category</th>
                            <th class="text-center">Models</th>
                            <th class="text-center">Available Units</th>
                            <th class="text-end">Booking Volume</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($category_stats as $cs): ?>
                            <tr>
                                <td class="fw-semibold text-uppercase"><?= htmlspecialchars((string)$cs['category']) ?></td>
                                <td class="text-center"><?= (int)$cs['models'] ?></td>
                                <td class="text-center"><span class="badge bg-light text-dark border"><?= (int)$cs['units_left'] ?></span></td>
                                <td class="text-end fw-semibold">LKR <?= number_format((float)$cs['booking_volume'], 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- All Bookings -->
        <div class="admin-panel-card mb-4 p-4">
            <h2 class="h5 fw-bold mb-3" style="color: #0f3b57;">All Bookings</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 120px;">Ref</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th style="width: 130px;">Dates</th>
                            <th>Status</th>
                            <th class="text-end" style="width: 210px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $b): ?>
                            <?php
                                $bid = (int)$b['id'];
                                $b_status = strtolower((string)($b['booking_status'] ?? 'pending'));
                                $badge_cls = match ($b_status) {
                                    'completed' => 'bg-secondary',
                                    'active', 'confirmed' => 'bg-success',
                                    'cancelled' => 'bg-danger',
                                    default => 'bg-warning text-dark',
                                };
                            ?>
                            <tr>
                                <td class="fw-semibold text-primary">
                                    <div><?= htmlspecialchars((string)$b['booking_ref']) ?></div>
                                    <div class="small text-dark fw-normal text-nowrap">LKR <?= number_format((float)($b['total_amount'] ?? 0), 0) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars((string)($b['customer_name'] ?? 'Customer')) ?></div>
                                    <div class="small text-muted"><?= htmlspecialchars((string)($b['customer_email'] ?? '')) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars(trim(($b['make'] ?? '') . ' ' . ($b['model'] ?? ''))) ?></div>
                                    <div class="small text-muted font-monospace"><?= htmlspecialchars((string)($b['registration_number'] ?? '')) ?></div>
                                </td>
                                <td class="small">
                                    <div><?= htmlspecialchars((string)$b['pickup_date']) ?> &rarr;</div>
                                    <div><?= htmlspecialchars((string)$b['return_date']) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $badge_cls ?> text-uppercase"><?= htmlspecialchars($b_status) ?></span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <form method="post" class="d-inline-flex gap-1 align-items-center mb-0">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="action" value="update_booking_status">
                                            <input type="hidden" name="booking_id" value="<?= $bid ?>">
                                            <select name="booking_status" class="form-select form-select-sm" style="width: 112px;">
                                                <?php foreach (['pending', 'confirmed', 'active', 'completed', 'cancelled'] as $st): ?>
                                                    <option value="<?= $st ?>" <?= $b_status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                        </form>
                                        <form method="post" class="d-inline mb-0" onsubmit="return confirm('Delete this booking permanently?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="action" value="delete_booking">
                                            <input type="hidden" name="booking_id" value="<?= $bid ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Inquiries & Reviews -->
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="admin-panel-card p-4 h-100">
                    <h2 class="h5 fw-bold mb-3" style="color: #0f3b57;">Recent Customer Inquiries</h2>
                    <?php if (empty($inquiries)): ?>
                        <p class="text-muted small mb-0">No inquiries found.</p>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($inquiries as $inq): ?>
                                <div class="list-group-item px-0 py-3">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <div class="fw-bold"><?= htmlspecialchars((string)$inq['subject']) ?></div>
                                            <div class="small text-muted"><?= htmlspecialchars((string)$inq['full_name']) ?> &bull; <?= htmlspecialchars((string)$inq['email']) ?></div>
                                            <p class="small mb-1 mt-1"><?= htmlspecialchars((string)$inq['message']) ?></p>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge <?= ($inq['status'] ?? 'new') === 'new' ? 'bg-primary' : 'bg-secondary' ?> text-uppercase mb-1">
                                                <?= htmlspecialchars((string)($inq['status'] ?? 'new')) ?>
                                            </span>
                                            <?php if (($inq['status'] ?? 'new') === 'new'): ?>
                                                <form method="post">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                    <input type="hidden" name="action" value="mark_inquiry_read">
                                                    <input type="hidden" name="inquiry_id" value="<?= (int)$inq['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Mark Read</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="admin-panel-card p-4 h-100">
                    <h2 class="h5 fw-bold mb-3" style="color: #0f3b57;">Latest Customer Reviews</h2>
                    <?php if (empty($reviews)): ?>
                        <p class="text-muted small mb-0">No reviews yet.</p>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($reviews as $rev): ?>
                                <?php $is_app = !isset($rev['is_approved']) || (int)$rev['is_approved'] === 1; ?>
                                <div class="list-group-item px-0 py-3">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <span class="fw-semibold"><?= htmlspecialchars((string)($rev['reviewer_name'] ?? 'Customer')) ?></span>
                                            <span class="text-warning fw-bold ms-1"><?= (int)($rev['rating'] ?? 5) ?>&#9733;</span>
                                            <span class="badge <?= $is_app ? 'bg-success-subtle text-success border' : 'bg-secondary-subtle text-dark border' ?> ms-1">
                                                <?= $is_app ? 'Approved' : 'Hidden' ?>
                                            </span>
                                            <div class="small text-muted"><?= htmlspecialchars(trim(($rev['make'] ?? '') . ' ' . ($rev['model'] ?? ''))) ?></div>
                                            <?php if (!empty($rev['title'])): ?>
                                                <div class="small fw-semibold mt-1"><?= htmlspecialchars((string)$rev['title']) ?></div>
                                            <?php endif; ?>
                                            <p class="small mb-0 mt-1"><?= htmlspecialchars((string)$rev['comment']) ?></p>
                                        </div>
                                        <div class="d-flex flex-column gap-1 flex-shrink-0">
                                            <?php if (isset($rev['is_approved'])): ?>
                                                <form method="post" class="mb-0">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                    <input type="hidden" name="action" value="toggle_review_approval">
                                                    <input type="hidden" name="review_id" value="<?= (int)$rev['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= $is_app ? 'Hide' : 'Approve' ?></button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post" class="mb-0" onsubmit="return confirm('Delete this review?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                <input type="hidden" name="action" value="delete_review">
                                                <input type="hidden" name="review_id" value="<?= (int)$rev['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php if ($rates_just_saved): ?>
<script>
try { localStorage.setItem('swiftdrive_rates_updated_at', String(Date.now())); } catch (_) {}
if ('BroadcastChannel' in window) {
    const ch = new BroadcastChannel('swiftdrive_rates_v1');
    ch.postMessage({ type: 'rates_updated', at: Date.now() });
    ch.close();
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
