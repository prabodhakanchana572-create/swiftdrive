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
    : swiftdrive_default_rates();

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

            if (function_exists('swiftdrive_save_merged_rates') && swiftdrive_save_merged_rates($rates_payload)) {
                $current_rates = swiftdrive_load_merged_rates(true);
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

<main class="main-content py-4">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-3 border-bottom">
            <div>
                <span class="badge bg-danger rounded-pill px-3 py-1 small fw-bold mb-1">SUPER ADMIN</span>
                <h1 class="fw-bold mb-1" style="color: #0f3b57;">Admin Control Panel</h1>
                <p class="text-secondary mb-0">Revenue analytics, booking lifecycle, latest rates, customer inquiries, reviews, and live fleet stock.</p>
            </div>
        </div>

        <?php if ($flash_msg !== ''): ?>
            <div class="alert alert-<?= htmlspecialchars($flash_type) ?> rounded-4 shadow-sm mb-4">
                <?= htmlspecialchars($flash_msg) ?>
            </div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm rounded-4 mb-4 p-4" id="latest-rates">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                <div>
                    <h2 class="h5 fw-bold mb-0" style="color: #0f3b57;">Latest Rental &amp; Penalty Rates</h2>
                    <div class="small text-muted">Active rates used for mileage, fuel, late return penalties, CDW, and deposits</div>
                </div>
                <span class="badge bg-success-subtle text-success border px-3 py-2 rounded-pill">
                    DB Rate Override Active (rate_settings #1)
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
