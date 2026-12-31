<?php
/**
 * SwiftDrive Rentals - User Sign In
 * Negombo, Sri Lanka
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    $role = current_user_role();
    header("Location: " . role_dashboard_url($role));
    exit;
}

$page_title = 'Sign In - SwiftDrive Rentals';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token. Please refresh the page and try again.');
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            set_flash('error', 'Please enter both your email address and password.');
        } else {
            $authenticated_user = null;

            if (has_db_connection()) {
                $user_row = db_fetch_one("SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1", "s", [$email]);
                $hash = (string)($user_row['password_hash'] ?? '');
                if ($user_row && $hash !== '' && password_verify($password, $hash)) {
                    $authenticated_user = $user_row;
                }
            } else {
                set_flash('error', 'Database connection is unavailable. Please start MySQL in XAMPP and try again.');
            }

            if ($authenticated_user) {
                login_user($authenticated_user);
                $role = current_user_role();
                set_flash('success', 'Welcome back, ' . (string)($authenticated_user['full_name'] ?? 'User') . '!');
                header("Location: " . role_dashboard_url($role));
                exit;
            } elseif (has_db_connection()) {
                set_flash('error', 'Invalid email or password. Please verify your credentials and try again.');
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<main class="main-content py-5">
    <div class="container" style="max-width: 480px;">
        <div class="card border-0 shadow-sm rounded-4 p-4 p-md-5 bg-white">
            <div class="text-center mb-4">
                <div class="brand-badge mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 19L9 5"/><path d="M20 19L15 5"/>
                        <line x1="12" y1="5" x2="12" y2="9"/><line x1="12" y1="13" x2="12" y2="15"/><line x1="12" y1="19" x2="12" y2="21"/>
                    </svg>
                </div>
                <h2 class="fw-bold mb-1" style="color: #0f3b57;">Sign In to SwiftDrive</h2>
                <p class="text-secondary small">Access your bookings, vehicle reservations, and account profile.</p>
            </div>

            <form action="login.php" method="POST" autocomplete="off">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="login_email" class="form-label small fw-bold text-secondary">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted border-end-0"><i class="bi bi-envelope"></i></span>
                        <input type="email" class="form-control border-start-0" id="login_email" name="email" placeholder="name@example.com" value="<?= htmlspecialchars($email) ?>" required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="login_password" class="form-label small fw-bold text-secondary mb-0">Password</label>
                        <a href="contact.php?subject=Password+Reset" class="small text-muted text-decoration-none">Forgot password?</a>
                    </div>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted border-end-0"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control border-start-0" id="login_password" name="password" placeholder="Enter your password" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2.5 rounded-3 fw-bold mb-3 shadow-sm">
                    <span>Sign In</span>
                    <i class="bi bi-arrow-right ms-1"></i>
                </button>

                <div class="text-center small text-secondary">
                    Don't have an account yet? <a href="register.php" class="text-primary fw-bold text-decoration-none">Create Account</a>
                </div>
            </form>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
