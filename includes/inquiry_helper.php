<?php
/**
 * SwiftDrive Rentals - Inquiries Storage & Query Helper
 * Auto-creates/normalizes the inquiries table and supports both
 * full_name/name, phone, status/is_read, and created_at schemas.
 */

if (!function_exists('swiftdrive_ensure_inquiries_table')) {
    function swiftdrive_ensure_inquiries_table(): bool {
        if (!function_exists('has_db_connection') || !has_db_connection()) {
            return false;
        }
        $conn = db_get_conn();
        if (!$conn) {
            return false;
        }

        $sql = "CREATE TABLE IF NOT EXISTS inquiries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(120) NOT NULL DEFAULT '',
            email VARCHAR(160) NOT NULL DEFAULT '',
            phone VARCHAR(60) NOT NULL DEFAULT '',
            subject VARCHAR(200) NOT NULL DEFAULT 'General Inquiry',
            message TEXT NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'new',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $ok = $conn->query($sql);
        if (!$ok) {
            return false;
        }

        // Ensure columns exist if an older/custom inquiries table was already present
        $cols = [];
        $res = $conn->query("SHOW COLUMNS FROM inquiries");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $cols[strtolower((string)$r['Field'])] = true;
            }
            $res->free();
        }

        if (!isset($cols['full_name']) && !isset($cols['name'])) {
            @$conn->query("ALTER TABLE inquiries ADD COLUMN full_name VARCHAR(120) NOT NULL DEFAULT ''");
        }
        if (!isset($cols['phone'])) {
            @$conn->query("ALTER TABLE inquiries ADD COLUMN phone VARCHAR(60) NOT NULL DEFAULT ''");
        }
        if (!isset($cols['subject'])) {
            @$conn->query("ALTER TABLE inquiries ADD COLUMN subject VARCHAR(200) NOT NULL DEFAULT 'General Inquiry'");
        }
        if (!isset($cols['status'])) {
            @$conn->query("ALTER TABLE inquiries ADD COLUMN status VARCHAR(32) NOT NULL DEFAULT 'new'");
        }
        if (!isset($cols['created_at'])) {
            @$conn->query("ALTER TABLE inquiries ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }

        return true;
    }
}

if (!function_exists('swiftdrive_insert_inquiry')) {
    function swiftdrive_insert_inquiry(array $data): array {
        if (!swiftdrive_ensure_inquiries_table()) {
            return ['ok' => false, 'error' => 'Database connection unavailable.'];
        }
        $conn = db_get_conn();
        if (!$conn) {
            return ['ok' => false, 'error' => 'Database connection unavailable.'];
        }

        $cols = [];
        $res = $conn->query("SHOW COLUMNS FROM inquiries");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $cols[strtolower((string)$r['Field'])] = true;
            }
            $res->free();
        }

        $name = trim((string)($data['full_name'] ?? $data['name'] ?? ''));
        $email = trim((string)($data['email'] ?? ''));
        $phone = trim((string)($data['phone'] ?? ''));
        $subject = trim((string)($data['subject'] ?? 'General Inquiry'));
        if ($subject === '') {
            $subject = 'General Inquiry';
        }
        $message = trim((string)($data['message'] ?? ''));

        $fields = [];
        $placeholders = [];
        $types = '';
        $params = [];

        if (isset($cols['full_name'])) {
            $fields[] = 'full_name';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = $name;
        }
        if (isset($cols['name'])) {
            $fields[] = 'name';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = $name;
        }
        if (isset($cols['email'])) {
            $fields[] = 'email';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = $email;
        }
        if (isset($cols['phone'])) {
            $fields[] = 'phone';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = $phone;
        }
        if (isset($cols['subject'])) {
            $fields[] = 'subject';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = $subject;
        }
        if (isset($cols['message'])) {
            $fields[] = 'message';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = $message;
        }
        if (isset($cols['status'])) {
            $fields[] = 'status';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = 'new';
        }

        if (empty($fields)) {
            return ['ok' => false, 'error' => 'Inquiries table schema is invalid.'];
        }

        $sql = "INSERT INTO inquiries (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $res_id = db_execute($sql, $types, $params);
        if ($res_id === false) {
            return ['ok' => false, 'error' => db_last_error() ?: 'Failed to save inquiry.'];
        }

        return ['ok' => true, 'id' => (int)$res_id];
    }
}

if (!function_exists('swiftdrive_fetch_inquiries')) {
    function swiftdrive_fetch_inquiries(int $limit = 10): array {
        if (!swiftdrive_ensure_inquiries_table()) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $rows = db_fetch_all("SELECT * FROM inquiries ORDER BY id DESC LIMIT " . $limit) ?: [];
        foreach ($rows as &$r) {
            if (!isset($r['full_name']) || $r['full_name'] === '') {
                $r['full_name'] = (string)($r['name'] ?? 'Customer');
            }
            if (!isset($r['status']) || $r['status'] === '') {
                $r['status'] = (!empty($r['is_read'])) ? 'read' : 'new';
            }
            if (!isset($r['subject']) || $r['subject'] === '') {
                $r['subject'] = 'General Inquiry';
            }
            if (!isset($r['phone'])) {
                $r['phone'] = '';
            }
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('swiftdrive_count_new_inquiries')) {
    function swiftdrive_count_new_inquiries(): int {
        if (!swiftdrive_ensure_inquiries_table()) {
            return 0;
        }
        $conn = db_get_conn();
        $has_status = false;
        if ($conn) {
            $res = $conn->query("SHOW COLUMNS FROM inquiries LIKE 'status'");
            if ($res && $res->num_rows > 0) {
                $has_status = true;
            }
            if ($res) $res->free();
        }
        if ($has_status) {
            $row = db_fetch_one("SELECT COUNT(*) AS cnt FROM inquiries WHERE status = 'new' OR status = '' OR status IS NULL");
            return (int)($row['cnt'] ?? 0);
        }
        $row = db_fetch_one("SELECT COUNT(*) AS cnt FROM inquiries WHERE COALESCE(is_read, 0) = 0");
        return (int)($row['cnt'] ?? 0);
    }
}

if (!function_exists('swiftdrive_mark_inquiry_read')) {
    function swiftdrive_mark_inquiry_read(int $id): bool {
        if ($id <= 0 || !swiftdrive_ensure_inquiries_table()) {
            return false;
        }
        $conn = db_get_conn();
        $has_status = false;
        if ($conn) {
            $res = $conn->query("SHOW COLUMNS FROM inquiries LIKE 'status'");
            if ($res && $res->num_rows > 0) {
                $has_status = true;
            }
            if ($res) $res->free();
        }
        if ($has_status) {
            return db_execute("UPDATE inquiries SET status = 'read' WHERE id = ?", "i", [$id]) !== false;
        }
        return db_execute("UPDATE inquiries SET is_read = 1 WHERE id = ?", "i", [$id]) !== false;
    }
}
