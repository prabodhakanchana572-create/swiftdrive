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
        } elseif (strtolower((string)($booking_row['booking_status'] ?? '')) !== 'completed') {
            set_flash('error', "Only completed bookings can be selected for return inspection & settlement (Booking #{$b_id} is " . strtoupper((string)$booking_row['booking_status']) . ").");
        } else {
            $old_status = (string)($booking_row['booking_status'] ?? '');
            $computed_days = swiftdrive_compute_booking_days(
                (string)($booking_row['pickup_date'] ?? date('Y-m-d')),
                (string)($booking_row['return_date'] ?? date('Y-m-d')),
                (int)($booking_row['total_days'] ?? 1)
            );
            $scheduled_return = swiftdrive_scheduled_return_datetime(
                (string)($booking_row['return_date'] ?? ''),
                (string)($booking_row['return_time'] ?? '')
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

            // Auto-update of fleet availability/units on penalty/invoice save is intentionally disabled.
            // Fleet Manager / Admin controls vehicle release manually.

            if ($upload_res['ok']) {
                $uid = (int)(current_user()['id'] ?? 0);
                db_execute(
                    "INSERT INTO vehicle_condition_reports (booking_id, vehicle_id, stage, photo_path, notes, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    "iisssi",
                    [$b_id, (int)$booking_row['vehicle_id'], $stage, $upload_res['path'], $notes, $uid]
                );
            }

            // Optional depot refuel receipt (ops expense only; NOT added to customer extra charges)
            $refuel_liters = max(0.0, (float)($_POST['refuel_liters'] ?? 0));
            $refuel_cost   = max(0.0, (float)($_POST['refuel_cost_lkr'] ?? 0));
            $refuel_note   = trim((string)($_POST['refuel_note'] ?? ''));
            if (($refuel_liters > 0 || $refuel_cost > 0 || $refuel_note !== '') && has_db_connection()) {
                db_execute("
                    CREATE TABLE IF NOT EXISTS fuel_logs (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        booking_id INT UNSIGNED NULL,
                        vehicle_id INT UNSIGNED NOT NULL,
                        logged_by INT UNSIGNED NULL,
                        log_type ENUM('pickup_check','return_check','depot_refuel') NOT NULL DEFAULT 'depot_refuel',
                        fuel_pct TINYINT UNSIGNED NULL,
                        liters DECIMAL(8,2) NULL,
                        cost_lkr DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                        station_or_note VARCHAR(255) NULL,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        KEY idx_fuel_vehicle (vehicle_id),
                        KEY idx_fuel_booking (booking_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ");
                $uid_log = (int)(current_user()['id'] ?? 0);
            $fuel_booking_id = (int)($_POST['booking_id'] ?? 0);
                $restore_100 = !empty($_POST['restore_fuel_100']);
                $log_type_val = $restore_100 ? 'return_check' : 'depot_refuel';
                $fuel_pct_val = $restore_100 ? 100 : $fuel_return;
                $note_val = ($refuel_note ?: 'Depot Refuel') . ($restore_100 ? ' [Restored to 100%]' : '');
                db_execute(
                    "INSERT INTO fuel_logs (booking_id, vehicle_id, logged_by, log_type, fuel_pct, liters, cost_lkr, station_or_note)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    "iiisidds",
                    [$b_id, (int)$booking_row['vehicle_id'], $uid_log ?: null, $log_type_val, $fuel_pct_val, $refuel_liters ?: null, $refuel_cost, $note_val]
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
    } elseif ($action === 'record_depot_refuel') {
        $v_id = (int)($_POST['vehicle_id'] ?? 0);
        $manual_model = trim((string)($_POST['vehicle_model'] ?? ''));
        $manual_reg   = strtoupper(trim((string)($_POST['vehicle_reg_no'] ?? '')));
        $active_booking_redirect_id = (int)($_POST['active_booking_id'] ?? 0);
        $refuel_liters = max(0.0, (float)($_POST['refuel_liters'] ?? 0));
        $refuel_cost   = max(0.0, (float)($_POST['refuel_cost_lkr'] ?? 0));
        $refuel_note   = trim((string)($_POST['refuel_note'] ?? ''));
        $restore_100   = !empty($_POST['restore_fuel_100']);

        $veh_row = null;
        if (has_db_connection()) {
            if ($manual_model !== '') {
                $veh_row = db_fetch_one(
                    "SELECT id, make, model, registration_number FROM vehicles WHERE TRIM(CONCAT(make, ' ', model)) = ? LIMIT 1",
                    "s",
                    [$manual_model]
                );
            }
            if (!$veh_row && $v_id > 0) {
                $veh_row = db_fetch_one("SELECT id, make, model, registration_number FROM vehicles WHERE id = ?", "i", [$v_id]);
            }
            if (!$veh_row && $manual_reg !== '') {
                $veh_row = db_fetch_one("SELECT id, make, model, registration_number FROM vehicles WHERE UPPER(registration_number) = ? LIMIT 1", "s", [$manual_reg]);
            }
        }

        if (!$veh_row && $manual_reg === '') {
            set_flash('error', "Please select a vehicle model and enter a vehicle registration number.");
        } else {
            if (!$veh_row) {
                $fallback_v = has_db_connection() ? db_fetch_one("SELECT id FROM vehicles ORDER BY id ASC LIMIT 1") : null;
                $v_id = (int)($fallback_v['id'] ?? 1);
                $veh_row = [
                    'id' => $v_id,
                    'make' => $manual_model !== '' ? $manual_model : 'Fleet Vehicle',
                    'model' => '',
                    'registration_number' => $manual_reg,
                ];
            } else {
                $v_id = (int)$veh_row['id'];
                if ($manual_reg !== '') {
                    $veh_row['registration_number'] = $manual_reg;
                }
            }
            db_execute("
                CREATE TABLE IF NOT EXISTS fuel_logs (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    booking_id INT UNSIGNED NULL,
                    vehicle_id INT UNSIGNED NOT NULL,
                    logged_by INT UNSIGNED NULL,
                    log_type ENUM('pickup_check','return_check','depot_refuel') NOT NULL DEFAULT 'depot_refuel',
                    fuel_pct TINYINT UNSIGNED NULL,
                    liters DECIMAL(8,2) NULL,
                    cost_lkr DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    station_or_note VARCHAR(255) NULL,
                    restored_at TIMESTAMP NULL DEFAULT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY idx_fuel_vehicle (vehicle_id),
                    KEY idx_fuel_booking (booking_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $has_restored_col = db_fetch_one("SHOW COLUMNS FROM fuel_logs LIKE 'restored_at'");
            if (!$has_restored_col) {
                db_execute("ALTER TABLE fuel_logs ADD COLUMN restored_at TIMESTAMP NULL DEFAULT NULL");
            }
            $uid_log = (int)(current_user()['id'] ?? 0);
            $log_type_val = $restore_100 ? 'return_check' : 'depot_refuel';
            $fuel_pct_val = $restore_100 ? 100 : null;
                        $fuel_grade = trim((string)($_POST['fuel_grade'] ?? ''));
            $bay_note   = trim((string)($_POST['bay_note'] ?? ''));
            $extra_bits = array_filter([$fuel_grade, $bay_note]);
            $reg_tag = $manual_reg !== '' ? ('Reg: ' . $manual_reg) : '';
            $extra_bits = array_filter([$reg_tag, $fuel_grade, $bay_note]);
            $note_val = ($refuel_note ?: 'Depot Refuel') . (!empty($extra_bits) ? ' (' . implode(' | ', $extra_bits) . ')' : '');
            $restore_100 = false;
            db_execute(
                "INSERT INTO fuel_logs (booking_id, vehicle_id, logged_by, log_type, fuel_pct, liters, cost_lkr, station_or_note, restored_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                "iiisiddss",
                [$fuel_booking_id > 0 ? $fuel_booking_id : null, $v_id, $uid_log ?: null, $log_type_val, $fuel_pct_val, $refuel_liters ?: null, $refuel_cost, $note_val, $restore_100 ? date('Y-m-d H:i:s') : null]
            );
            set_flash(
                'success',
                "Saved ops fuel refill for " . $veh_row['make'] . " " . $veh_row['model'] . " (" . $veh_row['registration_number'] . "): "
                . number_format($refuel_liters, 1) . " L, LKR " . number_format($refuel_cost, 0)
                . ($restore_100 ? " — fuel baseline set to 100%." : ".")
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
                if (strtolower($new_status) !== 'completed') {
                    swiftdrive_adjust_vehicle_units((int)$prev['vehicle_id'], (string)$prev['booking_status'], $new_status);
                }
            }
        }
        set_flash('success', "Booking #$b_id status changed to " . strtoupper($new_status));
    }
    $redir = 'staff.php' . ($active_booking_redirect_id > 0 ? ('?booking_id=' . $active_booking_redirect_id) : '');
    header('Location: ' . $redir);
    exit;
}

$all_bookings = [];
$all_vehicles = [];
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

    $all_vehicles = db_fetch_all("
        SELECT id, make, model, registration_number, COALESCE(category, 'Fleet') AS category,
               COALESCE(units_available, available_units, total_units, 0) AS units_avail,
               COALESCE(total_units, units_available, available_units, 0) AS total_units
        FROM vehicles
        ORDER BY make ASC, model ASC, registration_number ASC
    ") ?: [];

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
                                    <?php
                                        $completed_bookings = array_values(array_filter($all_bookings, static function ($row) {
                                            return strtolower((string)($row['booking_status'] ?? '')) === 'completed';
                                        }));
                                    ?>
                                    <?php if (!empty($completed_bookings)): ?>
                                        <?php foreach ($completed_bookings as $b): ?>
                                            <?php
                                            $sched_attr = swiftdrive_scheduled_return_datetime(
                                                (string)($b['return_date'] ?? ''),
                                                (string)($b['return_time'] ?? '')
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
                                                    data-vehicle-model="<?= htmlspecialchars(trim((string)($b['make'] ?? '') . ' ' . (string)($b['model'] ?? ''))) ?>"
                                                    data-reg-no="<?= htmlspecialchars((string)($b['registration_number'] ?? '')) ?>"
                                                    data-email="<?= htmlspecialchars((string)($b['customer_email'] ?? '')) ?>"
                                                    data-phone="<?= htmlspecialchars((string)($b['customer_phone'] ?? '')) ?>"
                                                    <?= (int)$b['id'] === (int)$active_booking['id'] ? 'selected' : '' ?>>
                                                #<?= (int)$b['id'] ?> — <?= htmlspecialchars($b['booking_ref']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="0">No completed bookings</option>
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
                            <div class="col-sm-6 col-md-6">
                                <label class="form-label small fw-semibold">Vehicle Model</label>
                                <input type="text" id="insp_vehicle_model" class="form-control bg-light" readonly
                                       value="<?= htmlspecialchars(trim((string)($active_booking['make'] ?? '') . ' ' . (string)($active_booking['model'] ?? ''))) ?>">
                            </div>
                            <div class="col-sm-6 col-md-6">
                                <label class="form-label small fw-semibold">Reg #</label>
                                <input type="text" id="insp_vehicle_reg" class="form-control bg-light font-monospace" readonly
                                       value="<?= htmlspecialchars((string)($active_booking['registration_number'] ?? '')) ?>">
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

                        <hr class="my-4">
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
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="calc_days_badge">1d</span>
                            </div>

                            <div class="penalty-row">
                                <span class="text-secondary">Extra Mileage</span>
                                <strong id="calc_mileage_charge">LKR 0</strong>
                            </div>
                            <div class="penalty-row">
                                <span class="text-secondary">Fuel Shortage</span>
                                <strong id="calc_fuel_charge">LKR 0</strong>
                            </div>
                            <div class="penalty-row">
                                <span class="text-secondary">Late Return Penalty <span class="badge bg-light text-muted border ms-1">Auto</span></span>
                                <strong id="calc_late_charge">LKR 0</strong>
                            </div>
                            <div class="penalty-row">
                                <span class="text-secondary">Condition Penalty</span>
                                <strong id="calc_condition_charge">LKR 0</strong>
                            </div>

                            <div class="mt-3 pt-2 border-top">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fw-bold text-dark">Total Extra Charges</span>
                                    <strong class="text-danger fs-5" id="calc_total_extra">LKR 0</strong>
                                </div>
                                <div class="d-flex justify-content-between align-items-center small text-muted mt-1">
                                    <span>Estimated Revised Total</span>
                                    <strong class="text-dark" id="calc_revised_total">LKR 0</strong>
                                </div>
                            </div>

                            <div class="alert alert-info border-0 rounded-3 mt-3 mb-0 py-2 px-3 small">
                                <i class="bi bi-send me-1"></i>
                                Invoice Type: <strong id="calc_invoice_type">Email + PDF</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </section>

        <!-- Separate Depot Fuel Refills & Baseline Restore Section -->
        <section class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4" id="depot-fuel-refills-section">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2 mb-3">
                <div>
                    <span class="badge bg-info-subtle text-info-emphasis border px-3 py-1 rounded-pill small fw-bold mb-1">OPERATIONS ONLY</span>
                    <h4 class="fw-bold mb-1" style="color: #0f3b57;">Depot Fuel Refills &amp; Baseline Restore</h4>
                    <div class="small text-muted">Depot refuel intake &mdash; select vehicle type &amp; registration number, log receipt &amp; bay details for Admin review and Fleet Manager release.</div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <span class="badge bg-light text-dark border px-3 py-2 rounded-pill font-monospace" id="ops_fuel_summary_badge">0.0 L &bull; LKR 0</span>
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" id="btn_ops_set_full_fuel">Set Return Fuel 100%</button>
                </div>
            </div>

            <form action="staff.php" method="POST" id="depot_refuel_form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record_depot_refuel">
                <input type="hidden" name="active_booking_id" value="<?= (int)$active_booking['id'] ?>" class="js-active-booking-id">
                <input type="hidden" name="vehicle_id" id="ops_vehicle_id_hidden" value="<?= (int)($active_booking['vehicle_id'] ?? 0) ?>">

                <div class="row g-3 align-items-end">
                    <div class="col-sm-6 col-lg-3">
                        <label class="form-label small fw-semibold">Booking ID (Completed)</label>
                        <select name="booking_id" id="ops_booking_id" class="form-select">
                            <option value="">Select completed booking...</option>
                            <?php
                            $completed_for_fuel = array_values(array_filter($all_bookings, static function ($row) {
                                return strtolower((string)($row['booking_status'] ?? '')) === 'completed';
                            }));
                            foreach ($completed_for_fuel as $fb):
                                $fb_model = trim((string)($fb['make'] ?? '') . ' ' . (string)($fb['model'] ?? ''));
                                $fb_reg   = (string)($fb['registration_number'] ?? '');
                                $fb_sel   = ((int)$fb['id'] === (int)($active_booking['id'] ?? 0)) ? 'selected' : '';
                            ?>
                                <option value="<?= (int)$fb['id'] ?>"
                                        data-vehicle-id="<?= (int)($fb['vehicle_id'] ?? 0) ?>"
                                        data-vehicle-model="<?= htmlspecialchars($fb_model) ?>"
                                        data-reg-no="<?= htmlspecialchars($fb_reg) ?>"
                                        <?= $fb_sel ?>>
                                    #<?= (int)$fb['id'] ?> &mdash; <?= htmlspecialchars((string)($fb['booking_ref'] ?? '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label class="form-label small fw-semibold">Vehicle Model</label>
                        <select name="vehicle_model" id="ops_vehicle_model" class="form-select">
                            <option value="">Select vehicle model...</option>
                            <?php
                            $seen_models = [];
                            foreach ($all_vehicles as $veh):
                                $m_label = trim((string)($veh['make'] ?? '') . ' ' . (string)($veh['model'] ?? ''));
                                if ($m_label === '' || isset($seen_models[$m_label])) continue;
                                $seen_models[$m_label] = true;
                                $sel_model = (trim((string)($active_booking['make'] ?? '') . ' ' . (string)($active_booking['model'] ?? '')) === $m_label) ? 'selected' : '';
                            ?>
                                <option value="<?= htmlspecialchars($m_label) ?>"
                                        data-vehicle-id="<?= (int)$veh['id'] ?>"
                                        data-reg-no="<?= htmlspecialchars((string)($veh['registration_number'] ?? '')) ?>"
                                        <?= $sel_model ?>>
                                    <?= htmlspecialchars($m_label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small fw-semibold">Vehicle Reg #</label>
                        <input type="text" name="vehicle_reg_no" id="ops_vehicle_reg_no" class="form-control font-monospace"
                               placeholder="Type Reg # (e.g. WP CA-4821)"
                               value="<?= htmlspecialchars((string)($active_booking['registration_number'] ?? '')) ?>">
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small fw-semibold">Depot Refuel (Liters)</label>
                        <input type="number" step="0.1" min="0" name="refuel_liters" id="ops_refuel_liters" class="form-control" placeholder="e.g. 12.5">
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small fw-semibold">Refuel Receipt (LKR)</label>
                        <input type="number" step="50" min="0" name="refuel_cost_lkr" id="ops_refuel_cost" class="form-control" placeholder="LKR">
                    </div>
                </div>

                <div class="row g-3 align-items-end mt-1">
                    <div class="col-sm-6 col-lg-4">
                        <label class="form-label small fw-semibold">Station / Receipt Ref</label>
                        <input type="text" name="refuel_note" id="ops_refuel_note" class="form-control" placeholder="e.g. IOC Negombo #441">
                    </div>
                    <div class="col-sm-6 col-lg-4">
                        <label class="form-label small fw-semibold">Fuel Grade</label>
                        <select name="fuel_grade" id="ops_fuel_grade" class="form-select">
                            <option value="Auto Octane 95" selected>Auto Octane 95</option>
                            <option value="Auto Octane 92">Auto Octane 92</option>
                            <option value="Auto Diesel">Auto Diesel</option>
                            <option value="Super Diesel">Super Diesel</option>
                        </select>
                    </div>
                    <div class="col-sm-12 col-lg-4 d-grid d-lg-flex justify-content-lg-end">
                        <button type="submit" class="btn btn-dark rounded-pill px-4 py-2 fw-semibold">
                            <i class="bi bi-fuel-pump me-1"></i> Submit Depot Refuel
                        </button>
                    </div>
                </div>

                <div class="small text-muted mt-2">
                    Submitted logs go to <strong>Admin</strong> for review &amp; <strong>Fleet Manager</strong> for release (no direct restore here).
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

    function syncBookingVehicleFields() {
        const opt = bookingSelect.options[bookingSelect.selectedIndex];
        const modelEl = document.getElementById('insp_vehicle_model');
        const regEl = document.getElementById('insp_vehicle_reg');
        const opsModel = document.getElementById('ops_vehicle_model');
        const opsReg = document.getElementById('ops_vehicle_reg_no');
        if (opt) {
            const mVal = opt.dataset.vehicleModel || '';
            const rVal = opt.dataset.regNo || '';
            if (modelEl) modelEl.value = mVal;
            if (regEl) regEl.value = rVal;
            if (opsModel && mVal) {
                const match = [...opsModel.options].find((o) => o.value.toLowerCase() === mVal.toLowerCase());
                if (match) {
                    opsModel.value = match.value;
                    opsModel.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            if (opsReg && rVal) opsReg.value = rVal;
        }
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

    const validCompletedIds = new Set([...bookingSelect.options].map((o) => o.value).filter((v) => v && v !== '0'));
    if (targetBid && validCompletedIds.has(targetBid)) {
        bookingSelect.value = targetBid;
    } else if (validCompletedIds.size > 0) {
        bookingSelect.value = [...validCompletedIds][0];
    }
    syncActiveBookingInputs();

    // Restore after staff.js attaches its listeners so staff.js cannot wipe out #12 values
    function runRestorePass() {
        syncBookingVehicleFields();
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
            syncBookingVehicleFields();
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
<script>

(function () {
    const lInp = document.getElementById('insp_refuel_liters');
    const cInp = document.getElementById('insp_refuel_cost');
    const nInp = document.getElementById('insp_refuel_note');
    const pInp = document.getElementById('insp_fuel_pickup');
    const rInp = document.getElementById('insp_fuel_return');
    const lOut = document.getElementById('refuel_liters_preview');
    const cOut = document.getElementById('refuel_cost_preview');
    const fOut = document.getElementById('fuel_levels_preview');
    const nOut = document.getElementById('refuel_note_preview');
    const opsBadge = document.getElementById('ops_fuel_summary_badge');
    function syncRefuelPreview() {
        const lit = (parseFloat(lInp && lInp.value || '0') || 0);
        const cost = Math.round(parseFloat(cInp && cInp.value || '0') || 0);
        if (lOut) lOut.textContent = lit.toFixed(1) + ' L';
        if (cOut) cOut.textContent = 'LKR ' + cost.toLocaleString();
        if (fOut) fOut.textContent = (pInp ? pInp.value : 100) + '% → ' + (rInp ? rInp.value : 100) + '%';
        if (nOut && nInp) nOut.textContent = (nInp.value || '').trim() || '—';
        if (opsBadge) opsBadge.textContent = lit.toFixed(1) + ' L • LKR ' + cost.toLocaleString();
    }
    [lInp, cInp, nInp, pInp, rInp].forEach((el) => {
        if (el) { el.addEventListener('input', syncRefuelPreview); el.addEventListener('change', syncRefuelPreview); }
    });
    const fullBtn = document.getElementById('btn_fill_full_fuel');
    const restoreChk = document.getElementById('insp_restore_fuel_100');
    if (fullBtn && rInp) {
        fullBtn.addEventListener('click', () => {
            rInp.value = '100';
            if (restoreChk) restoreChk.checked = true;
            rInp.dispatchEvent(new Event('change', { bubbles: true }));
            syncRefuelPreview();
        });
    }
    syncRefuelPreview();
})();

</script>
<script>
(function () {
    const modelSel = document.getElementById('ops_vehicle_model');
    const hidVid = document.getElementById('ops_vehicle_id_hidden');
    const regInp = document.getElementById('ops_vehicle_reg_no');
    const litInp = document.getElementById('ops_refuel_liters');
    const costInp = document.getElementById('ops_refuel_cost');
    const badge = document.getElementById('ops_fuel_summary_badge');
    const fullBtn = document.getElementById('btn_ops_set_full_fuel');
    const retFuelInp = document.getElementById('insp_fuel_return');

    function syncOpsBadge() {
        const lit = parseFloat((litInp && litInp.value) || '0') || 0;
        const cost = Math.round(parseFloat((costInp && costInp.value) || '0') || 0);
        if (badge) badge.textContent = lit.toFixed(1) + ' L • LKR ' + cost.toLocaleString();
    }

    const opsBookingSel = document.getElementById('ops_booking_id');
    function syncFromOpsBooking() {
        if (!opsBookingSel) return;
        const opt = opsBookingSel.options[opsBookingSel.selectedIndex];
        if (!opt || !opt.value) return;
        const bVid = opt.dataset.vehicleId || '';
        const bModel = opt.dataset.vehicleModel || '';
        const bReg = opt.dataset.regNo || '';
        if (hidVid && bVid) hidVid.value = bVid;
        if (modelSel && bModel) {
            const match = [...modelSel.options].find((o) => o.value.toLowerCase() === bModel.toLowerCase());
            if (match) {
                modelSel.value = match.value;
            } else {
                const tmp = document.createElement('option');
                tmp.value = bModel;
                tmp.textContent = bModel;
                tmp.dataset.vehicleId = bVid;
                tmp.dataset.regNo = bReg;
                modelSel.appendChild(tmp);
                modelSel.value = bModel;
            }
        }
        if (regInp) regInp.value = bReg;
    }
    if (opsBookingSel) {
        opsBookingSel.addEventListener('change', syncFromOpsBooking);
        syncFromOpsBooking();
    }
    if (modelSel) {
        function syncVid() {
            const opt = modelSel.options[modelSel.selectedIndex];
            if (hidVid && opt && opt.dataset.vehicleId) {
                hidVid.value = opt.dataset.vehicleId;
            }
            if (regInp && opt && opt.dataset.regNo && !regInp.value.trim()) {
                regInp.value = opt.dataset.regNo;
            }
        }
        modelSel.addEventListener('change', syncVid);
        syncVid();
    }
    if (regInp) {
        regInp.addEventListener('blur', () => {
            regInp.value = (regInp.value || '').toUpperCase().trim();
        });
    }
    [litInp, costInp].forEach((el) => {
        if (el) {
            el.addEventListener('input', syncOpsBadge);
            el.addEventListener('change', syncOpsBadge);
        }
    });
    if (fullBtn && retFuelInp) {
        fullBtn.addEventListener('click', () => {
            retFuelInp.value = '100';
            retFuelInp.dispatchEvent(new Event('input', { bubbles: true }));
            retFuelInp.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }
    syncOpsBadge();
})();
</script>

<script>
(function () {
    const form = document.getElementById('inspection_form');
    const bookingSel = document.getElementById('insp_booking_id');
    if (!form || !bookingSel) return;

    const cfg = window.SWIFTDRIVE_STAFF_CFG || {};
    const freeKmPerDay = Number(cfg.freeKmPerDay ?? 110);
    const extraKmRate  = Number(cfg.extraKmRate ?? 60);
    const fuelRate     = Number(cfg.fuelRate ?? 350);
    const graceMins    = Number(cfg.graceMins ?? 60);
    const latePerHr    = Number(cfg.latePerHr ?? 1500);

    const pickupOdoEl  = document.getElementById('insp_pickup_odo');
    const returnOdoEl  = document.getElementById('insp_return_odo');
    const fuelPickEl   = document.getElementById('insp_fuel_pickup');
    const fuelRetEl    = document.getElementById('insp_fuel_return');
    const actualRetEl  = document.getElementById('insp_actual_return');
    const stageEl      = document.getElementById('insp_stage');
    const condTypeEl   = document.getElementById('insp_condition_type');
    const condFeeEl    = document.getElementById('insp_condition_fee');

    const daysBadge    = document.getElementById('calc_days_badge');
    const mileageOut   = document.getElementById('calc_mileage_charge');
    const fuelOut      = document.getElementById('calc_fuel_charge');
    const lateOut      = document.getElementById('calc_late_charge');
    const condOut      = document.getElementById('calc_condition_charge');
    const extraOut     = document.getElementById('calc_total_extra');
    const revisedOut   = document.getElementById('calc_revised_total');
    const invTypeOut   = document.getElementById('calc_invoice_type');
    const recipOut     = document.getElementById('invoice_recipient_preview');

    function fmtLkr(val) {
        return 'LKR ' + Math.round(Number(val) || 0).toLocaleString();
    }

    function parseLocalDt(val) {
        if (!val) return null;
        const m = String(val).trim().match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
        if (!m) {
            const t = Date.parse(val);
            return Number.isNaN(t) ? null : t;
        }
        return new Date(
            Number(m[1]), Number(m[2]) - 1, Number(m[3]),
            Number(m[4]), Number(m[5]), 0
        ).getTime();
    }

    function syncConditionFeeFromType() {
        if (!condTypeEl || !condFeeEl) return;
        const opt = condTypeEl.options[condTypeEl.selectedIndex];
        if (!opt) return;
        const preset = Number(opt.dataset.fee ?? 0);
        if (condTypeEl.value === 'clean_normal') {
            condFeeEl.value = '0';
        } else if (preset > 0 && (Number(condFeeEl.value) || 0) === 0) {
            condFeeEl.value = String(preset);
        }
    }

    function computeAndRender() {
        const opt = bookingSel.options[bookingSel.selectedIndex];
        const days = Math.max(1, Number(opt && opt.dataset.days ? opt.dataset.days : 1));
        const baseAmt = Math.max(0, Number(opt && opt.dataset.base ? opt.dataset.base : 0));
        const fuelType = String((opt && opt.dataset.fuelType) || '').toLowerCase();
        const category = String((opt && opt.dataset.category) || '').toLowerCase();
        const modelName = String((opt && opt.dataset.vehicleModel) || '').toLowerCase();
        const isEv = ['ev', 'electric', 'battery', 'bev'].includes(fuelType)
            || ['ev', 'electric'].includes(category)
            || /\b(ev|electric|tesla|leaf|ioniq|taycan)\b/i.test(modelName);

        const isReturn = !stageEl || stageEl.value === 'return';

        const pOdo = Math.max(0, Number(pickupOdoEl && pickupOdoEl.value || 0));
        const rOdo = Math.max(0, Number(returnOdoEl && returnOdoEl.value || 0));
        const drivenKm = (isReturn && rOdo > pOdo) ? (rOdo - pOdo) : 0;
        const allowedKm = Math.round(days * freeKmPerDay);
        const extraKm = Math.max(0, drivenKm - allowedKm);
        const mileageChg = isReturn ? extraKm * extraKmRate : 0;

        const pFuel = Math.max(0, Math.min(100, Number(fuelPickEl && fuelPickEl.value || 100)));
        const rFuel = Math.max(0, Math.min(100, Number(fuelRetEl && fuelRetEl.value || 100)));
        const fuelShortage = isEv ? 0 : Math.max(0, pFuel - rFuel);
        const fuelChg = isReturn ? fuelShortage * fuelRate : 0;

        let lateChg = 0;
        const retDayRaw = opt && opt.dataset.returnDate ? String(opt.dataset.returnDate).slice(0, 10) : '';
        const schedRaw = retDayRaw ? (retDayRaw + 'T18:00') : '';
        const actualRaw = actualRetEl && actualRetEl.value ? actualRetEl.value : '';
        const schedTs = parseLocalDt(schedRaw);
        const actualTs = parseLocalDt(actualRaw);
        if (isReturn && schedTs !== null && actualTs !== null && actualTs > schedTs) {
            const lateMins = (actualTs - schedTs) / 60000;
            const billableHrs = Math.ceil(lateMins / 60);
            lateChg = billableHrs * latePerHr;
        }

        const condChg = Math.max(0, Number(condFeeEl && condFeeEl.value || 0));
        const totalExtra = mileageChg + fuelChg + lateChg + condChg;
        const revisedTotal = baseAmt + totalExtra;

        if (daysBadge) daysBadge.textContent = days + 'd';
        if (mileageOut) mileageOut.textContent = fmtLkr(mileageChg);
        if (fuelOut) fuelOut.textContent = fmtLkr(fuelChg);
        if (lateOut) lateOut.textContent = fmtLkr(lateChg);
        if (condOut) condOut.textContent = fmtLkr(condChg);
        if (extraOut) extraOut.textContent = fmtLkr(totalExtra);
        if (revisedOut) revisedOut.textContent = fmtLkr(revisedTotal);

        const checkedMode = form.querySelector('input[name="invoice_delivery_mode"]:checked');
        const modeVal = checkedMode ? checkedMode.value : 'email_pdf';
        if (invTypeOut) {
            invTypeOut.textContent = modeVal === 'whatsapp_sms'
                ? 'WhatsApp / SMS'
                : (modeVal === 'portal_download' ? 'Customer Portal' : 'Email + PDF');
        }
        if (recipOut && opt) {
            recipOut.textContent = modeVal === 'whatsapp_sms'
                ? (opt.dataset.phone || '')
                : (opt.dataset.email || '');
        }
    }

    if (condTypeEl) {
        condTypeEl.addEventListener('change', () => {
            syncConditionFeeFromType();
            computeAndRender();
        });
    }
    [pickupOdoEl, returnOdoEl, fuelPickEl, fuelRetEl, actualRetEl, stageEl, condFeeEl, bookingSel].forEach((el) => {
        if (el) {
            el.addEventListener('input', computeAndRender);
            el.addEventListener('change', computeAndRender);
        }
    });
    form.querySelectorAll('input[name="invoice_delivery_mode"]').forEach((r) => {
        r.addEventListener('change', computeAndRender);
    });

    computeAndRender();
    setTimeout(computeAndRender, 200);
    setTimeout(computeAndRender, 600);
})();
</script>
<script src="../assets/js/staff.js?v=merged_v9"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
