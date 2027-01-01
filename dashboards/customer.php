<?php
/**
 * SwiftDrive Rentals - Customer Dashboard
 * Bookings, Penalty Breakdown, Printable Voucher, Cancel Pending & Vehicle Reviews
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_once __DIR__ . '/../includes/rental_calculator.php';

$avail_helper = __DIR__ . '/../includes/vehicle_availability.php';
if (file_exists($avail_helper)) {
    require_once $avail_helper;
}

require_role(['customer', 'staff', 'admin'], '../login.php');

$rates_override_file = __DIR__ . '/../config/rates_override.php';
if (file_exists($rates_override_file)) {
    require_once $rates_override_file;
}

$page_title = 'My Bookings & Vouchers - SwiftDrive Rentals';
$user = current_user();
$user_id = (int)($user['id'] ?? 0);

function swiftdrive_cust_has_table(string $table): bool {
    $row = db_fetch_one(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1",
        "s",
        [$table]
    );
    return (bool)$row;
}

function swiftdrive_cust_has_col(string $table, string $col): bool {
    $row = db_fetch_one(
        "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1",
        "ss",
        [$table, $col]
    );
    return (bool)$row;
}

function swiftdrive_ensure_reviews_table(): void {
    if (!has_db_connection()) return;
    if (!swiftdrive_cust_has_table('reviews')) {
        db_execute("
            CREATE TABLE IF NOT EXISTS reviews (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                vehicle_id INT NOT NULL,
                booking_id INT NULL,
                rating TINYINT NOT NULL DEFAULT 5,
                title VARCHAR(160) NULL,
                comment TEXT NOT NULL,
                is_approved TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_reviews_vehicle (vehicle_id),
                INDEX idx_reviews_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

$flash_msg = '';
$flash_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_db_connection() && $user_id > 0) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flash_msg = 'Invalid security token. Please refresh and try again.';
        $flash_type = 'danger';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'cancel_booking') {
            $booking_id = (int)($_POST['booking_id'] ?? 0);
            $booking_row = db_fetch_one(
                "SELECT id, vehicle_id, booking_status, booking_ref FROM bookings WHERE id = ? AND user_id = ? LIMIT 1",
                "ii",
                [$booking_id, $user_id]
            );
            if (!$booking_row) {
                $flash_msg = 'Booking not found for your account.';
                $flash_type = 'danger';
            } elseif (strtolower((string)$booking_row['booking_status']) !== 'pending') {
                $flash_msg = 'Only pending bookings can be cancelled.';
                $flash_type = 'warning';
            } else {
                db_execute("UPDATE bookings SET booking_status = 'cancelled' WHERE id = ? AND user_id = ?", "ii", [$booking_id, $user_id]);
                if (function_exists('swiftdrive_adjust_vehicle_units')) {
                    swiftdrive_adjust_vehicle_units((int)$booking_row['vehicle_id'], 'pending', 'cancelled');
                }
                $ref = (string)($booking_row['booking_ref'] ?? ('#' . $booking_id));
                $flash_msg = "Booking {$ref} has been cancelled.";
            }
        } elseif ($action === 'submit_vehicle_review') {
            $booking_id = (int)($_POST['booking_id'] ?? 0);
            $vehicle_id = (int)($_POST['vehicle_id'] ?? 0);
            $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
            $title = trim((string)($_POST['review_title'] ?? ''));
            $comment = trim((string)($_POST['comment'] ?? ''));

            $booking_check = db_fetch_one(
                "SELECT id, vehicle_id, booking_status FROM bookings WHERE id = ? AND user_id = ? LIMIT 1",
                "ii",
                [$booking_id, $user_id]
            );

            if (!$booking_check) {
                $flash_msg = 'Booking not found for your account.';
                $flash_type = 'danger';
            } elseif (strtolower((string)$booking_check['booking_status']) !== 'completed') {
                $flash_msg = 'You can rate a vehicle once the booking is completed.';
                $flash_type = 'warning';
            } elseif ($comment === '') {
                $flash_msg = 'Please enter a short review comment before submitting.';
                $flash_type = 'warning';
            } else {
                $vehicle_id = (int)$booking_check['vehicle_id'];
                swiftdrive_ensure_reviews_table();

                $has_booking_id = swiftdrive_cust_has_col('reviews', 'booking_id');
                $has_title      = swiftdrive_cust_has_col('reviews', 'title');
                $has_approved   = swiftdrive_cust_has_col('reviews', 'is_approved');

                $existing = null;
                if ($has_booking_id) {
                    $existing = db_fetch_one(
                        "SELECT id FROM reviews WHERE user_id = ? AND booking_id = ? LIMIT 1",
                        "ii",
                        [$user_id, $booking_id]
                    );
                } else {
                    $existing = db_fetch_one(
                        "SELECT id FROM reviews WHERE user_id = ? AND vehicle_id = ? LIMIT 1",
                        "ii",
                        [$user_id, $vehicle_id]
                    );
                }

                if ($existing) {
                    $sets = ["rating = ?", "comment = ?"];
                    $types = "is";
                    $params = [$rating, $comment];
                    if ($has_title) {
                        $sets[] = "title = ?";
                        $types .= "s";
                        $params[] = ($title !== '' ? $title : null);
                    }
                    if ($has_approved) {
                        $sets[] = "is_approved = 1";
                    }
                    $types .= "i";
                    $params[] = (int)$existing['id'];
                    db_execute("UPDATE reviews SET " . implode(", ", $sets) . " WHERE id = ?", $types, $params);
                    $flash_msg = "Updated your {$rating}★ review for this vehicle.";
                } else {
                    $cols = ["user_id", "vehicle_id", "rating", "comment"];
                    $placeholders = ["?", "?", "?", "?"];
                    $types = "iiis";
                    $params = [$user_id, $vehicle_id, $rating, $comment];

                    if ($has_booking_id) {
                        $cols[] = "booking_id";
                        $placeholders[] = "?";
                        $types .= "i";
                        $params[] = $booking_id;
                    }
                    if ($has_title) {
                        $cols[] = "title";
                        $placeholders[] = "?";
                        $types .= "s";
                        $params[] = ($title !== '' ? $title : null);
                    }
                    if ($has_approved) {
                        $cols[] = "is_approved";
                        $placeholders[] = "1";
                    }

                    db_execute(
                        "INSERT INTO reviews (" . implode(", ", $cols) . ") VALUES (" . implode(", ", $placeholders) . ")",
                        $types,
                        $params
                    );
                    $flash_msg = "Thank you! Your {$rating}★ review has been submitted and synced with Admin.";
                }
            }
        }
    }
}

$status_filter = strtolower(trim((string)($_GET['status'] ?? 'all')));
$bookings = [];
$user_reviews_by_booking = [];
$status_counts = ['all' => 0, 'pending' => 0, 'confirmed' => 0, 'active' => 0, 'completed' => 0, 'cancelled' => 0];

if (has_db_connection() && $user_id > 0) {
    $all_bookings = db_fetch_all("
        SELECT b.*, v.make, v.model, v.category, v.registration_number, v.image_url
        FROM bookings b
        JOIN vehicles v ON b.vehicle_id = v.id
        WHERE b.user_id = ?
        ORDER BY b.created_at DESC, b.id DESC
    ", "i", [$user_id]) ?: [];

    foreach ($all_bookings as $ab) {
        $status_counts['all']++;
        $st = strtolower(trim((string)($ab['booking_status'] ?? 'pending')));
        if (isset($status_counts[$st])) {
            $status_counts[$st]++;
        }
        if ($status_filter === 'all' || $status_filter === '' || $st === $status_filter) {
            $bookings[] = $ab;
        }
    }

    if (swiftdrive_cust_has_table('reviews')) {
        $my_reviews = db_fetch_all("SELECT * FROM reviews WHERE user_id = ? ORDER BY id DESC", "i", [$user_id]) ?: [];
        foreach ($my_reviews as $mr) {
            if (!empty($mr['booking_id'])) {
                $bid_key = (int)$mr['booking_id'];
                if (!isset($user_reviews_by_booking[$bid_key])) {
                    $user_reviews_by_booking[$bid_key] = $mr;
                }
            }
        }
    }
}

function swiftdrive_parse_condition_penalty(array $b): array {
    if (isset($b['condition_penalty_lkr']) && $b['condition_penalty_lkr'] !== null && $b['condition_penalty_lkr'] !== '') {
        $amt = max(0.0, (float)$b['condition_penalty_lkr']);
    } elseif (isset($b['damage_penalty_lkr']) && $b['damage_penalty_lkr'] !== null && $b['damage_penalty_lkr'] !== '') {
        $amt = max(0.0, (float)$b['damage_penalty_lkr']);
    } else {
        $amt = 0.0;
        $notes = (string)($b['condition_notes'] ?? '');
        if (preg_match('/Penalty:\s*LKR\s*([0-9,]+(?:\.[0-9]+)?)/i', $notes, $m)) {
            $amt = (float)str_replace(',', '', $m[1]);
        }
    }

    $label = 'Clean / Normal Wear';
    $notes = (string)($b['condition_notes'] ?? '');
    if (preg_match('/\[Condition:\s*([^|\]]+)/i', $notes, $m)) {
        $label = trim($m[1]);
    }
    return ['label' => $label, 'amount_lkr' => $amt];
}

function swiftdrive_booking_late_penalty(array $b): float {
    $stored_late = 0.0;
    foreach (['late_penalty_lkr', 'late_fee_lkr', 'late_fee'] as $col) {
        if (isset($b[$col]) && $b[$col] !== null && $b[$col] !== '') {
            $stored_late = max($stored_late, (float)$b[$col]);
        }
    }

    $actual_return = trim((string)($b['actual_return_at'] ?? ''));
    if ($actual_return === '' || $actual_return === '0000-00-00 00:00:00') {
        return max(0.0, $stored_late);
    }

    $scheduled_return = swiftdrive_scheduled_return_datetime(
        (string)($b['return_date'] ?? date('Y-m-d')),
        (string)($b['return_time'] ?? '')
    );

    $days = swiftdrive_compute_booking_days(
        (string)($b['pickup_date'] ?? date('Y-m-d')),
        (string)($b['return_date'] ?? date('Y-m-d')),
        (int)($b['total_days'] ?? 1)
    );
    $calc = swiftdrive_calculate_return_settlement([
        'pickup_odometer' => (int)($b['pickup_odometer'] ?? 0),
        'return_odometer' => (int)($b['return_odometer'] ?? 0),
        'rental_days' => $days,
        'free_km_per_day' => defined('SWIFTDRIVE_FREE_KM_PER_DAY') ? (float)SWIFTDRIVE_FREE_KM_PER_DAY : 150.0,
        'extra_km_rate_lkr' => defined('SWIFTDRIVE_EXTRA_KM_RATE_LKR') ? (float)SWIFTDRIVE_EXTRA_KM_RATE_LKR : 65.0,
        'fuel_penalty_per_pct_lkr' => defined('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR') ? (float)SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR : 350.0,
        'grace_period_mins' => defined('SWIFTDRIVE_GRACE_PERIOD_MINS') ? (int)SWIFTDRIVE_GRACE_PERIOD_MINS : 30,
        'late_penalty_per_hour_lkr' => defined('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR') ? (float)SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR : 1200.0,
        'fuel_level_pickup' => (int)($b['fuel_level_pickup'] ?? 100),
        'fuel_level_return' => (int)($b['fuel_level_return'] ?? 100),
        'scheduled_return_at' => $scheduled_return,
        'actual_return_at' => $actual_return,
        'daily_rate_lkr' => (float)($b['daily_rate'] ?? 9500),
        'damage_penalty_lkr' => 0.0,
    ]);
    $calc_late = (float)($calc['late']['penalty_lkr'] ?? 0.0);
    return $calc_late > 0 ? $calc_late : max(0.0, $stored_late);
}

$active_rates = function_exists('swiftdrive_load_merged_rates')
    ? swiftdrive_load_merged_rates(false)
    : [
        'free_km_per_day'       => defined('SWIFTDRIVE_FREE_KM_PER_DAY') ? (float)SWIFTDRIVE_FREE_KM_PER_DAY : 150.0,
        'extra_km_rate_lkr'     => defined('SWIFTDRIVE_EXTRA_KM_RATE_LKR') ? (float)SWIFTDRIVE_EXTRA_KM_RATE_LKR : 65.0,
        'fuel_penalty_per_pct'  => defined('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR') ? (float)SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR : 350.0,
        'grace_period_mins'     => defined('SWIFTDRIVE_GRACE_PERIOD_MINS') ? (int)SWIFTDRIVE_GRACE_PERIOD_MINS : 30,
        'late_penalty_per_hour' => defined('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR') ? (float)SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR : 1200.0,
        'super_cdw_daily_lkr'   => defined('SWIFTDRIVE_SUPER_CDW_DAILY_LKR') ? (float)SWIFTDRIVE_SUPER_CDW_DAILY_LKR : 2500.0,
        'deposit_rate_pct'      => defined('SWIFTDRIVE_DEPOSIT_RATE_PCT') ? (float)SWIFTDRIVE_DEPOSIT_RATE_PCT : 20.0,
    ];

$csrf_token = function_exists('csrf_token') ? csrf_token() : ($_SESSION['csrf_token'] ?? '');

$current_bookings = [];
$past_bookings = [];
if (!empty($all_bookings)) {
    foreach ($all_bookings as $ab) {
        $st = strtolower(trim((string)($ab['booking_status'] ?? 'pending')));
        if (in_array($st, ['pending', 'confirmed', 'active'], true)) {
            $current_bookings[] = $ab;
        } else {
            $past_bookings[] = $ab;
        }
    }
}

$featured_booking = $current_bookings[0] ?? null;
$other_current_bookings = count($current_bookings) > 1 ? array_slice($current_bookings, 1) : [];

$history_filter = strtolower(trim((string)($_GET['history'] ?? 'all')));
if (!in_array($history_filter, ['all', 'completed', 'cancelled'], true)) {
    $history_filter = 'all';
}

$filtered_past_bookings = array_values(array_filter($past_bookings, static function (array $b) use ($history_filter): bool {
    if ($history_filter === 'all') return true;
    return strtolower(trim((string)($b['booking_status'] ?? 'completed'))) === $history_filter;
}));

function swiftdrive_build_booking_meta(array $b, array $user_reviews_by_booking): array {
    $bid = (int)$b['id'];
    $vid = (int)$b['vehicle_id'];
    $days = swiftdrive_compute_booking_days(
        (string)($b['pickup_date'] ?? date('Y-m-d')),
        (string)($b['return_date'] ?? date('Y-m-d')),
        (int)($b['total_days'] ?? 1)
    );
    $status_lc = strtolower(trim((string)($b['booking_status'] ?? 'pending')));
    $status_lbl = ucfirst($status_lc);
    $actual_return_str = trim((string)($b['actual_return_at'] ?? ''));
    $show_penalties = $status_lc === 'completed' && $actual_return_str !== '' && $actual_return_str !== '0000-00-00 00:00:00';

    $extra_km = $show_penalties ? max(0, (int)($b['extra_km'] ?? 0)) : 0;
    $mileage_chg = $show_penalties ? max(0.0, (float)($b['mileage_charge_lkr'] ?? 0)) : 0.0;
    $is_ev_booking = strtolower(trim((string)($b['category'] ?? ''))) === 'ev'
        || (bool)preg_match('/\b(ev|electric|tesla|leaf|ioniq|taycan)\b/i', (string)($b['make'] ?? '') . ' ' . (string)($b['model'] ?? ''));
    $fuel_chg = $show_penalties && !$is_ev_booking ? max(0.0, (float)($b['fuel_charge_lkr'] ?? 0)) : 0.0;
    $late_pen = $show_penalties ? swiftdrive_booking_late_penalty($b) : 0.0;
    $cond_info = $show_penalties ? swiftdrive_parse_condition_penalty($b) : ['label' => 'Clean / Normal Wear', 'amount_lkr' => 0.0];
    $cond_pen = (float)$cond_info['amount_lkr'];
    $cond_label = (string)$cond_info['label'];
    $total_cost = max(0.0, (float)($b['total_amount'] ?? 0));
    $penalties_total = $show_penalties ? ($mileage_chg + $fuel_chg + $late_pen + $cond_pen) : 0.0;
    $raw_base = (isset($b['base_amount']) && $b['base_amount'] !== null && $b['base_amount'] !== '')
        ? max(0.0, (float)$b['base_amount'])
        : max(0.0, $total_cost - $penalties_total);
    if (!$show_penalties) {
        $base_trip_rate = $total_cost;
    } elseif ($total_cost > 0 && $raw_base + $penalties_total > $total_cost + 0.01) {
        $base_trip_rate = max(0.0, $total_cost - $penalties_total);
    } else {
        $base_trip_rate = $raw_base;
    }

    $img_src = swiftdrive_resolve_image_src((string)($b['image_url'] ?? ''), ['make' => $b['make'] ?? '', 'model' => $b['model'] ?? ''], '../');
    $can_cancel = $status_lc === 'pending';
    $can_rate = $status_lc === 'completed';
    $my_rev = ($status_lc === 'completed') ? ($user_reviews_by_booking[$bid] ?? null) : null;

    $voucher_payload = [
        'ref' => (string)($b['booking_ref'] ?? ''),
        'vehicle' => trim((string)($b['make'] ?? '') . ' ' . (string)($b['model'] ?? '')),
        'reg' => (string)($b['registration_number'] ?? ''),
        'branch' => (string)($b['pickup_branch'] ?? 'Negombo City Branch'),
        'pickup_date' => (string)($b['pickup_date'] ?? ''),
        'return_date' => (string)($b['return_date'] ?? ''),
        'days' => $days,
        'status' => $status_lbl,
        'show_penalties' => $show_penalties,
        'extra_km' => $extra_km,
        'mileage_lkr' => $mileage_chg,
        'is_ev' => $is_ev_booking,
        'fuel_lkr' => $fuel_chg,
        'late_lkr' => $late_pen,
        'condition_label' => $cond_label,
        'condition_lkr' => $cond_pen,
        'total_lkr' => $total_cost,
        'notes' => $show_penalties ? (string)($b['condition_notes'] ?? '') : '',
    ];
    $review_payload = [
        'booking_id' => $bid,
        'vehicle_id' => $vid,
        'vehicle' => trim((string)($b['make'] ?? '') . ' ' . (string)($b['model'] ?? '')),
        'ref' => (string)($b['booking_ref'] ?? ''),
        'rating' => (int)($my_rev['rating'] ?? 5),
        'title' => (string)($my_rev['title'] ?? ''),
        'comment' => (string)($my_rev['comment'] ?? ''),
    ];
    $detail_payload = [
        'id' => $bid,
        'ref' => (string)($b['booking_ref'] ?? ''),
        'category' => (string)($b['category'] ?? 'Fleet'),
        'status_lc' => $status_lc,
        'status_lbl' => $status_lbl,
        'vehicle' => trim((string)($b['make'] ?? '') . ' ' . (string)($b['model'] ?? '')),
        'reg' => (string)($b['registration_number'] ?? ''),
        'image' => $img_src,
        'branch' => (string)($b['pickup_branch'] ?? 'Negombo City Branch'),
        'pickup_date' => (string)($b['pickup_date'] ?? ''),
        'return_date' => (string)($b['return_date'] ?? ''),
        'days' => $days,
        'show_penalties' => $show_penalties,
        'extra_km' => $extra_km,
        'mileage_lkr' => $mileage_chg,
        'is_ev' => $is_ev_booking,
        'fuel_lkr' => $fuel_chg,
        'late_lkr' => $late_pen,
        'condition_label' => $cond_label,
        'condition_lkr' => $cond_pen,
        'base_trip_rate' => $base_trip_rate,
        'penalties_total' => $penalties_total,
        'total_lkr' => $total_cost,
        'can_rate' => $can_rate,
        'has_review' => (bool)$my_rev,
        'review_rating' => (int)($my_rev['rating'] ?? 0),
        'review_title' => (string)($my_rev['title'] ?? ''),
        'review_comment' => (string)($my_rev['comment'] ?? ''),
        'voucher' => $voucher_payload,
        'review' => $review_payload,
    ];

    return compact(
        'bid', 'vid', 'days', 'status_lc', 'status_lbl', 'show_penalties',
        'extra_km', 'mileage_chg', 'is_ev_booking', 'fuel_chg', 'late_pen',
        'cond_label', 'cond_pen', 'total_cost', 'penalties_total', 'base_trip_rate',
        'img_src', 'can_cancel', 'can_rate', 'my_rev', 'voucher_payload',
        'review_payload', 'detail_payload'
    );
}


$default_history_card = null;
if (!empty($filtered_past_bookings)) {
    $first_pb_meta = swiftdrive_build_booking_meta($filtered_past_bookings[0], $user_reviews_by_booking);
    $default_history_card = $first_pb_meta['detail_payload'];
} elseif (!empty($past_bookings)) {
    $first_pb_meta = swiftdrive_build_booking_meta($past_bookings[0], $user_reviews_by_booking);
    $default_history_card = $first_pb_meta['detail_payload'];
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.customer-workspace-wrap { max-width: 1120px; }
.workspace-eyebrow {
    font-size: 0.75rem;
    font-weight: 800;
    letter-spacing: 0.12em;
    color: #ea580c;
    text-transform: uppercase;
}
.current-rental-hero {
    border-radius: 22px;
    background: linear-gradient(125deg, #0b2d48 0%, #0f3d5e 62%, #134b72 100%);
    color: #ffffff;
    box-shadow: 0 18px 38px -12px rgba(11, 45, 72, 0.32);
    overflow: hidden;
}
.current-rental-img {
    width: 100%;
    max-width: 310px;
    height: 176px;
    object-fit: cover;
    border-radius: 16px;
    border: 2px solid rgba(255, 255, 255, 0.18);
    background: #ffffff;
}
.other-bookings-toggle {
    cursor: pointer;
}
.tracker-bar {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}
.tracker-step-line {
    height: 4px;
    border-radius: 999px;
    background: #e2e8f0;
    margin-bottom: 8px;
}
.tracker-step-line.is-done { background: #0f3b57; }
.tracker-step-line.is-active { background: #f59e0b; }
.history-card {
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    background: #ffffff;
    box-shadow: 0 8px 24px rgba(15, 59, 87, 0.05);
}
.history-table th {
    font-size: 0.72rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #64748b;
    font-weight: 700;
    border-bottom-width: 1px;
    padding: 12px 14px;
    white-space: nowrap;
}
.history-table td {
    padding: 14px;
    vertical-align: middle;
    border-color: #f1f5f9;
}
.history-row {
    cursor: pointer;
    transition: background-color 0.15s ease;
}
.history-row:hover { background-color: #f8fafc; }
.history-row.is-selected { background-color: #eff6ff; }
.penalty-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 12px 14px;
    font-size: 0.9rem;
}
.review-chip {
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 12px;
    padding: 10px 12px;
    font-size: 0.86rem;
}
.voucher-modal-box {
    border: 1px solid #cbd5e1;
    border-radius: 14px;
    padding: 18px;
    background: #ffffff;
}
.star-rating-row { display: inline-flex; align-items: center; gap: 8px; }
.star-rating-row .star-btn {
    background: transparent;
    border: 0;
    padding: 2px;
    font-size: 2rem;
    line-height: 1;
    color: #cbd5e1;
    cursor: pointer;
    transition: transform 0.12s ease, color 0.12s ease;
}
.star-rating-row .star-btn:hover,
.star-rating-row .star-btn.is-active { color: #f59e0b; transform: scale(1.08); }
#reviewModal, #voucherModal, #historyDetailModal { z-index: 2050; }
@media (max-width: 767px) {
    .tracker-bar { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media print {
    body * { visibility: hidden; }
    #voucherModal, #voucherModal * { visibility: visible; }
    #voucherModal { position: absolute; left: 0; top: 0; width: 100%; }
    .no-print { display: none !important; }
}
</style>

<main class="main-content py-4">
    <div class="container customer-workspace-wrap">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2">
            <div>
                <div class="workspace-eyebrow mb-1">&bull; CUSTOMER WORKSPACE</div>
                <h1 class="fw-bold mb-1" style="color: #0f3b57; font-size: 2.15rem;">My rentals</h1>
                <p class="text-secondary mb-0">Track your current reservation and click any past rental row to inspect its full settlement card.</p>
            </div>
            <a href="../fleet.php" class="btn btn-dark rounded-3 px-4 py-2 fw-semibold mt-3 mt-md-0" style="background:#0c2d48;border-color:#0c2d48;">
                Browse fleet &rarr;
            </a>
        </div>

        <?php if ($flash_msg !== ''): ?>
            <div class="alert alert-<?= htmlspecialchars($flash_type) ?> rounded-4 shadow-sm mb-4">
                <?= htmlspecialchars($flash_msg) ?>
            </div>
        <?php endif; ?>

        <!-- Current / Latest Active Booking Hero -->
        <?php if ($featured_booking): ?>
            <?php
                $fm = swiftdrive_build_booking_meta($featured_booking, $user_reviews_by_booking);
                $f_st = $fm['status_lc'];

                $step_requested = 'is-done';
                $step_confirmed = ($f_st === 'active') ? 'is-done' : (($f_st === 'confirmed') ? 'is-active' : '');
                $step_pickup    = ($f_st === 'active') ? 'is-active' : '';
                $step_return    = '';

                $hero_badge_class = match ($f_st) {
                    'confirmed' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                    'active'    => 'bg-success-subtle text-success border border-success-subtle',
                    default     => 'bg-light text-secondary border border-secondary-subtle',
                };
            ?>
            <section class="current-rental-hero mb-4">
                <div class="p-4 p-lg-5">
                    <div class="row g-4 align-items-center">
                        <div class="col-lg-8">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                                <span class="badge rounded-pill <?= $hero_badge_class ?> px-3 py-1 fw-semibold">
                                    &bull; <?= htmlspecialchars($fm['status_lbl']) ?>
                                </span>
                                <span class="font-monospace small text-white-50">
                                    <?= htmlspecialchars((string)($featured_booking['booking_ref'] ?? '')) ?>
                                </span>
                                <?php if (!empty($other_current_bookings)): ?>
                                    <button type="button"
                                            class="badge rounded-pill bg-white bg-opacity-10 text-white border border-white border-opacity-25 other-bookings-toggle"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#otherCurrentBookingsCollapse"
                                            aria-expanded="true"
                                            aria-controls="otherCurrentBookingsCollapse">
                                        +<?= count($other_current_bookings) ?> more active/pending
                                    </button>
                                <?php endif; ?>
                            </div>

                            <h2 class="fw-bold mb-2" style="font-size: 2rem;">
                                <?= htmlspecialchars((string)($featured_booking['make'] ?? '') . ' ' . (string)($featured_booking['model'] ?? '')) ?>
                            </h2>
                            <div class="d-flex flex-wrap gap-3 small text-white-50 mb-4">
                                <span><i class="bi bi-calendar3 me-1"></i><?= htmlspecialchars((string)($featured_booking['pickup_date'] ?? '')) ?> &rarr; <?= htmlspecialchars((string)($featured_booking['return_date'] ?? '')) ?> (<?= $fm['days'] ?>d)</span>
                                <span><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars((string)($featured_booking['pickup_branch'] ?? 'Negombo City Branch')) ?></span>
                                <span><strong class="text-white">LKR <?= number_format($fm['total_cost'], 0) ?></strong></span>
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <?php if ($fm['can_cancel']): ?>
                                    <form method="POST" action="customer.php" class="d-inline mb-0" onsubmit="return confirm('Cancel this pending booking?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                        <input type="hidden" name="action" value="cancel_booking">
                                        <input type="hidden" name="booking_id" value="<?= $fm['bid'] ?>">
                                        <button type="submit" class="btn btn-outline-light btn-sm rounded-pill px-3">
                                            <i class="bi bi-x-circle me-1"></i> Cancel Booking
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <button type="button"
                                        class="btn btn-light btn-sm rounded-pill px-3 fw-semibold btn-open-voucher"
                                        data-voucher='<?= htmlspecialchars(json_encode($fm['voucher_payload'], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>
                                    <i class="bi bi-download me-1"></i> Voucher
                                </button>
                            </div>
                        </div>

                        <div class="col-lg-4 text-lg-end">
                            <img src="<?= htmlspecialchars($fm['img_src']) ?>"
                                 alt="<?= htmlspecialchars((string)($featured_booking['make'] ?? '') . ' ' . (string)($featured_booking['model'] ?? '')) ?>"
                                 class="current-rental-img"
                                 onerror="this.onerror=null;this.src='../assets/images/fleet/suzuki-alto.jpeg';">
                        </div>
                    </div>
                </div>

                <div class="bg-white text-dark px-4 px-lg-5 py-4 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-3 small">
                        <strong class="text-dark">Booking tracker</strong>
                        <span class="text-muted">Pickup: <?= htmlspecialchars((string)($featured_booking['pickup_date'] ?? '')) ?></span>
                    </div>
                    <div class="tracker-bar">
                        <div>
                            <div class="tracker-step-line <?= $step_requested ?>"></div>
                            <div class="small fw-bold text-dark">&#10003; Requested</div>
                            <div class="small text-muted">Booking received</div>
                        </div>
                        <div>
                            <div class="tracker-step-line <?= $step_confirmed ?>"></div>
                            <div class="small fw-bold <?= $step_confirmed === '' ? 'text-muted' : 'text-dark' ?>">
                                <?= $step_confirmed === 'is-done' ? '&#10003; Confirmed' : '&bull; Confirmed' ?>
                            </div>
                            <div class="small text-muted"><?= $f_st === 'pending' ? 'Awaiting depot' : 'Ready for handover' ?></div>
                        </div>
                        <div>
                            <div class="tracker-step-line <?= $step_pickup ?>"></div>
                            <div class="small fw-bold <?= $step_pickup === '' ? 'text-muted' : 'text-dark' ?>">&bull; Pickup</div>
                            <div class="small text-muted"><?= htmlspecialchars((string)($featured_booking['pickup_branch'] ?? 'Negombo')) ?></div>
                        </div>
                        <div>
                            <div class="tracker-step-line <?= $step_return ?>"></div>
                            <div class="small fw-bold text-muted">&bull; Return</div>
                            <div class="small text-muted"><?= htmlspecialchars((string)($featured_booking['return_date'] ?? '')) ?></div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($other_current_bookings)): ?>
                    <div class="collapse show bg-white text-dark border-top" id="otherCurrentBookingsCollapse">
                        <div class="px-4 px-lg-5 py-3">
                            <div class="small fw-bold text-secondary mb-2">Other active / pending reservations (<?= count($other_current_bookings) ?>)</div>
                            <div class="d-flex flex-column gap-2">
                                <?php foreach ($other_current_bookings as $ob): ?>
                                    <?php
                                        $om = swiftdrive_build_booking_meta($ob, $user_reviews_by_booking);
                                        $ob_st = $om['status_lc'];
                                        $ob_badge = match ($ob_st) {
                                            'confirmed' => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                                            'active'    => 'bg-success-subtle text-success border-success-subtle',
                                            default     => 'bg-light text-secondary border-secondary-subtle',
                                        };
                                    ?>
                                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 p-3 rounded-3 border bg-light-subtle">
                                        <div class="d-flex align-items-center gap-3">
                                            <img src="<?= htmlspecialchars($om['img_src']) ?>"
                                                 alt="<?= htmlspecialchars((string)($ob['make'] ?? '') . ' ' . (string)($ob['model'] ?? '')) ?>"
                                                 style="width: 96px; height: 60px; object-fit: cover;"
                                                 class="rounded-2 border bg-white flex-shrink-0"
                                                 onerror="this.onerror=null;this.src='../assets/images/fleet/suzuki-alto.jpeg';">
                                            <div>
                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                    <span class="badge rounded-pill border <?= $ob_badge ?> px-2 py-0 small">
                                                        &bull; <?= htmlspecialchars($om['status_lbl']) ?>
                                                    </span>
                                                    <span class="font-monospace small text-muted">
                                                        <?= htmlspecialchars((string)($ob['booking_ref'] ?? '')) ?>
                                                    </span>
                                                    <strong class="text-dark">
                                                        <?= htmlspecialchars((string)($ob['make'] ?? '') . ' ' . (string)($ob['model'] ?? '')) ?>
                                                    </strong>
                                                </div>
                                                <div class="small text-secondary mt-1">
                                                    <?= htmlspecialchars((string)($ob['pickup_date'] ?? '')) ?> &rarr; <?= htmlspecialchars((string)($ob['return_date'] ?? '')) ?> (<?= $om['days'] ?>d)
                                                    &bull; <?= htmlspecialchars((string)($ob['pickup_branch'] ?? 'Negombo City Branch')) ?>
                                                    &bull; <strong class="text-dark">LKR <?= number_format($om['total_cost'], 0) ?></strong>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <?php if ($om['can_cancel']): ?>
                                                <form method="POST" action="customer.php" class="d-inline mb-0" onsubmit="return confirm('Cancel this pending booking?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                    <input type="hidden" name="action" value="cancel_booking">
                                                    <input type="hidden" name="booking_id" value="<?= $om['bid'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                                                        Cancel
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <button type="button"
                                                    class="btn btn-outline-secondary btn-sm rounded-pill px-3 btn-open-voucher"
                                                    data-voucher='<?= htmlspecialchars(json_encode($om['voucher_payload'], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>
                                                Voucher
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <section class="history-card p-4 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <h4 class="fw-bold mb-1" style="color: #0f3b57;">No active or pending reservation</h4>
                    <p class="text-secondary mb-0">Start a new trip from the fleet or inspect your past rentals below.</p>
                </div>
                <a href="../fleet.php" class="btn btn-primary rounded-pill px-4">Reserve a Vehicle</a>
            </section>
        <?php endif; ?>

        <?php
        $latest_completed_meta = null;
        foreach ($past_bookings as $pb_item) {
            if (strtolower(trim((string)($pb_item['booking_status'] ?? ''))) === 'completed') {
                $latest_completed_meta = swiftdrive_build_booking_meta($pb_item, $user_reviews_by_booking);
                break;
            }
        }
        ?>
        <?php if ($latest_completed_meta && empty($current_bookings)): ?>
            <?php $lcm = $latest_completed_meta; ?>
            <section class="history-card p-4 p-lg-5 mb-4" id="latest-completed-card">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-light text-dark border"><?= htmlspecialchars((string)($lcm['detail_payload']['category'] ?? 'Fleet')) ?></span>
                        <span class="badge bg-success-subtle text-success border border-success-subtle">Completed</span>
                        <span class="font-monospace small text-primary fw-bold ms-1">Ref: <?= htmlspecialchars((string)($lcm['voucher_payload']['ref'] ?? '')) ?></span>
                    </div>
                    <button type="button"
                            class="btn btn-sm btn-outline-secondary rounded-pill px-3"
                            onclick="document.getElementById('latest-completed-card')?.classList.toggle('d-none');">
                        Hide card
                    </button>
                </div>

                <div class="row g-4 align-items-center mb-3">
                    <div class="col-md-8 d-flex gap-3 align-items-center">
                        <img src="<?= htmlspecialchars((string)$lcm['img_src']) ?>"
                             alt="<?= htmlspecialchars((string)$lcm['voucher_payload']['vehicle']) ?>"
                             style="width: 148px; height: 94px; object-fit: cover;"
                             class="rounded-3 border bg-light flex-shrink-0"
                             onerror="this.onerror=null;this.src='../assets/images/fleet/suzuki-alto.jpeg';">
                        <div>
                            <h4 class="fw-bold mb-1" style="color: #0f3b57;"><?= htmlspecialchars((string)$lcm['voucher_payload']['vehicle']) ?></h4>
                            <div class="small text-secondary"><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars((string)$lcm['voucher_payload']['branch']) ?></div>
                            <div class="small text-muted"><?= htmlspecialchars((string)$lcm['voucher_payload']['pickup_date']) ?> &rarr; <?= htmlspecialchars((string)$lcm['voucher_payload']['return_date']) ?> (<?= (int)$lcm['days'] ?> Days)</div>
                        </div>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <div class="small text-muted">
                            Base Trip Rate: <strong class="text-dark">LKR <?= number_format((float)$lcm['base_trip_rate'], 0) ?></strong>
                            <?php if ($lcm['show_penalties'] && (float)$lcm['penalties_total'] > 0): ?>
                                <span class="text-danger ms-1">(+LKR <?= number_format((float)$lcm['penalties_total'], 0) ?> fees)</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted">Total Cost</div>
                        <div class="fs-3 fw-bold" style="color: #0f3b57;">LKR <?= number_format((float)$lcm['total_cost'], 0) ?></div>
                    </div>
                </div>

                <?php if ($lcm['show_penalties']): ?>
                    <div class="penalty-box mb-3">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                            <span>Extra KM: <strong><?= number_format((int)$lcm['extra_km']) ?> km</strong> (LKR <?= number_format((float)$lcm['mileage_chg'], 0) ?>)</span>
                            <?php if ($lcm['is_ev_booking']): ?>
                                <span class="badge bg-success-subtle text-success border">EV — No Fuel Charge</span>
                            <?php else: ?>
                                <span>Fuel Charge: <strong>LKR <?= number_format((float)$lcm['fuel_chg'], 0) ?></strong></span>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                            <span>Late Penalty <span class="badge bg-white text-secondary border">Auto</span>: <strong class="<?= ((float)$lcm['late_pen'] > 0) ? 'text-danger' : '' ?>">LKR <?= number_format((float)$lcm['late_pen'], 0) ?></strong></span>
                            <span>Condition Penalty: <strong class="<?= ((float)$lcm['cond_pen'] > 0) ? 'text-danger' : '' ?>">LKR <?= number_format((float)$lcm['cond_pen'], 0) ?></strong></span>
                        </div>
                        <div class="small text-muted">Condition: <?= htmlspecialchars((string)$lcm['cond_label']) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($lcm['my_rev'])): ?>
                    <div class="review-chip mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong class="text-dark">Your Vehicle Review</strong>
                            <span class="text-warning fw-bold"><?= (int)($lcm['my_rev']['rating'] ?? 5) ?>&#9733; / 5</span>
                        </div>
                        <?php if (!empty($lcm['my_rev']['title'])): ?>
                            <div class="fw-semibold small mt-1"><?= htmlspecialchars((string)$lcm['my_rev']['title']) ?></div>
                        <?php endif; ?>
                        <div class="text-secondary mt-1"><?= htmlspecialchars((string)$lcm['my_rev']['comment']) ?></div>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap justify-content-end gap-2 pt-2 border-top">
                    <?php if ($lcm['can_rate']): ?>
                        <button type="button"
                                class="btn btn-outline-warning text-dark rounded-pill px-3 btn-open-review"
                                data-review='<?= htmlspecialchars(json_encode($lcm['review_payload'], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>
                            <i class="bi bi-star-fill text-warning me-1"></i> <?= !empty($lcm['my_rev']) ? 'Edit Rate' : 'Rate' ?>
                        </button>
                    <?php endif; ?>
                    <button type="button"
                            class="btn btn-outline-secondary rounded-pill px-3 btn-open-voucher"
                            data-voucher='<?= htmlspecialchars(json_encode($lcm['voucher_payload'], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>
                        <i class="bi bi-download me-1"></i> Voucher
                    </button>
                </div>
            </section>
        <?php endif; ?>

        <!-- Past Rentals Table -->
        <section class="history-card p-4 p-lg-5 mb-5">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
                <div>
                    <h3 class="fw-bold mb-1" style="color: #0f3b57;">Past rentals</h3>
                    <p class="text-secondary small mb-0">Your completed and cancelled reservations. Click a row to view full breakdown, rating, and voucher.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach (['all' => 'All', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $hk => $hl): ?>
                        <a href="customer.php?history=<?= urlencode($hk) ?>"
                           class="btn btn-sm rounded-pill px-3 <?= $history_filter === $hk ? 'btn-primary' : 'btn-outline-secondary' ?>">
                            <?= $hl ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (empty($filtered_past_bookings)): ?>
                <div class="text-center py-4 text-muted">No past bookings in this view.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table history-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Booking</th>
                                <th>Vehicle</th>
                                <th>Rental dates</th>
                                <th>Branch</th>
                                <th class="text-end">Total</th>
                                <th>Status</th>
                                <th class="text-end">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($filtered_past_bookings as $pb): ?>
                                <?php
                                    $pm = swiftdrive_build_booking_meta($pb, $user_reviews_by_booking);
                                    $is_cancelled = ($pm['status_lc'] === 'cancelled');
                                    $branch_short = str_contains((string)($pb['pickup_branch'] ?? ''), 'BIA') ? 'BIA' : 'Negombo';
                                ?>
                                <tr class="history-row"
                                    tabindex="0"
                                    role="button"
                                    data-detail='<?= htmlspecialchars(json_encode($pm['detail_payload'], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>
                                    <td class="font-monospace fw-semibold text-dark">
                                        <?= htmlspecialchars((string)($pb['booking_ref'] ?? '')) ?>
                                    </td>
                                    <td class="fw-semibold" style="color: #0f3b57;">
                                        <?= htmlspecialchars((string)($pb['make'] ?? '') . ' ' . (string)($pb['model'] ?? '')) ?>
                                    </td>
                                    <td class="text-secondary small">
                                        <?= htmlspecialchars((string)($pb['pickup_date'] ?? '')) ?> &rarr; <?= htmlspecialchars((string)($pb['return_date'] ?? '')) ?>
                                    </td>
                                    <td class="text-secondary small">
                                        <?= htmlspecialchars($branch_short) ?>
                                    </td>
                                    <td class="text-end fw-bold text-dark">
                                        <?= $is_cancelled ? '&mdash;' : ('LKR ' . number_format($pm['total_cost'], 0)) ?>
                                    </td>
                                    <td>
                                        <?php if ($is_cancelled): ?>
                                            <span class="badge rounded-pill bg-secondary-subtle text-secondary border">Cancelled</span>
                                        <?php else: ?>
                                            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Completed</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="#history-detail"
                                           class="link-primary fw-semibold small text-decoration-none js-open-history-card"
                                           data-detail='<?= htmlspecialchars(json_encode($pm['detail_payload'], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>
                                            View card &rarr;
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- Inline Card Below Table (shown when View card / row is clicked) -->
        <section class="history-card p-4 p-lg-5 mb-5 d-none" id="past-detail-card">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-light text-dark border" id="pd_category">Fleet</span>
                    <span class="badge border" id="pd_status_badge">Completed</span>
                    <span class="font-monospace small text-primary fw-bold ms-1" id="pd_ref">Ref: -</span>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="pd_close_btn">
                    Hide card
                </button>
            </div>

            <div class="row g-4 align-items-center mb-3">
                <div class="col-md-8 d-flex gap-3 align-items-center">
                    <img id="pd_img" src="../assets/images/fleet/suzuki-alto.jpeg" alt="Vehicle"
                         style="width: 148px; height: 94px; object-fit: cover;"
                         class="rounded-3 border bg-light flex-shrink-0"
                         onerror="this.onerror=null;this.src='../assets/images/fleet/suzuki-alto.jpeg';">
                    <div>
                        <h4 class="fw-bold mb-1" style="color: #0f3b57;" id="pd_vehicle">-</h4>
                        <div class="small text-secondary" id="pd_branch">-</div>
                        <div class="small text-muted" id="pd_dates">-</div>
                    </div>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="small text-muted">
                        Base Trip Rate: <strong class="text-dark" id="pd_base_rate">LKR 0</strong>
                        <span class="text-danger ms-1 d-none" id="pd_fees_note"></span>
                    </div>
                    <div class="small text-muted">Total Cost</div>
                    <div class="fs-3 fw-bold" style="color: #0f3b57;" id="pd_total">LKR 0</div>
                </div>
            </div>

            <div class="penalty-box mb-3 d-none" id="pd_penalties_box">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                    <span>Extra KM: <strong id="pd_extra_km">0 km</strong> (<span id="pd_mileage">LKR 0</span>)</span>
                    <span id="pd_fuel_wrap">Fuel Charge: <strong id="pd_fuel">LKR 0</strong></span>
                </div>
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                    <span>Late Penalty <span class="badge bg-white text-secondary border">Auto</span>: <strong id="pd_late">LKR 0</strong></span>
                    <span>Condition Penalty: <strong id="pd_condition">LKR 0</strong></span>
                </div>
                <div class="small text-muted" id="pd_cond_label">Condition: Clean / Normal Wear</div>
            </div>

            <div class="review-chip mb-3 d-none" id="pd_review_box">
                <div class="d-flex justify-content-between align-items-center">
                    <strong class="text-dark">Your Vehicle Review</strong>
                    <span class="text-warning fw-bold" id="pd_review_stars">5&#9733; / 5</span>
                </div>
                <div class="fw-semibold small mt-1 d-none" id="pd_review_title"></div>
                <div class="text-secondary mt-1" id="pd_review_comment"></div>
            </div>

            <div class="d-flex flex-wrap justify-content-end gap-2 pt-2 border-top">
                <button type="button" class="btn btn-outline-warning text-dark rounded-pill px-3 d-none" id="pd_rate_btn">
                    <i class="bi bi-star-fill text-warning me-1"></i> <span id="pd_rate_label">Rate</span>
                </button>
                <button type="button" class="btn btn-outline-secondary rounded-pill px-3" id="pd_voucher_btn">
                    <i class="bi bi-download me-1"></i> Voucher
                </button>
            </div>
        </section>

        <!-- Estimator Section -->
        <div class="mt-4">
            <section class="py-5 border-top" id="rate-estimator">
                <div class="card border-0 shadow-sm rounded-4 p-4 p-lg-5 bg-white">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
                        <div>
                            <span class="badge bg-warning-subtle text-dark border px-3 py-1 rounded-pill small fw-bold mb-1">TRANSPARENT PRICING</span>
                            <h2 class="fw-bold mb-0" style="color: #0f3b57;">Live Trip &amp; Return Fee Estimator</h2>
                            <div class="small text-muted">
                                Active rates: <?= (int)$active_rates['free_km_per_day'] ?> km/day free &bull;
                                LKR <?= number_format((float)$active_rates['extra_km_rate_lkr'], 0) ?>/extra km &bull;
                                LKR <?= number_format((float)$active_rates['late_penalty_per_hour'], 0) ?>/late hr (<?= (int)$active_rates['grace_period_mins'] ?>m grace)
                            </div>
                        </div>
                        <span class="badge bg-success-subtle text-success border px-3 py-2 rounded-pill" id="ratesSyncBadge">
                            <i class="bi bi-broadcast me-1"></i> Live Rates Synced
                        </span>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-3">
                            <label for="est_daily_rate" class="form-label small fw-semibold">Daily Rate (LKR)</label>
                            <input type="number" id="est_daily_rate" class="form-control" value="9500" min="1000" step="500">
                        </div>
                        <div class="col-md-2">
                            <label for="est_days" class="form-label small fw-semibold">Rental Days</label>
                            <input type="number" id="est_days" class="form-control" value="3" min="1" max="60">
                        </div>
                        <div class="col-md-2">
                            <label for="est_km_driven" class="form-label small fw-semibold">Total KM Driven</label>
                            <input type="number" id="est_km_driven" class="form-control" value="500" min="0" step="10">
                        </div>
                        <div class="col-md-2">
                            <label for="est_late_hours" class="form-label small fw-semibold">Late Hours</label>
                            <input type="number" id="est_late_hours" class="form-control" value="0" min="0" max="72">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="est_super_cdw">
                                <label class="form-check-label small fw-semibold" for="est_super_cdw">
                                    Super CDW (+LKR <?= number_format((float)$active_rates['super_cdw_daily_lkr'], 0) ?>/day)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mt-3 pt-3 border-top align-items-center">
                        <div class="col-sm-4">
                            <div class="small text-muted">Estimated Base + CDW</div>
                            <div class="fs-5 fw-bold" style="color: #0f3b57;" id="est_base_out">LKR 28,500</div>
                        </div>
                        <div class="col-sm-4">
                            <div class="small text-muted">Estimated Extra KM &amp; Late Fees</div>
                            <div class="fs-5 fw-bold text-danger" id="est_fees_out">LKR 3,250</div>
                        </div>
                        <div class="col-sm-4 text-sm-end">
                            <div class="small text-muted">Est. Deposit (<?= (float)$active_rates['deposit_rate_pct'] ?>%)</div>
                            <div class="fs-5 fw-bold text-primary" id="est_deposit_out">LKR 5,700</div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</main>

<!-- Clicked Past Booking Full Detail Card Modal -->
<div class="modal fade" id="historyDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header">
                <div>
                    <span class="badge bg-light text-dark border me-1" id="hd_category">Fleet</span>
                    <span class="badge border" id="hd_status_badge">Completed</span>
                    <div class="font-monospace small text-primary fw-bold mt-1" id="hd_ref">Ref: -</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex gap-3 align-items-center mb-3">
                    <img id="hd_img" src="../assets/images/fleet/suzuki-alto.jpeg" alt="Vehicle"
                         style="width: 132px; height: 84px; object-fit: cover;"
                         class="rounded-3 border bg-light flex-shrink-0"
                         onerror="this.onerror=null;this.src='../assets/images/fleet/suzuki-alto.jpeg';">
                    <div>
                        <h4 class="fw-bold mb-1" style="color: #0f3b57;" id="hd_vehicle">-</h4>
                        <div class="small text-secondary" id="hd_branch">-</div>
                        <div class="small text-muted" id="hd_dates">-</div>
                    </div>
                </div>

                <div class="penalty-box mb-3" id="hd_penalties_box">
                    <div class="d-flex justify-content-between mb-1">
                        <span>Extra KM: <strong id="hd_extra_km">0 km</strong> (<span id="hd_mileage">LKR 0</span>)</span>
                        <span id="hd_fuel_wrap">Fuel Charge: <strong id="hd_fuel">LKR 0</strong></span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span>Late Penalty <span class="badge bg-white text-secondary border">Auto</span>: <strong id="hd_late">LKR 0</strong></span>
                        <span>Condition Penalty: <strong id="hd_condition">LKR 0</strong></span>
                    </div>
                    <div class="small text-muted" id="hd_cond_label">Condition: Clean / Normal Wear</div>
                </div>

                <div class="review-chip mb-3 d-none" id="hd_review_box">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong class="text-dark">Your Vehicle Review</strong>
                        <span class="text-warning fw-bold" id="hd_review_stars">5&#9733; / 5</span>
                    </div>
                    <div class="fw-semibold small mt-1 d-none" id="hd_review_title"></div>
                    <div class="text-secondary mt-1" id="hd_review_comment"></div>
                </div>

                <div class="pt-3 border-top d-flex flex-wrap justify-content-between align-items-end gap-3">
                    <div>
                        <div class="small text-muted">
                            Base Trip Rate: <strong class="text-dark" id="hd_base_rate">LKR 0</strong>
                            <span class="text-danger ms-1 d-none" id="hd_fees_note"></span>
                        </div>
                        <div class="small text-muted">Total Cost</div>
                        <div class="fs-3 fw-bold" style="color: #0f3b57;" id="hd_total">LKR 0</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-outline-warning text-dark rounded-pill px-3 d-none" id="hd_rate_btn">
                            <i class="bi bi-star-fill text-warning me-1"></i> <span id="hd_rate_label">Rate</span>
                        </button>
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-3" id="hd_voucher_btn">
                            <i class="bi bi-download me-1"></i> Voucher
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Rate Vehicle Modal (1 to 5 Stars) -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form method="POST" action="customer.php" id="reviewForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="action" value="submit_vehicle_review">
                <input type="hidden" name="booking_id" id="rev_booking_id" value="0">
                <input type="hidden" name="vehicle_id" id="rev_vehicle_id" value="0">
                <input type="hidden" name="rating" id="rev_rating_value" value="5">

                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold mb-0" style="color: #0f3b57;">Rate Vehicle (1–5 Stars)</h5>
                        <div class="small text-muted" id="rev_vehicle_subtitle">-</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold d-block mb-2">Select Rating</label>
                        <div class="star-rating-row" id="starPicker" role="radiogroup" aria-label="Rating 1 to 5 stars">
                            <button type="button" class="star-btn is-active" data-value="1" aria-label="1 star">&#9733;</button>
                            <button type="button" class="star-btn is-active" data-value="2" aria-label="2 stars">&#9733;</button>
                            <button type="button" class="star-btn is-active" data-value="3" aria-label="3 stars">&#9733;</button>
                            <button type="button" class="star-btn is-active" data-value="4" aria-label="4 stars">&#9733;</button>
                            <button type="button" class="star-btn is-active" data-value="5" aria-label="5 stars">&#9733;</button>
                            <span class="ms-2 small fw-semibold text-secondary" id="rev_rating_label">5 / 5 Stars</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Headline (optional)</label>
                        <input type="text" name="review_title" id="rev_title" class="form-control" maxlength="160" placeholder="Smooth drive, clean cabin, great BIA pickup">
                    </div>

                    <div class="mb-0">
                        <label class="form-label small fw-semibold">Your Review *</label>
                        <textarea name="comment" id="rev_comment" class="form-control" rows="4" required placeholder="Share your experience with vehicle comfort, fuel efficiency, and handover..."></textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light border rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4">
                        <i class="bi bi-send-check me-1"></i> Save Rating
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Voucher Modal -->
<div class="modal fade" id="voucherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header no-print">
                <h5 class="modal-title fw-bold" style="color: #0f3b57;">SwiftDrive Rental &amp; Settlement Voucher</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="voucher-modal-box" id="voucher_content">
                    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
                        <div>
                            <div class="fw-bold fs-5" style="color: #0f3b57;">SwiftDrive Rentals</div>
                            <div class="small text-muted">Negombo &amp; BIA Airport Operations</div>
                        </div>
                        <div class="text-end">
                            <div class="font-monospace fw-bold text-primary" id="v_ref">Ref: -</div>
                            <span class="badge bg-light text-dark border" id="v_status">-</span>
                        </div>
                    </div>

                    <div class="row g-2 small mb-3">
                        <div class="col-sm-6"><strong>Vehicle:</strong> <span id="v_vehicle">-</span> (<span class="font-monospace" id="v_reg">-</span>)</div>
                        <div class="col-sm-6"><strong>Branch:</strong> <span id="v_branch">-</span></div>
                        <div class="col-sm-6"><strong>Dates:</strong> <span id="v_dates">-</span></div>
                        <div class="col-sm-6" id="v_cond_wrap"><strong>Condition:</strong> <span id="v_cond_label">-</span></div>
                    </div>

                    <table class="table table-sm table-bordered mb-3">
                        <thead class="table-light">
                            <tr>
                                <th>Settlement Item</th>
                                <th class="text-end">Amount (LKR)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="v-penalty-row">
                                <td>Extra Mileage (<span id="v_extra_km">0</span> km)</td>
                                <td class="text-end" id="v_mileage">LKR 0</td>
                            </tr>
                            <tr class="v-penalty-row v-fuel-row">
                                <td>Fuel Shortage Charge</td>
                                <td class="text-end" id="v_fuel">LKR 0</td>
                            </tr>
                            <tr class="v-penalty-row">
                                <td>Late Return Penalty <span class="badge bg-light text-secondary border ms-1">Auto</span></td>
                                <td class="text-end fw-semibold" id="v_late">LKR 0</td>
                            </tr>
                            <tr class="v-penalty-row">
                                <td>Condition / Damage Penalty</td>
                                <td class="text-end fw-semibold" id="v_condition">LKR 0</td>
                            </tr>
                            <tr class="table-active">
                                <td class="fw-bold">Total Settlement Cost</td>
                                <td class="text-end fw-bold" id="v_total">LKR 0</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="small text-muted" id="v_notes"></div>
                </div>
            </div>
            <div class="modal-footer no-print">
                <button type="button" class="btn btn-light border rounded-pill px-3" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary rounded-pill px-4" onclick="window.print();">
                    <i class="bi bi-printer me-1"></i> Print Voucher
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(() => {
    const fmt = (v) => 'LKR ' + Math.round(Number(v) || 0).toLocaleString('en-US');

    // Fallback collapse toggle in case Bootstrap JS isn't loaded or is delayed
    document.querySelectorAll('.other-bookings-toggle').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            const targetSel = btn.getAttribute('data-bs-target') || '#otherCurrentBookingsCollapse';
            const panel = document.querySelector(targetSel);
            if (!panel) return;
            if (window.bootstrap && window.bootstrap.Collapse) {
                return;
            }
            e.preventDefault();
            const isOpen = panel.classList.contains('show');
            panel.classList.toggle('show', !isOpen);
            btn.setAttribute('aria-expanded', String(!isOpen));
        });
    });

    const voucherEl = document.getElementById('voucherModal');
    const voucherModal = (voucherEl && window.bootstrap) ? new bootstrap.Modal(voucherEl) : null;

    document.querySelectorAll('.btn-open-voucher').forEach((btn) => {
        btn.addEventListener('click', () => {
            let d = {};
            try { d = JSON.parse(btn.dataset.voucher || '{}'); } catch (_) {}

            document.getElementById('v_ref').textContent = 'Ref: ' + (d.ref || '-');
            document.getElementById('v_status').textContent = d.status || '-';
            document.getElementById('v_vehicle').textContent = d.vehicle || '-';
            document.getElementById('v_reg').textContent = d.reg || '-';
            document.getElementById('v_branch').textContent = d.branch || '-';
            document.getElementById('v_dates').textContent = (d.pickup_date || '') + ' -> ' + (d.return_date || '') + ' (' + (d.days || 1) + ' Days)';
            document.getElementById('v_cond_label').textContent = d.condition_label || 'Clean / Normal Wear';
            document.getElementById('v_extra_km').textContent = Number(d.extra_km || 0).toLocaleString('en-US');
            document.getElementById('v_mileage').textContent = fmt(d.mileage_lkr);
            document.getElementById('v_fuel').textContent = fmt(d.fuel_lkr);
            document.getElementById('v_late').textContent = fmt(d.late_lkr);
            document.getElementById('v_condition').textContent = fmt(d.condition_lkr);
            document.getElementById('v_total').textContent = fmt(d.total_lkr);
            document.getElementById('v_notes').textContent = d.notes ? ('Inspection Notes: ' + d.notes) : '';

            const showPen = Boolean(d.show_penalties);
            document.getElementById('v_cond_wrap').style.display = showPen ? '' : 'none';
            const isEv = Boolean(d.is_ev);
            document.querySelectorAll('#voucherModal .v-penalty-row').forEach((tr) => {
                const isFuelRow = tr.classList.contains('v-fuel-row');
                tr.style.display = (showPen && !(isEv && isFuelRow)) ? '' : 'none';
            });

            if (voucherModal) voucherModal.show();
        });
    });

    const reviewEl = document.getElementById('reviewModal');
    const reviewModal = (reviewEl && window.bootstrap) ? new bootstrap.Modal(reviewEl) : null;
    const ratingInput = document.getElementById('rev_rating_value');
    const ratingLabel = document.getElementById('rev_rating_label');
    const starBtns = Array.from(document.querySelectorAll('#starPicker .star-btn'));

    function setStarRating(val) {
        const clamped = Math.max(1, Math.min(5, Number(val) || 5));
        if (ratingInput) ratingInput.value = String(clamped);
        if (ratingLabel) ratingLabel.textContent = clamped + ' / 5 Stars';
        starBtns.forEach((btn) => {
            const v = Number(btn.dataset.value || 0);
            btn.classList.toggle('is-active', v <= clamped);
        });
    }

    starBtns.forEach((btn) => {
        btn.addEventListener('click', () => setStarRating(btn.dataset.value));
    });

    function openReviewFromButton(btn) {
        let d = {};
        try { d = JSON.parse(btn.dataset.review || '{}'); } catch (_) {}

        document.getElementById('rev_booking_id').value = d.booking_id || 0;
        document.getElementById('rev_vehicle_id').value = d.vehicle_id || 0;
        document.getElementById('rev_vehicle_subtitle').textContent = (d.vehicle || 'Vehicle') + (d.ref ? (' • Ref: ' + d.ref) : '');
        document.getElementById('rev_title').value = d.title || '';
        document.getElementById('rev_comment').value = d.comment || '';
        setStarRating(d.rating || 5);

        const activeModal = (reviewEl && window.bootstrap)
            ? (bootstrap.Modal.getOrCreateInstance(reviewEl))
            : null;
        if (activeModal) {
            activeModal.show();
        } else if (reviewEl) {
            reviewEl.classList.add('show');
            reviewEl.style.display = 'block';
            reviewEl.removeAttribute('aria-hidden');
        }
    }

    window.__swiftdriveOpenReview = openReviewFromButton;

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-open-review');
        if (btn) {
            e.preventDefault();
            openReviewFromButton(btn);
        }
    });

    if (reviewEl && !window.bootstrap) {
        reviewEl.querySelectorAll('[data-bs-dismiss="modal"], .btn-close').forEach((closeBtn) => {
            closeBtn.addEventListener('click', () => {
                reviewEl.classList.remove('show');
                reviewEl.style.display = 'none';
                reviewEl.setAttribute('aria-hidden', 'true');
            });
        });
    }
})();
</script>

<script>
(() => {
    const fmt = (v) => 'LKR ' + Math.round(Number(v) || 0).toLocaleString('en-US');
    const detailEl = document.getElementById('historyDetailModal');
    const detailModal = (detailEl && window.bootstrap) ? new bootstrap.Modal(detailEl) : null;
    let currentDetail = <?= json_encode($default_history_card, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    if (currentDetail) {
        populateBelowTableCard(currentDetail);
    }

    function populateInlineCard(d) {
        const sec = document.getElementById('past-detail-card');
        if (!sec || !d) return;
        sec.classList.remove('d-none');

        document.getElementById('pd_category').textContent = d.category || 'Fleet';
        const badge = document.getElementById('pd_status_badge');
        badge.textContent = d.status_lbl || 'Completed';
        badge.className = 'badge border ' + (d.status_lc === 'cancelled'
            ? 'bg-secondary-subtle text-secondary'
            : 'bg-success-subtle text-success border-success-subtle');
        document.getElementById('pd_ref').textContent = 'Ref: ' + (d.ref || '-');
        document.getElementById('pd_img').src = d.image || '../assets/images/fleet/suzuki-alto.jpeg';
        document.getElementById('pd_vehicle').textContent = d.vehicle || '-';
        document.getElementById('pd_branch').innerHTML = '<i class="bi bi-geo-alt me-1"></i>' + (d.branch || 'Negombo City Branch');
        document.getElementById('pd_dates').textContent = (d.pickup_date || '') + ' -> ' + (d.return_date || '') + ' (' + (d.days || 1) + ' Days)';

        const penBox = document.getElementById('pd_penalties_box');
        penBox.classList.toggle('d-none', !d.show_penalties);
        if (d.show_penalties) {
            document.getElementById('pd_extra_km').textContent = Number(d.extra_km || 0).toLocaleString('en-US') + ' km';
            document.getElementById('pd_mileage').textContent = fmt(d.mileage_lkr);
            const fuelWrap = document.getElementById('pd_fuel_wrap');
            if (d.is_ev) {
                fuelWrap.innerHTML = '<span class="badge bg-success-subtle text-success border">EV — No Fuel Charge</span>';
            } else {
                fuelWrap.innerHTML = 'Fuel Charge: <strong>' + fmt(d.fuel_lkr) + '</strong>';
            }
            const lateEl = document.getElementById('pd_late');
            lateEl.textContent = fmt(d.late_lkr);
            lateEl.className = Number(d.late_lkr || 0) > 0 ? 'text-danger' : '';
            const condEl = document.getElementById('pd_condition');
            condEl.textContent = fmt(d.condition_lkr);
            condEl.className = Number(d.condition_lkr || 0) > 0 ? 'text-danger' : '';
            document.getElementById('pd_cond_label').textContent = 'Condition: ' + (d.condition_label || 'Clean / Normal Wear');
        }

        const revBox = document.getElementById('pd_review_box');
        if (d.has_review) {
            revBox.classList.remove('d-none');
            document.getElementById('pd_review_stars').innerHTML = (d.review_rating || 5) + '&#9733; / 5';
            const titleEl = document.getElementById('pd_review_title');
            if (d.review_title) {
                titleEl.textContent = d.review_title;
                titleEl.classList.remove('d-none');
            } else {
                titleEl.classList.add('d-none');
            }
            document.getElementById('pd_review_comment').textContent = d.review_comment || '';
        } else {
            revBox.classList.add('d-none');
        }

        document.getElementById('pd_base_rate').textContent = fmt(d.base_trip_rate);
        const feesNote = document.getElementById('pd_fees_note');
        if (d.show_penalties && Number(d.penalties_total || 0) > 0) {
            feesNote.textContent = '(+' + fmt(d.penalties_total) + ' fees)';
            feesNote.classList.remove('d-none');
        } else {
            feesNote.classList.add('d-none');
        }
        document.getElementById('pd_total').textContent = fmt(d.total_lkr);

        const rateBtn = document.getElementById('pd_rate_btn');
        rateBtn.classList.toggle('d-none', !d.can_rate);
        document.getElementById('pd_rate_label').textContent = d.has_review ? 'Edit Rate' : 'Rate';
    }

    function openDetailFromData(d, row = null, openModal = true) {
        if (!d) return;
        currentDetail = d;
        if (row) {
            document.querySelectorAll('.history-row').forEach((r) => r.classList.toggle('is-selected', r === row));
        }
        populateInlineCard(d);

        document.getElementById('hd_category').textContent = d.category || 'Fleet';
        const badge = document.getElementById('hd_status_badge');
        badge.textContent = d.status_lbl || 'Completed';
        badge.className = 'badge border ' + (d.status_lc === 'cancelled'
            ? 'bg-secondary-subtle text-secondary'
            : 'bg-success-subtle text-success border-success-subtle');

        document.getElementById('hd_ref').textContent = 'Ref: ' + (d.ref || '-');
        document.getElementById('hd_img').src = d.image || '../assets/images/fleet/suzuki-alto.jpeg';
        document.getElementById('hd_vehicle').textContent = d.vehicle || '-';
        document.getElementById('hd_branch').innerHTML = '<i class="bi bi-geo-alt me-1"></i>' + (d.branch || 'Negombo City Branch');
        document.getElementById('hd_dates').textContent = (d.pickup_date || '') + ' -> ' + (d.return_date || '') + ' (' + (d.days || 1) + ' Days)';

        const penBox = document.getElementById('hd_penalties_box');
        penBox.classList.toggle('d-none', !d.show_penalties);
        if (d.show_penalties) {
            document.getElementById('hd_extra_km').textContent = Number(d.extra_km || 0).toLocaleString('en-US') + ' km';
            document.getElementById('hd_mileage').textContent = fmt(d.mileage_lkr);
            const fuelWrap = document.getElementById('hd_fuel_wrap');
            if (d.is_ev) {
                fuelWrap.innerHTML = '<span class="badge bg-success-subtle text-success border">EV — No Fuel Charge</span>';
            } else {
                fuelWrap.innerHTML = 'Fuel Charge: <strong>' + fmt(d.fuel_lkr) + '</strong>';
            }
            const lateEl = document.getElementById('hd_late');
            lateEl.textContent = fmt(d.late_lkr);
            lateEl.className = Number(d.late_lkr || 0) > 0 ? 'text-danger' : '';
            const condEl = document.getElementById('hd_condition');
            condEl.textContent = fmt(d.condition_lkr);
            condEl.className = Number(d.condition_lkr || 0) > 0 ? 'text-danger' : '';
            document.getElementById('hd_cond_label').textContent = 'Condition: ' + (d.condition_label || 'Clean / Normal Wear');
        }

        const revBox = document.getElementById('hd_review_box');
        if (d.has_review) {
            revBox.classList.remove('d-none');
            document.getElementById('hd_review_stars').innerHTML = (d.review_rating || 5) + '&#9733; / 5';
            const titleEl = document.getElementById('hd_review_title');
            if (d.review_title) {
                titleEl.textContent = d.review_title;
                titleEl.classList.remove('d-none');
            } else {
                titleEl.classList.add('d-none');
            }
            document.getElementById('hd_review_comment').textContent = d.review_comment || '';
        } else {
            revBox.classList.add('d-none');
        }

        document.getElementById('hd_base_rate').textContent = fmt(d.base_trip_rate);
        const feesNote = document.getElementById('hd_fees_note');
        if (d.show_penalties && Number(d.penalties_total || 0) > 0) {
            feesNote.textContent = '(+' + fmt(d.penalties_total) + ' fees)';
            feesNote.classList.remove('d-none');
        } else {
            feesNote.classList.add('d-none');
        }
        document.getElementById('hd_total').textContent = fmt(d.total_lkr);

        const rateBtn = document.getElementById('hd_rate_btn');
        rateBtn.classList.toggle('d-none', !d.can_rate);
        document.getElementById('hd_rate_label').textContent = d.has_review ? 'Edit Rate' : 'Rate';

        if (openModal && detailModal) detailModal.show();
    }

    document.querySelectorAll('.history-row').forEach((row) => {
        row.addEventListener('click', (e) => {
            if (e.target.closest('.js-open-history-card')) return;
            let d = null;
            try { d = JSON.parse(row.dataset.detail || 'null'); } catch (_) {}
            currentDetail = d;
            document.querySelectorAll('.history-row').forEach((r) => r.classList.toggle('is-selected', r === row));
            populateBelowTableCard(d);
            const cardEl = document.getElementById('past-detail-card');
            if (cardEl) cardEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            openDetailFromData(d, row, false);
        });
        row.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                let d = null;
                try { d = JSON.parse(row.dataset.detail || 'null'); } catch (_) {}
                openDetailFromData(d, row, true);
            }
        });
    });

    function populateBelowTableCard(d) {
        const sec = document.getElementById('past-detail-card');
        if (!sec || !d) return;
        sec.classList.remove('d-none');
        sec.style.display = 'block';

        document.getElementById('pd_category').textContent = d.category || 'Fleet';
        const badge = document.getElementById('pd_status_badge');
        badge.textContent = d.status_lbl || 'Completed';
        badge.className = 'badge border ' + (d.status_lc === 'cancelled'
            ? 'bg-secondary-subtle text-secondary'
            : 'bg-success-subtle text-success border-success-subtle');
        document.getElementById('pd_ref').textContent = 'Ref: ' + (d.ref || '-');
        document.getElementById('pd_img').src = d.image || '../assets/images/fleet/suzuki-alto.jpeg';
        document.getElementById('pd_vehicle').textContent = d.vehicle || '-';
        document.getElementById('pd_branch').innerHTML = '<i class="bi bi-geo-alt me-1"></i>' + (d.branch || 'Negombo City Branch');
        document.getElementById('pd_dates').textContent = (d.pickup_date || '') + ' -> ' + (d.return_date || '') + ' (' + (d.days || 1) + ' Days)';

        const penBox = document.getElementById('pd_penalties_box');
        penBox.classList.toggle('d-none', !d.show_penalties);
        if (d.show_penalties) {
            document.getElementById('pd_extra_km').textContent = Number(d.extra_km || 0).toLocaleString('en-US') + ' km';
            document.getElementById('pd_mileage').textContent = fmt(d.mileage_lkr);
            const fuelWrap = document.getElementById('pd_fuel_wrap');
            if (d.is_ev) {
                fuelWrap.innerHTML = '<span class="badge bg-success-subtle text-success border">EV — No Fuel Charge</span>';
            } else {
                fuelWrap.innerHTML = 'Fuel Charge: <strong>' + fmt(d.fuel_lkr) + '</strong>';
            }
            const lateEl = document.getElementById('pd_late');
            lateEl.textContent = fmt(d.late_lkr);
            lateEl.className = Number(d.late_lkr || 0) > 0 ? 'text-danger' : '';
            const condEl = document.getElementById('pd_condition');
            condEl.textContent = fmt(d.condition_lkr);
            condEl.className = Number(d.condition_lkr || 0) > 0 ? 'text-danger' : '';
            document.getElementById('pd_cond_label').textContent = 'Condition: ' + (d.condition_label || 'Clean / Normal Wear');
        }

        const revBox = document.getElementById('pd_review_box');
        if (d.has_review) {
            revBox.classList.remove('d-none');
            document.getElementById('pd_review_stars').innerHTML = (d.review_rating || 5) + '&#9733; / 5';
            const titleEl = document.getElementById('pd_review_title');
            if (d.review_title) {
                titleEl.textContent = d.review_title;
                titleEl.classList.remove('d-none');
            } else {
                titleEl.classList.add('d-none');
            }
            document.getElementById('pd_review_comment').textContent = d.review_comment || '';
        } else {
            revBox.classList.add('d-none');
        }

        document.getElementById('pd_base_rate').textContent = fmt(d.base_trip_rate);
        const feesNote = document.getElementById('pd_fees_note');
        if (d.show_penalties && Number(d.penalties_total || 0) > 0) {
            feesNote.textContent = '(+' + fmt(d.penalties_total) + ' fees)';
            feesNote.classList.remove('d-none');
        } else {
            feesNote.classList.add('d-none');
        }
        document.getElementById('pd_total').textContent = fmt(d.total_lkr);

        const rateBtn = document.getElementById('pd_rate_btn');
        rateBtn.classList.toggle('d-none', !d.can_rate);
        document.getElementById('pd_rate_label').textContent = d.has_review ? 'Edit Rate' : 'Rate';
    }

    document.querySelectorAll('.js-open-history-card').forEach((link) => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const row = link.closest('.history-row');
            let d = null;
            try { d = JSON.parse(link.dataset.detail || 'null'); } catch (_) {}
            currentDetail = d;
            if (row) {
                document.querySelectorAll('.history-row').forEach((r) => r.classList.toggle('is-selected', r === row));
            }
            populateBelowTableCard(d);
            const cardEl = document.getElementById('past-detail-card');
            if (cardEl) {
                cardEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });

    document.getElementById('pd_close_btn')?.addEventListener('click', () => {
        const sec = document.getElementById('past-detail-card');
        if (sec) { sec.classList.add('d-none'); sec.style.display = 'none'; }
    });

    document.getElementById('pd_rate_btn')?.addEventListener('click', () => {
        if (!currentDetail || !window.__swiftdriveOpenReview) return;
        const proxy = document.createElement('button');
        proxy.type = 'button';
        proxy.dataset.review = JSON.stringify(currentDetail.review || {});
        window.__swiftdriveOpenReview(proxy);
    });

    document.getElementById('pd_voucher_btn')?.addEventListener('click', () => {
        if (!currentDetail) return;
        const proxy = document.createElement('button');
        proxy.type = 'button';
        proxy.className = 'btn-open-voucher';
        proxy.dataset.voucher = JSON.stringify(currentDetail.voucher || {});
        document.body.appendChild(proxy);
        proxy.click();
        proxy.remove();
    });

    document.getElementById('ic_close_btn')?.addEventListener('click', () => {
        document.getElementById('past-detail-card')?.classList.add('d-none');
    });

    document.getElementById('pd_rate_btn')?.addEventListener('click', () => {
        if (!currentDetail || !window.__swiftdriveOpenReview) return;
        const proxy = document.createElement('button');
        proxy.type = 'button';
        proxy.dataset.review = JSON.stringify(currentDetail.review || {});
        window.__swiftdriveOpenReview(proxy);
    });

    document.getElementById('ic_voucher_btn')?.addEventListener('click', () => {
        if (!currentDetail) return;
        const proxy = document.createElement('button');
        proxy.type = 'button';
        proxy.className = 'btn-open-voucher';
        proxy.dataset.voucher = JSON.stringify(currentDetail.voucher || {});
        document.body.appendChild(proxy);
        proxy.click();
        proxy.remove();
    });

    document.getElementById('hd_rate_btn')?.addEventListener('click', () => {
        if (!currentDetail || !window.__swiftdriveOpenReview) return;
        if (detailModal) detailModal.hide();
        const proxy = document.createElement('button');
        proxy.type = 'button';
        proxy.dataset.review = JSON.stringify(currentDetail.review || {});
        window.__swiftdriveOpenReview(proxy);
    });

    document.getElementById('hd_voucher_btn')?.addEventListener('click', () => {
        if (!currentDetail) return;
        if (detailModal) detailModal.hide();
        const proxy = document.createElement('button');
        proxy.type = 'button';
        proxy.className = 'btn-open-voucher';
        proxy.dataset.voucher = JSON.stringify(currentDetail.voucher || {});
        document.body.appendChild(proxy);
        proxy.click();
        proxy.remove();
    });
})();
</script>

<script>
window.SWIFTDRIVE_ACTIVE_RATES = <?= json_encode($active_rates, JSON_UNESCAPED_SLASHES) ?>;
(() => {
    const rates = window.SWIFTDRIVE_ACTIVE_RATES || {};
    const freeKmPerDay = Number(rates.free_km_per_day ?? 150);
    const extraKmRate  = Number(rates.extra_km_rate_lkr ?? 65);
    const latePerHour  = Number(rates.late_penalty_per_hour ?? 1200);
    const cdwPerDay    = Number(rates.super_cdw_daily_lkr ?? 2500);
    const depositPct   = Number(rates.deposit_rate_pct ?? 20);

    const rateEl = document.getElementById('est_daily_rate');
    const daysEl = document.getElementById('est_days');
    const kmEl   = document.getElementById('est_km_driven');
    const lateEl = document.getElementById('est_late_hours');
    const cdwEl  = document.getElementById('est_super_cdw');

    const baseOut = document.getElementById('est_base_out');
    const feesOut = document.getElementById('est_fees_out');
    const depOut  = document.getElementById('est_deposit_out');

    const fmt = (n) => 'LKR ' + Math.round(Number(n) || 0).toLocaleString('en-US');

    function calc() {
        if (!rateEl || !daysEl || !kmEl || !lateEl) return;
        const daily = Math.max(0, Number(rateEl.value) || 0);
        const days  = Math.max(1, Number(daysEl.value) || 1);
        const km    = Math.max(0, Number(kmEl.value) || 0);
        const late  = Math.max(0, Number(lateEl.value) || 0);
        const cdw   = (cdwEl && cdwEl.checked) ? cdwPerDay : 0;

        const basePlusCdw = days * (daily + cdw);
        const extraKm = Math.max(0, km - (days * freeKmPerDay));
        const fees = (extraKm * extraKmRate) + (late * latePerHour);
        const deposit = basePlusCdw * (depositPct / 100);

        if (baseOut) baseOut.textContent = fmt(basePlusCdw);
        if (feesOut) feesOut.textContent = fmt(fees);
        if (depOut)  depOut.textContent  = fmt(deposit);
    }

    [rateEl, daysEl, kmEl, lateEl, cdwEl].forEach((el) => {
        if (!el) return;
        el.addEventListener('input', calc);
        el.addEventListener('change', calc);
    });
    calc();
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
