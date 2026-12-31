<?php
/**
 * SwiftDrive Rentals - authentication, sessions, roles, CSRF, and redirect helpers.
 * Session assumptions: PHP 8.2+, MySQLi session-backed auth, same-origin redirects only.
 */

if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Add cache suppression to authenticated and mutation pages. */
function swiftdrive_set_no_store_headers(): void {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, private, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

function swiftdrive_app_base_url(): string {
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (preg_match('#^(.*?)/(?:dashboards|api|includes)/#', $script, $m)) {
        $base = $m[1];
    } else {
        $dir = dirname($script);
        $base = ($dir === '/' || $dir === '\\' || $dir === '.') ? '' : rtrim($dir, '/');
    }

    if ($base === '' && !empty($_SERVER['DOCUMENT_ROOT'])) {
        $doc = rtrim(str_replace('\\', '/', (string)$_SERVER['DOCUMENT_ROOT']), '/');
        if (is_dir($doc . '/swiftdrive')) {
            return '/swiftdrive';
        }
    }
    return $base;
}

function app_base_url(): string {
    $base = swiftdrive_app_base_url();
    return ($base === '' ? '/' : rtrim($base, '/') . '/');
}

function role_dashboard_url(string $role): string {
    $base = swiftdrive_app_base_url();
    $prefix = ($base === '' ? '' : $base);
    return match (strtolower(trim($role))) {
        'admin'         => $prefix . '/dashboards/admin.php',
        'fleet_manager' => $prefix . '/dashboards/fleet_manage.php',
        'staff'         => $prefix . '/dashboards/staff.php',
        default         => $prefix . '/dashboards/customer.php',
    };
}

function swiftdrive_resolve_redirect_url(string $target): string {
    $target = trim($target);
    if ($target === '') {
        return '/';
    }

    // Only same-origin application paths are accepted. Absolute or network-path targets are never redirects.
    if (preg_match('#^(?:[a-z][a-z0-9+.-]*:)|^//#i', $target)) {
        return '/';
    }

    $base = rtrim(swiftdrive_app_base_url(), '/');
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $in_dashboards = (bool)preg_match('#/dashboards/[^/]+$#', $script);
    $in_api = (bool)preg_match('#/api/[^/]+$#', $script);

    $clean = ltrim($target, './');
    if (str_starts_with($target, '../')) {
        $rel = ltrim(substr($target, 3), '/');
        return ($base === '' ? '' : $base) . '/' . $rel;
    }
    if ($in_dashboards || $in_api) {
        if (in_array($clean, ['staff.php', 'admin.php', 'customer.php', 'fleet_manage.php'], true)) {
            return ($base === '' ? '' : $base) . '/dashboards/' . $clean;
        }
        return ($base === '' ? '' : $base) . '/' . $clean;
    }
    return ($base === '' ? '' : $base) . '/' . $clean;
}

function swiftdrive_send_redirect(string $url): void {
    $current = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $target_path = parse_url($url, PHP_URL_PATH) ?: $url;
    if ($current !== '' && $current === $target_path) {
        // Prevent self-redirect loops (ERR_TOO_MANY_REDIRECTS)
        return;
    }
    if (!headers_sent()) {
        header('Location: ' . $url);
        exit;
    }
    $safe = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo '<script>window.location.replace(' . json_encode($url) . ');</script>';
    echo '<noscript><meta http-equiv="refresh" content="0;url=' . $safe . '"></noscript>';
    exit;
}

function login_user(array $user): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!headers_sent()) {
        @session_regenerate_id(true);
    }
    $role = strtolower(trim((string)($user['role'] ?? 'customer')));
    $full_name = trim((string)($user['full_name'] ?? ($user['name'] ?? ($user['username'] ?? ''))));
    $username = trim((string)($user['username'] ?? ''));
    $_SESSION['user'] = [
        'id' => (int)($user['id'] ?? 0),
        'full_name' => $full_name,
        'username' => $username,
        'email' => (string)($user['email'] ?? ''),
        'phone' => (string)($user['phone'] ?? ''),
        'role' => $role,
        'driving_licence_number' => (string)($user['driving_licence_number'] ?? ''),
    ];
    $_SESSION['original_role'] = $role;
    $_SESSION['role'] = $role;
    $_SESSION['user_role'] = $role;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function logout_user(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION = [];
    unset($_SESSION['csrf_token']);
    if (ini_get('session.use_cookies') && !headers_sent()) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    @session_destroy();
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool {
    return !empty($_SESSION['user']) && is_array($_SESSION['user']);
}

function require_login(string $redirect_to = 'login.php'): void {
    if (!is_logged_in()) {
        swiftdrive_send_redirect(swiftdrive_resolve_redirect_url($redirect_to));
    }
}

function current_user_role(): string {
    $u = current_user();
    $role = $u['role'] ?? ($_SESSION['user_role'] ?? ($_SESSION['role'] ?? ''));
    return strtolower(trim((string)$role));
}

function has_role($roles): bool {
    if (!is_logged_in()) {
        return false;
    }
    $role = current_user_role();
    if (is_string($roles)) {
        $roles = [$roles];
    }
    $allowed = array_map(fn($r) => strtolower(trim((string)$r)), (array)$roles);
    return in_array($role, $allowed, true);
}

function switch_active_role(string $target_role): bool {
    if (!is_logged_in()) {
        return false;
    }
    $orig = strtolower((string)($_SESSION['original_role'] ?? current_user_role()));
    $target = strtolower(trim($target_role));
    $allowed_targets = ['admin', 'staff', 'fleet_manager', 'customer'];
    if (!in_array($target, $allowed_targets, true)) {
        return false;
    }
    if ($orig !== 'admin' && empty($_SESSION['role_switched'])) {
        return false;
    }
    $_SESSION['user']['role'] = $target;
    $_SESSION['role'] = $target;
    $_SESSION['user_role'] = $target;
    $_SESSION['role_switched'] = ($target !== $orig);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return true;
}

function exit_role_switch(): bool {
    if (!is_logged_in() || empty($_SESSION['original_role'])) {
        return false;
    }
    $orig = strtolower((string)$_SESSION['original_role']);
    $_SESSION['user']['role'] = $orig;
    $_SESSION['role'] = $orig;
    $_SESSION['user_role'] = $orig;
    $_SESSION['role_switched'] = false;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return true;
}

function require_role($roles, string $redirect_to = '../login.php'): void {
    if (!is_logged_in()) {
        swiftdrive_send_redirect(swiftdrive_resolve_redirect_url($redirect_to));
    }
    if (!has_role($roles)) {
        $role = current_user_role();
        $fallback = role_dashboard_url($role);
        $current = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $fallback_path = parse_url($fallback, PHP_URL_PATH) ?: $fallback;

        if ($current === $fallback_path) {
            // Already on the user's own dashboard; render a safe 403 notice instead of looping
            if (!headers_sent()) {
                http_response_code(403);
            }
            if (function_exists('set_flash')) {
                set_flash('error', 'Access denied: You do not have permission to view that page.');
            }
            return;
        }

        if (function_exists('set_flash')) {
            set_flash('error', 'Access denied: You do not have permission to view that page.');
        }
        swiftdrive_send_redirect($fallback);
    }
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf_token(?string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals((string)$_SESSION['csrf_token'], (string)$token);
}

function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}
