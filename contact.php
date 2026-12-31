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

$form = [
    'full_name' => '',
    'email'     => '',
    'phone'     => '',
    'subject'   => '',
    'message'   => '',
];

$user = current_user();
if ($user) {
    $form['full_name'] = (string)($user['full_name'] ?? '');
    $form['email']     = (string)($user['email'] ?? '');
    $form['phone']     = (string)($user['phone'] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['full_name'] = trim((string)($_POST['full_name'] ?? $_POST['name'] ?? ''));
    $form['email']     = trim((string)($_POST['email'] ?? ''));
    $form['phone']     = trim((string)($_POST['phone'] ?? $_POST['whatsapp'] ?? ''));
    $form['subject']   = trim((string)($_POST['subject'] ?? 'General Inquiry'));
    $form['message']   = trim((string)($_POST['message'] ?? ''));

    $token = $_POST['csrf_token'] ?? null;
    if ($token !== null && !verify_csrf_token($token)) {
        $flash_msg = 'Invalid security token. Please refresh and try again.';
        $flash_type = 'danger';
    } elseif ($form['full_name'] === '' || $form['email'] === '' || $form['message'] === '') {
        $flash_msg = 'Please fill in your name, email address, and message.';
        $flash_type = 'warning';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $flash_msg = 'Please enter a valid email address.';
        $flash_type = 'warning';
    } else {
        $saved = swiftdrive_insert_inquiry($form);
        if ($saved['ok']) {
            $flash_msg = 'Thank you! Your inquiry (#' . (int)$saved['id'] . ') has been sent to our Admin and Staff teams.';
            $flash_type = 'success';
            $form['subject'] = '';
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
                        <div class="small text-secondary">No. 48 Porutota Road, Negombo 11500, Sri Lanka</div>
                        <span class="badge bg-light text-dark border mt-1">Open 7:00 AM - 9:00 PM Daily</span>
                    </div>
                    <div class="mb-3">
                        <div class="fw-bold">Bandaranaike Int'l Airport (BIA)</div>
                        <div class="small text-secondary">Arrivals Terminal Meet-and-Greet &amp; VIP Parking</div>
                        <span class="badge bg-success-subtle text-success border mt-1">24/7 Flight Tracked Service</span>
                    </div>
                    <div class="mb-3">
                        <div class="fw-bold">Instant WhatsApp Support</div>
                        <div class="small text-secondary">+94 71 987 6543</div>
                    </div>
                    <div>
                        <div class="fw-bold">Direct Phone Lines</div>
                        <div class="small text-secondary">+94 77 123 4567 (Hotline) &bull; +94 31 223 9988</div>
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
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Your Name *</label>
                            <input type="text" name="full_name" class="form-control" required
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
                            <label class="form-label small fw-semibold">Subject</label>
                            <input type="text" name="subject" class="form-control"
                                   placeholder="e.g. Booking KDH Van for 10 days" value="<?= htmlspecialchars($form['subject']) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Message / Questions *</label>
                            <textarea name="message" rows="4" class="form-control" required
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
