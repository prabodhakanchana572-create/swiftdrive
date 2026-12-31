<?php
/**
 * SwiftDrive Rentals - Global Site Header
 * Negombo, Sri Lanka
 */

if (function_exists('swiftdrive_set_no_store_headers')) {
    swiftdrive_set_no_store_headers();
}

if (!isset($page_title)) {
    $page_title = 'SwiftDrive Rentals - Car Rentals in Negombo, Sri Lanka';
}

$is_checkout = !empty($is_checkout_page);
$is_dashboard_page = !empty($is_dashboard_page) || (strpos($_SERVER['PHP_SELF'] ?? '', '/dashboards/') !== false);
$current_page = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$app_root = function_exists('app_base_url') ? app_base_url() : '/';

$css_path = __DIR__ . '/../assets/css/custom.css';
$css_ver = file_exists($css_path) ? (string)filemtime($css_path) : '1';

$flash = function_exists('get_flash') ? get_flash() : null;
$success_msg = null;
$error_msg = null;
if (is_array($flash)) {
    $flash_type = strtolower(trim((string)($flash['type'] ?? '')));
    $raw_msg = $flash['message'] ?? '';
    if (is_array($raw_msg)) {
        $flat = [];
        array_walk_recursive($raw_msg, function ($item) use (&$flat) {
            if (is_scalar($item) || $item === null) {
                $flat[] = (string)$item;
            }
        });
        $raw_msg = implode(' ', $flat);
    }
    $msg_str = (string)$raw_msg;
    if ($msg_str !== '') {
        if ($flash_type === 'error' || $flash_type === 'danger') {
            $error_msg = $msg_str;
        } else {
            $success_msg = $msg_str;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="view-transition" content="same-origin">
    <title><?= htmlspecialchars((string)$page_title, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="Premium self-drive car rentals in Negombo and BIA Airport, Sri Lanka. Compact hybrids, SUVs, 10-seater passenger vans, luxury saloons and EVs.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>assets/css/custom.css?v=<?= htmlspecialchars((string)$css_ver, ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="<?= trim(($is_checkout ? 'checkout-layout ' : '') . ($is_dashboard_page ? 'dashboard-page' : '')) ?>">

<?php if ($is_checkout): ?>
    <header class="checkout-navbar sticky-top border-bottom py-4 bg-white shadow-sm">
        <div class="container d-flex align-items-center justify-content-between">
            <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>fleet.php" class="navbar-brand d-flex align-items-center text-decoration-none">
                <div class="brand-badge me-2 d-flex align-items-center justify-content-center">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 19L9 5"/><path d="M20 19L15 5"/>
                        <line x1="12" y1="5" x2="12" y2="9"/><line x1="12" y1="13" x2="12" y2="15"/><line x1="12" y1="19" x2="12" y2="21"/>
                    </svg>
                </div>
                <div class="brand-text-block">
                    <span class="brand-title">SwiftDrive</span>
                    <span class="brand-sub">RENTALS</span>
                </div>
            </a>
            <div class="secure-checkout-badge d-flex align-items-center text-muted">
                <i class="bi bi-shield-check text-primary fs-5 me-2"></i>
                <span class="fw-semibold text-dark">Secure checkout</span>
            </div>
        </div>
    </header>
<?php else: ?>
    <nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top shadow-sm py-3">
        <div class="container-fluid px-lg-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>index.php" class="navbar-brand d-flex align-items-center text-decoration-none m-0 flex-shrink-0">
                <div class="brand-badge me-2 d-flex align-items-center justify-content-center">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 19L9 5"/><path d="M20 19L15 5"/>
                        <line x1="12" y1="5" x2="12" y2="9"/><line x1="12" y1="13" x2="12" y2="15"/><line x1="12" y1="19" x2="12" y2="21"/>
                    </svg>
                </div>
                <div class="brand-text-block text-start">
                    <span class="brand-title">SwiftDrive Rentals</span>
                    <span class="brand-sub">NEGOMBO &bull; SRI LANKA</span>
                </div>
            </a>

            <div class="d-flex align-items-center gap-1 mx-auto my-1 my-lg-0 header-center-nav">
                <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>index.php" class="nav-link-custom px-3 py-1 text-decoration-none <?= ($current_page === 'index.php') ? 'active' : '' ?>">Home</a>
                <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>fleet.php" class="nav-link-custom px-3 py-1 text-decoration-none <?= ($current_page === 'fleet.php') ? 'active' : '' ?>">Fleet</a>
                <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>terms.php" class="nav-link-custom px-3 py-1 text-decoration-none <?= ($current_page === 'terms.php') ? 'active' : '' ?>">Pickup &amp; returns</a>
                <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>guides.php" class="nav-link-custom px-3 py-1 text-decoration-none d-none d-xl-inline <?= ($current_page === 'guides.php') ? 'active' : '' ?>">Travel Guides</a>
                <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>contact.php" class="nav-link-custom px-3 py-1 text-decoration-none d-none d-xl-inline <?= ($current_page === 'contact.php') ? 'active' : '' ?>">Contact</a>
            </div>

            <div class="d-flex align-items-center gap-3 ms-lg-auto flex-shrink-0">
                <div class="header-location-badge d-flex align-items-center text-secondary small fw-semibold">
                    <i class="bi bi-geo-alt-fill text-danger me-1"></i>
                    <span>Negombo, Sri Lanka</span>
                </div>

                <?php if (function_exists('is_logged_in') && is_logged_in()): ?>
                    <?php
                    $u = current_user() ?? [];
                    $display_name = (string)($u['full_name'] ?? ($u['name'] ?? ($u['email'] ?? 'Customer')));
                    $user_role = (string)($u['role'] ?? 'customer');
                    $user_email = (string)($u['email'] ?? '');
                    ?>
                    <div class="dropdown">
                        <button class="btn btn-outline-primary btn-sm rounded-pill px-3 py-1 d-flex align-items-center gap-1.5 small fw-semibold dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle"></i>
                            <span><?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="badge bg-secondary-subtle text-dark text-capitalize ms-1"><?= htmlspecialchars($user_role, ENT_QUOTES, 'UTF-8') ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 small">
                            <li><h6 class="dropdown-header">Signed in as <strong><?= htmlspecialchars($user_email, ENT_QUOTES, 'UTF-8') ?></strong></h6></li>
                            <li><a class="dropdown-item" href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>profile.php"><i class="bi bi-person me-2"></i>My Profile</a></li>
                            <?php if (function_exists('has_role') && has_role('customer')): ?>
                                <li><a class="dropdown-item" href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>dashboards/customer.php"><i class="bi bi-calendar-check me-2"></i>Customer Portal</a></li>
                            <?php endif; ?>
                            <?php if (function_exists('has_role') && has_role(['staff', 'admin'])): ?>
                                <li><a class="dropdown-item" href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>dashboards/staff.php"><i class="bi bi-clipboard2-check me-2"></i>Staff Operations Desk</a></li>
                            <?php endif; ?>
                            <?php if (function_exists('has_role') && has_role(['fleet_manager', 'admin'])): ?>
                                <li><a class="dropdown-item" href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>dashboards/fleet_manage.php"><i class="bi bi-car-front me-2"></i>Fleet Inventory</a></li>
                            <?php endif; ?>
                            <?php if (function_exists('has_role') && has_role('admin')): ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>dashboards/admin.php"><i class="bi bi-speedometer2 me-2"></i>Super Admin</a></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>logout.php" method="POST" class="px-2 py-1">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                <?php else: ?>
                    <div class="d-flex align-items-center gap-2">
                        <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>login.php" class="btn btn-outline-secondary btn-sm px-3 rounded-pill text-xs fw-semibold">Sign In</a>
                        <a href="<?= htmlspecialchars((string)$app_root, ENT_QUOTES, 'UTF-8') ?>register.php" class="btn btn-primary btn-sm px-3 rounded-pill text-xs fw-semibold">Register</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </nav>
<?php endif; ?>

<?php if ($success_msg || $error_msg): ?>
<div class="container flash-banner-wrap mt-1 mb-0" data-flash-wrap>
    <?php if ($success_msg): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center" role="alert">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <div><?= htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
            <div><?= htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
function cleanupFlashWraps() {
    document.querySelectorAll('[data-flash-wrap]').forEach(function (wrap) {
        if (!wrap.querySelector('.alert')) {
            wrap.remove();
        }
    });
}
document.addEventListener('close.bs.alert', function (e) {
    var alertEl = e.target;
    alertEl.style.transition = 'opacity 0.12s ease, max-height 0.18s ease, margin 0.18s ease, padding 0.18s ease';
    alertEl.style.overflow = 'hidden';
    alertEl.style.maxHeight = alertEl.offsetHeight + 'px';
    requestAnimationFrame(function () {
        alertEl.style.opacity = '0';
        alertEl.style.maxHeight = '0px';
        alertEl.style.marginTop = '0px';
        alertEl.style.marginBottom = '0px';
        alertEl.style.paddingTop = '0px';
        alertEl.style.paddingBottom = '0px';
    });
});
document.addEventListener('closed.bs.alert', function (e) {
    var wrap = e.target.closest('[data-flash-wrap]');
    if (wrap) wrap.remove();
    cleanupFlashWraps();
});
</script>

<script>
(function () {
    if (window.location.pathname.endsWith('/terms.php') && window.location.hash === '#pickup-and-returns') {
        if (window.history && window.history.replaceState) {
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
        }
        window.scrollTo(0, 0);
    }
})();
</script>

<script>
window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        document.querySelectorAll('.main-content.is-leaving').forEach(function (el) {
            el.classList.remove('is-leaving');
        });
    }
});
</script>
