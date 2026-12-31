<?php
/**
 * SwiftDrive Rentals - Home Page
 * Negombo, Sri Lanka
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$page_title = 'SwiftDrive Rentals - Car Hire in Negombo & BIA Airport, Sri Lanka';

$hero_slides = [
    [
        'tag' => 'CAR RENTALS IN NEGOMBO & BIA AIRPORT',
        'title' => 'Your Sri Lanka road trip starts here',
        'subtitle' => 'Pick up in Negombo and explore at your own pace. Choose from compact hybrids, SUVs, roomy vans, and modern EVs.',
        'image' => 'assets/images/hero-1.jpeg',
        'alt' => 'Negombo Beach Road & Palm Trees with Honda CR-V SUV',
        'btn_text' => 'Explore the fleet',
        'btn_link' => 'fleet.php'
    ],
    [
        'tag' => 'CULTURAL TRIANGLE EXPEDITIONS',
        'title' => 'Tour Sigiriya, Kandy & Sacred Cities',
        'subtitle' => 'Traverse Sri Lanka’s UNESCO world heritage trails with high-efficiency hybrid sedans and rugged touring SUVs.',
        'image' => 'assets/images/hero-2.jpeg',
        'alt' => 'Sigiriya Rock Fortress Highway with Toyota Corolla Axio',
        'btn_text' => 'View Touring Fleet',
        'btn_link' => 'fleet.php?category=suv'
    ],
    [
        'tag' => 'CENTRAL HIGHLANDS & TEA TRAILS',
        'title' => 'Ascend to Misty Mountain Passes',
        'subtitle' => 'Command scenic winding climbs through Nuwara Eliya and Ella with full-time 4WD Prado and 7-seater crossovers.',
        'image' => 'assets/images/hero-3.jpeg',
        'alt' => 'Nuwara Eliya Tea Country with Mercedes-Benz & Luxury Saloons',
        'btn_text' => 'Discover Luxury Cars',
        'btn_link' => 'fleet.php?category=luxury'
    ],
    [
        'tag' => 'SOUTHERN COAST & EXPRESSWAYS',
        'title' => 'Glide Down the Ocean Highway',
        'subtitle' => 'Travel from Negombo to Galle Fort on the expressway with zero emissions in our 480km-range Hyundai Ioniq 5 EV.',
        'image' => 'assets/images/hero-4.jpeg',
        'alt' => 'Southern Expressway to Mirissa with Hyundai Ioniq 5 EV',
        'btn_text' => 'Explore 100% Electric',
        'btn_link' => 'fleet.php?category=ev'
    ],
    [
        'tag' => 'FAMILY & GROUP SAFARIS',
        'title' => 'Spacious Touring for Groups & Families',
        'subtitle' => '10 and 12-seater passenger vans with dual-zone climate control, captain chairs, and expansive luggage bays.',
        'image' => 'assets/images/hero-5.jpeg',
        'alt' => 'Yala National Park Border Route with 10-Seater Toyota KDH Van',
        'btn_text' => 'Browse Passenger Vans',
        'btn_link' => 'fleet.php?category=van'
    ]
];

$fleet_categories = [
    [
        'key' => 'economy',
        'title' => 'Economy Cars',
        'tagline' => 'City Runabouts & Hybrids',
        'desc' => 'Fuel-efficient hybrid hatchbacks and compact sedans perfect for couples, tight Negombo streets, and easy parking.',
        'starting_price' => 'LKR 5,500',
        'count' => '4 models (Auto & Manual)',
        'image' => 'assets/images/cat-economy.jpeg',
        'seats' => '4 - 5 seats',
        'icon' => 'bi-car-front'
    ],
    [
        'key' => 'suv',
        'title' => 'SUVs',
        'tagline' => 'Island Touring & Hill Country',
        'desc' => 'High-clearance crossovers and 7-seaters built for scenic Sri Lanka mountain passes, tea plantations, and national parks.',
        'starting_price' => 'LKR 15,500',
        'count' => '4 models (Auto & Manual)',
        'image' => 'assets/images/cat-suv.jpeg',
        'seats' => '4 - 7 seats',
        'icon' => 'bi-compass'
    ],
    [
        'key' => 'van',
        'title' => 'Vans',
        'tagline' => 'Family & Group Travel',
        'desc' => 'Spacious 10 and 12-seater passenger vans with dual air conditioning, reclining captain chairs, and heavy luggage space.',
        'starting_price' => 'LKR 18,500',
        'count' => '3 models (Auto & Manual)',
        'image' => 'assets/images/cat-van.jpeg',
        'seats' => '10 - 12 seats',
        'icon' => 'bi-bus-front'
    ],
    [
        'key' => 'luxury',
        'title' => 'Luxury Cars',
        'tagline' => 'Executive & Premium Saloons',
        'desc' => 'Refined German sedans with leather appointments, ambient lighting, and superior highway cruise for discerning travelers.',
        'starting_price' => 'LKR 27,000',
        'count' => '3 models',
        'image' => 'assets/images/cat-luxury.jpeg',
        'seats' => '5 seats',
        'icon' => 'bi-gem'
    ],
    [
        'key' => 'ev',
        'title' => 'Electric Vehicles (EV)',
        'tagline' => 'Zero-Emission Modern Driving',
        'desc' => 'Next-generation electric SUVs with 400km+ single charge range, whisper-quiet ride, and free depot charging.',
        'starting_price' => 'LKR 16,000',
        'count' => '4 models',
        'image' => 'assets/images/cat-ev.jpeg',
        'seats' => '5 seats',
        'icon' => 'bi-lightning-charge'
    ]
];

$tomorrow = date('Y-m-d', strtotime('+1 day'));
$default_return = date('Y-m-d', strtotime('+8 days'));

// Load active DB-backed rates for quick calculator & transparency badge
$active_rates = function_exists('swiftdrive_load_merged_rates')
    ? swiftdrive_load_merged_rates(false)
    : [
        'free_km_per_day'       => defined('SWIFTDRIVE_FREE_KM_PER_DAY') ? (float)SWIFTDRIVE_FREE_KM_PER_DAY : 150.0,
        'extra_km_rate_lkr'     => defined('SWIFTDRIVE_EXTRA_KM_RATE_LKR') ? (float)SWIFTDRIVE_EXTRA_KM_RATE_LKR : 65.0,
        'fuel_penalty_per_pct'  => defined('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR') ? (float)SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR : 350.0,
        'grace_period_mins'     => defined('SWIFTDRIVE_GRACE_PERIOD_MINS') ? (int)SWIFTDRIVE_GRACE_PERIOD_MINS : 30,
        'late_penalty_per_hour' => defined('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR') ? (float)SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR : 1200.0,
        'super_cdw_daily_lkr'   => defined('SWIFTDRIVE_SUPER_CDW_DAILY_LKR') ? (float)SWIFTDRIVE_SUPER_CDW_DAILY_LKR : 2500.0,
        'deposit_rate_pct'      => defined('SWIFTDRIVE_DEPOSIT_RATE_PCT') ? (float)SWIFTDRIVE_DEPOSIT_RATE_PCT : 20.0,
    ];

require_once __DIR__ . '/includes/header.php';
?>

<main class="main-content pb-5">
    <!-- Full-bleed Hero Section Slider (outside .container) -->
    <section id="heroSliderCarousel" class="carousel slide carousel-fade hero-banner-wrapper mb-0" data-bs-ride="carousel" data-bs-interval="4000">
        <!-- Carousel Indicators -->
        <div class="carousel-indicators hero-slider-indicators">
            <?php foreach ($hero_slides as $idx => $slide): ?>
                <?php $is_first = ($idx === 0); ?>
                <button
                    type="button"
                    data-bs-target="#heroSliderCarousel"
                    data-bs-slide-to="<?= $idx ?>"
                    <?= $is_first ? 'class="active" aria-current="true"' : '' ?>
                    aria-label="Slide <?= $idx + 1 ?>"></button>
            <?php endforeach; ?>
        </div>

        <div class="carousel-inner">
            <?php foreach ($hero_slides as $idx => $slide): ?>
                <div class="carousel-item hero-slider-item <?= $idx === 0 ? 'active' : '' ?>">
                    <img
                        src="<?= htmlspecialchars($slide['image']) ?>"
                        alt="<?= htmlspecialchars($slide['alt']) ?>"
                        class="hero-banner-bg"
                        loading="<?= $idx === 0 ? 'eager' : 'lazy' ?>">
                    <div class="hero-overlay-gradient"></div>
                    <div class="hero-overlay-content">
                        <div class="hero-overlay-inner">
                            <div class="hero-tag">
                                <i class="bi bi-geo-alt-fill text-warning"></i> <?= htmlspecialchars($slide['tag']) ?>
                            </div>
                            <h1 class="hero-title">
                                <?= nl2br(htmlspecialchars($slide['title'])) ?>
                            </h1>
                            <p class="hero-subtitle">
                                <?= htmlspecialchars($slide['subtitle']) ?>
                            </p>
                            <div>
                                <a href="<?= htmlspecialchars($slide['btn_link']) ?>" class="btn-hero-explore">
                                    <span><?= htmlspecialchars($slide['btn_text']) ?></span>
                                    <i class="bi bi-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="container">
        <!-- Floating Search & Filters Bar -->
        <section class="search-bar-card mt-4 mb-5">
            <form id="fleet_search_form" action="fleet.php" method="GET">
                <div class="row g-3 align-items-center">
                    <div class="col-lg-3 col-md-6">
                        <div class="search-field-box">
                            <label for="search_pickup_date">
                                <i class="bi bi-calendar3 text-primary"></i> Pick-up date
                            </label>
                            <input type="date" id="search_pickup_date" name="pickup_date" value="<?= htmlspecialchars($tomorrow) ?>" required>
                        </div>
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <div class="search-field-box">
                            <label for="search_return_date">
                                <i class="bi bi-calendar3 text-primary"></i> Return date
                            </label>
                            <input type="date" id="search_return_date" name="return_date" value="<?= htmlspecialchars($default_return) ?>" required>
                        </div>
                    </div>

                    <div class="col-lg-2 col-md-6">
                        <div class="search-field-box">
                            <label for="search_category">
                                <i class="bi bi-grid-3x3-gap text-primary"></i> Category
                            </label>
                            <select id="search_category" name="category">
                                <option value="">All vehicles</option>
                                <option value="economy">Economy</option>
                                <option value="suv">SUVs</option>
                                <option value="van">Vans</option>
                                <option value="luxury">Luxury</option>
                                <option value="ev">Electric (EV)</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-lg-2 col-md-6">
                        <div class="search-field-box">
                            <label for="search_transmission">
                                <i class="bi bi-sliders text-primary"></i> Transmission
                            </label>
                            <select id="search_transmission" name="transmission">
                                <option value="">Any transmission</option>
                                <option value="Automatic">Automatic</option>
                                <option value="Manual">Manual</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-lg-2 col-md-12">
                        <button type="submit" class="btn-search-fleet">
                            <span>Search fleet</span>
                            <i class="bi bi-search"></i>
                        </button>
                    </div>
                </div>

                <div id="search_alert_container" class="d-none"></div>
            </form>
        </section>

        <!-- Fleet Categories Section -->
        <section class="fleet-categories-section mb-5">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span style="width: 8px; height: 8px; background-color: #e5933a; border-radius: 50%; display: inline-block;"></span>
                        <span class="text-uppercase fw-bold text-muted small" style="letter-spacing: 0.1em;">FLEET CATEGORIES</span>
                    </div>
                    <h2 class="fw-bold mb-1" style="font-size: 2.2rem; color: #0f3b57;">Choose your vehicle class</h2>
                    <p class="text-secondary mb-0">Browse our 5 specialized categories designed for Sri Lanka's roads and coastlines.</p>
                </div>
                <div class="mt-3 mt-md-0">
                    <span class="badge bg-light text-dark border px-3 py-2 rounded-pill fs-6 fw-semibold">
                        <i class="bi bi-geo-alt-fill me-1 text-danger"></i> Negombo Depot &amp; BIA Airport
                    </span>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <?php for ($i = 0; $i < 3; $i++): ?>
                    <?php $cat = $fleet_categories[$i]; ?>
                    <div class="col-lg-4 col-md-6">
                        <a href="fleet.php?category=<?= urlencode($cat['key']) ?>" class="category-card">
                            <div class="category-card-img-wrap">
                                <span class="category-card-pill">
                                    <i class="bi <?= htmlspecialchars($cat['icon']) ?>"></i> <?= htmlspecialchars($cat['seats']) ?>
                                </span>
                                <span class="category-card-rate-pill">
                                    From <?= htmlspecialchars($cat['starting_price']) ?> / day
                                </span>
                                <img src="<?= htmlspecialchars($cat['image']) ?>" alt="<?= htmlspecialchars($cat['title']) ?>" class="category-card-img" loading="lazy">
                            </div>
                            <div class="category-card-body">
                                <div class="category-card-title">
                                    <span><?= htmlspecialchars($cat['title']) ?></span>
                                    <i class="bi bi-arrow-up-right-circle text-muted fs-5"></i>
                                </div>
                                <div class="text-primary-emphasis small fw-bold mb-2"><?= htmlspecialchars($cat['tagline']) ?></div>
                                <p class="category-card-desc"><?= htmlspecialchars($cat['desc']) ?></p>
                                <div class="category-card-footer">
                                    <span class="category-fleet-count">
                                        <i class="bi bi-check2-circle text-success me-1"></i><?= htmlspecialchars($cat['count']) ?>
                                    </span>
                                    <span class="category-explore-cta">
                                        <span>View Models</span>
                                        <i class="bi bi-arrow-right"></i>
                                    </span>
                                </div>
                            </div>
                        </a>
                    </div>
                <?php endfor; ?>
            </div>

            <div class="row g-4 justify-content-center">
                <?php for ($i = 3; $i < 5; $i++): ?>
                    <?php $cat = $fleet_categories[$i]; ?>
                    <div class="col-lg-4 col-md-6">
                        <a href="fleet.php?category=<?= urlencode($cat['key']) ?>" class="category-card">
                            <div class="category-card-img-wrap">
                                <span class="category-card-pill">
                                    <i class="bi <?= htmlspecialchars($cat['icon']) ?>"></i> <?= htmlspecialchars($cat['seats']) ?>
                                </span>
                                <span class="category-card-rate-pill">
                                    From <?= htmlspecialchars($cat['starting_price']) ?> / day
                                </span>
                                <img src="<?= htmlspecialchars($cat['image']) ?>" alt="<?= htmlspecialchars($cat['title']) ?>" class="category-card-img" loading="lazy">
                            </div>
                            <div class="category-card-body">
                                <div class="category-card-title">
                                    <span><?= htmlspecialchars($cat['title']) ?></span>
                                    <i class="bi bi-arrow-up-right-circle text-muted fs-5"></i>
                                </div>
                                <div class="text-primary-emphasis small fw-bold mb-2"><?= htmlspecialchars($cat['tagline']) ?></div>
                                <p class="category-card-desc"><?= htmlspecialchars($cat['desc']) ?></p>
                                <div class="category-card-footer">
                                    <span class="category-fleet-count">
                                        <i class="bi bi-check2-circle text-success me-1"></i><?= htmlspecialchars($cat['count']) ?>
                                    </span>
                                    <span class="category-explore-cta">
                                        <span>View Models</span>
                                        <i class="bi bi-arrow-right"></i>
                                    </span>
                                </div>
                            </div>
                        </a>
                    </div>
                <?php endfor; ?>
            </div>

            <div class="text-center mt-5">
                <a href="fleet.php" class="btn btn-primary px-4 py-2.5 rounded-pill fw-bold shadow-sm d-inline-flex align-items-center gap-2">
                    <span>Browse All Fleet Vehicles</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </section>

        <!-- Interactive Live Rate & Penalty Estimator (Synced with Admin Rates) -->
        <section class="py-5 border-top" id="rate-estimator">
            <div class="card border-0 shadow-sm rounded-4 p-4 p-lg-5 bg-white">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
                    <div>
                        <span class="badge bg-warning-subtle text-dark border px-3 py-1 rounded-pill small fw-bold mb-1">TRANSPARENT PRICING</span>
                        <h2 class="fw-bold mb-0" style="color: #0f3b57;">Live Trip &amp; Return Fee Estimator</h2>
                        <div class="small text-muted">
                            Active rates: <?= (int)$active_rates['free_km_per_day'] ?> km/day free &bull;
                            LKR <?= number_format((float)$active_rates['extra_km_rate_lkr'], 0) ?>/extra km &bull;
                            LKR <?= number_format((float)$active_rates['late_penalty_per_hour'], 0) ?>/late hr (<?= (int)$active_rates['grace_period_mins'] ?>m grace)
                        </div>
                    </div>
                    <span class="badge bg-success-subtle text-success border px-3 py-2 rounded-pill" id="ratesSyncBadge">
                        <i class="bi bi-broadcast me-1"></i> Live Rates Synced
                    </span>
                </div>

                <div class="row g-3">
                    <div class="col-md-3">
                        <label for="est_daily_rate" class="form-label small fw-semibold">Daily Rate (LKR)</label>
                        <input type="number" id="est_daily_rate" class="form-control" value="9500" min="1000" step="500">
                    </div>
                    <div class="col-md-2">
                        <label for="est_days" class="form-label small fw-semibold">Rental Days</label>
                        <input type="number" id="est_days" class="form-control" value="3" min="1" max="60">
                    </div>
                    <div class="col-md-2">
                        <label for="est_km_driven" class="form-label small fw-semibold">Total KM Driven</label>
                        <input type="number" id="est_km_driven" class="form-control" value="500" min="0" step="10">
                    </div>
                    <div class="col-md-2">
                        <label for="est_late_hours" class="form-label small fw-semibold">Late Hours</label>
                        <input type="number" id="est_late_hours" class="form-control" value="0" min="0" max="72">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="est_super_cdw">
                            <label class="form-check-label small fw-semibold" for="est_super_cdw">
                                Super CDW (+LKR <?= number_format((float)$active_rates['super_cdw_daily_lkr'], 0) ?>/day)
                            </label>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mt-3 pt-3 border-top align-items-center">
                    <div class="col-sm-4">
                        <div class="small text-muted">Estimated Base + CDW</div>
                        <div class="fs-5 fw-bold" style="color: #0f3b57;" id="est_base_out">LKR 28,500</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="small text-muted">Estimated Extra KM &amp; Late Fees</div>
                        <div class="fs-5 fw-bold text-danger" id="est_fees_out">LKR 3,250</div>
                    </div>
                    <div class="col-sm-4 text-sm-end">
                        <div class="small text-muted">Est. Deposit (<?= (float)$active_rates['deposit_rate_pct'] ?>%)</div>
                        <div class="fs-5 fw-bold text-primary" id="est_deposit_out">LKR 5,700</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Why Choose SwiftDrive in Negombo -->
        <section class="py-5 border-top">
            <div class="row g-4 align-items-center">
                <div class="col-lg-5">
                    <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill fw-bold mb-2">NEGOMBO ADVANTAGE</span>
                    <h2 class="fw-bold mb-3" style="color: #0f3b57;">Why Rent in Negombo with SwiftDrive?</h2>
                    <p class="text-secondary">
                        Skip chaotic Colombo traffic. Bandaranaike International Airport (BIA) is located right in Katunayake/Negombo. Start your island road trip directly from the coastal highway with pristine vehicles, English-speaking support, and zero hidden deposit traps.
                    </p>
                    <ul class="list-unstyled d-flex flex-column gap-3 mt-4">
                        <li class="d-flex align-items-start gap-3">
                            <div class="rounded-circle p-2 bg-success-subtle text-success d-flex align-items-center justify-content-center" style="width:36px; height:36px;">
                                <i class="bi bi-shield-check fs-5"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-1">Full Comprehensive CDW Insurance</h6>
                                <p class="text-secondary small mb-0">Transparent zero-deductible options available for complete peace of mind.</p>
                            </div>
                        </li>
                        <li class="d-flex align-items-start gap-3">
                            <div class="rounded-circle p-2 bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width:36px; height:36px;">
                                <i class="bi bi-airplane fs-5"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-1">24/7 BIA Flight-Tracked Airport Pickup</h6>
                                <p class="text-secondary small mb-0">Our representative welcomes you at the terminal arrivals hall at any hour.</p>
                            </div>
                        </li>
                        <li class="d-flex align-items-start gap-3">
                            <div class="rounded-circle p-2 bg-warning-subtle text-warning d-flex align-items-center justify-content-center" style="width:36px; height:36px;">
                                <i class="bi bi-card-checklist fs-5"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-1">AAC Driving Permit Endorsement Service</h6>
                                <p class="text-secondary small mb-0">We assist foreign visitors with Automobile Association of Ceylon (AAC) temporary permits.</p>
                            </div>
                        </li>
                    </ul>
                </div>
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden p-4 bg-white">
                        <h4 class="fw-bold mb-3" style="color: #0f3b57;">Popular Sri Lanka Routes from Negombo</h4>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="p-3 border rounded-3 bg-light">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-bold">Negombo &rarr; Sigiriya &amp; Kandy</span>
                                        <span class="badge bg-primary">Cultural Triangle</span>
                                    </div>
                                    <p class="text-muted small mb-1">Distance: 148 km &bull; Approx. 3.5 hrs</p>
                                    <p class="text-secondary small mb-0">Recommended: <strong>Economy</strong> or <strong>SUV</strong>.</p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 border rounded-3 bg-light">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-bold">Negombo &rarr; Galle &amp; Mirissa</span>
                                        <span class="badge bg-success">Southern Coast</span>
                                    </div>
                                    <p class="text-muted small mb-1">Distance: 165 km &bull; Approx. 2.2 hrs via Expressway</p>
                                    <p class="text-secondary small mb-0">Recommended: <strong>Electric (EV)</strong> or <strong>Luxury</strong>.</p>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="p-3 border rounded-3 bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <div>
                                        <strong class="d-block">Traveling with family or heavy luggage?</strong>
                                        <span class="text-secondary small">Our 10-seater Toyota KDH Super GL Van includes dual AC and captain chairs.</span>
                                    </div>
                                    <a href="fleet.php?category=van" class="btn btn-sm btn-primary rounded-pill px-3">Rent Vans</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Customer Reviews -->
        <?php
        $live_reviews = [];
        if (function_exists('has_db_connection') && has_db_connection()) {
            $rev_table = db_fetch_one(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'reviews' LIMIT 1"
            );
            if ($rev_table) {
                $has_app = (bool)db_fetch_one(
                    "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'reviews' AND column_name = 'is_approved' LIMIT 1"
                );
                $sql_rev = "SELECT r.rating, r.title, r.comment, u.full_name, v.make, v.model, v.category
                            FROM reviews r
                            LEFT JOIN users u ON u.id = r.user_id
                            LEFT JOIN vehicles v ON v.id = r.vehicle_id"
                            . ($has_app ? " WHERE COALESCE(r.is_approved, 1) = 1" : "")
                            . " ORDER BY r.id DESC LIMIT 3";
                $live_reviews = db_fetch_all($sql_rev) ?: [];
            }
        }
        ?>
        <section class="py-5 border-top">
            <div class="d-flex justify-content-between align-items-end mb-4">
                <div>
                    <span class="text-uppercase fw-bold text-muted small" style="letter-spacing: 0.1em;">VERIFIED FEEDBACK</span>
                    <h2 class="fw-bold mb-0" style="color: #0f3b57;">What Travelers Say</h2>
                </div>
                <a href="dashboards/customer.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">Leave a Review</a>
            </div>
            <div class="row g-4">
                <?php if (!empty($live_reviews)): ?>
                    <?php foreach ($live_reviews as $lr): ?>
                        <?php
                            $stars = max(1, min(5, (int)($lr['rating'] ?? 5)));
                            $reviewer = trim((string)($lr['full_name'] ?? 'Verified Traveler'));
                            $veh_label = trim((string)($lr['make'] ?? '') . ' ' . (string)($lr['model'] ?? ''));
                            if ($veh_label === '') {
                                $veh_label = ucfirst((string)($lr['category'] ?? 'Fleet'));
                            }
                        ?>
                        <div class="col-md-4">
                            <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
                                <div class="text-warning mb-2">
                                    <?= str_repeat('&#9733;', $stars) ?><?= str_repeat('&#9734;', 5 - $stars) ?>
                                </div>
                                <?php if (!empty($lr['title'])): ?>
                                    <div class="fw-semibold small text-dark mb-1"><?= htmlspecialchars((string)$lr['title']) ?></div>
                                <?php endif; ?>
                                <p class="text-secondary small mb-3">&ldquo;<?= htmlspecialchars((string)($lr['comment'] ?? '')) ?>&rdquo;</p>
                                <strong class="small text-dark"><?= htmlspecialchars($reviewer) ?> &bull; <?= htmlspecialchars($veh_label) ?></strong>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
                            <div class="text-warning mb-2">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
                            <p class="text-secondary small mb-3">“Picked up our Toyota Corolla Axio at BIA arrivals with zero wait. Clean car and clear deposit terms.”</p>
                            <strong class="small text-dark">Nimali Perera &bull; Economy Hybrid</strong>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
                            <div class="text-warning mb-2">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
                            <p class="text-secondary small mb-3">“Took the KDH van from Negombo to Ella and Yala with 8 bags. Smooth handover and return inspection.”</p>
                            <strong class="small text-dark">Marcus Vance &bull; Passenger Van</strong>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
                            <div class="text-warning mb-2">&#9733;&#9733;&#9733;&#9733;&#9734;</div>
                            <p class="text-secondary small mb-3">“Loved driving the EV along the Southern Expressway. Helpful Negombo depot team.”</p>
                            <strong class="small text-dark">Sarah Jenkins &bull; Electric (EV)</strong>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</main>

<script>
window.SWIFTDRIVE_ACTIVE_RATES = <?= json_encode($active_rates, JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
