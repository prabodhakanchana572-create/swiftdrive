<?php
/**
 * SwiftDrive Rentals - Database Connection & Query Helpers
 * [SPECIAL: DB] Environment-aware MySQLi wrapper with safe prepared statement binding,
 * merged rate-override loading, and persistent calculator/inspection state helpers.
 */

if (!defined('DB_HOST')) define('DB_HOST', getenv('SWIFTDRIVE_DB_HOST') ?: '127.0.0.1');
if (!defined('DB_USER')) define('DB_USER', getenv('SWIFTDRIVE_DB_USER') ?: 'root');
if (!defined('DB_PASS')) define('DB_PASS', getenv('SWIFTDRIVE_DB_PASS') ?: '');
if (!defined('DB_NAME')) define('DB_NAME', getenv('SWIFTDRIVE_DB_NAME') ?: 'swiftdrive_rentals');

$conn = null;
$SWIFTDRIVE_DB_ERROR = '';
$SWIFTDRIVE_LAST_QUERY_ERROR = '';

try {
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn && !$conn->connect_errno) {
        $conn->set_charset('utf8mb4');
    } else {
        $SWIFTDRIVE_DB_ERROR = $conn ? $conn->connect_error : 'Unable to initialize MySQLi.';
        $conn = null;
    }
} catch (Throwable $e) {
    $SWIFTDRIVE_DB_ERROR = $e->getMessage();
    $conn = null;
}

function swiftdrive_is_local_request(): bool {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $addr = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return str_starts_with($host, 'localhost')
        || str_starts_with($host, '127.0.0.1')
        || $addr === '127.0.0.1'
        || $addr === '::1';
}

function swiftdrive_db_error_message(): string {
    global $SWIFTDRIVE_DB_ERROR;
    if (!swiftdrive_is_local_request()) {
        return 'Database connection unavailable.';
    }
    return $SWIFTDRIVE_DB_ERROR !== '' ? $SWIFTDRIVE_DB_ERROR : 'Unknown MySQLi connection error.';
}

function db_last_error(): string {
    global $SWIFTDRIVE_LAST_QUERY_ERROR, $conn;
    if ($SWIFTDRIVE_LAST_QUERY_ERROR !== '') {
        return $SWIFTDRIVE_LAST_QUERY_ERROR;
    }
    return ($conn instanceof mysqli) ? (string)$conn->error : '';
}

function has_db_connection(): bool {
    global $conn;
    return ($conn instanceof mysqli) && !$conn->connect_errno;
}

function db_get_conn(): ?mysqli {
    global $conn;
    return has_db_connection() ? $conn : null;
}

function db_prepare_bind(mysqli $conn, string $sql, string $types = '', array $params = []): ?mysqli_stmt {
    global $SWIFTDRIVE_LAST_QUERY_ERROR;
    $SWIFTDRIVE_LAST_QUERY_ERROR = '';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $SWIFTDRIVE_LAST_QUERY_ERROR = $conn->error;
        return null;
    }
    if (!empty($params)) {
        if ($types === '') {
            $types = str_repeat('s', count($params));
        }
        $refs = [];
        foreach ($params as $i => $val) {
            $refs[$i] = $val;
        }
        $bindArgs = [$types];
        foreach ($refs as $k => &$ref) {
            $bindArgs[] = &$ref;
        }
        call_user_func_array([$stmt, 'bind_param'], $bindArgs);
    }
    return $stmt;
}

function db_fetch_all(string $sql, string $types = '', array $params = []): array {
    global $SWIFTDRIVE_LAST_QUERY_ERROR;
    $SWIFTDRIVE_LAST_QUERY_ERROR = '';
    $conn = db_get_conn();
    if (!$conn) {
        return [];
    }
    if (empty($params)) {
        $res = $conn->query($sql);
        if (!$res) {
            $SWIFTDRIVE_LAST_QUERY_ERROR = $conn->error;
            return [];
        }
        $rows = [];
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $res->free();
        return $rows;
    }
    $stmt = db_prepare_bind($conn, $sql, $types, $params);
    if (!$stmt) return [];
    if (!$stmt->execute()) {
        $SWIFTDRIVE_LAST_QUERY_ERROR = $stmt->error;
        $stmt->close();
        return [];
    }
    $res = $stmt->get_result();
    $rows = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $res->free();
    }
    $stmt->close();
    return $rows;
}

function db_fetch_one(string $sql, string $types = '', array $params = []): ?array {
    $rows = db_fetch_all($sql, $types, $params);
    return $rows[0] ?? null;
}

function db_execute(string $sql, string $types = '', array $params = []) {
    global $SWIFTDRIVE_LAST_QUERY_ERROR;
    $SWIFTDRIVE_LAST_QUERY_ERROR = '';
    $conn = db_get_conn();
    if (!$conn) {
        return false;
    }
    if (empty($params)) {
        $ok = $conn->query($sql);
        if (!$ok) {
            $SWIFTDRIVE_LAST_QUERY_ERROR = $conn->error;
            return false;
        }
        if (stripos(ltrim($sql), 'INSERT') === 0) {
            return (int)$conn->insert_id;
        }
        return (int)$conn->affected_rows;
    }
    $stmt = db_prepare_bind($conn, $sql, $types, $params);
    if (!$stmt) return false;
    $ok = $stmt->execute();
    if (!$ok) {
        $SWIFTDRIVE_LAST_QUERY_ERROR = $stmt->error;
        $stmt->close();
        return false;
    }
    $insert_id = (int)$conn->insert_id;
    $affected = (int)$stmt->affected_rows;
    $stmt->close();
    if (stripos(ltrim($sql), 'INSERT') === 0) {
        return $insert_id > 0 ? $insert_id : ($affected > 0 ? $affected : 0);
    }
    return $affected;
}

function db_run_transaction(callable $fn): bool {
    $conn = db_get_conn();
    if (!$conn) return false;
    $conn->begin_transaction();
    try {
        $fn($conn);
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        global $SWIFTDRIVE_LAST_QUERY_ERROR;
        $SWIFTDRIVE_LAST_QUERY_ERROR = $e->getMessage();
        return false;
    }
}

function swiftdrive_default_rates(): array {
    return [
        'free_km_per_day'       => 110.0,
        'extra_km_rate_lkr'     => 60.0,
        'fuel_penalty_per_pct'  => 350.0,
        'grace_period_mins'     => 60,
        'late_penalty_per_hour' => 1500.0,
        'super_cdw_daily_lkr'   => 2500.0,
        'deposit_rate_pct'      => 20.0,
    ];
}

function swiftdrive_rates_constants_map(): array {
    return [
        'free_km_per_day'       => 'SWIFTDRIVE_FREE_KM_PER_DAY',
        'extra_km_rate_lkr'     => 'SWIFTDRIVE_EXTRA_KM_RATE_LKR',
        'fuel_penalty_per_pct'  => 'SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR',
        'grace_period_mins'     => 'SWIFTDRIVE_GRACE_PERIOD_MINS',
        'late_penalty_per_hour' => 'SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR',
        'super_cdw_daily_lkr'   => 'SWIFTDRIVE_SUPER_CDW_DAILY_LKR',
        'deposit_rate_pct'      => 'SWIFTDRIVE_DEPOSIT_RATE_PCT',
    ];
}

function swiftdrive_ensure_rates_table(): bool {
    if (!has_db_connection()) return false;
    $ok = db_execute("
        CREATE TABLE IF NOT EXISTS rate_settings (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            free_km_per_day DOUBLE NOT NULL DEFAULT 110,
            extra_km_rate_lkr DOUBLE NOT NULL DEFAULT 60,
            fuel_penalty_per_pct DOUBLE NOT NULL DEFAULT 350,
            grace_period_mins INT NOT NULL DEFAULT 60,
            late_penalty_per_hour DOUBLE NOT NULL DEFAULT 1500,
            super_cdw_daily_lkr DOUBLE NOT NULL DEFAULT 2500,
            deposit_rate_pct DOUBLE NOT NULL DEFAULT 20,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    return $ok !== false;
}

function swiftdrive_save_merged_rates(array $rates): bool {
    $d = swiftdrive_default_rates();
    $free_km       = max(0.0, (float)($rates['free_km_per_day'] ?? $d['free_km_per_day']));
    $extra_km_rate = max(0.0, (float)($rates['extra_km_rate_lkr'] ?? $d['extra_km_rate_lkr']));
    $fuel_pct_rate = max(0.0, (float)($rates['fuel_penalty_per_pct'] ?? $d['fuel_penalty_per_pct']));
    $grace_mins    = max(0, (int)($rates['grace_period_mins'] ?? $d['grace_period_mins']));
    $late_hr_rate  = max(0.0, (float)($rates['late_penalty_per_hour'] ?? $d['late_penalty_per_hour']));
    $cdw_rate      = max(0.0, (float)($rates['super_cdw_daily_lkr'] ?? $d['super_cdw_daily_lkr']));
    $deposit_pct   = max(0.0, min(100.0, (float)($rates['deposit_rate_pct'] ?? $d['deposit_rate_pct'])));

    if (!has_db_connection() || !swiftdrive_ensure_rates_table()) {
        return false;
    }

    $res = db_execute(
        "INSERT INTO rate_settings (
            id, free_km_per_day, extra_km_rate_lkr, fuel_penalty_per_pct,
            grace_period_mins, late_penalty_per_hour, super_cdw_daily_lkr, deposit_rate_pct
        ) VALUES (1, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            free_km_per_day = VALUES(free_km_per_day),
            extra_km_rate_lkr = VALUES(extra_km_rate_lkr),
            fuel_penalty_per_pct = VALUES(fuel_penalty_per_pct),
            grace_period_mins = VALUES(grace_period_mins),
            late_penalty_per_hour = VALUES(late_penalty_per_hour),
            super_cdw_daily_lkr = VALUES(super_cdw_daily_lkr),
            deposit_rate_pct = VALUES(deposit_rate_pct)",
        "dddiddd",
        [$free_km, $extra_km_rate, $fuel_pct_rate, $grace_mins, $late_hr_rate, $cdw_rate, $deposit_pct]
    );
    if ($res === false) {
        return false;
    }

    $GLOBALS['SWIFTDRIVE_ACTIVE_RATES'] = [
        'free_km_per_day'       => $free_km,
        'extra_km_rate_lkr'     => $extra_km_rate,
        'fuel_penalty_per_pct'  => $fuel_pct_rate,
        'grace_period_mins'     => $grace_mins,
        'late_penalty_per_hour' => $late_hr_rate,
        'super_cdw_daily_lkr'   => $cdw_rate,
        'deposit_rate_pct'      => $deposit_pct,
    ];
    return true;
}

function swiftdrive_load_merged_rates(bool $force_refresh = false): array {
    static $cached = null;
    if ($cached !== null && !$force_refresh) {
        return $cached;
    }

    $rates = swiftdrive_default_rates();
    if (has_db_connection() && swiftdrive_ensure_rates_table()) {
        $row = db_fetch_one("SELECT * FROM rate_settings WHERE id = 1 LIMIT 1");
        if ($row) {
            $rates = [
                'free_km_per_day'       => (float)$row['free_km_per_day'],
                'extra_km_rate_lkr'     => (float)$row['extra_km_rate_lkr'],
                'fuel_penalty_per_pct'  => (float)$row['fuel_penalty_per_pct'],
                'grace_period_mins'     => (int)$row['grace_period_mins'],
                'late_penalty_per_hour' => (float)$row['late_penalty_per_hour'],
                'super_cdw_daily_lkr'   => (float)$row['super_cdw_daily_lkr'],
                'deposit_rate_pct'      => (float)$row['deposit_rate_pct'],
            ];
        } else {
            swiftdrive_save_merged_rates($rates);
        }
    }

    $GLOBALS['SWIFTDRIVE_ACTIVE_RATES'] = $rates;
    foreach (swiftdrive_rates_constants_map() as $key => $constName) {
        if (!defined($constName)) {
            define($constName, $rates[$key]);
        }
    }

    $cached = $rates;
    return $rates;
}

swiftdrive_load_merged_rates();
