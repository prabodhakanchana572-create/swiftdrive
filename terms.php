<?php
/**
 * SwiftDrive Rentals - Rental Terms, Insurance & Driving Regulations
 * Negombo, Sri Lanka
 * Dynamically reflects the active Admin Rental & Penalty Rates.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/rental_calculator.php';

$active_rates = function_exists('swiftdrive_load_merged_rates')
    ? swiftdrive_load_merged_rates(true)
    : ($GLOBALS['SWIFTDRIVE_ACTIVE_RATES'] ?? []);

// Live Admin-configurable parameters (with safe fallbacks)
$free_km_per_day   = (float)($active_rates['free_km_per_day'] ?? (defined('SWIFTDRIVE_FREE_KM_PER_DAY') ? SWIFTDRIVE_FREE_KM_PER_DAY : 100.0));
$extra_km_rate     = (float)($active_rates['extra_km_rate_lkr'] ?? (defined('SWIFTDRIVE_EXTRA_KM_RATE_LKR') ? SWIFTDRIVE_EXTRA_KM_RATE_LKR : 65.0));
$fuel_penalty      = (float)($active_rates['fuel_penalty_per_pct'] ?? (defined('SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR') ? SWIFTDRIVE_FUEL_PENALTY_PER_PCT_LKR : 250.0));
$grace_mins        = (int)($active_rates['grace_period_mins'] ?? (defined('SWIFTDRIVE_GRACE_PERIOD_MINS') ? SWIFTDRIVE_GRACE_PERIOD_MINS : 60));
$late_per_hr       = (float)($active_rates['late_penalty_per_hour'] ?? (defined('SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR') ? SWIFTDRIVE_LATE_PENALTY_PER_HOUR_LKR : 1500.0));
$super_cdw_per_day = (float)($active_rates['super_cdw_daily_lkr'] ?? (defined('SWIFTDRIVE_SUPER_CDW_DAILY_LKR') ? SWIFTDRIVE_SUPER_CDW_DAILY_LKR : 2500.0));
$deposit_rate_pct  = (float)($active_rates['deposit_rate_pct'] ?? (defined('SWIFTDRIVE_DEPOSIT_RATE_PCT') ? SWIFTDRIVE_DEPOSIT_RATE_PCT : 20.0));

$page_title = 'Rental Terms & Insurance Policy - SwiftDrive Rentals';
require_once __DIR__ . '/includes/header.php';
?>

<main class="main-content py-4">
    <div class="container" style="max-width: 960px;">

        <div class="mb-4">
            <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill fw-bold mb-2">TRANSPARENT TERMS</span>
            <h1 class="fw-bold mb-1" style="font-size: 2.2rem; color: #0f3b57;">Rental Terms &amp; Insurance Policy</h1>
            <p class="text-secondary mb-0">Live terms automatically synced with SwiftDrive's active rental, penalty, CDW, and deposit rates.</p>
        </div>

        <div class="card border-0 shadow-sm rounded-4 p-4 p-md-5 bg-white mb-4">

            <section class="mb-5">
                <h4 class="fw-bold text-dark d-flex align-items-center gap-2 mb-3">
                    <span class="step-num-badge">01</span>
                    Driver Licences &amp; Legal Road Permits in Sri Lanka
                </h4>
                <p class="text-secondary">
                    Under Sri Lankan Motor Traffic Act regulations, foreign national drivers must possess a legally validated driving authorization to drive a motor car on public roads:
                </p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3 bg-light h-100">
                            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-globe me-2 text-primary"></i>International Driving Permit (IDP)</h6>
                            <p class="small text-secondary mb-0">
                                Holders of a 1949 or 1968 Convention IDP must have it endorsed by the Automobile Association of Ceylon (AAC). SwiftDrive provides advance document handling so your verified endorsement is handed to you with your vehicle keys.
                            </p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3 bg-light h-100">
                            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-file-earmark-person me-2 text-primary"></i>Sri Lankan Temporary Driving Permit</h6>
                            <p class="small text-secondary mb-0">
                                If you only possess a national licence without an IDP, a temporary permit must be issued by the Department of Motor Traffic (DMT) in Werahera. Our concierge team can coordinate fast-track DMT appointments.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="mb-5">
                <h4 class="fw-bold text-dark d-flex align-items-center gap-2 mb-3">
                    <span class="step-num-badge">02</span>
                    Collision Damage Waiver (CDW), Insurance &amp; Deposit
                </h4>
                <p class="text-secondary">
                    All SwiftDrive rental rates include comprehensive motor insurance covering third-party liability and vehicle collision.
                </p>
                <ul class="text-secondary small d-flex flex-column gap-2 mb-3">
                    <li><strong>Standard CDW:</strong> Capped renter deductible between LKR 50,000 – LKR 90,000 depending on vehicle tier.</li>
                    <li><strong>Super CDW (Zero Excess):</strong> Optional add-on at <strong>LKR <?= number_format($super_cdw_per_day, 0) ?>/day</strong> reducing renter financial liability to zero for minor accidental scratches and panel repairs.</li>
                    <li><strong>Refundable Security Deposit:</strong> <strong><?= rtrim(rtrim(number_format($deposit_rate_pct, 2), '0'), '.') ?>%</strong> of the base rental amount, collected at pickup and refunded upon clean return inspection.</li>
                    <li><strong>24/7 Island-Wide Breakdown Assistance:</strong> Full recovery service provided throughout all 9 provinces in Sri Lanka.</li>
                </ul>
            </section>

            <section class="mb-5">
                <h4 class="fw-bold text-dark d-flex align-items-center gap-2 mb-3">
                    <span class="step-num-badge">03</span>
                    Mileage Allowance &amp; Fuel Policies
                </h4>
                <p class="text-secondary small mb-3">
                    Current baseline billing allowance is <strong><?= rtrim(rtrim(number_format($free_km_per_day, 1), '0'), '.') ?> km/day</strong>, with excess mileage charged at <strong>LKR <?= number_format($extra_km_rate, 0) ?>/km</strong> and fuel shortages at <strong>LKR <?= number_format($fuel_penalty, 0) ?> per 1%</strong>.
                </p>
                <div class="table-responsive">
                    <table class="table table-bordered small align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Category</th>
                                <th>Included Daily Mileage</th>
                                <th>Excess Mileage Fee</th>
                                <th>Fuel Delivery Policy</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong>Economy Hybrids</strong></td>
                                <td><?= rtrim(rtrim(number_format($free_km_per_day, 1), '0'), '.') ?> km / day</td>
                                <td>LKR <?= number_format($extra_km_rate, 0) ?> per km</td>
                                <td>Same-to-same (Shortage: LKR <?= number_format($fuel_penalty, 0) ?> / 1%)</td>
                            </tr>
                            <tr>
                                <td><strong>SUVs &amp; 7-Seaters</strong></td>
                                <td><?= rtrim(rtrim(number_format($free_km_per_day, 1), '0'), '.') ?> km / day</td>
                                <td>LKR <?= number_format($extra_km_rate, 0) ?> per km</td>
                                <td>Same-to-same (Shortage: LKR <?= number_format($fuel_penalty, 0) ?> / 1%)</td>
                            </tr>
                            <tr>
                                <td><strong>Passenger Vans (10–12 Seater)</strong></td>
                                <td><?= rtrim(rtrim(number_format($free_km_per_day, 1), '0'), '.') ?> km / day</td>
                                <td>LKR <?= number_format($extra_km_rate, 0) ?> per km</td>
                                <td>Same-to-same (Shortage: LKR <?= number_format($fuel_penalty, 0) ?> / 1%)</td>
                            </tr>
                            <tr>
                                <td><strong>Electric Vehicles (EVs)</strong></td>
                                <td><?= rtrim(rtrim(number_format($free_km_per_day, 1), '0'), '.') ?> km / day</td>
                                <td>LKR <?= number_format($extra_km_rate, 0) ?> per km</td>
                                <td>Complimentary full depot charge upon return</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section id="pickup-and-returns-info">
                <h4 class="fw-bold text-dark d-flex align-items-center gap-2 mb-3">
                    <span class="step-num-badge">04</span>
                    Pickup, Returns &amp; Settlement Inspection
                </h4>
                <p class="text-secondary">
                    Vehicles picked up at Bandaranaike International Airport (BIA) include flight tracking; if your flight is delayed, we hold the booking without a cancellation fee. Both pickup and return require a joint odometer, fuel-level, and photo inspection.
                </p>
                <ul class="text-secondary small d-flex flex-column gap-2 mb-0">
                    <li><strong>Grace Period &amp; Late Returns:</strong> <strong><?= $grace_mins ?>-minute</strong> grace period after scheduled return; <strong>LKR <?= number_format($late_per_hr, 0) ?> per hour</strong> thereafter.</li>
                    <li><strong>Fuel &amp; Mileage Settlement:</strong> Return at the matching fuel level and within the included daily allowance (<strong><?= rtrim(rtrim(number_format($free_km_per_day, 1), '0'), '.') ?> km/day</strong>; <strong>LKR <?= number_format($fuel_penalty, 0) ?></strong> per 1% fuel shortage and <strong>LKR <?= number_format($extra_km_rate, 0) ?>/extra km</strong>).</li>
                    <li><strong>Condition &amp; Damage Report:</strong> New scratches, tyre/cabin wear, or missing accessories are logged with photos and notes; any condition penalty is settled against your CDW terms.</li>
                    <li><strong>Negombo Depot Returns:</strong> Standard operating hours 07:00 – 21:00 daily; 24/7 after-hours drop-off available with advance notice.</li>
                </ul>
            </section>

        </div>

    </div>
</main>

<script>
(function () {
    function reloadIfNotEditing() {
        const active = document.activeElement;
        if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.tagName === 'SELECT')) {
            return;
        }
        window.location.reload();
    }
    if ('BroadcastChannel' in window) {
        const ch = new BroadcastChannel('swiftdrive_rates_v1');
        ch.onmessage = (ev) => {
            if (ev && ev.data && ev.data.type === 'rates_updated') reloadIfNotEditing();
        };
    }
    window.addEventListener('storage', (ev) => {
        if (ev.key === 'swiftdrive_rates_updated_at') reloadIfNotEditing();
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
