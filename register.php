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
        $licence = strtoupper(trim((string)($_POST['driving_licence_number'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $confirm_password = (string)($_POST['confirm_password'] ?? '');

        $errors = [];

        // Full Name validation: required, 2-100 chars, letters/spaces/common name punctuation
        if ($full_name === '') {
            $errors[] = 'Full name is required.';
        } elseif (mb_strlen($full_name) < 2 || mb_strlen($full_name) > 100) {
            $errors[] = 'Full name must be between 2 and 100 characters.';
        } elseif (!preg_match('/^[\p{L}\s.\'-]+$/u', $full_name)) {
            $errors[] = 'Full name can only contain letters, spaces, dots, apostrophes, and hyphens.';
        }

        // Email validation: required, valid format, max length
        if ($email === '') {
            $errors[] = 'Email address is required.';
        } elseif (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        // Phone validation: optional, supports 10-digit local (e.g. 0771234567) or international (+94771234567 / 7-15 digits)
        $phone_digits = preg_replace('/\D+/', '', $phone);
        if ($phone !== '') {
            if (!preg_match('/^\+?[0-9\s()-]{7,20}$/', $phone)) {
                $errors[] = 'Phone number contains invalid characters.';
            } elseif (str_starts_with($phone, '0') && strlen($phone_digits) !== 10) {
                $errors[] = 'Local phone numbers starting with 0 must be exactly 10 digits.';
            } elseif (strlen($phone_digits) < 7 || strlen($phone_digits) > 15) {
                $errors[] = 'Phone number must have between 7 and 15 digits (10 digits for local numbers).';
            }
        }

        // Driving licence validation: optional, clean alphanumeric/hyphen/slash format
        if ($licence !== '') {
            if (strlen($licence) < 5 || strlen($licence) > 30 || !preg_match('/^[A-Z0-9\s\/-]+$/', $licence)) {
                $errors[] = 'Driving licence number must be 5 to 30 characters (letters, numbers, hyphens, or slashes).';
            }
        }

        // Password validation: required, min 8 chars, at least 1 letter and 1 number, matches confirmation
        if ($password === '') {
            $errors[] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must include at least one letter and one number.';
        }
        if ($password !== $confirm_password) {
            $errors[] = 'Passwords do not match.';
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

            <form action="register.php" method="POST" novalidate id="registerForm">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-secondary">Full Name *</label>
                    <input type="text" class="form-control" name="full_name" value="<?= htmlspecialchars($full_name) ?>"
                           placeholder="e.g. Ruwan Wickramasinghe" minlength="2" maxlength="100" required>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary">Email Address *</label>
                        <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($email) ?>"
                               placeholder="name@example.com" maxlength="150" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary">Phone / WhatsApp</label>
                        <input type="tel" class="form-control" name="phone" id="phoneInput" value="<?= htmlspecialchars($phone) ?>"
                               placeholder="07X XXX XXXX or +94 7X XXX XXXX" maxlength="20">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-secondary">Driving Licence Number (Sri Lankan or IDP)</label>
                    <input type="text" class="form-control" name="driving_licence_number" value="<?= htmlspecialchars($licence) ?>"
                           placeholder="e.g. WP-B1234567 or International Permit ID" minlength="5" maxlength="30">
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary">Password *</label>
                        <input type="password" class="form-control" name="password" id="passwordInput"
                               placeholder="Min 8 chars, letter &amp; number" minlength="8" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary">Confirm Password *</label>
                        <input type="password" class="form-control" name="confirm_password" id="confirmPasswordInput"
                               placeholder="Re-enter password" minlength="8" required>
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

<script>
(() => {
    const form = document.getElementById('registerForm');
    if (!form) return;

    const fullName = form.querySelector('[name="full_name"]');
    const email = form.querySelector('[name="email"]');
    const phone = form.querySelector('[name="phone"]');
    const licence = form.querySelector('[name="driving_licence_number"]');
    const password = form.querySelector('[name="password"]');
    const confirmPassword = form.querySelector('[name="confirm_password"]');

    function setInvalid(el, msg) {
        el.classList.add('is-invalid');
        let fb = el.parentElement.querySelector('.invalid-feedback');
        if (!fb) {
            fb = document.createElement('div');
            fb.className = 'invalid-feedback';
            el.parentElement.appendChild(fb);
        }
        fb.textContent = msg;
    }

    function clearInvalid(el) {
        el.classList.remove('is-invalid');
        const fb = el.parentElement.querySelector('.invalid-feedback');
        if (fb) fb.remove();
    }

    form.addEventListener('submit', (e) => {
        let valid = true;
        [fullName, email, phone, licence, password, confirmPassword].forEach(clearInvalid);

        const nameVal = fullName.value.trim();
        if (nameVal.length < 2 || nameVal.length > 100) {
            setInvalid(fullName, 'Full name must be 2 to 100 characters.');
            valid = false;
        }

        const emailVal = email.value.trim();
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
            setInvalid(email, 'Please enter a valid email address.');
            valid = false;
        }

        const phoneVal = phone.value.trim();
        const digits = phoneVal.replace(/\D+/g, '');
        if (phoneVal !== '') {
            if (!/^\+?[0-9\s()-]{7,20}$/.test(phoneVal)) {
                setInvalid(phone, 'Phone number contains invalid characters.');
                valid = false;
            } else if (phoneVal.startsWith('0') && digits.length !== 10) {
                setInvalid(phone, 'Local phone numbers starting with 0 must be 10 digits.');
                valid = false;
            } else if (digits.length < 7 || digits.length > 15) {
                setInvalid(phone, 'Phone number must be 7 to 15 digits (10 for local).');
                valid = false;
            }
        }

        const licVal = licence.value.trim();
        if (licVal !== '' && (!/^[A-Za-z0-9\s\/-]{5,30}$/.test(licVal))) {
            setInvalid(licence, 'Licence must be 5 to 30 alphanumeric characters.');
            valid = false;
        }

        const pwVal = password.value;
        if (pwVal.length < 8 || !/[A-Za-z]/.test(pwVal) || !/[0-9]/.test(pwVal)) {
            setInvalid(password, 'Password must be at least 8 characters with a letter and a number.');
            valid = false;
        }

        if (pwVal !== confirmPassword.value) {
            setInvalid(confirmPassword, 'Passwords do not match.');
            valid = false;
        }

        if (!valid) {
            e.preventDefault();
        }
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
