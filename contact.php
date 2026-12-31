<?php
/**
 * SwiftDrive Rentals - Contact & Inquiry Submission
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/inquiry_helper.php';

$page_title = 'Contact Us - SwiftDrive Rentals';
$flash_msg = '';
$flash_type = 'success';

$inquiry_types = [
    'General Inquiry',
    'Multi-Week Quote',
    'AAC / IDP Permit',
    'Airport Meet & Greet',
    'Corporate / Wedding',
];

$form = [
    'full_name'    => '',
    'email'        => '',
    'phone'        => '',
    'inquiry_type' => 'General Inquiry',
    'pickup_date'  => '',
    'return_date'  => '',
    'subject'      => '',
    'message'      => '',
];

$user = current_user();
if ($user) {
    $form['full_name'] = (string)($user['full_name'] ?? '');
    $form['email']     = (string)($user['email'] ?? '');
    $form['phone']     = (string)($user['phone'] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $honeypot = trim((string)($_POST['website_url'] ?? ''));
    $form['full_name']    = trim((string)($_POST['full_name'] ?? $_POST['name'] ?? ''));
    $form['email']        = trim((string)($_POST['email'] ?? ''));
    $form['phone']        = trim((string)($_POST['phone'] ?? $_POST['whatsapp'] ?? ''));
    $form['inquiry_type'] = trim((string)($_POST['inquiry_type'] ?? 'General Inquiry'));
    if (!in_array($form['inquiry_type'], $inquiry_types, true)) {
        $form['inquiry_type'] = 'General Inquiry';
    }
    $form['pickup_date']  = trim((string)($_POST['pickup_date'] ?? ''));
    $form['return_date']  = trim((string)($_POST['return_date'] ?? ''));
    $form['subject']      = trim((string)($_POST['subject'] ?? $form['inquiry_type']));
    $raw_message          = trim((string)($_POST['message'] ?? ''));

    $valid_date = static function (string $d): bool {
        if ($d === '') return true;
        $dt = DateTime::createFromFormat('Y-m-d', $d);
        return $dt !== false && $dt->format('Y-m-d') === $d;
    };

    $phone_digits = preg_replace('/\D+/', '', $form['phone']);
    $date_range_invalid = (
        !$valid_date($form['pickup_date']) ||
        !$valid_date($form['return_date']) ||
        ($form['pickup_date'] !== '' && $form['return_date'] !== '' && $form['return_date'] < $form['pickup_date'])
    );

    $meta_lines = ['[' . $form['inquiry_type'] . ']'];
    if ($form['pickup_date'] !== '' || $form['return_date'] !== '') {
        $meta_lines[] = 'Dates: ' . ($form['pickup_date'] ?: 'TBD') . ' to ' . ($form['return_date'] ?: 'TBD');
    }
    $form['message'] = $raw_message;

    $token = $_POST['csrf_token'] ?? null;
    if ($honeypot !== '') {
        $flash_msg = 'Submission blocked.';
        $flash_type = 'danger';
    } elseif (!verify_csrf_token((string)$token)) {
        $flash_msg = 'Invalid security token. Please refresh and try again.';
        $flash_type = 'danger';
    } elseif ($form['full_name'] === '' || mb_strlen($form['full_name']) < 2) {
        $flash_msg = 'Please enter your full name (at least 2 characters).';
        $flash_type = 'warning';
    } elseif ($form['email'] === '' || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $flash_msg = 'Please enter a valid email address.';
        $flash_type = 'warning';
    } elseif ($form['phone'] !== '' && (strlen($phone_digits) < 7 || strlen($phone_digits) > 15)) {
        $flash_msg = 'Please enter a valid phone or WhatsApp number (7 to 15 digits).';
        $flash_type = 'warning';
    } elseif ($date_range_invalid) {
        $flash_msg = 'Please enter valid dates, and make sure the return date is on or after the pickup date.';
        $flash_type = 'warning';
    } elseif (mb_strlen($form['message']) < 10) {
        $flash_msg = 'Please provide a message with at least 10 characters.';
        $flash_type = 'warning';
    } else {
        $payload = $form;
        $payload['subject'] = '[' . $form['inquiry_type'] . '] ' . ($form['subject'] !== '' ? $form['subject'] : 'Inquiry');
        if ($form['pickup_date'] !== '' || $form['return_date'] !== '') {
            $payload['message'] = implode(' | ', $meta_lines) . "\n\n" . $form['message'];
        }
        $saved = swiftdrive_insert_inquiry($payload);
        if ($saved['ok']) {
            $flash_msg = 'Thank you! Your inquiry (#' . (int)$saved['id'] . ') has been sent to our Admin and Staff teams.';
            $flash_type = 'success';
            $form['subject'] = '';
            $form['pickup_date'] = '';
            $form['return_date'] = '';
            $form['message'] = '';
        } else {
            $flash_msg = 'Could not submit inquiry: ' . ($saved['error'] ?? 'Database error.');
            $flash_type = 'danger';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<main class="main-content py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
                    <h2 class="h4 fw-bold mb-3" style="color: #0f3b57;">Branch Locations &amp; Contacts</h2>
                    <div class="mb-3">
                        <div class="fw-bold">Negombo City Depot (Main)</div>
                        <div class="small text-secondary" id="depotAddress">No. 48 Porutota Road, Negombo 11500, Sri Lanka</div>
                        <div class="d-flex align-items-center gap-2 flex-wrap mt-1">
                            <span class="badge bg-light text-dark border">Open 7:00 AM - 9:00 PM Daily</span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="copyAddressBtn">
                                <i class="bi bi-clipboard me-1"></i>Copy Address
                            </button>
                            <a href="https://maps.google.com/?q=Porutota+Road,+Negombo+11500,+Sri+Lanka" target="_blank" rel="noopener" class="btn btn-link btn-sm p-0 text-decoration-none">
                                Maps <i class="bi bi-box-arrow-up-right"></i>
                            </a>
                        </div>
                    </div>
                    <div class="mb-3">
                        <div class="fw-bold">Bandaranaike Int'l Airport (BIA)</div>
                        <div class="small text-secondary">Arrivals Terminal Meet-and-Greet &amp; VIP Parking</div>
                        <span class="badge bg-success-subtle text-success border mt-1">24/7 Flight Tracked Service</span>
                    </div>
                    <div class="mb-3">
                        <div class="fw-bold">Instant WhatsApp Support</div>
                        <a href="https://wa.me/94719876543" target="_blank" rel="noopener" class="small text-decoration-none fw-semibold">
                            <i class="bi bi-whatsapp text-success me-1"></i>+94 71 987 6543
                        </a>
                    </div>
                    <div class="mb-3">
                        <div class="fw-bold">Direct Phone Lines</div>
                        <div class="small text-secondary">
                            <a href="tel:+94771234567" class="text-decoration-none text-secondary">+94 77 123 4567</a> (Hotline) &bull;
                            <a href="tel:+94312239988" class="text-decoration-none text-secondary">+94 31 223 9988</a>
                        </div>
                    </div>
                    <div class="pt-3 border-top mt-auto">
                        <div class="small fw-semibold text-dark">24/7 Breakdown &amp; Emergency</div>
                        <div class="small text-secondary">Active renters: call Hotline &bull; Traffic police: <strong>119</strong></div>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                    <h2 class="h4 fw-bold mb-1" style="color: #0f3b57;">Send Us an Inquiry</h2>
                    <p class="text-secondary small mb-4">Have special itinerary requests, multi-week quotes, or AAC driving permit questions? Let us know below.</p>

                    <?php if ($flash_msg !== ''): ?>
                        <div class="alert alert-<?= htmlspecialchars($flash_type) ?> rounded-4 mb-4">
                            <?= htmlspecialchars($flash_msg) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="contact.php" class="row g-3">
                        <?= csrf_field() ?>
                        <input type="text" name="website_url" class="d-none" tabindex="-1" autocomplete="off">

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Your Name *</label>
                            <input type="text" name="full_name" class="form-control" required minlength="2" maxlength="120"
                                   placeholder="John Doe" value="<?= htmlspecialchars($form['full_name']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address *</label>
                            <input type="email" name="email" class="form-control" required
                                   placeholder="john@example.com" value="<?= htmlspecialchars($form['email']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Phone / WhatsApp</label>
                            <input type="text" name="phone" class="form-control"
                                   placeholder="+94 77 000 0000" value="<?= htmlspecialchars($form['phone']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Inquiry Type</label>
                            <select name="inquiry_type" class="form-select">
                                <?php foreach ($inquiry_types as $type): ?>
                                    <option value="<?= htmlspecialchars($type) ?>" <?= $form['inquiry_type'] === $type ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($type) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Pickup Date (Optional)</label>
                            <input type="date" name="pickup_date" id="pickupDate" class="form-control"
                                   value="<?= htmlspecialchars($form['pickup_date']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Return Date (Optional)</label>
                            <input type="date" name="return_date" id="returnDate" class="form-control"
                                   value="<?= htmlspecialchars($form['return_date']) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Subject</label>
                            <input type="text" name="subject" class="form-control"
                                   placeholder="e.g. Booking KDH Van for 10 days" value="<?= htmlspecialchars($form['subject']) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Message / Questions *</label>
                            <textarea name="message" rows="4" class="form-control" required minlength="10" maxlength="2000"
                                      placeholder="Tell us your travel dates, vehicle preference, or airport flight details..."><?= htmlspecialchars($form['message']) ?></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary rounded-pill px-4 py-2 fw-semibold">
                                <i class="bi bi-send me-1"></i> Submit Inquiry
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
(function () {
    const btn = document.getElementById('copyAddressBtn');
    const addr = document.getElementById('depotAddress');
    if (btn && addr && navigator.clipboard) {
        btn.addEventListener('click', function () {
            navigator.clipboard.writeText(addr.textContent.trim()).then(() => {
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied';
                setTimeout(() => { btn.innerHTML = orig; }, 1800);
            });
        });
    }

    const pickup = document.getElementById('pickupDate');
    const ret = document.getElementById('returnDate');
    if (pickup && ret) {
        const syncDates = () => {
            if (pickup.value) {
                ret.min = pickup.value;
                if (ret.value && ret.value < pickup.value) {
                    ret.value = pickup.value;
                }
            } else {
                ret.removeAttribute('min');
            }
        };
        pickup.addEventListener('change', syncDates);
        syncDates();
    }
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
