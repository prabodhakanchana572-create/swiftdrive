<?php
/**
 * SwiftDrive Rentals - Staff Operations Dashboard
 * Negombo & BIA Airport Handover Operations
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_once __DIR__ . '/../includes/rental_calculator.php';
require_once __DIR__ . '/../includes/condition_upload.php';
require_once __DIR__ . '/../includes/vehicle_availability.php';

require_role(['staff', 'admin'], '../login.php');

if (function_exists('swiftdrive_load_merged_rates')) {
    swiftdrive_load_merged_rates();
}

$page_title = 'Staff Operations Dashboard - SwiftDrive Negombo';

function swiftdrive_staff_has_table(string $table): bool {
    $row = db_fetch_one(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1",
        "s",
        [$table]
    );
    return (bool)$row;
}

function swiftdrive_staff_inquiries_has_col(string $col): bool {
    $row = db_fetch_one(
        "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'inquiries' AND column_name = ? LIMIT 1",
        "s",
        [$col]
    );
    return (bool)$row;
}

function swiftdrive_condition_fee_map(): array {
    return [
        'clean_normal'   => ['label' => 'Clean / Normal Wear',        'fee' => 0.0],
        'minor_scratch'  => ['label' => 'Minor Scratch / Scuff',      'fee' => 7500.0],
        'dent_panel'     => ['label' => 'Body Dent / Panel Damage',   'fee' => 18500.0],
        'interior_stain' => ['label' => 'Interior Stain / Valet',     'fee' => 6000.0],
        'tyre_glass'     => ['label' => 'Tyre / Glass Damage',        'fee' => 15000.0],
        'missing_item'   => ['label' => 'Missing Accessory / Key',    'fee' => 12000.0],
    ];
}


function swiftdrive_booking_is_invoiced(array $booking): bool {
    $status = strtolower((string)($booking['booking_status'] ?? ''));
    if ($status !== 'completed') {
        return false;
    }
    if (!empty($booking['invoice_sent_at'])) {
        return true;
    }
    $notes = (string)($booking['condition_notes'] ?? '');
    return str_contains($notes, '[Invoice Sent:');
}

function swiftdrive_invoice_channel_label(string $mode): string {
    return match ($mode) {
        'email_pdf'       => 'Email + Printable PDF',
        'whatsapp_sms'    => 'WhatsApp / SMS Summary',
        'portal_download' => 'Customer Portal Only',
        default           => 'Email + Printable PDF',
    };
}

function swiftdrive_parse_local_datetime(string $raw, string $fallback_date = ''): string {
    $tz = new DateTimeZone('Asia/Colombo');
    $clean = trim($raw);
    if ($clean !== '') {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $clean, $tz)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $clean, $tz)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $clean, $tz)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $clean, $tz);
        if ($dt instanceof DateTimeImmutable) {
            return $dt->format('Y-m-d H:i:s');
        }
        $ts = strtotime($clean);
        if ($ts !== false) {
            return (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('Y-m-d H:i:s');
        }
    }
    $date_part = substr(trim($fallback_date), 0, 10);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_part)) {
        return $date_part . ' 18:00:00';
    }
    return (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
}

function swiftdrive_ensure_drafts_table(): bool {
    if (!has_db_connection()) return false;
    $ok = db_execute("
        CREATE TABLE IF NOT EXISTS calculator_drafts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            booking_id INT NOT NULL,
            payload_json LONGTEXT NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_user_booking (user_id, booking_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    return $ok !== false;
}

function swiftdrive_save_calculator_draft(int $user_id, int $booking_id, array $payload): bool {
    if ($user_id <= 0 || $booking_id <= 0 || !has_db_connection() || !swiftdrive_ensure_drafts_table()) {
        return false;
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) return false;
    $res = db_execute(
        "INSERT INTO calculator_drafts (user_id, booking_id, payload_json)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE payload_json = VALUES(payload_json)",
        "iis",
        [$user_id, $booking_id, $json]
    );
    return $res !== false;
}

function swiftdrive_delete_calculator_draft(int $user_id, int $booking_id): void {
    if ($user_id <= 0 || $booking_id <= 0 || !has_db_connection()) return;
    if (swiftdrive_staff_has_table('calculator_drafts')) {
        db_execute("DELETE FROM calculator_drafts WHERE user_id = ? AND booking_id = ?", "ii", [$user_id, $booking_id]);
    }
}

function swiftdrive_load_all_calculator_drafts(int $user_id): array {
    if ($user_id <= 0 || !has_db_connection() || !swiftdrive_staff_has_table('calculator_drafts')) {
        return [];
    }
    $rows = db_fetch_all(
        "SELECT booking_id, payload_json, UNIX_TIMESTAMP(updated_at) AS updated_ts
         FROM calculator_drafts WHERE user_id = ? ORDER BY updated_at DESC",
        "i",
        [$user_id]
    );
    $out = [];
    foreach ($rows as $r) {
        $bid = (int)$r['booking_id'];
        $decoded = json_decode((string)$r['payload_json'], true);
        if (is_array($decoded)) {
            $decoded['_updated_ts'] = (int)($r['updated_ts'] ?? 0);
            $out[$bid] = $decoded;
        }
    }
    return $out;
}

$current_user_id = (int)(current_user()['id'] ?? 0);
$active_booking_redirect_id = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_calc_draft') {
        header('Content-Type: application/json; charset=utf-8');
        if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
            exit;
        }
        $bid = (int)($_POST['booking_id'] ?? 0);
        $raw_payload = json_decode((string)($_POST['draft_json'] ?? '{}'), true);
        if ($bid <= 0 || !is_array($raw_payload)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid draft payload']);
            exit;
        }
        $saved = swiftdrive_save_calculator_draft($current_user_id, $bid, $raw_payload);
        echo json_encode(['ok' => $saved, 'booking_id' => $bid]);
        exit;
    }

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token. Please refresh and try again.');
    } elseif ($action === 'mark_inquiry_read') {
        $inq_id = (int)($_POST['inquiry_id'] ?? 0);
        $keep_bid = (int)($_POST['active_booking_id'] ?? 0);
        if ($keep_bid > 0) $active_booking_redirect_id = $keep_bid;
        if ($inq_id > 0 && has_db_connection() && swiftdrive_staff_has_table('inquiries')) {
            if (swiftdrive_staff_inquiries_has_col('status')) {
                db_execute("UPDATE inquiries SET status = 'read' WHERE id = ?", "i", [$inq_id]);
            } elseif (swiftdrive_staff_inquiries_has_col('is_read')) {
                db_execute("UPDATE inquiries SET is_read = 1 WHERE id = ?", "i", [$inq_id]);
            }
            set_flash('success', "Inquiry #{$inq_id} marked as read.");
        }
    } elseif ($action === 'record_return_inspection') {
        $b_id = (int)($_POST['booking_id'] ?? 0);
        $active_booking_redirect_id = $b_id;
        $pickup_odo = max(0, (int)($_POST['pickup_odometer'] ?? 0));
        $return_odo = max(0, (int)($_POST['return_odometer'] ?? 0));
        $fuel_pickup = max(0, min(100, (int)($_POST['fuel_level_pickup'] ?? 100)));
        $fuel_return = max(0, min(100, (int)($_POST['fuel_level_return'] ?? 100)));
        $stage = (($_POST['stage'] ?? 'return') === 'pickup') ? 'pickup' : 'return';
        $actual_return = trim((string)($_POST['actual_return_at'] ?? ''));
        $actual_return_sql = swiftdrive_parse_local_datetime($actual_return);

        $fee_map = swiftdrive_condition_fee_map();
        $condition_type = $_POST['condition_type'] ?? 'clean_normal';
        if (!isset($fee_map[$condition_type])) {
            $condition_type = 'clean_normal';
        }
        $condition_fee = ($condition_type === 'clean_normal' && isset($_POST['condition_penalty_lkr']))
            ? max(0.0, (float)$_POST['condition_penalty_lkr'])
            : max(0.0, (float)($_POST['condition_penalty_lkr'] ?? $fee_map[$condition_type]['fee']));

        $invoice_mode = $_POST['invoice_delivery_mode'] ?? 'email_pdf';
        if (!in_array($invoice_mode, ['email_pdf', 'whatsapp_sms', 'portal_download'], true)) {
            $invoice_mode = 'email_pdf';
        }
        $send_invoice_now = isset($_POST['send_invoice_now']) ? 1 : 0;

        $notes_raw = trim((string)($_POST['condition_notes'] ?? ''));
        $cond_label = $fee_map[$condition_type]['label'];
        $notes = "[Condition: {$cond_label} | Penalty: LKR " . number_format($condition_fee, 0) . "]"
            . ($notes_raw !== '' ? " {$notes_raw}" : '');
        if ($send_invoice_now) {
            $notes .= " [Invoice Sent: " . date('Y-m-d H:i') . "]";
        }

        $booking_row = has_db_connection()
            ? db_fetch_one(
                "SELECT b.id, b.booking_ref, b.vehicle_id, b.booking_status, b.pickup_date, b.total_days, b.daily_rate, b.total_amount, b.return_date, v.category AS vehicle_category, u.email AS customer_email, u.phone AS customer_phone
                 FROM bookings b
                 JOIN users u ON b.user_id = u.id
                 JOIN vehicles v ON b.vehicle_id = v.id
                 WHERE b.id = ?",
                "i",
                [$b_id]
            )
            : null;

        if (!$booking_row) {
            set_flash('error', "Booking #$b_id not found.");
        } else {
            $old_status = (string)($booking_row['booking_status'] ?? '');
            $computed_days = swiftdrive_compute_booking_days(
                (string)($booking_row['pickup_date'] ?? date('Y-m-d')),
                (string)($booking_row['return_date'] ?? date('Y-m-d')),
                (int)($booking_row['total_days'] ?? 1)
            );
            $scheduled_return = swiftdrive_parse_local_datetime(
                (string)($booking_row['return_date'] ?? ''),
                (string)($booking_row['return_date'] ?? date('Y-m-d'))
            );
            $settlement = swiftdrive_calculate_return_settlement([
                'pickup_odometer' => $pickup_odo,
                'return_odometer' => $return_odo,
                'rental_days' => $computed_days,
                'free_km_per_day' => defined('SWIFTDRIVE_FREE_KM_PER_DAY') ? (float)SWIFTDRIVE_FREE_KM_PER_DAY : 110.0,
                'extra_km_rate_lkr' => defined('SWIFTDRIVE_EXTRA_KM_RATE_LKR') ? (float)SWIFTDRIVE_EXTRA_KM_RATE_LKR : 60.0,
                'fuel_penalty_per_pct_lkr' => defined('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR') ? (float)SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR : 350.0,
                'grace_period_mins' => defined('SWIFTDRIVE_GRACE_PERIOD_MINS') ? (int)SWIFTDRIVE_GRACE_PERIOD_MINS : 60,
                'late_penalty_per_hour_lkr' => defined('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR') ? (float)SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR : 1500.0,
                'fuel_level_pickup' => $fuel_pickup,
                'fuel_level_return' => $fuel_return,
                'scheduled_return_at' => $scheduled_return,
                'actual_return_at' => $actual_return_sql,
                'vehicle_category' => (string)($booking_row['vehicle_category'] ?? ''),
                'daily_rate_lkr' => (float)($booking_row['daily_rate'] ?? 9500),
                'damage_penalty_lkr' => $condition_fee,
            ]);

            $upload_res = ['ok' => false];
            if (!empty($_FILES['condition_photo']['name'])) {
                $upload_res = swiftdrive_upload_condition_photo($_FILES['condition_photo'], $b_id, $stage);
                if (!$upload_res['ok']) {
                    set_flash('error', $upload_res['error']);
                    header('Location: staff.php?booking_id=' . $b_id);
                    exit;
                }
            }

            $is_return_stage = ($stage === 'return');
            $late_hrs = $is_return_stage ? (float)$settlement['late']['billable_hours'] : 0.0;
            $extra_km = $is_return_stage ? (int)$settlement['mileage']['extra_km'] : 0;
            $mileage_chg = $is_return_stage ? (float)$settlement['mileage']['charge_lkr'] : 0.0;
            $fuel_chg = $is_return_stage ? (float)$settlement['fuel']['charge_lkr'] : 0.0;
            $late_pen = $is_return_stage ? (float)$settlement['late']['penalty_lkr'] : 0.0;
            $extra_total = $mileage_chg + $fuel_chg + $late_pen + $condition_fee;

            $has_dmg_col = db_fetch_one("SHOW COLUMNS FROM bookings LIKE 'damage_penalty_lkr'");
            $has_cond_col = db_fetch_one("SHOW COLUMNS FROM bookings LIKE 'condition_penalty_lkr'");
            $has_base_col = db_fetch_one("SHOW COLUMNS FROM bookings LIKE 'base_amount'");

            $sets = [
                "pickup_odometer = ?", "return_odometer = ?", "fuel_level_pickup = ?", "fuel_level_return = ?",
                "actual_return_at = ?", "late_hours = ?", "extra_km = ?",
                "mileage_charge_lkr = ?", "fuel_charge_lkr = ?", "late_penalty_lkr = ?",
            ];
            $types = "iiiisdiddd";
            $params = [
                $pickup_odo, $return_odo, $fuel_pickup, $fuel_return,
                $actual_return_sql, $late_hrs, $extra_km,
                $mileage_chg, $fuel_chg, $late_pen,
            ];

            if ($has_base_col) {
                $sets[] = "base_amount = COALESCE(base_amount, total_amount)";
            }
            if ($has_dmg_col) {
                $sets[] = "damage_penalty_lkr = ?";
                $types .= "d";
                $params[] = $condition_fee;
            }
            if ($has_cond_col) {
                $sets[] = "condition_penalty_lkr = ?";
                $types .= "d";
                $params[] = $condition_fee;
            }

            $sets[] = "condition_notes = ?";
            $sets[] = "total_amount = total_amount + ?";
            $sets[] = "booking_status = CASE WHEN ? = 'return' THEN 'completed' ELSE booking_status END";
            $types .= "sdsi";
            $params[] = $notes;
            $params[] = $extra_total;
            $params[] = $stage;
            $params[] = $b_id;

                    $has_inv_col = db_fetch_one("SHOW COLUMNS FROM bookings LIKE 'invoice_sent_at'");
        if ($has_inv_col && $send_invoice_now) {
            $sets[] = "invoice_sent_at = NOW()";
        }
        db_execute("UPDATE bookings SET " . implode(", ", $sets) . " WHERE id = ?", $types, $params);

            if ($stage === 'return') {
                swiftdrive_adjust_vehicle_units((int)$booking_row['vehicle_id'], $old_status, 'completed');
            }

            if ($upload_res['ok']) {
                $uid = (int)(current_user()['id'] ?? 0);
                db_execute(
                    "INSERT INTO vehicle_condition_reports (booking_id, vehicle_id, stage, photo_path, notes, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    "iisssi",
                    [$b_id, (int)$booking_row['vehicle_id'], $stage, $upload_res['path'], $notes, $uid]
                );
            }

            swiftdrive_delete_calculator_draft($current_user_id, $b_id);

            $channel_label = swiftdrive_invoice_channel_label($invoice_mode);
            $recipient = ($invoice_mode === 'whatsapp_sms')
                ? (string)($booking_row['customer_phone'] ?? 'customer')
                : (string)($booking_row['customer_email'] ?? 'customer');

            $invoice_note = $send_invoice_now
                ? " Invoice queued via {$channel_label} to {$recipient}."
                : " Invoice prepared ({$channel_label}) for {$recipient}.";

            set_flash(
                'success',
                "Recorded {$stage} inspection for Booking #{$b_id} ({$cond_label}). Penalty & extra charges: LKR "
                . number_format($extra_total, 2) . "." . $invoice_note
            );
        }
    } elseif (isset($_POST['action_booking_id'])) {
        $b_id = (int)$_POST['action_booking_id'];
        $keep_bid = (int)($_POST['active_booking_id'] ?? 0);
        $active_booking_redirect_id = $keep_bid > 0 ? $keep_bid : $b_id;
        $allowed_statuses = has_role('admin') ? ['pending', 'confirmed', 'active', 'completed', 'cancelled'] : ['confirmed', 'active', 'completed'];
        $new_status = in_array($_POST['new_status'] ?? '', $allowed_statuses, true) ? $_POST['new_status'] : 'active';

        if (has_db_connection()) {
            $prev = db_fetch_one("SELECT booking_status, vehicle_id FROM bookings WHERE id = ?", "i", [$b_id]);
            if ($prev) {
                db_execute("UPDATE bookings SET booking_status = ? WHERE id = ?", "si", [$new_status, $b_id]);
                swiftdrive_adjust_vehicle_units((int)$prev['vehicle_id'], (string)$prev['booking_status'], $new_status);
            }
        }
        set_flash('success', "Booking #$b_id status changed to " . strtoupper($new_status));
    }
    $redir = 'staff.php' . ($active_booking_redirect_id > 0 ? ('?booking_id=' . $active_booking_redirect_id) : '');
    header('Location: ' . $redir);
    exit;
}

$all_bookings = [];
$staff_inquiries = [];
$staff_new_inquiries = 0;

if (has_db_connection()) {
    $all_bookings = db_fetch_all("
        SELECT b.*, u.full_name as customer_name, u.phone as customer_phone, u.email as customer_email,
               v.make, v.model, v.registration_number, v.category, v.image_url
        FROM bookings b
        JOIN users u ON b.user_id = u.id
        JOIN vehicles v ON b.vehicle_id = v.id
        ORDER BY b.id DESC, b.created_at DESC
    ");

    if (swiftdrive_staff_has_table('inquiries')) {
        $staff_inquiries = db_fetch_all("SELECT * FROM inquiries ORDER BY id DESC LIMIT 12") ?: [];
        foreach ($staff_inquiries as &$inq) {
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

        if (swiftdrive_staff_inquiries_has_col('status')) {
            $cnt_row = db_fetch_one("SELECT COUNT(*) AS cnt FROM inquiries WHERE status = 'new' OR status = '' OR status IS NULL");
        } elseif (swiftdrive_staff_inquiries_has_col('is_read')) {
            $cnt_row = db_fetch_one("SELECT COUNT(*) AS cnt FROM inquiries WHERE COALESCE(is_read, 0) = 0");
        } else {
            $cnt_row = db_fetch_one("SELECT COUNT(*) AS cnt FROM inquiries");
        }
        $staff_new_inquiries = (int)($cnt_row['cnt'] ?? 0);
    }
}

$server_drafts = swiftdrive_load_all_calculator_drafts($current_user_id);

$requested_booking_id = (int)($_GET['booking_id'] ?? 0);
$active_booking = null;
if ($requested_booking_id > 0 && !empty($all_bookings)) {
    foreach ($all_bookings as $b) {
        if ((int)$b['id'] === $requested_booking_id) {
            $active_booking = $b;
            break;
        }
    }
}
if (!$active_booking && !empty($server_drafts) && !empty($all_bookings)) {
    $latest_draft_bid = (int)array_key_first($server_drafts);
    foreach ($all_bookings as $b) {
        if ((int)$b['id'] === $latest_draft_bid) {
            $active_booking = $b;
            break;
        }
    }
}
if (!$active_booking) {
    $active_booking = $all_bookings[0] ?? [
        'id' => 0,
        'booking_ref' => 'SWD-2026-000',
        'customer_name' => 'Customer',
        'customer_email' => 'customer@swiftdrive.lk',
        'customer_phone' => '+94 76 555 1234',
        'pickup_odometer' => 12000,
        'return_odometer' => 12180,
        'total_days' => 1,
        'daily_rate' => 9500,
        'total_amount' => 0,
        'return_date' => date('Y-m-d'),
    ];
}

$condition_fees = swiftdrive_condition_fee_map();

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.inspection-panel {
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    background: #ffffff;
    box-shadow: 0 10px 30px rgba(15, 59, 87, 0.06);
    overflow: hidden;
}
.inspection-header {
    background: linear-gradient(135deg, #0f3b57 0%, #195b82 100%);
    color: #ffffff;
    padding: 22px 28px;
}
.inspection-section-title {
    font-size: 0.78rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #0f3b57;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.penalty-summary-card {
    background: #f8fafc;
    border: 1px solid #dbe6f0;
    border-radius: 16px;
    padding: 20px;
    position: sticky;
    top: 88px;
}
.penalty-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 7px 0;
    font-size: 0.9rem;
    border-bottom: 1px dashed #e2e8f0;
}
.penalty-row:last-child {
    border-bottom: none;
}
.invoice-pill-group .btn-check:checked + .btn {
    background-color: #0f3b57;
    border-color: #0f3b57;
    color: #ffffff;
}
</style>

<main class="main-content py-4">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-3 border-bottom">
            <div>
                <span class="badge bg-warning text-dark px-3 py-1 rounded-pill small fw-bold mb-1">STAFF OPERATIONS</span>
                <h1 class="fw-bold mb-1" style="font-size: 2.2rem; color: #0f3b57;">Negombo &amp; BIA Dispatch Desk</h1>
                <p class="text-secondary mb-0">Vehicle handovers, key management, licence verification, and return inspections.</p>
            </div>
            <?php if (has_role('admin')): ?>
            <div class="mt-3 mt-md-0 d-flex gap-2">
                <a href="fleet_manage.php" class="btn btn-outline-primary rounded-pill px-3"><i class="bi bi-car-front"></i> Fleet Manager</a>
                <a href="admin.php" class="btn btn-outline-danger rounded-pill px-3"><i class="bi bi-speedometer2"></i> Super Admin</a>
            </div>
            <?php endif; ?>
        </div>

        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h4 class="fw-bold mb-0" style="color: #0f3b57;">Current Dispatch Queue</h4>
                <div class="d-flex align-items-center gap-2">
                    <?php if (!empty($_GET['show_invoiced'])): ?>
                        <a href="staff.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3">Hide Invoiced</a>
                    <?php else: ?>
                        <a href="staff.php?show_invoiced=1" class="btn btn-sm btn-outline-secondary rounded-pill px-3">Show Invoiced</a>
                    <?php endif; ?>
                    <span class="badge bg-light text-dark border px-3 py-2 rounded-pill">Total: <?= count($all_bookings) ?> Assignments</span>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Ref Code</th>
                            <th>Customer &amp; Licence</th>
                            <th>Vehicle &amp; Reg No</th>
                            <th>Branch &amp; Trip Dates</th>
                            <th>Status</th>
                            <th class="text-end">Staff Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_bookings as $b): ?>
                            <?php
                            if (empty($_GET['show_invoiced']) && swiftdrive_booking_is_invoiced($b)) {
                                continue;
                            }
                            $img_src = swiftdrive_resolve_image_src((string)($b['image_url'] ?? ''), ['make' => $b['make'] ?? '', 'model' => $b['model'] ?? ''], '../');
                            ?>
                            <tr>
                                <td>
                                    <strong class="text-primary font-monospace"><?= htmlspecialchars($b['booking_ref']) ?></strong>
                                    <div class="small text-muted">LKR <?= number_format((float)$b['total_amount'], 0) ?></div>
                                </td>
                                <td>
                                    <div class="fw-bold"><?= htmlspecialchars($b['customer_name']) ?></div>
                                    <div class="small text-secondary"><i class="bi bi-telephone"></i> <?= htmlspecialchars($b['customer_phone']) ?></div>
                                    <span class="badge bg-info-subtle text-info border"><i class="bi bi-card-heading"></i> <?= htmlspecialchars((string)($b['driver_licence_number'] ?? '')) ?></span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= htmlspecialchars($img_src) ?>"
                                             alt="<?= htmlspecialchars($b['make'] . ' ' . $b['model']) ?>"
                                             style="width: 56px; height: 38px; object-fit: cover;"
                                             class="rounded border bg-light"
                                             onerror="this.onerror=null;this.src='../assets/images/fleet/suzuki-alto.jpeg';">
                                        <div>
                                            <div class="fw-bold"><?= htmlspecialchars($b['make'] . ' ' . $b['model']) ?></div>
                                            <span class="badge bg-secondary-subtle text-dark border font-monospace"><?= htmlspecialchars($b['registration_number']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="small fw-semibold text-dark"><i class="bi bi-geo-alt-fill text-danger me-1"></i><?= htmlspecialchars((string)($b['pickup_branch'] ?? 'Negombo City Branch')) ?></div>
                                    <div class="small text-muted"><?= htmlspecialchars($b['pickup_date']) ?> &rarr; <?= htmlspecialchars($b['return_date']) ?></div>
                                </td>
                                <td>
                                    <?php if ($b['booking_status'] === 'active'): ?>
                                        <span class="badge bg-primary text-white px-2 py-1"><i class="bi bi-broadcast me-1"></i>On Road (Active)</span>
                                    <?php elseif ($b['booking_status'] === 'confirmed'): ?>
                                        <span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-clock-history me-1"></i>Confirmed / Ready</span>
                                    <?php else: ?>
                                        <span class="badge bg-success text-white px-2 py-1"><i class="bi bi-check2 me-1"></i><?= htmlspecialchars(ucfirst($b['booking_status'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <form action="staff.php" method="POST" class="d-inline-flex gap-1 justify-content-end staff-keep-draft-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="active_booking_id" value="<?= (int)$active_booking['id'] ?>" class="js-active-booking-id">
                                        <input type="hidden" name="action_booking_id" value="<?= (int)$b['id'] ?>">
                                        <?php if ($b['booking_status'] === 'pending'): ?>
                                            <input type="hidden" name="new_status" value="confirmed">
                                            <button type="submit" class="btn btn-sm btn-warning text-dark rounded-pill px-3"><i class="bi bi-check2-circle me-1"></i> Confirm</button>
                                        <?php elseif ($b['booking_status'] === 'confirmed'): ?>
                                            <input type="hidden" name="new_status" value="active">
                                            <button type="submit" class="btn btn-sm btn-success rounded-pill px-3"><i class="bi bi-key-fill me-1"></i> Handover Key</button>
                                        <?php elseif ($b['booking_status'] === 'active'): ?>
                                            <input type="hidden" name="new_status" value="completed">
                                            <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3"><i class="bi bi-check2-all me-1"></i> Mark Returned</button>
                                        <?php elseif ($b['booking_status'] === 'cancelled'): ?>
                                            <span class="badge bg-danger-subtle text-danger">Cancelled</span>
                                        <?php else: ?>
                                            <span class="text-muted small">Checked In</span>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <section class="inspection-panel mb-4" id="inspection-calculator-section">
            <div class="inspection-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                <div>
                    <div class="small text-uppercase fw-semibold opacity-75 mb-1">Settlement &amp; Dispatch Billing</div>
                    <h4 class="fw-bold mb-1">Fuel, Mileage, Late Penalty &amp; Condition Report</h4>
                    <div class="small opacity-90" data-rates-banner>
                        Rules: <?= SWIFTDRIVE_FREE_KM_PER_DAY ?> km/day free &bull; LKR <?= number_format(SWIFTDRIVE_EXTRA_KM_RATE_LKR, 0) ?>/extra km &bull;
                        LKR <?= number_format(SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR, 0) ?>/fuel % &bull; <?= SWIFTDRIVE_GRACE_PERIOD_MINS ?>m grace &bull;
                        LKR <?= number_format(SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR, 0) ?>/hr late
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-2 fw-semibold d-none" id="draft_save_badge">
                        <i class="bi bi-cloud-check me-1"></i> Draft Saved
                    </span>
                    <span class="badge bg-light text-dark rounded-pill px-3 py-2 fw-semibold">
                        <i class="bi bi-calculator me-1 text-primary"></i> Live Penalty Calculator
                    </span>
                </div>
            </div>

            <form action="staff.php" method="POST" enctype="multipart/form-data" id="inspection_form" class="p-4">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record_return_inspection">

                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="inspection-section-title"><i class="bi bi-speedometer2"></i> 1. Telemetry &amp; Inspection Stage</div>
                        <div class="row g-3 mb-4">
                            <div class="col-sm-6 col-md-4">
                                <label class="form-label small fw-semibold">Booking ID</label>
                                <select name="booking_id" id="insp_booking_id" class="form-select">
                                    <?php if (!empty($all_bookings)): ?>
                                        <?php foreach ($all_bookings as $b): ?>
                                            <?php
                                            $sched_attr = swiftdrive_parse_local_datetime(
                                                (string)($b['return_date'] ?? ''),
                                                (string)($b['return_date'] ?? date('Y-m-d'))
                                            );
                                            ?>
                                            <option value="<?= (int)$b['id'] ?>"
                                                    data-days="<?= (int)($b['total_days'] ?? 1) ?>"
                                                    data-category="<?= htmlspecialchars((string)($b['category'] ?? '')) ?>"
                                                    data-fuel-type="<?= htmlspecialchars((string)($b['fuel_type'] ?? '')) ?>"
                                                    data-rate="<?= (float)($b['daily_rate'] ?? 9500) ?>"
                                                    data-base="<?= (float)($b['total_amount'] ?? 0) ?>"
                                                    data-pickup-date="<?= htmlspecialchars((string)($b['pickup_date'] ?? date('Y-m-d'))) ?>"
                                                    data-return-date="<?= htmlspecialchars((string)($b['return_date'] ?? date('Y-m-d'))) ?>"
                                                    data-scheduled-return="<?= htmlspecialchars(str_replace(' ', 'T', substr($sched_attr, 0, 16))) ?>"
                                                    data-pickup-odo="<?= (int)($b['pickup_odometer'] ?? 0) ?>"
                                                    data-return-odo="<?= (int)($b['return_odometer'] ?? 0) ?>"
                                                    data-fuel-pickup="<?= (int)($b['fuel_level_pickup'] ?? 100) ?>"
                                                    data-fuel-return="<?= (int)($b['fuel_level_return'] ?? 100) ?>"
                                                    data-actual-return="<?= !empty($b['actual_return_at']) ? htmlspecialchars(date('Y-m-d\TH:i', strtotime((string)$b['actual_return_at']))) : date('Y-m-d\TH:i') ?>"
                                                    data-damage-fee="<?= (float)($b['damage_penalty_lkr'] ?? 0) ?>"
                                                    data-email="<?= htmlspecialchars((string)($b['customer_email'] ?? '')) ?>"
                                                    data-phone="<?= htmlspecialchars((string)($b['customer_phone'] ?? '')) ?>"
                                                    <?= (int)$b['id'] === (int)$active_booking['id'] ? 'selected' : '' ?>>
                                                #<?= (int)$b['id'] ?> — <?= htmlspecialchars($b['booking_ref']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="0">No bookings</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <label class="form-label small fw-semibold">Inspection Stage</label>
                                <select name="stage" id="insp_stage" class="form-select">
                                    <option value="return" selected>Return Inspection</option>
                                    <option value="pickup">Pickup Handover</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Actual Return Time</label>
                                <input type="datetime-local" name="actual_return_at" id="insp_actual_return" class="form-control" required value="<?= date('Y-m-d\TH:i') ?>">
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label class="form-label small fw-semibold">Pickup Odometer (km)</label>
                                <input type="number" name="pickup_odometer" id="insp_pickup_odo" class="form-control" required min="0" value="<?= (int)($active_booking['pickup_odometer'] ?? 0) ?>">
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label class="form-label small fw-semibold">Return Odometer (km)</label>
                                <input type="number" name="return_odometer" id="insp_return_odo" class="form-control" required min="0" value="<?= (int)($active_booking['return_odometer'] ?? 0) ?>">
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label class="form-label small fw-semibold">Pickup Fuel (%)</label>
                                <input type="number" name="fuel_level_pickup" id="insp_fuel_pickup" class="form-control" min="0" max="100" value="100">
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label class="form-label small fw-semibold">Return Fuel (%)</label>
                                <input type="number" name="fuel_level_return" id="insp_fuel_return" class="form-control" min="0" max="100" value="100">
                            </div>
                        </div>

                        <div class="inspection-section-title"><i class="bi bi-shield-exclamation"></i> 2. Condition Type &amp; Damage Penalty</div>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Condition Type</label>
                                <select name="condition_type" id="insp_condition_type" class="form-select">
                                    <?php foreach ($condition_fees as $key => $meta): ?>
                                        <option value="<?= htmlspecialchars($key) ?>" data-fee="<?= (float)$meta['fee'] ?>">
                                            <?= htmlspecialchars($meta['label']) ?> (LKR <?= number_format((float)$meta['fee'], 0) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Condition Penalty Price (LKR)</label>
                                <input type="number" step="50" min="0" name="condition_penalty_lkr" id="insp_condition_fee" class="form-control" value="0">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Condition Photo</label>
                                <input type="file" name="condition_photo" id="insp_condition_photo" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Condition Notes</label>
                                <input type="text" name="condition_notes" id="insp_condition_notes" class="form-control" placeholder="Scratches, tyres, cabin, or accessories...">
                            </div>
                        </div>

                        <div class="inspection-section-title"><i class="bi bi-receipt"></i> 3. Customer Invoice Delivery Type</div>
                        <div class="p-3 rounded-3 bg-light border mb-3">
                            <div class="btn-group invoice-pill-group w-100 flex-wrap" role="group" aria-label="Invoice delivery type">
                                <input type="radio" class="btn-check" name="invoice_delivery_mode" id="inv_email_pdf" value="email_pdf" checked>
                                <label class="btn btn-outline-secondary" for="inv_email_pdf"><i class="bi bi-envelope-paper me-1"></i> Email + PDF</label>

                                <input type="radio" class="btn-check" name="invoice_delivery_mode" id="inv_whatsapp_sms" value="whatsapp_sms">
                                <label class="btn btn-outline-secondary" for="inv_whatsapp_sms"><i class="bi bi-chat-dots me-1"></i> WhatsApp / SMS</label>

                                <input type="radio" class="btn-check" name="invoice_delivery_mode" id="inv_portal" value="portal_download">
                                <label class="btn btn-outline-secondary" for="inv_portal"><i class="bi bi-window-dock me-1"></i> Customer Portal</label>
                            </div>

                            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mt-3">
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" name="send_invoice_now" id="send_invoice_now" value="1" checked>
                                    <label class="form-check-label small fw-semibold" for="send_invoice_now">
                                        Send final settlement invoice to customer immediately on save
                                    </label>
                                </div>
                                <span class="small text-muted font-monospace" id="invoice_recipient_preview">
                                    <?= htmlspecialchars((string)($active_booking['customer_email'] ?? '')) ?>
                                </span>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary rounded-pill px-4 py-2 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i> Save Inspection, Settle &amp; Send Invoice
                        </button>
                    </div>

                    <div class="col-lg-4">
                        <div class="penalty-summary-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h5 class="fw-bold mb-0" style="color: #0f3b57;">Penalty Breakdown</h5>
                                <span class="badge bg-primary-subtle text-primary border" id="calc_days_badge">1d</span>
                            </div>

                            <div class="penalty-row">
                                <span class="text-secondary">Extra Mileage</span>
                                <strong id="calc_mileage_lkr">LKR 0</strong>
                            </div>
                            <div class="penalty-row">
                                <span class="text-secondary">Fuel Shortage</span>
                                <strong id="calc_fuel_lkr">LKR 0</strong>
                            </div>
                            <div class="penalty-row">
                                <span class="text-secondary">Late Return Penalty <span class="badge bg-light text-secondary border ms-1">Auto</span></span>
                                <strong id="calc_late_lkr">LKR 0</strong>
                            </div>
                            <div class="penalty-row">
                                <span class="text-secondary">Condition Penalty</span>
                                <strong id="calc_condition_lkr">LKR 0</strong>
                            </div>

                            <div class="mt-3 pt-2 border-top">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-semibold text-dark">Total Extra Charges</span>
                                    <span class="fs-5 fw-bold text-danger" id="calc_extra_total">LKR 0</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center small text-muted">
                                    <span>Estimated Revised Total</span>
                                    <strong id="calc_revised_total">LKR 0</strong>
                                </div>
                            </div>

                            <div class="alert alert-info border-0 rounded-3 mt-3 mb-0 py-2 px-3 small">
                                <i class="bi bi-send-check me-1"></i>
                                Invoice Type: <strong id="calc_invoice_type">Email + PDF</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </section>

        <!-- Customer Inquiries (Synced with Admin Control Panel) -->
        <section class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4" id="customer-inquiries">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h4 class="fw-bold mb-0" style="color: #0f3b57;">Customer Inquiries</h4>
                    <div class="small text-muted">Submitted via Contact page &mdash; synced with Admin Control Panel</div>
                </div>
                <span class="badge bg-primary-subtle text-primary border px-3 py-2 rounded-pill">
                    <?= (int)$staff_new_inquiries ?> New
                </span>
            </div>

            <?php if (empty($staff_inquiries)): ?>
                <p class="text-muted small mb-0">No inquiries found.</p>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($staff_inquiries as $inq): ?>
                        <?php $is_new = (($inq['status'] ?? 'new') === 'new' || ($inq['status'] ?? '') === ''); ?>
                        <div class="list-group-item px-0 py-3">
                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2">
                                <div>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars((string)$inq['subject']) ?></div>
                                    <div class="small text-muted">
                                        <?= htmlspecialchars((string)$inq['full_name']) ?>
                                        &bull; <?= htmlspecialchars((string)($inq['email'] ?? '')) ?>
                                        <?php if (!empty($inq['phone'])): ?>
                                            &bull; <?= htmlspecialchars((string)$inq['phone']) ?>
                                        <?php endif; ?>
                                    </div>
                                    <p class="small mb-0 mt-1"><?= htmlspecialchars((string)($inq['message'] ?? '')) ?></p>
                                </div>
                                <div class="text-md-end flex-shrink-0">
                                    <span class="badge <?= $is_new ? 'bg-primary' : 'bg-secondary' ?> text-uppercase mb-1">
                                        <?= htmlspecialchars($is_new ? 'new' : (string)$inq['status']) ?>
                                    </span>
                                    <?php if ($is_new): ?>
                                        <form method="POST" action="staff.php" class="mt-1 staff-keep-draft-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="mark_inquiry_read">
                                            <input type="hidden" name="inquiry_id" value="<?= (int)$inq['id'] ?>">
                                            <input type="hidden" name="active_booking_id" value="<?= (int)$active_booking['id'] ?>" class="js-active-booking-id">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill px-3">Mark Read</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<script>
window.SWIFTDRIVE_STAFF_CFG = {
    freeKmPerDay: <?= (float)SWIFTDRIVE_FREE_KM_PER_DAY ?>,
    extraKmRate: <?= (float)SWIFTDRIVE_EXTRA_KM_RATE_LKR ?>,
    fuelRate: <?= (float)SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR ?>,
    graceMins: <?= (int)SWIFTDRIVE_GRACE_PERIOD_MINS ?>,
    latePerHr: <?= (float)SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR ?>,
    csrfToken: <?= json_encode(csrf_token()) ?>,
    serverDrafts: <?= json_encode($server_drafts, JSON_UNESCAPED_UNICODE) ?>,
    requestedBookingId: <?= (int)$requested_booking_id ?>
};

(function () {
    const STORAGE_KEY = 'swiftdrive_staff_calc_drafts_v3';
    const form = document.getElementById('inspection_form');
    const bookingSelect = document.getElementById('insp_booking_id');
    const badge = document.getElementById('draft_save_badge');
    if (!form || !bookingSelect) return;

    const serverDrafts = (window.SWIFTDRIVE_STAFF_CFG && window.SWIFTDRIVE_STAFF_CFG.serverDrafts) || {};
    let syncTimer = null;
    let isRestoring = false;
    window.SWIFTDRIVE_DRAFT_LOCKED_BOOKING = '';
    const photoInput = document.getElementById('insp_condition_photo');
    const condTypeEl = document.getElementById('insp_condition_type');
    const condFeeEl = document.getElementById('insp_condition_fee');
    if (photoInput) {
        photoInput.addEventListener('change', () => photoInput.setCustomValidity(''));
    }

    let userTouchedCurrentBooking = false;

    function readStore() {
        let localObj = {};
        let sessObj = {};
        try { localObj = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}') || {}; } catch (_) {}
        try { sessObj = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '{}') || {}; } catch (_) {}

        const merged = {
            lastBookingId: sessObj.lastBookingId || localObj.lastBookingId || '',
            byBooking: Object.assign({}, localObj.byBooking || {}, sessObj.byBooking || {})
        };
        if (localObj.byBooking && sessObj.byBooking) {
            Object.keys(localObj.byBooking).forEach((k) => {
                const l = localObj.byBooking[k];
                const s = sessObj.byBooking[k];
                if (l && s) {
                    merged.byBooking[k] = ((l.updated_at || 0) >= (s.updated_at || 0)) ? l : s;
                }
            });
        }
        return merged;
    }

    function writeStore(obj) {
        const raw = JSON.stringify(obj);
        try { localStorage.setItem(STORAGE_KEY, raw); } catch (_) {}
        try { sessionStorage.setItem(STORAGE_KEY, raw); } catch (_) {}
    }

    function collectPayload() {
        const invMode = form.querySelector('input[name="invoice_delivery_mode"]:checked');
        const sendNow = form.querySelector('input[name="send_invoice_now"]');
        return {
            stage: (document.getElementById('insp_stage') || {}).value || 'return',
            actual_return_at: (document.getElementById('insp_actual_return') || {}).value || '',
            pickup_odometer: (document.getElementById('insp_pickup_odo') || {}).value || '0',
            return_odometer: (document.getElementById('insp_return_odo') || {}).value || '0',
            fuel_level_pickup: (document.getElementById('insp_fuel_pickup') || {}).value || '100',
            fuel_level_return: (document.getElementById('insp_fuel_return') || {}).value || '100',
            condition_type: (document.getElementById('insp_condition_type') || {}).value || 'clean_normal',
            condition_penalty_lkr: (document.getElementById('insp_condition_fee') || {}).value || '0',
            condition_notes: (document.getElementById('insp_condition_notes') || {}).value || '',
            invoice_delivery_mode: invMode ? invMode.value : 'email_pdf',
            send_invoice_now: sendNow ? (sendNow.checked ? 1 : 0) : 1,
            updated_at: Date.now()
        };
    }

    function syncActiveBookingInputs() {
        const bid = String(bookingSelect.value || '');
        document.querySelectorAll('.js-active-booking-id').forEach((inp) => {
            inp.value = bid;
        });
    }

    function pushServerDraft(bid, payload, useBeacon) {
        const token = (window.SWIFTDRIVE_STAFF_CFG && window.SWIFTDRIVE_STAFF_CFG.csrfToken) || '';
        if (!token || !bid || bid === '0') return;
        const body = new URLSearchParams();
        body.set('csrf_token', token);
        body.set('action', 'save_calc_draft');
        body.set('booking_id', bid);
        body.set('draft_json', JSON.stringify(payload));

        if (useBeacon && navigator.sendBeacon) {
            const blob = new Blob([body.toString()], { type: 'application/x-www-form-urlencoded;charset=UTF-8' });
            navigator.sendBeacon('staff.php', blob);
            return;
        }
        fetch('staff.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
            keepalive: true
        }).catch(() => {});
    }

    function saveDraftNow(flushServer) {
        if (isRestoring) return;
        const bid = String(bookingSelect.value || '');
        if (!bid || bid === '0') return;
        const payload = collectPayload();
        const store = readStore();
        store.lastBookingId = bid;
        store.byBooking = store.byBooking || {};
        store.byBooking[bid] = payload;
        serverDrafts[bid] = Object.assign({}, payload, { _updated_ts: Math.floor(Date.now() / 1000) });
        writeStore(store);
        syncActiveBookingInputs();

        if (badge) badge.classList.remove('d-none');
        clearTimeout(syncTimer);
        if (flushServer) {
            pushServerDraft(bid, payload, true);
        } else {
            syncTimer = setTimeout(() => pushServerDraft(bid, payload, false), 250);
        }
    }

    function applyDraft(draft) {
        if (!draft || typeof draft !== 'object') return;
        isRestoring = true;
        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el && val !== undefined && val !== null) {
                el.value = String(val);
            }
        };
        setVal('insp_stage', draft.stage);
        setVal('insp_actual_return', draft.actual_return_at);
        setVal('insp_pickup_odo', draft.pickup_odometer);
        setVal('insp_return_odo', draft.return_odometer);
        setVal('insp_fuel_pickup', draft.fuel_level_pickup);
        setVal('insp_fuel_return', draft.fuel_level_return);
        setVal('insp_condition_type', draft.condition_type);
        setVal('insp_condition_fee', draft.condition_penalty_lkr);
        setVal('insp_condition_notes', draft.condition_notes);

        if (draft.invoice_delivery_mode) {
            const radio = form.querySelector('input[name="invoice_delivery_mode"][value="' + CSS.escape(draft.invoice_delivery_mode) + '"]');
            if (radio) radio.checked = true;
        }
        const sendNow = document.getElementById('send_invoice_now');
        if (sendNow && draft.send_invoice_now !== undefined) {
            sendNow.checked = Boolean(Number(draft.send_invoice_now));
        }
        form.dispatchEvent(new Event('input', { bubbles: true }));
        form.dispatchEvent(new Event('change', { bubbles: true }));
        setTimeout(() => { isRestoring = false; }, 60);
    }

    function getBestDraft(bid) {
        const key = String(bid || '');
        const store = readStore();
        const localDraft = store.byBooking && store.byBooking[key];
        const srvDraft = serverDrafts[key];
        if (localDraft && srvDraft) {
            return ((localDraft.updated_at || 0) >= ((srvDraft._updated_ts || 0) * 1000)) ? localDraft : srvDraft;
        }
        return localDraft || srvDraft || null;
    }

    function restoreForBooking(bid) {
        const chosen = getBestDraft(bid);
        if (chosen) {
            applyDraft(chosen);
            if (badge) badge.classList.remove('d-none');
            window.SWIFTDRIVE_DRAFT_LOCKED_BOOKING = String(bookingSelect.value || '');
        }
    }

    // Initial booking selection: prefer URL ?booking_id, then saved lastBookingId, else PHP default
    const store = readStore();
    const reqBid = (window.SWIFTDRIVE_STAFF_CFG && window.SWIFTDRIVE_STAFF_CFG.requestedBookingId) || 0;
    const targetBid = reqBid > 0 ? String(reqBid) : (store.lastBookingId ? String(store.lastBookingId) : String(bookingSelect.value));

    if (targetBid && [...bookingSelect.options].some((o) => o.value === targetBid)) {
        bookingSelect.value = targetBid;
    }
    syncActiveBookingInputs();

    // Restore after staff.js attaches its listeners so staff.js cannot wipe out #12 values
    function runRestorePass() {
        if (userTouchedCurrentBooking) return;
        restoreForBooking(bookingSelect.value);
    }

    window.addEventListener('DOMContentLoaded', () => {
        runRestorePass();
        setTimeout(runRestorePass, 150);
        setTimeout(runRestorePass, 500);
    });
    runRestorePass();

    form.addEventListener('input', () => {
        if (!isRestoring) userTouchedCurrentBooking = true;
        saveDraftNow(false);
    });

    form.addEventListener('change', (e) => {
        if (e.target === bookingSelect) {
            userTouchedCurrentBooking = false;
            syncActiveBookingInputs();
            const st = readStore();
            st.lastBookingId = String(bookingSelect.value || '');
            writeStore(st);
            setTimeout(() => restoreForBooking(bookingSelect.value), 50);
        } else {
            if (!isRestoring) userTouchedCurrentBooking = true;
            saveDraftNow(false);
        }
    });

    document.querySelectorAll('form.staff-keep-draft-form').forEach((f) => {
        f.addEventListener('submit', () => {
            syncActiveBookingInputs();
            saveDraftNow(true);
        });
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            saveDraftNow(true);
        }
    });
    window.addEventListener('pagehide', () => saveDraftNow(true));
    window.addEventListener('beforeunload', () => saveDraftNow(true));

    form.addEventListener('submit', () => {
        const bid = String(bookingSelect.value || '');
        const st = readStore();
        if (st.byBooking) delete st.byBooking[bid];
        if (st.lastBookingId === bid) delete st.lastBookingId;
        writeStore(st);
        delete serverDrafts[bid];
        window.SWIFTDRIVE_DRAFT_LOCKED_BOOKING = '';
    });

    form.addEventListener('submit', (e) => {
        const fee = parseFloat((condFeeEl && condFeeEl.value) || '0') || 0;
        const ctype = (condTypeEl && condTypeEl.value) || 'clean_normal';
        const needsPhoto = (ctype !== 'clean_normal') || fee > 0;
        if (needsPhoto && photoInput && (!photoInput.files || photoInput.files.length === 0)) {
            e.preventDefault();
            photoInput.setCustomValidity('Please attach a condition photo when a damage or penalty is recorded.');
            photoInput.reportValidity();
            return;
        }
        if (photoInput) photoInput.setCustomValidity('');
    });
})();
</script>
<script src="../assets/js/staff.js?v=merged_v9"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
