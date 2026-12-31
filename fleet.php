<?php
/**
 * SwiftDrive Rentals - Full Fleet Catalogue
 * Negombo, Sri Lanka
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$page_title = 'Our Fleet - Self-Drive Car Rentals in Negombo, Sri Lanka';

$cat_filter   = trim((string)($_GET['category'] ?? ''));
$trans_filter = trim((string)($_GET['transmission'] ?? ''));
$sort         = trim((string)($_GET['sort'] ?? 'price_asc'));
$pickup_date  = trim((string)($_GET['pickup_date'] ?? ''));
$return_date  = trim((string)($_GET['return_date'] ?? ''));

$allowed_categories   = ['economy', 'suv', 'van', 'luxury', 'ev'];
$allowed_transmission = ['Automatic', 'Manual'];
if (!in_array($cat_filter, $allowed_categories, true)) {
    $cat_filter = 'all';
}
if (!in_array($trans_filter, $allowed_transmission, true)) {
    $trans_filter = '';
}

function swiftdrive_fleet_image_map(): array {
    return [
        'suzuki-wagonr' => 'assets/images/fleet/suzuki-wagonr.jpeg',
        'toyota-corolla-axio' => 'assets/images/fleet/toyota-corolla-axio.jpeg',
        'toyota-prius-alpha' => 'assets/images/fleet/toyota-prius-alpha.jpeg',
        'honda-cr-v' => 'assets/images/fleet/honda-crv.jpeg',
        'honda-crv' => 'assets/images/fleet/honda-crv.jpeg',
        'toyota-rush' => 'assets/images/fleet/toyota-rush.jpeg',
        'toyota-land-cruiser-prado' => 'assets/images/fleet/toyota-land-cruiser-prado.jpeg',
        'toyota-kdh-super-gl-van' => 'assets/images/fleet/toyota-kdh-van.jpeg',
        'toyota-kdh-van' => 'assets/images/fleet/toyota-kdh-van.jpeg',
        'nissan-caravan-nv350-high-roof' => 'assets/images/fleet/nissan-caravan-nv350.jpeg',
        'nissan-caravan-nv350' => 'assets/images/fleet/nissan-caravan-nv350.jpeg',
        'mercedes-benz-c-200-amg-line' => 'assets/images/fleet/mercedes-benz-c200.jpeg',
        'mercedes-benz-c200' => 'assets/images/fleet/mercedes-benz-c200.jpeg',
        'bmw-520d-m-sport' => 'assets/images/fleet/bmw-520d.jpeg',
        'bmw-520d' => 'assets/images/fleet/bmw-520d.jpeg',
        'hyundai-ioniq-5-long-range-ev' => 'assets/images/fleet/hyundai-ioniq-5.jpeg',
        'hyundai-ioniq-5' => 'assets/images/fleet/hyundai-ioniq-5.jpeg',
        'mg-zs-ev-trophy' => 'assets/images/fleet/mg-zs-ev.jpeg',
        'mg-zs-ev' => 'assets/images/fleet/mg-zs-ev.jpeg',
        'nissan-leaf-e-62kwh' => 'assets/images/fleet/nissan-leaf.jpeg',
        'nissan-leaf' => 'assets/images/fleet/nissan-leaf.jpeg',
        'suzuki-alto-800-lxi' => 'assets/images/fleet/suzuki-alto.jpeg',
        'suzuki-alto' => 'assets/images/fleet/suzuki-alto.jpeg',
        'suzuki-jimny-allgrip-4x4' => 'assets/images/fleet/suzuki-jimny.jpeg',
        'suzuki-jimny' => 'assets/images/fleet/suzuki-jimny.jpeg',
        'toyota-hiace-commuter-gl' => 'assets/images/fleet/toyota-hiace-commuter.jpeg',
        'toyota-hiace-commuter' => 'assets/images/fleet/toyota-hiace-commuter.jpeg',
        'land-rover-discovery' => 'assets/images/fleet/land-rover-discovery.jpeg',
        'tesla-model-y' => 'assets/images/fleet/tesla-model-y.jpeg',
    ];
}

function resolve_vehicle_image(string $raw_url, array $vehicle = []): string {
    $clean = str_replace('\\', '/', trim($raw_url));
    $clean = preg_replace('#^[A-Za-z]:/xampp/htdocs/[^/]+/#i', '', $clean);
    $clean = ltrim($clean, '/');

    $make = strtolower(trim((string)($vehicle['make'] ?? '')));
    $model = strtolower(trim((string)($vehicle['model'] ?? '')));
    $slug_full = trim((string)preg_replace('/[^a-z0-9]+/', '-', "$make-$model"), '-');
    $map = swiftdrive_fleet_image_map();

    if (isset($map[$slug_full]) && file_exists(__DIR__ . '/' . $map[$slug_full])) {
        return $map[$slug_full];
    }

    $candidates = [];
    if ($clean !== '') {
        $candidates[] = $clean;
        $base_name = pathinfo(basename($clean), PATHINFO_FILENAME);
        foreach (['jpeg', 'jpg', 'png', 'webp'] as $ext) {
            $candidates[] = "assets/images/fleet/{$base_name}.{$ext}";
        }
    }
    if ($slug_full !== '') {
        foreach (['jpeg', 'jpg', 'png', 'webp'] as $ext) {
            $candidates[] = "assets/images/fleet/{$slug_full}.{$ext}";
        }
    }

    foreach (array_values(array_unique($candidates)) as $path) {
        if (file_exists(__DIR__ . '/' . $path)) {
            return $path;
        }
    }

    return $map[$slug_full] ?? 'assets/images/fleet/suzuki-alto.jpeg';
}

$vehicles = [];
$active_holds_by_vehicle = [];
$db_connected = function_exists('has_db_connection') && has_db_connection();
$using_seed_fallback = false;

if ($db_connected) {
    $rate_col = db_fetch_one("SHOW COLUMNS FROM vehicles LIKE 'price_per_day'") ? 'price_per_day' : 'daily_rate';
    $sql = "SELECT * FROM vehicles WHERE 1=1";
    $types = "";
    $params = [];

    if ($cat_filter !== 'all') {
        $sql .= " AND category = ?";
        $types .= "s";
        $params[] = $cat_filter;
    }
    if ($trans_filter !== '') {
        $sql .= " AND transmission = ?";
        $types .= "s";
        $params[] = $trans_filter;
    }

    $sql .= ($sort === 'price_desc')
        ? " ORDER BY {$rate_col} DESC"
        : " ORDER BY {$rate_col} ASC";

    $vehicles = db_fetch_all($sql, $types, $params);

    $hold_rows = db_fetch_all("
        SELECT vehicle_id, COUNT(*) AS held_count
        FROM bookings
        WHERE booking_status IN ('pending', 'confirmed', 'active')
        GROUP BY vehicle_id
    ");
    if (is_array($hold_rows)) {
        foreach ($hold_rows as $hr) {
            $active_holds_by_vehicle[(int)($hr['vehicle_id'] ?? 0)] = (int)($hr['held_count'] ?? 0);
        }
    }
}

$all_seed = [
    ['id'=>1, 'make'=>'Suzuki', 'model'=>'WagonR', 'category'=>'economy', 'transmission'=>'Automatic', 'fuel_type'=>'Hybrid', 'seats'=>4, 'price_per_day'=>6500.00, 'price_per_week'=>39000.00, 'image_url'=>'assets/images/fleet/suzuki-wagonr.jpeg', 'available_units'=>4, 'total_units'=>4, 'availability_status'=>'available'],
    ['id'=>2, 'make'=>'Toyota', 'model'=>'Corolla Axio', 'category'=>'economy', 'transmission'=>'Automatic', 'fuel_type'=>'Hybrid', 'seats'=>5, 'price_per_day'=>9500.00, 'price_per_week'=>57000.00, 'image_url'=>'assets/images/fleet/toyota-corolla-axio.jpeg', 'available_units'=>3, 'total_units'=>3, 'availability_status'=>'available'],
    ['id'=>3, 'make'=>'Toyota', 'model'=>'Prius Alpha', 'category'=>'economy', 'transmission'=>'Automatic', 'fuel_type'=>'Hybrid', 'seats'=>5, 'price_per_day'=>11000.00, 'price_per_week'=>66000.00, 'image_url'=>'assets/images/fleet/toyota-prius-alpha.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
    ['id'=>4, 'make'=>'Honda', 'model'=>'CR-V', 'category'=>'suv', 'transmission'=>'Automatic', 'fuel_type'=>'Petrol', 'seats'=>5, 'price_per_day'=>18500.00, 'price_per_week'=>111000.00, 'image_url'=>'assets/images/fleet/honda-crv.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
    ['id'=>5, 'make'=>'Toyota', 'model'=>'Rush', 'category'=>'suv', 'transmission'=>'Automatic', 'fuel_type'=>'Petrol', 'seats'=>7, 'price_per_day'=>15500.00, 'price_per_week'=>93000.00, 'image_url'=>'assets/images/fleet/toyota-rush.jpeg', 'available_units'=>3, 'total_units'=>3, 'availability_status'=>'available'],
    ['id'=>6, 'make'=>'Toyota', 'model'=>'Land Cruiser Prado', 'category'=>'suv', 'transmission'=>'Automatic', 'fuel_type'=>'Diesel', 'seats'=>7, 'price_per_day'=>36000.00, 'price_per_week'=>216000.00, 'image_url'=>'assets/images/fleet/toyota-land-cruiser-prado.jpeg', 'available_units'=>1, 'total_units'=>1, 'availability_status'=>'available'],
    ['id'=>7, 'make'=>'Toyota', 'model'=>'KDH Super GL Van', 'category'=>'van', 'transmission'=>'Automatic', 'fuel_type'=>'Diesel', 'seats'=>10, 'price_per_day'=>19500.00, 'price_per_week'=>117000.00, 'image_url'=>'assets/images/fleet/toyota-kdh-van.jpeg', 'available_units'=>3, 'total_units'=>3, 'availability_status'=>'available'],
    ['id'=>8, 'make'=>'Nissan', 'model'=>'Caravan NV350 High Roof', 'category'=>'van', 'transmission'=>'Automatic', 'fuel_type'=>'Diesel', 'seats'=>12, 'price_per_day'=>22000.00, 'price_per_week'=>132000.00, 'image_url'=>'assets/images/fleet/nissan-caravan-nv350.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
    ['id'=>9, 'make'=>'Mercedes-Benz', 'model'=>'C 200 AMG Line', 'category'=>'luxury', 'transmission'=>'Automatic', 'fuel_type'=>'Petrol', 'seats'=>5, 'price_per_day'=>27000.00, 'price_per_week'=>162000.00, 'image_url'=>'assets/images/fleet/mercedes-benz-c200.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
    ['id'=>10, 'make'=>'BMW', 'model'=>'520d M Sport', 'category'=>'luxury', 'transmission'=>'Automatic', 'fuel_type'=>'Diesel', 'seats'=>5, 'price_per_day'=>32000.00, 'price_per_week'=>192000.00, 'image_url'=>'assets/images/fleet/bmw-520d.jpeg', 'available_units'=>1, 'total_units'=>1, 'availability_status'=>'available'],
    ['id'=>11, 'make'=>'Hyundai', 'model'=>'Ioniq 5 Long Range EV', 'category'=>'ev', 'transmission'=>'Automatic', 'fuel_type'=>'Electric', 'seats'=>5, 'price_per_day'=>21000.00, 'price_per_week'=>126000.00, 'image_url'=>'assets/images/fleet/hyundai-ioniq-5.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
    ['id'=>12, 'make'=>'MG', 'model'=>'ZS EV Trophy', 'category'=>'ev', 'transmission'=>'Automatic', 'fuel_type'=>'Electric', 'seats'=>5, 'price_per_day'=>16000.00, 'price_per_week'=>96000.00, 'image_url'=>'assets/images/fleet/mg-zs-ev.jpeg', 'available_units'=>3, 'total_units'=>3, 'availability_status'=>'available'],
    ['id'=>13, 'make'=>'Nissan', 'model'=>'Leaf e+ 62kWh', 'category'=>'ev', 'transmission'=>'Automatic', 'fuel_type'=>'Electric', 'seats'=>5, 'price_per_day'=>13500.00, 'price_per_week'=>81000.00, 'image_url'=>'assets/images/fleet/nissan-leaf.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
    ['id'=>14, 'make'=>'Suzuki', 'model'=>'Alto 800 LXi', 'category'=>'economy', 'transmission'=>'Manual', 'fuel_type'=>'Petrol', 'seats'=>4, 'price_per_day'=>5500.00, 'price_per_week'=>33000.00, 'image_url'=>'assets/images/fleet/suzuki-alto.jpeg', 'available_units'=>4, 'total_units'=>4, 'availability_status'=>'available'],
    ['id'=>15, 'make'=>'Suzuki', 'model'=>'Jimny AllGrip 4x4', 'category'=>'suv', 'transmission'=>'Manual', 'fuel_type'=>'Petrol', 'seats'=>4, 'price_per_day'=>17500.00, 'price_per_week'=>105000.00, 'image_url'=>'assets/images/fleet/suzuki-jimny.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
    ['id'=>16, 'make'=>'Toyota', 'model'=>'HiAce Commuter GL', 'category'=>'van', 'transmission'=>'Manual', 'fuel_type'=>'Diesel', 'seats'=>12, 'price_per_day'=>18500.00, 'price_per_week'=>111000.00, 'image_url'=>'assets/images/fleet/toyota-hiace-commuter.jpeg', 'available_units'=>3, 'total_units'=>3, 'availability_status'=>'available'],
    ['id'=>17, 'make'=>'Land Rover', 'model'=>'Discovery', 'category'=>'luxury', 'transmission'=>'Automatic', 'fuel_type'=>'Diesel', 'seats'=>7, 'price_per_day'=>38000.00, 'price_per_week'=>228000.00, 'image_url'=>'assets/images/fleet/land-rover-discovery.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
    ['id'=>18, 'make'=>'Tesla', 'model'=>'Model Y', 'category'=>'ev', 'transmission'=>'Automatic', 'fuel_type'=>'Electric', 'seats'=>5, 'price_per_day'=>26000.00, 'price_per_week'=>156000.00, 'image_url'=>'assets/images/fleet/tesla-model-y.jpeg', 'available_units'=>2, 'total_units'=>2, 'availability_status'=>'available'],
];

if (!$db_connected || empty($vehicles)) {
    $using_seed_fallback = true;
    $vehicles = array_values(array_filter($all_seed, function($item) use ($cat_filter, $trans_filter) {
        if ($cat_filter !== 'all' && $item['category'] !== $cat_filter) {
            return false;
        }
        if ($trans_filter !== '' && $item['transmission'] !== $trans_filter) {
            return false;
        }
        return true;
    }));

    usort($vehicles, function($a, $b) use ($sort) {
        return ($sort === 'price_desc')
            ? ($b['price_per_day'] <=> $a['price_per_day'])
            : ($a['price_per_day'] <=> $b['price_per_day']);
    });
}

$query_base = array_filter([
    'pickup_date'  => $pickup_date,
    'return_date'  => $return_date,
], fn($v) => $v !== '');

$build_fleet_url = function(array $overrides) use ($query_base, $cat_filter, $trans_filter, $sort): string {
    $params = array_merge($query_base, [
        'category'     => $cat_filter,
        'transmission' => $trans_filter,
        'sort'         => $sort,
    ], $overrides);
    return 'fleet.php?' . http_build_query($params);
};

$free_km_per_day = 100;
$calc_file = __DIR__ . '/includes/rental_calculator.php';
if (file_exists($calc_file)) {
    require_once $calc_file;
}
if (function_exists('swiftdrive_load_merged_rates')) {
    $merged_rates = swiftdrive_load_merged_rates(true);
    if (isset($merged_rates['free_km_per_day']) && (float)$merged_rates['free_km_per_day'] > 0) {
        $free_km_per_day = (float)$merged_rates['free_km_per_day'];
    }
} elseif ($db_connected) {
    try {
        $row = db_fetch_one("SELECT free_km_per_day FROM rate_settings WHERE id = 1 LIMIT 1");
        if (is_array($row) && isset($row['free_km_per_day']) && (float)$row['free_km_per_day'] > 0) {
            $free_km_per_day = (float)$row['free_km_per_day'];
        }
    } catch (Throwable $e) {
        // Fallback to default
    }
}

if (isset($_GET['ajax_rates']) && $_GET['ajax_rates'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode([
        'ok' => true,
        'source' => function_exists('swiftdrive_load_merged_rates') ? 'swiftdrive_load_merged_rates' : 'db.rate_settings',
        'rates' => [
            'free_km_per_day' => (float)$free_km_per_day,
        ],
        'free_km_per_day' => (float)$free_km_per_day,
    ]);
    exit;
}

$canonical_map = swiftdrive_fleet_image_map();
require_once __DIR__ . '/includes/header.php';
?>

<main class="main-content py-4">
    <div class="container">
        <?php if (!$db_connected): ?>
            <div class="alert alert-warning rounded-3 small mb-4">
                <strong>Database offline:</strong> Showing local seed vehicles because MySQL is not connected. Start MySQL in XAMPP and verify <code>config/db.php</code>.
            </div>
        <?php elseif ($using_seed_fallback): ?>
            <div class="alert alert-info rounded-3 small mb-4">
                <strong>Empty table:</strong> Connected to MySQL, but <code>vehicles</code> returned 0 rows for this filter; displaying seed fallback.
            </div>
        <?php endif; ?>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span style="width: 8px; height: 8px; background-color: #e5933a; border-radius: 50%; display: inline-block;"></span>
                    <span class="text-uppercase fw-bold text-muted small" style="letter-spacing: 0.1em;">THE FLEET</span>
                </div>
                <h1 class="fw-bold mb-1" style="font-size: 2.2rem; color: #0f3b57;">Find the right ride</h1>
                <p class="text-secondary mb-0">From city runabouts to vans with room for the whole group.</p>
            </div>
            <div class="mt-3 mt-md-0 d-flex gap-2">
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill fs-6 fw-semibold">
                    <i class="bi bi-geo-alt me-1 text-primary"></i> Pickup in Negombo
                </span>
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill fs-6 fw-semibold">
                    <i class="bi bi-airplane me-1 text-primary"></i> 24/7 BIA Airport
                </span>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4 p-3 mb-4 bg-white">
            <div class="row g-3 align-items-center">
                <div class="col-lg-7">
                    <div class="filter-pills-container">
                        <?php foreach (['all' => 'All vehicles', 'economy' => 'Economy', 'suv' => 'SUVs', 'van' => 'Vans', 'luxury' => 'Luxury', 'ev' => 'EVs (Electric)'] as $k => $label): ?>
                            <a href="<?= htmlspecialchars($build_fleet_url(['category' => $k])) ?>"
                               class="filter-pill <?= $cat_filter === $k ? 'active' : '' ?>"><?= $label ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-lg-5 text-lg-end d-flex flex-wrap justify-content-lg-end align-items-center gap-2">
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-secondary fw-semibold">Gear:</label>
                        <select class="form-select form-select-sm w-auto rounded-3" onchange="location = this.value;">
                            <option value="<?= htmlspecialchars($build_fleet_url(['transmission' => ''])) ?>" <?= $trans_filter === '' ? 'selected' : '' ?>>All transmissions</option>
                            <option value="<?= htmlspecialchars($build_fleet_url(['transmission' => 'Automatic'])) ?>" <?= $trans_filter === 'Automatic' ? 'selected' : '' ?>>Automatic</option>
                            <option value="<?= htmlspecialchars($build_fleet_url(['transmission' => 'Manual'])) ?>" <?= $trans_filter === 'Manual' ? 'selected' : '' ?>>Manual</option>
                        </select>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-secondary fw-semibold">Sort:</label>
                        <select class="form-select form-select-sm w-auto rounded-3" onchange="location = this.value;">
                            <option value="<?= htmlspecialchars($build_fleet_url(['sort' => 'price_asc'])) ?>" <?= $sort !== 'price_desc' ? 'selected' : '' ?>>Price: Low to High</option>
                            <option value="<?= htmlspecialchars($build_fleet_url(['sort' => 'price_desc'])) ?>" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <?php $vehicle_count = count($vehicles); ?>
            <span class="text-muted small fw-medium" id="fleet_count_display">
                Showing <?= $vehicle_count ?> vehicle<?= $vehicle_count === 1 ? '' : 's' ?>
            </span>
            <span class="text-muted small" id="fleet_mileage_notice">
                All rentals include <?= (int)$free_km_per_day ?> km/day free mileage, 24/7 breakdown recovery &amp; standard CDW.
            </span>
        </div>

        <div class="row g-4" id="fleet_grid">
            <?php foreach ($vehicles as $v): ?>
                <?php
                $vid = (int)($v['id'] ?? 0);
                $raw_avail = isset($v['units_available']) ? (int)$v['units_available']
                           : (isset($v['available_units']) ? (int)$v['available_units']
                           : (isset($v['total_units']) ? (int)$v['total_units'] : 0));
                $held_units = (int)($active_holds_by_vehicle[$vid] ?? 0);
                $units_left = max(0, $raw_avail);
                $avail_flag = isset($v['available']) ? ((int)$v['available'] === 1) : true;
                $status_col = strtolower((string)($v['availability_status'] ?? ($v['status'] ?? 'available')));
                $is_out = ($units_left === 0) || (!$avail_flag) || ($status_col === 'inactive') || ($status_col === 'unavailable');
                $is_limited = (!$is_out && $units_left <= 1);
                $full_title = htmlspecialchars($v['make'] . ' ' . $v['model']);
                $cat_label = strtoupper($v['category']);
                $day_val = (float)($v['price_per_day'] ?? ($v['daily_rate'] ?? 0));
                $week_val = isset($v['price_per_week']) && (float)$v['price_per_week'] > 0
                    ? (float)$v['price_per_week']
                    : (isset($v['weekly_rate']) && (float)$v['weekly_rate'] > 0 ? (float)$v['weekly_rate'] : ($day_val * 6));
                $day_rate = number_format($day_val, 0);
                $week_rate = number_format($week_val, 0);
                $img_url = resolve_vehicle_image((string)($v['image_url'] ?? ''), $v);
                $slug_key = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(($v['make'] ?? '') . '-' . ($v['model'] ?? ''))), '-');
                $fallback_img = $canonical_map[$slug_key] ?? 'assets/images/fleet/suzuki-alto.jpeg';
                $booking_params = ['vehicle_id' => $vid];
                if ($pickup_date !== '') $booking_params['pickup_date'] = $pickup_date;
                if ($return_date !== '') $booking_params['return_date'] = $return_date;
                ?>
                <div class="col-lg-4 col-md-6 js-vehicle-item" data-vehicle-id="<?= $vid ?>" data-category="<?= htmlspecialchars($v['category']) ?>">
                    <div class="vehicle-card">
                        <div class="vehicle-card-img-wrap">
                            <?php if ($is_out): ?>
                                <div class="status-pill status-limited" id="fleet-pill-<?= $vid ?>"><span class="status-dot"></span><span>Out of stock</span></div>
                            <?php elseif ($is_limited): ?>
                                <div class="status-pill status-limited" id="fleet-pill-<?= $vid ?>"><span class="status-dot"></span><span>Limited availability (<?= $units_left ?> left)</span></div>
                            <?php else: ?>
                                <div class="status-pill status-available" id="fleet-pill-<?= $vid ?>"><span class="status-dot"></span><span>Available (<?= $units_left ?> left)</span></div>
                            <?php endif; ?>

                            <img src="<?= htmlspecialchars($img_url) ?>"
                                 alt="<?= $full_title ?>"
                                 class="vehicle-card-img"
                                 onerror="if(!this.dataset.fb){this.dataset.fb=1;this.src='<?= htmlspecialchars($fallback_img) ?>';}else{this.parentElement.classList.add('is-empty');this.remove();}">
                        </div>

                        <div class="vehicle-card-body">
                            <span class="vehicle-category-sub"><?= $cat_label ?></span>
                            <h3 class="vehicle-name-title"><?= $full_title ?></h3>

                            <div class="vehicle-specs-row">
                                <span class="spec-item"><i class="bi bi-person"></i> <?= (int)$v['seats'] ?> seats</span>
                                <span class="spec-item"><i class="bi bi-gear"></i> <?= htmlspecialchars($v['transmission']) ?></span>
                                <span class="spec-item"><i class="bi bi-fuel-pump"></i> <?= htmlspecialchars($v['fuel_type']) ?></span>
                            </div>

                            <div class="vehicle-pricing-row">
                                <div>
                                    <span class="price-label">PER DAY</span>
                                    <span class="price-val-day">LKR <?= $day_rate ?></span>
                                </div>
                                <div class="text-end">
                                    <span class="price-label">PER WEEK</span>
                                    <span class="price-val-week">LKR <?= $week_rate ?></span>
                                </div>
                            </div>

                            <div id="fleet-cta-<?= $vid ?>">
                                <?php if ($is_out): ?>
                                    <button type="button" class="btn-reserve-vehicle opacity-50" disabled>
                                        <span>Unavailable</span>
                                    </button>
                                <?php else: ?>
                                    <a href="booking.php?<?= htmlspecialchars(http_build_query($booking_params)) ?>" class="btn-reserve-vehicle">
                                        <span>Reserve Vehicle</span>
                                        <i class="bi bi-arrow-right"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>

<script>
(() => {
    const bookingBase = <?= json_encode(array_filter(['pickup_date' => $pickup_date, 'return_date' => $return_date], fn($x) => $x !== '')) ?>;

    function buildBookingUrl(vid) {
        const params = new URLSearchParams({ vehicle_id: String(vid), ...bookingBase });
        return 'booking.php?' + params.toString();
    }

    function applyLiveFleet(vehicles) {
        if (!Array.isArray(vehicles)) return;
        vehicles.forEach((v) => {
            const vid = Number(v.id || 0);
            if (!vid) return;
            const units = Math.max(0, Number(v.units_available ?? v.available_units ?? v.total_units ?? 0));
            const availFlag = v.available !== undefined ? Number(v.available) === 1 : true;
            const status = String(v.availability_status || (availFlag && units > 0 ? 'available' : 'unavailable')).toLowerCase();
            const isOut = units === 0 || !availFlag || status === 'inactive' || status === 'unavailable';
            const isLimited = !isOut && units <= 1;

            const pill = document.getElementById('fleet-pill-' + vid);
            if (pill) {
                if (isOut) {
                    pill.className = 'status-pill status-limited';
                    pill.innerHTML = '<span class="status-dot"></span><span>Out of stock</span>';
                } else if (isLimited) {
                    pill.className = 'status-pill status-limited';
                    pill.innerHTML = '<span class="status-dot"></span><span>Limited availability (' + units + ' left)</span>';
                } else {
                    pill.className = 'status-pill status-available';
                    pill.innerHTML = '<span class="status-dot"></span><span>Available (' + units + ' left)</span>';
                }
            }

            const cta = document.getElementById('fleet-cta-' + vid);
            if (cta) {
                if (isOut) {
                    cta.innerHTML = '<button type="button" class="btn-reserve-vehicle opacity-50" disabled><span>Unavailable</span></button>';
                } else {
                    cta.innerHTML = '<a href="' + buildBookingUrl(vid) + '" class="btn-reserve-vehicle"><span>Reserve Vehicle</span><i class="bi bi-arrow-right"></i></a>';
                }
            }
        });
    }

    function updateMileageNotice(km) {
        const n = Number(km || 0);
        if (!Number.isFinite(n) || n <= 0) return;
        const notice = document.getElementById('fleet_mileage_notice');
        if (notice) {
            notice.textContent = 'All rentals include ' + Math.round(n) + ' km/day free mileage, 24/7 breakdown recovery & standard CDW.';
        }
    }

    async function pollRates() {
        try {
            const res = await fetch('fleet.php?ajax_rates=1&_=' + Date.now(), { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.ok) {
                const km = data.rates?.free_km_per_day ?? data.free_km_per_day ?? 0;
                updateMileageNotice(km);
            }
        } catch (_) {}
    }

    async function pollAvailability() {
        try {
            const res = await fetch('includes/api_fleet_availability.php?public=1&_=' + Date.now(), { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.ok) {
                const km = Number(
                    data.free_km_per_day ??
                    data.rates?.free_km_per_day ??
                    data.settings?.free_km_per_day ??
                    0
                );
                updateMileageNotice(km);
                if (Array.isArray(data.vehicles)) {
                    applyLiveFleet(data.vehicles);
                }
            }
        } catch (_) {}
    }

    pollRates();
    setInterval(pollRates, 2500);

    pollAvailability();
    setInterval(pollAvailability, 2500);
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
