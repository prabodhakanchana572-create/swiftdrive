<?php
/**
 * SwiftDrive Rentals - Sri Lanka Road Trip & Travel Guides
 * Negombo, Sri Lanka
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$app_root = function_exists('app_base_url') ? app_base_url() : '/swiftdrive/';
$slug = trim((string)($_GET['slug'] ?? ''));
$single_post = null;
$posts = [];

$fallback_posts = [
    [
        'id' => 1,
        'title' => 'Essential Guide to Driving in Sri Lanka: Rules, Permits',
        'slug' => 'driving-in-sri-lanka-rules-permits-negombo',
        'excerpt' => 'Everything international visitors need to know about Sri Lankan driving licences, driving on the left, speed limits, expressway tolls, and popular day routes from Negombo.',
        'author' => 'Kapila Wijesinghe',
        'cover_image' => 'assets/images/guide/guide-1.jpeg',
        'category' => 'Travel Tips',
        'reading_time_mins' => 6,
        'quick_facts' => [
            'Driving Side' => 'Left-hand side (RHD vehicles)',
            'Mandatory Permit' => 'AAC-endorsed IDP or DMT Temporary Permit',
            'Speed Limits' => '50 km/h urban · 70 km/h rural · 100 km/h expressway',
            'Emergency Police' => '119 (Traffic / Accident Support)',
            'Nearest Expressway' => 'E03 Katunayake (to Colombo in ~25 min)',
        ],
        'content' => <<<'TXT'
Driving in Sri Lanka offers extraordinary freedom to explore hidden lagoons, misty tea plantations, and secluded coastal villages at your own pace. Before setting off from Negombo or Bandaranaike International Airport (BIA), review these essential rules and local road tips.

### 1. Driving Licences & Temporary Permits
Foreign national licences are not directly recognized for driving on Sri Lankan roads without an official endorsement. You must carry one of the following along with your passport and home country licence:
- **International Driving Permit (IDP) + AAC Endorsement:** If you hold a valid IDP from your home country, have it endorsed by the Automobile Association of Ceylon (AAC) in Colombo.
- **DMT Temporary Sri Lankan Driving Permit:** Issued by the Department of Motor Traffic (DMT) in Werahera (or via our SwiftDrive concierge with advance notice before pickup).
- **Documents to Keep in the Glovebox:** Original passport (with entry stamp/visa), home driving licence, AAC/DMT permit, vehicle revenue licence, and SwiftDrive rental agreement.

### 2. Driving Side, Road Rules & Etiquette
Like the UK, Australia, and Japan, Sri Lanka drives on the **left side of the road**, and vehicles are right-hand drive.
- **Right of Way:** Traffic already inside a roundabout has priority. At unmarked junctions, slow down and make eye contact before proceeding.
- **Overtaking & Horns:** A brief tap on the horn is standard courtesy—not aggression—to alert tuk-tuks, cyclists, or pedestrians when overtaking on narrow coastal or hill roads.
- **Buses & Tuk-Tuks:** Intercity buses often overtake aggressively on A-roads. Give them space and pull slightly toward the shoulder when safe.
- **Seatbelts & Phones:** Seatbelts are mandatory for front passengers, and handheld phone use while driving carries on-the-spot fines.

### 3. Speed Limits & Highway Safety
Traffic police enforce speed limits with handheld radar guns, especially along the A3 Negombo–Colombo road and expressways:
- **Built-up / Urban Areas:** 50 km/h (31 mph) for cars
- **Non-built-up / Open A-Roads:** 70 km/h (43 mph)
- **Expressways (E01, E02, E03, E04):** 100 km/h (62 mph) — minimum speed 50 km/h
- **School Zones & Pedestrian Crossings:** Slow down early; always yield at yellow/white zebra crossings.

### 4. Expressways & Toll Payment
Sri Lanka's expressway network dramatically cuts travel time from Negombo:
- **Katunayake Expressway (E03):** Connects Negombo and BIA directly to Colombo (Peliyagoda) in under 25 minutes.
- **Outer Circular Highway (E02) & Southern Expressway (E01):** Link straight down to Galle, Matara, and Hambantota in 2–3 hours.
- **Toll Tips:** Keep small LKR cash notes (Rs. 100, Rs. 500, Rs. 1,000) handy at exit gates. Three-wheelers, motorcycles, and tractors are not permitted on expressways.

### 5. Fuel Stations & Practical Tips
- **Fuel Types:** Most modern sedans and SUVs use **Petrol 92 Octane** or **95 Octane**, while vans and 4x4s use **Auto Diesel** or **Super Diesel**. Always confirm the fuel type on your SwiftDrive key tag before filling up.
- **Attendant Service:** Stations are full-service. Double-check that the pump meter resets to zero before fuelling begins.
- **Best Driving Hours:** Start long trips early (06:00–07:30 AM) to beat Colombo rush-hour traffic and avoid unlit rural roads after dark.
TXT
    ],
    [
        'id' => 2,
        'title' => 'Exploring Sri Lanka in an Electric Vehicle: Charging Map & High-Altitude Range',
        'slug' => 'exploring-sri-lanka-electric-vehicle-ev-charging-guide',
        'excerpt' => 'Can you drive an EV from Negombo up into the Central Highlands? Field test notes with the Hyundai Ioniq 5 and MG ZS EV, charging locations, and hill-country range tips.',
        'author' => 'Dilshan Fernando',
        'cover_image' => 'assets/images/guide/guide-2.jpeg',
        'category' => 'Green Travel',
        'reading_time_mins' => 5,
        'quick_facts' => [
            'Tested Models' => 'Hyundai Ioniq 5, MG ZS EV, Nissan Leaf e+',
            'Real-World Range' => '280–420 km per full charge (mixed terrain)',
            'Fast Charging' => 'DC CCS2 stations in Negombo, Colombo, Kandy & Galle',
            'Depot Perk' => 'Free top-up charging at SwiftDrive Negombo HQ',
            'Hill Strategy' => 'Charge to 90%+ before climbing to Nuwara Eliya or Ella',
        ],
        'content' => <<<'TXT'
Electric mobility is growing rapidly across Sri Lanka. Because the island has a compact geographical footprint, modern EVs can cross provinces comfortably when you plan around key DC fast-charging hubs and elevation changes.

### 1. Popular Charging Corridors from Negombo
Before leaving our Negombo depot at 100% charge, map out the main fast-charging clusters:
- **Western Province (Negombo – Colombo – Airport):** Multiple 50 kW–120 kW CCS2 fast chargers at major supermarkets, hotels, and fuel stations along the A3 and Colombo city centre.
- **Southern Coast (E01 Expressway – Galle – Mirissa):** Easy one-charge drive from Negombo to Galle (~145 km), with top-up stations available near highway interchanges and boutique hotels in Galle Fort and Weligama.
- **Central Highlands (Kandy – Nuwara Eliya – Ella):** DC chargers in Kandy and Peradeniya make it easy to top up before ascending into the tea country.

### 2. High-Altitude Range & Regenerative Braking
Climbing from sea level in Negombo (0 m) to Nuwara Eliya (~1,868 m) uses noticeably more energy per kilometre than coastal cruising.
- **Plan for Climb vs. Descent:** Expect 25–35% higher consumption going uphill. On the way back down, **regenerative braking** recovers a substantial portion of that energy while keeping brake pads cool.
- **Use Eco Mode & Moderate A/C:** Cooler mountain air lets you lower A/C demand, extending real-world range comfortably.

### 3. Charging Connectors & Apps
- **Connector Types:** Our Hyundai Ioniq 5 and MG ZS EV use **Type 2 (AC)** and **CCS2 (DC Fast)** ports; Nissan Leaf models use **CHAdeMO** for DC fast charging.
- **Payment:** Most public stations operate via local mobile apps or QR payment. Always check live availability before driving with under 20% battery remaining.
- **Free Depot Charging:** Returning guests and overnight stays in Negombo can top up free of charge at the SwiftDrive Rentals depot.

### 4. Overnight Hotel Charging Tip
Many eco-resorts and villas in Sigiriya, Kandy, and Galle allow guests to plug in a portable Level 1 / Level 2 charger overnight. Ask in advance if a 15A grounded socket is available near the parking bay.
TXT
    ],
    [
        'id' => 3,
        'title' => 'BIA Airport Pickup vs Negombo City Depot: How Collection Works',
        'slug' => 'bia-airport-pickup-vs-negombo-depot-collection',
        'excerpt' => 'Arriving at Bandaranaike International Airport? Compare our 24/7 airport meet-and-greet service with Negombo City Depot pickup so you can start your trip stress-free.',
        'author' => 'SwiftDrive Concierge',
        'cover_image' => 'assets/images/guide/guide-3.jpeg',
        'category' => 'Guides',
        'reading_time_mins' => 4,
        'quick_facts' => [
            'Distance (BIA to Depot)' => '~12 minutes (7 km) north of Katunayake',
            'Airport Hours' => '24/7 flight-tracked meet & greet',
            'Handover Time' => '10–15 minutes with pre-verified documents',
            'What to Bring' => 'Passport, Licence, IDP/DMT Permit & Booking Ref',
            'Best For Early Trips' => 'Direct E03 Expressway access from BIA',
        ],
        'content' => <<<'TXT'
Bandaranaike International Airport (CMB / BIA) in Katunayake sits just 12 minutes south of our Negombo City Depot. Depending on your arrival time and itinerary, you can pick up your vehicle directly at the terminal or start from our city branch.

### Option A: BIA Airport Terminal Meet & Greet (24/7)
Ideal for late-night arrivals, families with heavy luggage, or travellers heading straight onto the E03 Katunayake Expressway to Colombo or Galle.
- **Flight Tracking:** Share your flight number during booking. Our staff monitors real-time delays so your car waits for you—no extra waiting fee for delayed flights.
- **Arrival Hall Meeting:** After clearing customs and baggage claim, step into the main Arrivals Lobby where our uniformed SwiftDrive representative holds a name board.
- **Fast Walkaround & Departure:** We complete a quick digital condition photo check, hand over the keys, and guide you directly to the expressway ramp.

### Option B: Negombo City Depot Collection
Ideal if you are spending your first night at a Negombo beach hotel to recover from a long flight before driving inland.
- **Relaxed Briefing:** Take extra time with our team to review route maps, EV charging adapters, or child seats.
- **Easy Return Near the Lagoon:** Convenient drop-off point for morning coastal drives or quick local errands before heading to the airport.
- **On-Site Amenities:** Complimentary bottled water, lounge seating, luggage storage during paperwork, and free EV top-up charging.

### Checklist for a 10-Minute Handover
1. **Booking Reference** (e.g. `SWD-2026-XXXXXX`) on your phone or printed confirmation.
2. **Valid Passport** and **Home Country Driving Licence**.
3. **AAC-Endorsed IDP** or **DMT Temporary Permit** (contact us beforehand if you need permit assistance).
4. **Return Inspection Basics:** Note your pickup odometer reading and fuel percentage on your handover slip—returning with the same fuel level avoids shortage charges.
TXT
    ],
    [
        'id' => 4,
        'title' => 'Cultural Triangle Road Trip: Sigiriya, Dambulla & Kandy by SUV',
        'slug' => 'cultural-triangle-road-trip-sigiriya-dambulla-kandy',
        'excerpt' => 'Plan a 3-day inland loop from Negombo through Dambulla caves, Sigiriya Lion Rock, and Kandy with driving times, parking advice, and best vehicle picks.',
        'author' => 'Kapila Wijesinghe',
        'cover_image' => 'assets/images/guide/guide-1.jpeg',
        'category' => 'Heritage Routes',
        'reading_time_mins' => 6,
        'quick_facts' => [
            'Route Distance' => '~165 km Negombo to Sigiriya (3.5-4.5 hrs)',
            'Best Vehicle' => 'Honda CR-V, Toyota Rush, or Corolla Axio',
            'Best Climb Window' => 'Before 8:00 AM or after 3:30 PM',
            'Parking Tip' => 'Use official ticketed lots near Sigiriya entrance',
            'Must-See Pair' => 'Pidurangala sunrise + Sigiriya fortress',
        ],
        'content' => <<<'TXT'
The Cultural Triangle is the easiest inland road trip to pair with a Negombo or BIA arrival. Starting early keeps cabin temperatures comfortable and avoids midday queues.

### Recommended Driving Flow
- **Leg 1 (Negombo -> Dambulla):** Head north on the A6/A1 corridor, stop at the cave temples, and continue 20 km to Sigiriya.
- **Leg 2 (Sigiriya -> Kandy):** Drive south through Matale's spice gardens before reaching Kandy Lake.
- **Vehicle Advice:** Ground clearance helps on uneven rural access roads, while hybrid sedans remain great for budget loops.
TXT
    ],
    [
        'id' => 5,
        'title' => 'Southern Expressway (E01) to Galle Fort & Mirissa: Coastal Drive Guide',
        'slug' => 'southern-expressway-e01-galle-fort-mirissa-guide',
        'excerpt' => 'Take the E01 expressway from Negombo/BIA down to Galle Fort, Unawatuna, and Mirissa—toll prep, rampart walks, and beach parking tips.',
        'author' => 'Dilshan Fernando',
        'cover_image' => 'assets/images/guide/location-3.jpeg',
        'category' => 'Coastal Routes',
        'reading_time_mins' => 5,
        'quick_facts' => [
            'Highway Corridor' => 'E03 -> E02 -> E01 (Galle exit)',
            'Typical Drive Time' => '2 to 3 hours from BIA depending on traffic',
            'Best Vehicle' => 'Toyota Corolla Axio, Prius Alpha, or Ioniq 5 EV',
            'Fort Parking' => 'Park outside or along designated perimeter bays',
            'Best Sunset Spot' => 'Galle Fort ramparts & lighthouse walk',
        ],
        'content' => <<<'TXT'
If you want a smooth highway run straight to surf coves and colonial architecture, the expressway corridor from Negombo to Galle is unmatched.

### Expressway & Coastal Tips
- **Cash at Tolls:** Keep small LKR notes handy at exit booths and confirm your exit interchange before merging.
- **Rampart Timing:** Walk the 3 km Galle Fort walls in the late afternoon when coastal breezes pick up.
- **Side Detours:** Jungle Beach near Rumassala and Weligama Bay are easy half-day stops.
TXT
    ],
    [
        'id' => 6,
        'title' => 'Hill Country & Tea Trails: Kandy, Nuwara Eliya & Ella Nine Arch Bridge',
        'slug' => 'hill-country-tea-trails-kandy-nuwara-eliya-ella',
        'excerpt' => 'Navigate winding mountain switchbacks, misty tea estates, and Ella Nine Arch Bridge safely with braking, weather, and fuel-up checklists.',
        'author' => 'SwiftDrive Concierge',
        'cover_image' => 'assets/images/guide/location-2.jpeg',
        'category' => 'Hill Country',
        'reading_time_mins' => 7,
        'quick_facts' => [
            'Elevation Gain' => 'Up to ~1,868 m around Nuwara Eliya',
            'Best Vehicle' => 'Toyota Rush, Honda CR-V, or Prado 4WD',
            'Braking Rule' => 'Use lower gears / B-mode on steep descents',
            'Bridge Tip' => 'Watch for live trains at Nine Arch Bridge',
            'Packing' => 'Light jacket, rain shell, and grip shoes',
        ],
        'content' => <<<'TXT'
Mountain roads between Kandy, Nuwara Eliya, and Ella reward unhurried driving with waterfall overlooks and emerald estates.

### Mountain Driving Checklist
- **Visibility First:** Morning mist and afternoon rain reduce sightlines on blind hairpins—use dipped headlights early.
- **Refuel Early:** Top up before long highland stretches, and listen carefully for horns near the active Ella railway line.
TXT
    ],
    [
        'id' => 7,
        'title' => 'Sigiriya Lion Rock Route Guide: Access, Parking & Climb Timing',
        'slug' => 'sigiriya-lion-rock-route-guide',
        'excerpt' => 'Driving from Negombo or Dambulla to Sigiriya Lion Rock: best departure hours, ticketed parking zones, water-garden walks, and heat-safety tips.',
        'author' => 'Kapila Wijesinghe',
        'cover_image' => 'assets/images/guide/location-1.jpeg',
        'category' => 'Heritage Fortress',
        'reading_time_mins' => 5,
        'quick_facts' => [
            'Drive From Negombo' => '~165 km (3.5–4.5 hrs via A6/A1)',
            'Best Climb Window' => '06:30 AM–08:30 AM or after 3:30 PM',
            'Parking' => 'Official ticketed lots near entrance',
            'Recommended Car' => 'SUV or high-clearance crossover',
            'Pair With' => 'Dambulla Cave Temple or Pidurangala',
        ],
        'content' => <<<'TXT'
Sigiriya Lion Rock is best approached early in the morning so you can walk the moat gardens and climb the rock stairs before midday temperatures peak.

### Route & Parking Notes
- **From Negombo:** Head north toward Kurunegala/Dambulla and follow signposts to the Sigiriya ticketed parking bays.
- **On Foot:** Carry water, sun protection, and comfortable grip footwear for the upper galleries.
TXT
    ],
    [
        'id' => 8,
        'title' => 'Sri Dalada Maligawa (Kandy) Route Guide: Traffic, Parking & Pooja Times',
        'slug' => 'sri-dalada-maligawa-kandy-route-guide',
        'excerpt' => 'Navigate Kandy city traffic, lakeside parking, modest dress requirements, and Thevava/pooja schedules when visiting the Temple of the Sacred Tooth Relic.',
        'author' => 'SwiftDrive Concierge',
        'cover_image' => 'assets/images/guide/location-4.png',
        'category' => 'Sacred Temple',
        'reading_time_mins' => 5,
        'quick_facts' => [
            'Drive From Negombo' => '~115–125 km (3–3.5 hrs)',
            'Dress Code' => 'Modest white/light attire covering shoulders & knees',
            'Footwear' => 'Shoes left at designated counter/storage',
            'Parking' => 'Use municipal/perimeter lots outside peak jam',
            'Pair With' => 'Kandy Lake walk & Royal Botanic Gardens',
        ],
        'content' => <<<'TXT'
Central Kandy gets congested around morning and evening ceremony hours, so parking slightly outside the immediate loop saves time.

### Temple Visit Checklist
- **Timing:** Check daily ritual windows before setting out so you are not rushing through security.
- **Etiquette:** Remove hats and footwear before entering sacred halls, and keep voices low in courtyard queues.
TXT
    ],
    [
        'id' => 9,
        'title' => 'Yala National Park Route Guide: Southern Approach, Safari Gates & 4x4 Tips',
        'slug' => 'yala-national-park-route-guide',
        'excerpt' => 'Plan the drive from Negombo or the Southern Expressway (E01) to Tissamaharama and Yala gates, fuel stops, and early-morning safari transfers.',
        'author' => 'Dilshan Fernando',
        'cover_image' => 'assets/images/guide/location-6.jpeg',
        'category' => 'Wildlife Reserve',
        'reading_time_mins' => 6,
        'quick_facts' => [
            'Drive From Negombo' => '~290–310 km (4.5–5.5 hrs via E01/A2)',
            'Base Town' => 'Tissamaharama / Kirinda / Yala corridor',
            'Safari Start' => 'Early-morning gate entry (pre-book jeep)',
            'Recommended Car' => 'SUV / 4x4 or comfortable highway tourer',
            'Fuel Tip' => 'Refuel in town before dawn park runs',
        ],
        'content' => <<<'TXT'
Reaching the Yala belt combines fast expressway cruising with coastal A2 stretches toward Tissamaharama.

### Safari Transfer Notes
- **Stay Overnight Nearby:** Base yourself close to the park entrance the night before so you do not drive long distances in the dark.
- **Park Rules:** Follow ranger speed limits and stay inside designated tracks during wildlife sightings.
TXT,
    ],
    [
        'id' => 10,
        'title' => 'Nuwara Eliya Tea Estates Route Guide: Mountain Switchbacks, Braking & Factory Stops',
        'slug' => 'nuwara-eliya-tea-estates-route-guide',
        'excerpt' => 'Drive from Negombo or Kandy up to Nuwara Eliya tea estates with safe engine-braking tips, mist/rain visibility checks, parking notes, and estate tour timing.',
        'author' => 'Kapila Wijesinghe',
        'cover_image' => 'assets/images/guide/location-5.jpeg',
        'category' => 'Highland Retreat',
        'reading_time_mins' => 6,
        'quick_facts' => [
            'Drive From Negombo' => '~165–180 km (5–6 hrs via Kandy/A5)',
            'Elevation' => '~1,868 m (cool mountain climate)',
            'Braking Tip' => 'Use lower gears / B-mode on steep descents',
            'Best Vehicle' => 'Toyota Rush, Honda CR-V, or hybrid with B-mode',
            'Packing' => 'Light jacket, rain shell & grip shoes',
        ],
        'content' => <<<'TXT'
Ascending into Nuwara Eliya rewards drivers with emerald tea slopes, cool air, and historic estate factories, but requires steady gear and brake management.

### Highland Driving Notes
- **Descents:** Avoid riding the service brakes on long downhill stretches; use engine braking or B-mode to prevent fade.
- **Weather & Sightlines:** Expect sudden mist and wet tarmac in the afternoons—dip headlights early and allow extra stopping distance.
TXT
    ],
];
$fallback_by_slug = [];
foreach ($fallback_posts as $fp) {
    $fallback_by_slug[$fp['slug']] = $fp;
}

if (function_exists('has_db_connection') && has_db_connection()) {
    if ($slug !== '') {
        $single_post = db_fetch_one("SELECT * FROM blog_posts WHERE slug = ? AND is_published = 1 LIMIT 1", "s", [$slug]);
    } else {
        $posts = db_fetch_all("SELECT * FROM blog_posts WHERE is_published = 1 ORDER BY id ASC");
    }
}

$normalize_guide_img = function (?string $raw, string $post_slug = '') use ($app_root, $fallback_by_slug): string {
    $raw = trim((string)$raw);
    $raw = ltrim(str_replace('\\', '/', $raw), '/');
    if (strpos($raw, 'assets/images/guides/') === 0) {
        $raw = str_replace('assets/images/guides/', 'assets/images/guide/', $raw);
    }
    $valid_files = [
        'assets/images/guide/guide-1.jpeg',
        'assets/images/guide/guide-2.jpeg',
        'assets/images/guide/guide-3.jpeg',
    ];
    if (in_array($raw, $valid_files, true) && file_exists(__DIR__ . '/' . $raw)) {
        return $app_root . $raw;
    }
    if ($post_slug !== '' && isset($fallback_by_slug[$post_slug])) {
        return $app_root . $fallback_by_slug[$post_slug]['cover_image'];
    }
    return $app_root . 'assets/images/guide/guide-1.jpeg';
};

// Enrich DB post with detailed fallback content if the database text is brief
if ($single_post && isset($fallback_by_slug[$single_post['slug'] ?? ''])) {
    $fb = $fallback_by_slug[$single_post['slug']];
    if (mb_strlen(trim((string)($single_post['content'] ?? ''))) < 350) {
        $single_post['content'] = $fb['content'];
    }
    if (mb_strlen(trim((string)($single_post['excerpt'] ?? ''))) < 80) {
        $single_post['excerpt'] = $fb['excerpt'];
    }
    $single_post['quick_facts'] = $fb['quick_facts'] ?? [];
}

if ($slug !== '' && !$single_post && isset($fallback_by_slug[$slug])) {
    $single_post = $fallback_by_slug[$slug];
}

if (empty($posts) && !$single_post && $slug === '') {
    $posts = $fallback_posts;
}

/**
 * Render simple markdown-like guide text into clean HTML blocks (safe escaping).
 */
function swiftdrive_render_guide_content(string $text): string {
    $lines = preg_split("/\r\n|\n|\r/", trim($text));
    $html = '';
    $in_ul = false;
    $in_ol = false;

    $format_inline = function (string $s): string {
        $s = htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace('/`([^`]+)`/', '<code class="bg-light px-1 rounded text-primary">$1</code>', $s);
        return $s;
    };

    $close_lists = function () use (&$html, &$in_ul, &$in_ol): void {
        if ($in_ul) { $html .= "</ul>\n"; $in_ul = false; }
        if ($in_ol) { $html .= "</ol>\n"; $in_ol = false; }
    };

    foreach ($lines as $raw_line) {
        $line = trim($raw_line);
        if ($line === '') {
            $close_lists();
            continue;
        }
        if (str_starts_with($line, '### ')) {
            $close_lists();
            $html .= '<h3 class="fw-bold mt-4 mb-2 fs-5" style="color: #0f3b57;">' . $format_inline(substr($line, 4)) . "</h3>\n";
        } elseif (str_starts_with($line, '- ')) {
            if ($in_ol) { $html .= "</ol>\n"; $in_ol = false; }
            if (!$in_ul) { $html .= "<ul class=\"mb-3 ps-4\" style=\"line-height: 1.75;\">\n"; $in_ul = true; }
            $html .= '<li class="mb-1">' . $format_inline(substr($line, 2)) . "</li>\n";
        } elseif (preg_match('/^\d+\.\s+(.*)$/', $line, $m)) {
            if ($in_ul) { $html .= "</ul>\n"; $in_ul = false; }
            if (!$in_ol) { $html .= "<ol class=\"mb-3 ps-4\" style=\"line-height: 1.75;\">\n"; $in_ol = true; }
            $html .= '<li class="mb-1">' . $format_inline($m[1]) . "</li>\n";
        } else {
            $close_lists();
            $html .= '<p class="mb-3" style="line-height: 1.8;">' . $format_inline($line) . "</p>\n";
        }
    }
    $close_lists();
    return $html;
}

$page_title = $single_post ? ($single_post['title'] . ' - SwiftDrive Guides') : 'Sri Lanka Road Trip & Driving Guides - SwiftDrive';
require_once __DIR__ . '/includes/header.php';
?>

<main class="main-content py-4">
    <div class="container">
        <?php if ($single_post): ?>
            <?php $post_img = $normalize_guide_img($single_post['cover_image'] ?? '', $single_post['slug'] ?? ''); ?>
            <div class="mb-4">
                <a href="guides.php" class="text-decoration-none text-secondary small fw-bold">
                    <i class="bi bi-arrow-left me-1"></i> Back to all guides
                </a>
            </div>
            <article class="bg-white rounded-4 border shadow-sm p-4 p-md-5 mb-5 mx-auto" style="max-width: 880px;">
                <div class="d-flex align-items-center gap-2 mb-3 flex-wrap">
                    <span class="badge bg-warning text-dark fw-bold"><?= htmlspecialchars((string)$single_post['category']) ?></span>
                    <span class="text-muted small">&bull; <?= (int)$single_post['reading_time_mins'] ?> min read</span>
                    <span class="text-muted small">&bull; By <?= htmlspecialchars((string)$single_post['author']) ?></span>
                </div>
                <h1 class="fw-bold mb-3" style="color: #0f3b57; font-size: 2.2rem;"><?= htmlspecialchars((string)$single_post['title']) ?></h1>
                <p class="lead text-secondary mb-4"><?= htmlspecialchars((string)$single_post['excerpt']) ?></p>

                <div class="rounded-3 overflow-hidden mb-4 bg-light" style="max-height: 400px;">
                    <img src="<?= htmlspecialchars($post_img) ?>"
                         alt="<?= htmlspecialchars((string)$single_post['title']) ?>"
                         class="w-100 h-100 object-fit-cover"
                         onerror="this.onerror=null;this.src='<?= htmlspecialchars($app_root) ?>assets/images/hero-1.jpeg';">
                </div>

                <?php if (!empty($single_post['quick_facts'])): ?>
                    <div class="rounded-3 p-3 p-md-4 mb-4" style="background: #f4f8fb; border: 1px solid #dbe6f0;">
                        <div class="text-uppercase fw-bold small mb-2" style="color: #0f3b57; letter-spacing: 0.06em;">
                            <i class="bi bi-info-circle-fill me-1 text-primary"></i> Quick Reference
                        </div>
                        <div class="row g-2">
                            <?php foreach ($single_post['quick_facts'] as $label => $value): ?>
                                <div class="col-sm-6">
                                    <div class="small">
                                        <span class="text-muted fw-semibold"><?= htmlspecialchars((string)$label) ?>:</span>
                                        <span class="text-dark"><?= htmlspecialchars((string)$value) ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="article-body text-dark" style="font-size: 1.03rem;">
                    <?= swiftdrive_render_guide_content((string)$single_post['content']) ?>
                </div>

                <hr class="my-4 text-muted">
                <div class="p-3 bg-light rounded-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <strong class="d-block">Ready to explore Sri Lanka?</strong>
                        <span class="text-secondary small">Reserve a vehicle in Negombo or at BIA Airport today with zero hidden booking charges.</span>
                    </div>
                    <a href="fleet.php" class="btn btn-primary rounded-pill px-4">Browse Fleet</a>
                </div>
            </article>
        <?php else: ?>
            <div class="d-flex justify-content-between align-items-end mb-4">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span style="width: 8px; height: 8px; background-color: #e5933a; border-radius: 50%; display: inline-block;"></span>
                        <span class="text-uppercase fw-bold text-muted small" style="letter-spacing: 0.1em;">TRAVEL &amp; ROUTE KNOWLEDGE</span>
                    </div>
                    <h1 class="fw-bold mb-1" style="font-size: 2.2rem; color: #0f3b57;">Sri Lanka Road Trip Guides</h1>
                    <p class="text-secondary mb-0">Local driving insights, EV charging stations, and airport pickup tips curated by our Negombo fleet team.</p>
                </div>
            </div>
            <div class="row g-4 mb-5">
                <?php foreach ($posts as $idx => $post): ?>
                    <?php
                    $post_slug = (string)($post['slug'] ?? '');
                    $fallback_img = $fallback_posts[$idx]['cover_image'] ?? 'assets/images/guide/guide-1.jpeg';
                    $post_img = $normalize_guide_img($post['cover_image'] ?? $fallback_img, $post_slug);
                    ?>
                    <div class="col-lg-4 col-md-6">
                        <div class="card h-100 border-0 shadow-sm rounded-4 overflow-hidden bg-white d-flex flex-column">
                            <div style="height: 200px; overflow: hidden;" class="position-relative bg-light">
                                <img src="<?= htmlspecialchars($post_img) ?>"
                                     alt="<?= htmlspecialchars((string)$post['title']) ?>"
                                     class="w-100 h-100 object-fit-cover"
                                     onerror="this.onerror=null;this.src='<?= htmlspecialchars($app_root . $fallback_img) ?>';">
                                <span class="badge bg-dark bg-opacity-75 text-white position-absolute top-3 start-3 small">
                                    <?= htmlspecialchars((string)$post['category']) ?>
                                </span>
                            </div>
                            <div class="card-body p-4 d-flex flex-column flex-grow-1">
                                <div class="text-muted small mb-2">
                                    <i class="bi bi-clock me-1"></i> <?= (int)$post['reading_time_mins'] ?> mins read &bull; <?= htmlspecialchars((string)$post['author']) ?>
                                </div>
                                <h4 class="fw-bold mb-2 fs-5" style="color: #0f3b57; line-height: 1.35;">
                                    <a href="guides.php?slug=<?= urlencode($post_slug) ?>" class="text-decoration-none text-dark hover-primary">
                                        <?= htmlspecialchars((string)$post['title']) ?>
                                    </a>
                                </h4>
                                <p class="text-secondary small flex-grow-1">
                                    <?= htmlspecialchars((string)$post['excerpt']) ?>
                                </p>
                                <a href="guides.php?slug=<?= urlencode($post_slug) ?>" class="btn btn-outline-primary btn-sm rounded-pill fw-semibold mt-auto align-self-start">
                                    Read Guide <i class="bi bi-arrow-right ms-1"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

<?php
$sri_lanka_places = [
    [
        'name' => 'Sigiriya Lion Rock',
        'type' => 'Heritage Fortress',
        'region' => 'Cultural Triangle',
        'drive_from_negombo' => '~3.5-4.5 hrs',
        'image' => 'assets/images/guide/location-1.jpeg',
        'summary' => 'Ancient 5th-century rock citadel and water gardens; climb early before midday heat.',
        'guide_slug' => 'sigiriya-lion-rock-route-guide',
    ],
    [
        'name' => 'Ella Nine Arch Bridge',
        'type' => 'Scenic Landmark',
        'region' => 'Hill Country',
        'drive_from_negombo' => '~6-7 hrs',
        'image' => 'assets/images/guide/location-2.jpeg',
        'summary' => 'Colonial viaduct framed by tea hills; stay clear of active train tracks during crossings.',
        'guide_slug' => 'hill-country-tea-trails-kandy-nuwara-eliya-ella',
    ],
    [
        'name' => 'Galle Fort & Lighthouse',
        'type' => 'Coastal Heritage',
        'region' => 'Southern Province',
        'drive_from_negombo' => '~2-3 hrs (E01)',
        'image' => 'assets/images/guide/location-3.jpeg',
        'summary' => 'Walled seaside quarter with rampart sunset walks, cafes, and easy expressway access.',
        'guide_slug' => 'southern-expressway-e01-galle-fort-mirissa-guide',
    ],
    [
        'name' => 'Sri Dalada Maligawa',
        'type' => 'Sacred Temple',
        'region' => 'Central Province (Kandy)',
        'drive_from_negombo' => '~3-3.5 hrs',
        'image' => 'assets/images/guide/location-4.png',
        'summary' => 'Historic lakeside temple complex in Kandy housing the Sacred Tooth Relic; dress modestly and plan around pooja times.',
        'guide_slug' => 'sri-dalada-maligawa-kandy-route-guide',
    ],
    [
        'name' => 'Nuwara Eliya Tea Estates',
        'type' => 'Highland Retreat',
        'region' => 'Central Highlands',
        'drive_from_negombo' => '~5-6 hrs',
        'image' => 'assets/images/guide/location-5.jpeg',
        'summary' => 'Cool mountain switchbacks and factory tours; use engine braking on descents.',
        'guide_slug' => 'nuwara-eliya-tea-estates-route-guide',
    ],
    [
        'name' => 'Yala & Southern Safari Belt',
        'type' => 'Wildlife Reserve',
        'region' => 'Southeast Coast',
        'drive_from_negombo' => '~4.5-5.5 hrs',
        'image' => 'assets/images/guide/location-6.jpeg',
        'summary' => 'Pair coastal highway driving with SUV/4x4 comfort for early-morning park transfers.',
        'guide_slug' => 'yala-national-park-route-guide',
    ],
];
?>
            <section class="mt-5 pt-4 border-top" id="sri-lanka-places">
                <div class="mb-4">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span style="width: 8px; height: 8px; background-color: #0ea5e9; border-radius: 50%; display: inline-block;"></span>
                        <span class="text-uppercase fw-bold text-muted small" style="letter-spacing: 0.1em;">FEATURED DESTINATIONS</span>
                    </div>
                    <h2 class="fw-bold mb-1" style="font-size: 1.75rem; color: #0f3b57;">Sri Lankan Travel Places </h2>
                    <p class="text-secondary mb-0">Explore key destinations by place type, photo preview, and drive time from Negombo.</p>
                </div>

                <div class="row g-4" id="placesGrid">
                    <?php foreach ($sri_lanka_places as $pl): ?>
                        <?php
                        $pl_img_rel = (string)$pl['image'];
                        $pl_img_src = file_exists(__DIR__ . '/' . $pl_img_rel) ? ($app_root . $pl_img_rel) : ($app_root . 'assets/images/guide/guide-1.jpeg');
                        $pl_type = (string)$pl['type'];
                        ?>
                        <div class="col-lg-4 col-md-6">
                            <div class="card h-100 border-0 shadow-sm rounded-4 overflow-hidden bg-white">
                                <div class="position-relative bg-light" style="height: 190px; overflow: hidden;">
                                    <img src="<?= htmlspecialchars($pl_img_src) ?>"
                                         alt="<?= htmlspecialchars($pl['name']) ?> - <?= htmlspecialchars($pl_type) ?>"
                                         class="w-100 h-100 object-fit-cover"
                                         onerror="this.onerror=null;this.src='<?= htmlspecialchars($app_root) ?>assets/images/guide/guide-1.jpeg';">
                                    <span class="badge bg-dark bg-opacity-75 text-white position-absolute bottom-0 end-0 m-3 rounded-pill px-2 py-1 small">
                                        <i class="bi bi-car-front me-1"></i><?= htmlspecialchars($pl['drive_from_negombo']) ?>
                                    </span>
                                </div>
                                <div class="card-body p-4 d-flex flex-column">
                                    <div class="text-uppercase small fw-bold text-primary mb-1"><?= htmlspecialchars($pl['region']) ?></div>
                                    <h3 class="h5 fw-bold mb-2" style="color: #0f3b57;"><?= htmlspecialchars($pl['name']) ?></h3>
                                    <p class="text-secondary small flex-grow-1 mb-3"><?= htmlspecialchars($pl['summary']) ?></p>
                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                        <a href="guides.php?slug=<?= urlencode($pl['guide_slug']) ?>" class="small fw-bold text-decoration-none">
                                            Route Guide <i class="bi bi-arrow-right"></i>
                                        </a>
                                        <a href="fleet.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">Book Ride</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
