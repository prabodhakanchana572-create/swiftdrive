<?php
/**
 * SwiftDrive Rentals - User Registration
 * Negombo, Sri Lanka
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    header("Location: dashboards/customer.php");
    exit;
}

$page_title = 'Create an Account - SwiftDrive Rentals';
$full_name = '';
$email = '';
$phone = '';
$licence = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token. Please refresh the page and try again.');
    } else {
        $full_name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $licence = trim((string)($_POST['driving_licence_number'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm_password = (string)($_POST['confirm_password'] ?? '');

        $errors = [];
        if ($full_name === '' || $email === '' || $password === '') {
            $errors[] = 'Please fill in all required fields.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($password !== $confirm_password) {
            $errors[] = 'Passwords do not match.';
        }
        if (strlen($password) < 6) {
            $errors[] = 'Password must be at least 6 characters.';
        }

        if (empty($errors)) {
            if (!has_db_connection()) {
                $errors[] = 'Database connection is unavailable. Please start MySQL in XAMPP and try again.';
            } else {
                $existing = db_fetch_one("SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1", "s", [$email]);
                if ($existing) {
                    $errors[] = 'An account with this email address already exists.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $exec_res = db_execute(
                        "INSERT INTO users (full_name, email, password_hash, phone, role, driving_licence_number) VALUES (?, ?, ?, ?, 'customer', ?)",
                        "sssss",
                        [$full_name, $email, $hash, $phone, $licence]
                    );

                    $new_id = 0;
                    if (is_int($exec_res) && $exec_res > 0) {
                        $new_id = $exec_res;
                    } else {
                        $created = db_fetch_one("SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1", "s", [$email]);
                        $new_id = (int)($created['id'] ?? 0);
                    }

                    if ($new_id > 0) {
                        login_user([
                            'id' => $new_id,
                            'full_name' => $full_name,
                            'email' => $email,
                            'role' => 'customer',
                            'driving_licence_number' => $licence,
                            'phone' => $phone
                        ]);
                        set_flash('success', 'Account created successfully! Welcome to SwiftDrive Rentals.');
                        header("Location: dashboards/customer.php");
                        exit;
                    } else {
                        $errors[] = 'Could not create your account right now. Please try again.';
                    }
                }
            }
        }

        if (!empty($errors)) {
            set_flash('error', implode(' ', $errors));
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<main class="main-content py-5">
    <div class="container" style="max-width: 560px;">
        <div class="card border-0 shadow-sm rounded-4 p-4 p-md-5 bg-white">
            <div class="text-center mb-4">
                <h2 class="fw-bold mb-1" style="color: #0f3b57;">Register with SwiftDrive</h2>
                <p class="text-secondary small">Rent your car faster, earn loyalty discounts, and track reservations.</p>
            </div>

            <form action="register.php" method="POST">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-secondary">Full Name *</label>
                    <input type="text" class="form-control" name="full_name" value="<?= htmlspecialchars($full_name) ?>" placeholder="e.g. Ruwan Wickramasinghe" required>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary">Email Address *</label>
                        <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($email) ?>" placeholder="name@example.com" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary">Phone / WhatsApp</label>
                        <input type="text" class="form-control" name="phone" value="<?= htmlspecialchars($phone) ?>" placeholder="+94 77 000 0000">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-secondary">Driving Licence Number (Sri Lankan or IDP)</label>
                    <input type="text" class="form-control" name="driving_licence_number" value="<?= htmlspecialchars($licence) ?>" placeholder="e.g. WP-B1234567 or International Permit ID">
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary">Password *</label>
                        <input type="password" class="form-control" name="password" placeholder="At least 6 characters" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary">Confirm Password *</label>
                        <input type="password" class="form-control" name="confirm_password" placeholder="Re-enter password" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-bold mb-3">
                    Create Account <i class="bi bi-arrow-right ms-1"></i>
                </button>

                <div class="text-center small text-secondary">
                    Already registered? <a href="login.php" class="text-primary fw-bold text-decoration-none">Sign In</a>
                </div>
            </form>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
