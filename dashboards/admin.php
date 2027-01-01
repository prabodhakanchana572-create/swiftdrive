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
    : (function_exists('swiftdrive_default_rates')
        ? swiftdrive_default_rates()
        : [
            'free_km_per_day'        => defined('SWIFTDRIVE_FREE_KM_PER_DAY') ? (float)SWIFTDRIVE_FREE_KM_PER_DAY : 150.0,
            'extra_km_rate_lkr'      => defined('SWIFTDRIVE_EXTRA_KM_RATE_LKR') ? (float)SWIFTDRIVE_EXTRA_KM_RATE_LKR : 65.0,
            'fuel_penalty_per_pct'   => defined('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR') ? (float)SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR : 350.0,
            'grace_period_mins'      => defined('SWIFTDRIVE_GRACE_PERIOD_MINS') ? (int)SWIFTDRIVE_GRACE_PERIOD_MINS : 30,
            'late_penalty_per_hour'  => defined('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR') ? (float)SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR : 1200.0,
            'super_cdw_daily_lkr'    => defined('SWIFTDRIVE_SUPER_CDW_DAILY_LKR') ? (float)SWIFTDRIVE_SUPER_CDW_DAILY_LKR : 2500.0,
            'deposit_rate_pct'       => defined('SWIFTDRIVE_DEPOSIT_RATE_PCT') ? (float)SWIFTDRIVE_DEPOSIT_RATE_PCT : 20.0,
        ]);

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
        } elseif ($action === 'create_staff_account') {
            $full_name = trim((string)($_POST['full_name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $branch = trim((string)($_POST['branch'] ?? 'Negombo'));
            $role = strtolower(trim((string)($_POST['role'] ?? 'staff')));
            $raw_pass = (string)($_POST['password'] ?? 'SwiftDrive@2027');
            if (!in_array($role, ['customer', 'staff', 'fleet_manager', 'admin'], true)) {
                $role = 'staff';
            }
            if ($full_name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $flash_msg = 'Please enter a valid full name and email for the staff account.';
                $flash_type = 'danger';
            } else {
                $exists = db_fetch_one("SELECT id FROM users WHERE email = ? LIMIT 1", "s", [$email]);
                if ($exists) {
                    $flash_msg = "An account with email {$email} already exists.";
                    $flash_type = 'warning';
                } else {
                    $hash = password_hash($raw_pass !== '' ? $raw_pass : 'SwiftDrive@2027', PASSWORD_DEFAULT);
                    $has_branch = swiftdrive_admin_has_col('users', 'branch');
                    $has_status = swiftdrive_admin_has_col('users', 'status');
                    $cols = ['full_name', 'email', 'password_hash', 'phone', 'role'];
                    $phs  = ['?', '?', '?', '?', '?'];
                    $types = 'sssss';
                    $params = [$full_name, $email, $hash, $phone, $role];
                    if ($has_branch) { $cols[] = 'branch'; $phs[] = '?'; $types .= 's'; $params[] = $branch; }
                    if ($has_status) { $cols[] = 'status'; $phs[] = '?'; $types .= 's'; $params[] = 'active'; }
                    db_execute(
                        "INSERT INTO users (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $phs) . ")",
                        $types,
                        $params
                    );
                    $flash_msg = "Account created for {$full_name} ({$role}).";
                }
            }
        } elseif ($action === 'update_user_role') {
            $uid = (int)($_POST['user_id'] ?? 0);
            $role = strtolower(trim((string)($_POST['role'] ?? 'staff')));
            if ($uid > 0 && in_array($role, ['customer', 'staff', 'fleet_manager', 'admin'], true)) {
                db_execute("UPDATE users SET role = ? WHERE id = ?", "si", [$role, $uid]);
                $flash_msg = "Updated role for user #{$uid} to " . strtoupper($role) . ".";
            }
        } elseif ($action === 'save_vehicle_tariff') {
            $vid = (int)($_POST['vehicle_id'] ?? 0);
            $daily = max(0.0, (float)($_POST['price_per_day'] ?? 0));
            $weekly = max(0.0, (float)($_POST['price_per_week'] ?? ($daily * 6)));
            $deposit = max(0.0, (float)($_POST['refundable_deposit'] ?? 0));
            $effective_from = trim((string)($_POST['effective_from'] ?? date('Y-m-d')));
            if ($vid > 0 && $daily > 0) {
                $has_day = swiftdrive_admin_has_col('vehicles', 'price_per_day');
                $has_wk  = swiftdrive_admin_has_col('vehicles', 'price_per_week');
                $has_dep = swiftdrive_admin_has_col('vehicles', 'refundable_deposit');
                $has_eff = swiftdrive_admin_has_col('vehicles', 'tariff_effective_from');
                $sets = []; $types = ''; $params = [];
                if ($has_day) { $sets[] = 'price_per_day = ?'; $types .= 'd'; $params[] = $daily; }
                if ($has_wk)  { $sets[] = 'price_per_week = ?'; $types .= 'd'; $params[] = $weekly; }
                if ($has_dep) { $sets[] = 'refundable_deposit = ?'; $types .= 'd'; $params[] = $deposit; }
                if ($has_eff && preg_match('/^\d{4}-\d{2}-\d{2}$/', $effective_from)) {
                    $sets[] = 'tariff_effective_from = ?'; $types .= 's'; $params[] = $effective_from;
                }
                if (!empty($sets)) {
                    $types .= 'i'; $params[] = $vid;
                    db_execute("UPDATE vehicles SET " . implode(', ', $sets) . " WHERE id = ?", $types, $params);
                }
                $flash_msg = "Saved tariff for vehicle #{$vid} (LKR " . number_format($daily, 0) . "/day, LKR " . number_format($weekly, 0) . "/wk). Applies to new reservations.";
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

$booking_status_filter = strtolower(trim((string)($_GET['status'] ?? '')));
$booking_search = trim((string)($_GET['q'] ?? ''));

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
    'fuel_shortage_lkr'  => 0.0,
    'depot_refuel_lkr'   => 0.0,
];

$staff_search = trim((string)($_GET['staff_q'] ?? ''));
$staff_accounts = [];
$bookings = [];
$vehicles = [];
$category_stats = [];
$inquiries = [];
$reviews = [];
$fuel_logs = [];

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
        $fuel_rev_row = db_fetch_one("SELECT COALESCE(SUM(fuel_charge_lkr), 0) AS s FROM bookings");
        $kpis['fuel_shortage_lkr']  = (float)($fuel_rev_row['s'] ?? 0);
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

    $where_parts = [];
    $b_types = '';
    $b_params = [];
    if (in_array($booking_status_filter, ['pending', 'confirmed', 'active', 'completed', 'cancelled'], true)) {
        $where_parts[] = "LOWER(b.booking_status) = ?";
        $b_types .= 's';
        $b_params[] = $booking_status_filter;
    }
    if ($booking_search !== '') {
        $where_parts[] = "(b.booking_ref LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR v.registration_number LIKE ?)";
        $like = '%' . $booking_search . '%';
        $b_types .= 'ssss';
        array_push($b_params, $like, $like, $like, $like);
    }
    $where_sql = !empty($where_parts) ? (' WHERE ' . implode(' AND ', $where_parts)) : '';

    $bookings_sql = "
        SELECT b.*,
               u.full_name AS customer_name,
               u.email AS customer_email,
               v.make, v.model, v.registration_number, v.category
        FROM bookings b
        LEFT JOIN users u ON u.id = b.user_id
        LEFT JOIN vehicles v ON v.id = b.vehicle_id
        {$where_sql}
        ORDER BY b.id DESC
    ";
    $bookings = ($b_types !== '')
        ? (db_fetch_all($bookings_sql, $b_types, $b_params) ?: [])
        : (db_fetch_all($bookings_sql) ?: []);

    $vehicles = db_fetch_all("
        SELECT id, make, model, year, category, registration_number, price_per_day, price_per_week,
               {$avail_expr} AS available,
               {$units_expr} AS units_available
        FROM vehicles v
        ORDER BY id ASC
    ") ?: [];


    $staff_sql = "SELECT id, full_name, email, phone, role FROM users WHERE role IN ('admin', 'staff', 'fleet_manager')";
    if ($staff_search !== '') {
        $like_s = '%' . $staff_search . '%';
        $staff_accounts = db_fetch_all(
            $staff_sql . " AND (full_name LIKE ? OR email LIKE ? OR role LIKE ?) ORDER BY FIELD(role, 'admin', 'fleet_manager', 'staff'), id ASC",
            "sss",
            [$like_s, $like_s, $like_s]
        ) ?: [];
    } else {
        $staff_accounts = db_fetch_all(
            $staff_sql . " ORDER BY FIELD(role, 'admin', 'fleet_manager', 'staff'), id ASC"
        ) ?: [];
    }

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

if (has_db_connection() && swiftdrive_admin_has_table('fuel_logs')) {
    $ref_sum = db_fetch_one("SELECT COALESCE(SUM(cost_lkr), 0) AS total_cost FROM fuel_logs");
    $kpis['depot_refuel_lkr'] = (float)($ref_sum['total_cost'] ?? 0);
    $fuel_logs = db_fetch_all("
        SELECT fl.*,
               v.make, v.model, v.registration_number,
               COALESCE(
                   NULLIF(TRIM(b.booking_ref), ''),
                   (
                       SELECT b2.booking_ref
                       FROM bookings b2
                       WHERE b2.vehicle_id = fl.vehicle_id
                         AND (
                             (fl.created_at IS NOT NULL AND b2.created_at IS NOT NULL
                              AND ABS(TIMESTAMPDIFF(SECOND, b2.created_at, fl.created_at)) <= 86400)
                             OR b2.booking_status IN ('active', 'completed', 'confirmed')
                         )
                       ORDER BY
                           CASE WHEN fl.created_at IS NOT NULL AND b2.created_at IS NOT NULL
                                THEN ABS(TIMESTAMPDIFF(SECOND, b2.created_at, fl.created_at))
                                ELSE 999999999 END ASC,
                           b2.id DESC
                       LIMIT 1
                   )
               ) AS booking_ref
        FROM fuel_logs fl
        LEFT JOIN vehicles v ON v.id = fl.vehicle_id
        LEFT JOIN bookings b ON b.id = fl.booking_id
        ORDER BY fl.id DESC
        LIMIT 10
    ") ?: [];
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
.admin-shortcuts {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem;
}
@media (max-width: 767.98px) {
    .admin-shortcuts {
        display: grid;
        grid-template-columns: repeat(3, max-content);
        justify-content: start;
        align-items: start;
    }
    .admin-shortcuts .public-fleet-shortcut {
        grid-column: 3;
        justify-self: end;
    }
}
</style>

<main class="main-content py-4">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-3 border-bottom">
            <div>
                <span class="badge bg-danger rounded-pill px-3 py-1 small fw-bold mb-1">SUPER ADMIN</span>
                <h1 class="fw-bold mb-1" style="color: #0f3b57;">Admin Control Panel</h1>
                <p class="text-secondary mb-0">Revenue analytics, booking lifecycle, staff accounts, vehicle tariffs, rates, inquiries, and reviews.</p>
            </div>
            <div class="mt-3 mt-md-0 admin-shortcuts">
                <button type="button" class="btn btn-outline-primary rounded-pill px-3" onclick="window.location.href='staff.php'">Staff Desk</button>
                <a href="#accounts-tariffs" class="btn btn-outline-primary rounded-pill px-3">Accounts &amp; Tariffs</a>
                <a href="fleet_manage.php" class="btn btn-outline-primary rounded-pill px-3">Fleet Manager</a>
                <a href="../fleet.php" class="btn btn-outline-primary rounded-pill px-3 public-fleet-shortcut">Public Fleet</a>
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

        <!-- Inventory Vehicle Fuel Refills & Restore -->
        <div class="admin-panel-card mb-4 p-4" id="fuel-tracker">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                <div>
                    <h2 class="h5 fw-bold mb-0" style="color: #0f3b57;">Inventory Vehicle Fuel Refills &amp; Restore</h2>
                    <div class="small text-muted">Depot refuel receipts, vehicle fuel restoration logs, and quick restore actions</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge bg-info-subtle text-dark border px-3 py-2 rounded-pill">
                        Logged Refills: <?= count($fuel_logs) ?>
                    </span>
                    <span class="badge bg-warning-subtle text-dark border px-3 py-2 rounded-pill">
                        Depot Refuel Spend: LKR <?= number_format($kpis['depot_refuel_lkr'], 0) ?>
                    </span>
                </div>
            </div>
            <?php if (empty($fuel_logs)): ?>
                <p class="text-muted small mb-0">No depot refuel or fuel restoration logs yet. Staff can attach refuel receipts inside the Return Inspection form.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Booking</th>
                                <th>Vehicle</th>
                                <th>Type</th>
                                <th class="text-end">Liters</th>
                                <th class="text-end">Receipt (LKR)</th>
                                <th>Note</th>
                                <th class="text-end">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fuel_logs as $fl): ?>
                                <tr>
                                    <?php
                                        $b_ref = trim((string)($fl['booking_ref'] ?? ''));
                                        $b_id_val = (int)($fl['booking_id'] ?? 0);
                                        $note_str = (string)($fl['station_or_note'] ?? '');
                                        if ($b_ref === '' && preg_match('/\bSWD[-–—]?\d{4}[-–—]?[A-Z0-9]+\b/i', $note_str, $m)) {
                                            $b_ref = strtoupper($m[0]);
                                        }
                                        if ($b_ref !== '') {
                                            $b_display = htmlspecialchars($b_ref);
                                        } elseif ($b_id_val > 0) {
                                            $b_display = '#' . $b_id_val;
                                        } else {
                                            $b_display = '&mdash;';
                                        }
                                    ?>
                                    <td class="font-monospace small"><?= $b_display ?></td>
                                    <td class="small fw-semibold"><?= htmlspecialchars(trim(($fl['make'] ?? '') . ' ' . ($fl['model'] ?? ''))) ?></td>
                                    <?php
                                        $fl_type = strtolower((string)($fl['log_type'] ?? 'depot_refuel'));
                                        $fl_label = match ($fl_type) {
                                            'depot_refuel' => 'Depot Refuel',
                                            'pickup_check' => 'Pickup Check',
                                            'return_check' => 'Return Check',
                                            default => ucwords(str_replace('_', ' ', $fl_type)),
                                        };
                                    ?>
                                    <td class="small"><span class="badge bg-light text-dark border"><?= htmlspecialchars($fl_label) ?></span></td>
                                    <td class="text-end small"><?= isset($fl['liters']) && $fl['liters'] !== null ? number_format((float)$fl['liters'], 1) : '—' ?></td>
                                    <td class="text-end small fw-semibold">LKR <?= number_format((float)($fl['cost_lkr'] ?? 0), 0) ?></td>
                                    <td class="small text-muted"><?= htmlspecialchars((string)($fl['station_or_note'] ?? '')) ?></td>
                                    <td class="text-end">
                                        <?php if (!empty($fl['restored_at'])): ?>
                                            <span class="badge bg-success-subtle text-success border">Restored</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-dark border">Pending Restore</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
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

        <!-- Accounts & Tariffs (Staff Accounts + Tariff Editor) -->
        <div class="mb-4" id="accounts-tariffs">
            <div class="mb-3">
                <span class="text-uppercase small fw-bold" style="color: #d97706; letter-spacing: 0.08em;">Admin Workspace</span>
                <h2 class="h4 fw-bold mb-0" style="color: #0f3b57;">Accounts &amp; tariffs</h2>
                <div class="small text-muted">Manage staff access and keep vehicle rental rates up to date.</div>
            </div>

            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="admin-panel-card p-4 h-100 d-flex flex-column">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <h3 class="h6 fw-bold mb-0" style="color: #0f3b57;">Staff accounts</h3>
                                <div class="small text-muted">Review access and update database roles.</div>
                            </div>
                            <button type="button" class="btn btn-sm rounded-pill px-3 text-white fw-semibold" style="background: #0f3b57;" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                                Add account +
                            </button>
                        </div>

                        <form method="GET" class="mb-3">
                            <?php if ($booking_status_filter !== ''): ?>
                                <input type="hidden" name="status" value="<?= htmlspecialchars($booking_status_filter) ?>">
                            <?php endif; ?>
                            <?php if ($booking_search !== ''): ?>
                                <input type="hidden" name="q" value="<?= htmlspecialchars($booking_search) ?>">
                            <?php endif; ?>
                            <div class="input-group input-group-sm" style="max-width: 280px;">
                                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                <input type="text" name="staff_q" class="form-control" placeholder="Search by name or email" value="<?= htmlspecialchars($staff_search) ?>">
                            </div>
                        </form>

                        <div class="table-responsive flex-grow-1">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-uppercase">
                                    <tr>
                                        <th>Account</th>
                                        <th>Branch</th>
                                        <th>Status</th>
                                        <th style="width: 155px;">Database Role</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($staff_accounts as $sa): ?>
                                        <?php
                                            $sa_role = strtolower((string)($sa['role'] ?? 'staff'));
                                            $sa_branch = str_contains(strtolower((string)($sa['email'] ?? '')), 'bia') ? 'BIA' : 'Negombo';
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="rounded-circle bg-light border d-inline-flex align-items-center justify-content-center text-secondary" style="width: 32px; height: 32px;">
                                                        <i class="bi bi-person"></i>
                                                    </span>
                                                    <div>
                                                        <div class="fw-semibold small"><?= htmlspecialchars((string)$sa['full_name']) ?></div>
                                                        <div class="text-muted" style="font-size: 0.78rem;"><?= htmlspecialchars((string)$sa['email']) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="small text-secondary"><?= htmlspecialchars($sa_branch) ?></td>
                                            <td><span class="badge bg-success-subtle text-success border rounded-pill">&bull; Active</span></td>
                                            <td>
                                                <form method="POST" class="mb-0">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                    <input type="hidden" name="action" value="update_user_role">
                                                    <input type="hidden" name="user_id" value="<?= (int)$sa['id'] ?>">
                                                    <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
                                                        <?php foreach (['customer', 'staff', 'fleet_manager', 'admin'] as $r_opt): ?>
                                                            <option value="<?= $r_opt ?>" <?= $sa_role === $r_opt ? 'selected' : '' ?>>
                                                                <?= $r_opt === 'fleet_manager' ? 'Fleet Manager' : ucfirst($r_opt) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="small text-muted pt-3 mt-auto border-top"><?= count($staff_accounts) ?> accounts</div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="admin-panel-card p-4 h-100">
                        <h3 class="h6 fw-bold mb-0" style="color: #0f3b57;">Tariff editor</h3>
                        <div class="small text-muted mb-3">Set daily and weekly rates for a vehicle.</div>

                        <form method="POST" id="tariffEditorForm">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <input type="hidden" name="action" value="save_vehicle_tariff">

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Vehicle</label>
                                <select name="vehicle_id" id="tariffVehicleSelect" class="form-select">
                                    <?php foreach ($vehicles as $idx => $tv): ?>
                                        <?php
                                            $t_daily = (float)($tv['price_per_day'] ?? 0);
                                            $t_weekly = (float)($tv['price_per_week'] ?? ($t_daily * 6));
                                            $t_deposit = round($t_daily * ((float)($current_rates['deposit_rate_pct'] ?? 20) / 100) * 5, -2);
                                        ?>
                                        <option value="<?= (int)$tv['id'] ?>"
                                                data-daily="<?= htmlspecialchars((string)round($t_daily)) ?>"
                                                data-weekly="<?= htmlspecialchars((string)round($t_weekly)) ?>"
                                                data-deposit="<?= htmlspecialchars((string)max(10000, $t_deposit)) ?>"
                                                <?= $idx === 0 ? 'selected' : '' ?>>
                                            <?= htmlspecialchars(trim(($tv['make'] ?? '') . ' ' . ($tv['model'] ?? ''))) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Daily rate</label>
                                    <div class="input-group">
                                        <input type="number" step="50" min="0" name="price_per_day" id="tariffDailyInput" class="form-control" value="6500">
                                        <span class="input-group-text bg-white text-muted small">LKR</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Weekly rate</label>
                                    <div class="input-group">
                                        <input type="number" step="50" min="0" name="price_per_week" id="tariffWeeklyInput" class="form-control" value="39000">
                                        <span class="input-group-text bg-white text-muted small">LKR</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Refundable deposit</label>
                                    <div class="input-group">
                                        <input type="number" step="500" min="0" name="refundable_deposit" id="tariffDepositInput" class="form-control" value="25000">
                                        <span class="input-group-text bg-white text-muted small">LKR</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Effective from</label>
                                    <input type="date" name="effective_from" id="tariffEffectiveInput" class="form-control" value="2027-01-05">
                                </div>
                            </div>

                            <div class="alert alert-info border-0 small py-2 px-3 mb-4" style="background: #eef6fc; color: #0f3b57;">
                                <i class="bi bi-info-circle me-1"></i> New rates apply to new reservations only. Confirmed bookings keep their original rates.
                            </div>

                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light border px-3" id="tariffDiscardBtn">Discard</button>
                                <button type="submit" class="btn px-4 fw-semibold text-white" style="background: #f59e0b; border-color: #f59e0b;">
                                    Save tariff <i class="bi bi-check2 ms-1"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add Staff Account Modal -->
        <div class="modal fade" id="addStaffModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" class="modal-content rounded-4 border-0 shadow">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold" style="color: #0f3b57;">Add Staff Account</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="action" value="create_staff_account">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Full Name</label>
                            <input type="text" name="full_name" class="form-control" required placeholder="e.g. Kasun Perera">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" class="form-control" required placeholder="kasun@swiftdrive.lk">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Phone</label>
                                <input type="text" name="phone" class="form-control" placeholder="+94 77 000 0000">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Branch</label>
                                <select name="branch" class="form-select">
                                    <option value="Negombo">Negombo</option>
                                    <option value="BIA">BIA</option>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Role</label>
                                <select name="role" class="form-select">
                                    <option value="staff" selected>Staff</option>
                                    <option value="fleet_manager">Fleet Manager</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Initial Password</label>
                                <input type="password" name="password" class="form-control" value="SwiftDrive@2027">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary px-4">Create Account</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
        (() => {
            const sel = document.getElementById('tariffVehicleSelect');
            const dInp = document.getElementById('tariffDailyInput');
            const wInp = document.getElementById('tariffWeeklyInput');
            const depInp = document.getElementById('tariffDepositInput');
            const discBtn = document.getElementById('tariffDiscardBtn');
            if (!sel || !dInp || !wInp || !depInp) return;

            function syncFromSelected() {
                const opt = sel.options[sel.selectedIndex];
                if (!opt) return;
                dInp.value = opt.dataset.daily || '0';
                wInp.value = opt.dataset.weekly || '0';
                depInp.value = opt.dataset.deposit || '25000';
            }
            sel.addEventListener('change', syncFromSelected);
            if (discBtn) discBtn.addEventListener('click', syncFromSelected);
            syncFromSelected();
        })();
        </script>

        <!-- All Bookings -->
        <div class="admin-panel-card mb-4 p-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                <h2 class="h5 fw-bold mb-0" style="color: #0f3b57;">All Bookings (<?= count($bookings) ?>)</h2>
                <form method="GET" class="d-flex flex-wrap gap-2">
                    <input type="text" name="q" class="form-control form-control-sm" style="width: 210px;" placeholder="Ref, customer, reg #..." value="<?= htmlspecialchars($booking_search) ?>">
                    <select name="status" class="form-select form-select-sm" style="width: 140px;">
                        <option value="">All statuses</option>
                        <?php foreach (['pending', 'confirmed', 'active', 'completed', 'cancelled'] as $st): ?>
                            <option value="<?= $st ?>" <?= $booking_status_filter === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                    <?php if ($booking_status_filter !== '' || $booking_search !== ''): ?>
                        <a href="admin.php" class="btn btn-sm btn-light border">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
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
