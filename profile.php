<?php
/**
 * SwiftDrive Rentals - Account Profile (All Roles)
 * Edit Account Details + Change Password + Safe Role Switcher
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

require_login('login.php');

$user = current_user();
$uid  = (int)($user['id'] ?? ($_SESSION['user_id'] ?? 0));

$profile_alert  = null;
$password_alert = null;
$role_alert     = null;

// Load fresh user record if DB is connected
$db_user = [
    'id'                     => $uid,
    'full_name'              => (string)($user['name'] ?? ''),
    'email'                  => (string)($user['email'] ?? ''),
    'phone'                  => (string)($user['phone'] ?? ''),
    'driving_licence_number' => (string)($user['licence'] ?? ''),
    'role'                   => (string)($user['role'] ?? 'customer'),
];

if ($uid > 0 && function_exists('db_fetch_one') && has_db_connection()) {
    $row = db_fetch_one(
        "SELECT id, full_name, email, phone, driving_licence_number, role FROM users WHERE id = ? LIMIT 1",
        "i",
        [$uid]
    );
    if ($row) {
        $db_user = array_merge($db_user, $row);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $profile_alert = ['ok' => false, 'message' => 'Invalid security token. Please refresh and try again.'];
    } else {
        $action = (string)($_POST['action'] ?? 'update_profile');

        if ($action === 'update_profile') {
            $full_name = trim((string)($_POST['full_name'] ?? ''));
            $phone     = trim((string)($_POST['phone'] ?? ''));
            $licence   = trim((string)($_POST['driving_licence_number'] ?? ''));

            if ($full_name === '') {
                $profile_alert = ['ok' => false, 'message' => 'Full Name is required.'];
            } else {
                $updated = false;
                if (function_exists('db_execute') && has_db_connection()) {
                    db_execute(
                        "UPDATE users SET full_name = ?, phone = ?, driving_licence_number = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                        "sssi",
                        [$full_name, $phone, $licence, $uid]
                    );
                    $updated = true;
                } elseif (isset($pdo) && $pdo instanceof PDO) {
                    $stmt = $pdo->prepare(
                        "UPDATE users SET full_name = :name, phone = :phone, driving_licence_number = :lic, updated_at = CURRENT_TIMESTAMP WHERE id = :id"
                    );
                    $stmt->execute([
                        ':name'  => $full_name,
                        ':phone' => $phone,
                        ':lic'   => $licence,
                        ':id'    => $uid,
                    ]);
                    $updated = true;
                }

                if ($updated) {
                    $db_user['full_name']              = $full_name;
                    $db_user['phone']                  = $phone;
                    $db_user['driving_licence_number'] = $licence;
                    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
                        $_SESSION['user']['name']    = $full_name;
                        $_SESSION['user']['phone']   = $phone;
                        $_SESSION['user']['licence'] = $licence;
                    }
                    $profile_alert = ['ok' => true, 'message' => 'Account details updated successfully.'];
                } else {
                    $profile_alert = ['ok' => false, 'message' => 'Database connection unavailable.'];
                }
            }
        } elseif ($action === 'change_password') {
            $cur = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            $cfm = (string)($_POST['confirm_password'] ?? '');

            if ($uid <= 0) {
                $password_alert = ['ok' => false, 'message' => 'Session expired. Please sign in again.'];
            } elseif ($cur === '' || $new === '' || $cfm === '') {
                $password_alert = ['ok' => false, 'message' => 'Please enter your current password, new password, and confirmation.'];
            } elseif (strlen($new) < 8) {
                $password_alert = ['ok' => false, 'message' => 'New password must be at least 8 characters long.'];
            } elseif ($new !== $cfm) {
                $password_alert = ['ok' => false, 'message' => 'New password and confirmation do not match.'];
            } elseif (hash_equals($cur, $new)) {
                $password_alert = ['ok' => false, 'message' => 'New password must be different from your current password.'];
            } else {
                $hash = null;
                if (function_exists('db_fetch_one') && has_db_connection()) {
                    $u_row = db_fetch_one("SELECT id, password_hash FROM users WHERE id = ? LIMIT 1", "i", [$uid]);
                    $hash = $u_row['password_hash'] ?? null;
                } elseif (isset($pdo) && $pdo instanceof PDO) {
                    $stmt = $pdo->prepare("SELECT id, password_hash FROM users WHERE id = :id LIMIT 1");
                    $stmt->execute([':id' => $uid]);
                    $u_row = $stmt->fetch(PDO::FETCH_ASSOC);
                    $hash = $u_row['password_hash'] ?? null;
                }

                if (!$hash || !password_verify($cur, (string)$hash)) {
                    $password_alert = ['ok' => false, 'message' => 'Current password is incorrect.'];
                } else {
                    $new_hash = password_hash($new, PASSWORD_DEFAULT);
                    $updated = false;
                    if (function_exists('db_execute') && has_db_connection()) {
                        db_execute("UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?", "si", [$new_hash, $uid]);
                        $updated = true;
                    } elseif (isset($pdo) && $pdo instanceof PDO) {
                        $upd = $pdo->prepare("UPDATE users SET password_hash = :hash, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
                        $upd->execute([':hash' => $new_hash, ':id' => $uid]);
                        $updated = true;
                    }

                    if ($updated) {
                        if (session_status() === PHP_SESSION_ACTIVE) {
                            session_regenerate_id(true);
                        }
                        $password_alert = ['ok' => true, 'message' => 'Password updated successfully.'];
                    } else {
                        $password_alert = ['ok' => false, 'message' => 'Database connection unavailable.'];
                    }
                }
            }
        } elseif ($action === 'switch' || $action === 'exit' || $action === 'switch_role') {
            if ($action === 'exit') {
                if (function_exists('exit_role_switch') && exit_role_switch()) {
                    set_flash('success', 'Returned to your original Admin session.');
                    header('Location: ' . role_dashboard_url('admin'));
                    exit;
                }
            } else {
                $target_role = (string)($_POST['target_role'] ?? ($_POST['role'] ?? 'customer'));
                if (function_exists('switch_active_role') && switch_active_role($target_role)) {
                    set_flash('success', 'Switched active panel to ' . strtoupper(str_replace('_', ' ', $target_role)) . '.');
                    header('Location: ' . role_dashboard_url($target_role));
                    exit;
                }
            }
            $role_alert = ['ok' => false, 'message' => 'Role switching is only available for Admin accounts or active switched sessions.'];
        }
    }
}

$role_key = strtolower((string)($db_user['role'] ?? 'customer'));
$dash_map = [
    'admin'         => 'dashboards/admin.php',
    'staff'         => 'dashboards/staff.php',
    'fleet_manager' => 'dashboards/fleet_manage.php',
    'customer'      => 'dashboards/customer.php',
];
$back_url = $dash_map[$role_key] ?? 'dashboards/customer.php';

$is_switched = !empty($_SESSION['original_admin_user']) || !empty($_SESSION['switched_from_admin']);
$can_switch_role = ($role_key === 'admin') || $is_switched;

$page_title = 'Edit Account Details - SwiftDrive Rentals';
require_once __DIR__ . '/includes/header.php';
?>

<main class="main-content py-4">
    <div class="container" style="max-width: 920px;">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-3 border-bottom">
            <div>
                <span class="badge bg-primary-subtle text-primary px-3 py-1 rounded-pill small fw-bold mb-1 text-uppercase">
                    <?= htmlspecialchars(str_replace('_', ' ', $role_key)) ?> ACCOUNT
                </span>
                <h1 class="fw-bold mb-1" style="font-size: 2rem; color: #0f3b57;">Edit Account Details</h1>
                <p class="text-secondary mb-0">Manage your profile information, password, and active role.</p>
            </div>
            <div class="mt-3 mt-md-0">
                <a href="<?= htmlspecialchars($back_url) ?>" class="btn btn-outline-secondary rounded-pill px-4">
                    <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
                </a>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4" id="edit-account-section">
            <h4 class="fw-bold mb-3" style="color: #0f3b57;">Edit Account Details</h4>

            <?php if (is_array($profile_alert) && isset($profile_alert['message'])): ?>
                <div class="alert alert-<?= !empty($profile_alert['ok']) ? 'success' : 'danger' ?> rounded-3 py-2 px-3 small mb-3">
                    <?= htmlspecialchars((string)$profile_alert['message']) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="full_name" class="form-label small fw-semibold text-secondary">Full Name</label>
                        <input type="text" class="form-control rounded-3" id="full_name" name="full_name"
                               value="<?= htmlspecialchars((string)$db_user['full_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="email" class="form-label small fw-semibold text-secondary">Email Address</label>
                        <input type="email" class="form-control rounded-3 bg-light" id="email"
                               value="<?= htmlspecialchars((string)$db_user['email']) ?>" readonly disabled>
                        <div class="form-text">Email cannot be changed directly.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="phone" class="form-label small fw-semibold text-secondary">Phone / WhatsApp</label>
                        <input type="text" class="form-control rounded-3" id="phone" name="phone"
                               value="<?= htmlspecialchars((string)$db_user['phone']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label for="driving_licence_number" class="form-label small fw-semibold text-secondary">Driving Licence Number</label>
                        <input type="text" class="form-control rounded-3" id="driving_licence_number" name="driving_licence_number"
                               value="<?= htmlspecialchars((string)$db_user['driving_licence_number']) ?>">
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-primary rounded-3 px-4 py-2 fw-semibold">Save Changes</button>
                </div>
            </form>

            <hr class="my-4">
            <div id="change-password-section">
                <h4 class="fw-bold mb-1" style="color: #0f3b57;">Change Password</h4>
                <p class="text-secondary small mb-3">Verify your current password first, then set a new password (minimum 8 characters).</p>

                <?php if (is_array($password_alert) && isset($password_alert['message'])): ?>
                    <div class="alert alert-<?= !empty($password_alert['ok']) ? 'success' : 'danger' ?> rounded-3 py-2 px-3 small mb-3">
                        <?= htmlspecialchars((string)$password_alert['message']) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="current_password" class="form-label small fw-semibold text-secondary">Current Password</label>
                            <input type="password" class="form-control rounded-3" id="current_password" name="current_password" required autocomplete="current-password">
                        </div>
                        <div class="col-md-6">
                            <label for="new_password" class="form-label small fw-semibold text-secondary">New Password</label>
                            <input type="password" class="form-control rounded-3" id="new_password" name="new_password" minlength="8" required autocomplete="new-password">
                        </div>
                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label small fw-semibold text-secondary">Confirm New Password</label>
                            <input type="password" class="form-control rounded-3" id="confirm_password" name="confirm_password" minlength="8" required autocomplete="new-password">
                        </div>
                    </div>
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary rounded-3 px-4 py-2 fw-semibold">Update Password</button>
                    </div>
                </form>
            </div>

            <hr class="my-4">
            <div id="switch-role-section">
                <h4 class="fw-bold mb-1" style="color: #0f3b57;">Role Switcher</h4>
                <p class="text-secondary small mb-3">Switch your active dashboard view (available for Admin accounts or active switched sessions).</p>

                <?php if (is_array($role_alert) && isset($role_alert['message'])): ?>
                    <div class="alert alert-<?= !empty($role_alert['ok']) ? 'success' : 'danger' ?> rounded-3 py-2 px-3 small mb-3">
                        <?= htmlspecialchars((string)$role_alert['message']) ?>
                    </div>
                <?php endif; ?>

                <?php if ($can_switch_role): ?>
                    <form method="POST" action="" class="d-flex flex-wrap gap-2 align-items-center">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="switch">
                        <select name="target_role" class="form-select rounded-3 w-auto" aria-label="Target role">
                            <option value="customer" <?= $role_key === 'customer' ? 'selected' : '' ?>>Customer</option>
                            <option value="staff" <?= $role_key === 'staff' ? 'selected' : '' ?>>Staff</option>
                            <option value="fleet_manager" <?= $role_key === 'fleet_manager' ? 'selected' : '' ?>>Fleet Manager</option>
                            <option value="admin" <?= $role_key === 'admin' ? 'selected' : '' ?>>Admin</option>
                        </select>
                        <button type="submit" class="btn btn-outline-primary rounded-3 px-4 py-2 fw-semibold">Switch Active Role</button>
                    </form>

                    <?php if ($is_switched): ?>
                        <form method="POST" action="" class="mt-3">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="exit">
                            <button type="submit" class="btn btn-secondary rounded-3 px-4 py-2 fw-semibold">Return to Admin Session</button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="text-muted small">Your current account role is <strong><?= htmlspecialchars(str_replace('_', ' ', $role_key)) ?></strong>. Role switching is restricted.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
