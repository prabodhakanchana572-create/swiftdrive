-- SwiftDrive Rentals Full Schema + Return/Mileage/Penalty & Condition Reports
CREATE DATABASE IF NOT EXISTS `swiftdrive_rentals`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `swiftdrive_rentals`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `vehicle_condition_reports`;
DROP TABLE IF EXISTS `reviews`;
DROP TABLE IF EXISTS `inquiries`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `vehicles`;
DROP TABLE IF EXISTS `blog_posts`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `role` ENUM('customer', 'staff', 'fleet_manager', 'admin') NOT NULL DEFAULT 'customer',
  `driving_licence_number` VARCHAR(50) DEFAULT NULL,
  `country` VARCHAR(60) DEFAULT 'Sri Lanka',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_email` (`email`),
  KEY `idx_user_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vehicles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `make` VARCHAR(60) NOT NULL,
  `model` VARCHAR(80) NOT NULL,
  `year` INT UNSIGNED NOT NULL,
  `category` ENUM('economy', 'suv', 'van', 'luxury', 'ev') NOT NULL,
  `transmission` ENUM('Automatic', 'Manual') NOT NULL DEFAULT 'Automatic',
  `fuel_type` ENUM('Hybrid', 'Petrol', 'Diesel', 'Electric') NOT NULL DEFAULT 'Petrol',
  `seats` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `luggage_capacity` TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `price_per_day` DECIMAL(10,2) NOT NULL,
  `price_per_week` DECIMAL(10,2) NOT NULL,
  `available` TINYINT NOT NULL DEFAULT 1,
  `units_available` INT NOT NULL DEFAULT 1,
  `registration_number` VARCHAR(30) NOT NULL UNIQUE,
  `image_url` VARCHAR(255) NOT NULL,
  `features` TEXT DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vehicle_category` (`category`),
  KEY `idx_vehicle_available` (`available`),
  KEY `idx_vehicle_price` (`price_per_day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bookings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_ref` VARCHAR(20) NOT NULL UNIQUE,
  `user_id` INT UNSIGNED NOT NULL,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `pickup_branch` VARCHAR(80) NOT NULL DEFAULT 'Negombo City Branch',
  `return_branch` VARCHAR(80) NOT NULL DEFAULT 'Negombo City Branch',
  `pickup_date` DATE NOT NULL,
  `return_date` DATE NOT NULL,
  `total_days` INT UNSIGNED NOT NULL,
  `daily_rate` DECIMAL(10,2) NOT NULL,
  `base_amount` DECIMAL(12,2) DEFAULT NULL,
  `deposit_amount` DECIMAL(12,2) DEFAULT NULL,
  `total_amount` DECIMAL(10,2) NOT NULL,
  `payment_method` VARCHAR(40) DEFAULT NULL,
  `driver_licence_number` VARCHAR(50) NOT NULL,
  `booking_status` ENUM('pending', 'confirmed', 'active', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  `payment_status` ENUM('unpaid', 'paid', 'refunded') NOT NULL DEFAULT 'unpaid',
  `special_requests` TEXT DEFAULT NULL,
  `pickup_odometer` INT UNSIGNED DEFAULT NULL,
  `return_odometer` INT UNSIGNED DEFAULT NULL,
  `fuel_level_pickup` TINYINT UNSIGNED DEFAULT 100,
  `fuel_level_return` TINYINT UNSIGNED DEFAULT NULL,
  `actual_return_at` DATETIME DEFAULT NULL,
  `late_hours` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `extra_km` INT NOT NULL DEFAULT 0,
  `mileage_charge_lkr` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `fuel_charge_lkr` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `late_penalty_lkr` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `damage_penalty_lkr` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `condition_penalty_lkr` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `invoice_sent_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_booking_ref` (`booking_ref`),
  KEY `idx_booking_dates` (`pickup_date`, `return_date`),
  CONSTRAINT `fk_booking_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_booking_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vehicle_condition_reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `stage` ENUM('pickup', 'return') NOT NULL DEFAULT 'return',
  `photo_path` VARCHAR(255) NOT NULL,
  `notes` VARCHAR(500) DEFAULT NULL,
  `uploaded_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_booking_stage` (`booking_id`, `stage`),
  KEY `idx_vehicle_stage` (`vehicle_id`, `stage`),
  CONSTRAINT `fk_cond_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cond_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inquiries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `subject` VARCHAR(200) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('new', 'read', 'replied') NOT NULL DEFAULT 'new',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inquiry_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `comment` TEXT NOT NULL,
  `is_approved` TINYINT NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_review_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_review_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `blog_posts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(220) NOT NULL,
  `slug` VARCHAR(220) NOT NULL UNIQUE,
  `excerpt` VARCHAR(350) NOT NULL,
  `content` MEDIUMTEXT NOT NULL,
  `author` VARCHAR(100) NOT NULL DEFAULT 'SwiftDrive Team',
  `cover_image` VARCHAR(255) NOT NULL,
  `category` VARCHAR(50) NOT NULL DEFAULT 'Travel Tips',
  `reading_time_mins` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `is_published` TINYINT NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_blog_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `phone`, `role`, `driving_licence_number`, `country`) VALUES
(1, 'Kapila Wijesinghe (Admin)', 'admin@swiftdrive.lk', '$2y$10$wE0v7VwJ3cQ1L8z9d3H1quY3w7BwM.mB34R9K8iA7E1G6N5o2P4qa', '+94 77 123 4567', 'admin', 'WP-B902188', 'Sri Lanka'),
(2, 'Dilshan Fernando (Staff)', 'staff@swiftdrive.lk', '$2y$10$6R7L6d8v1q2o3p4r5s6t7u8v9w0x1y2z3a4b5c6d7e8f9g0h1i2j3', '+94 71 987 6543', 'staff', 'WP-B884210', 'Sri Lanka'),
(3, 'Nimali Perera (Customer)', 'customer@swiftdrive.lk', '$2y$10$9s8d7f6g5h4j3k2l1m0n9b8v7c6x5z4a3s2d1f0g9h8j7k6l5m4n3', '+94 76 555 1234', 'customer', 'WP-B441902', 'Sri Lanka');

INSERT INTO `vehicles` (`id`, `make`, `model`, `year`, `category`, `transmission`, `fuel_type`, `seats`, `luggage_capacity`, `price_per_day`, `price_per_week`, `available`, `units_available`, `registration_number`, `image_url`, `features`, `description`) VALUES
(1, 'Suzuki', 'WagonR', 2023, 'economy', 'Automatic', 'Hybrid', 4, 2, 6500.00, 39000.00, 1, 4, 'WP-CBL-1290', 'assets/images/fleet/suzuki-wagonr.jpeg', 'Bluetooth, Touchscreen, Eco-Idle, Reverse Camera, Air Conditioning', 'Super-economical Japanese hybrid city hatchback.'),
(2, 'Toyota', 'Corolla Axio', 2022, 'economy', 'Automatic', 'Hybrid', 5, 3, 9500.00, 57000.00, 1, 3, 'WP-CAM-8842', 'assets/images/fleet/toyota-corolla-axio.jpeg', 'Toyota Safety Sense, Lane Assist, Climate Control, Apple CarPlay, Push Start', 'Spacious 5-seater hybrid sedan for Sri Lankan highways and hill routes.'),
(3, 'Toyota', 'Prius Alpha', 2021, 'economy', 'Automatic', 'Hybrid', 5, 4, 11000.00, 66000.00, 1, 2, 'WP-CAH-3319', 'assets/images/fleet/toyota-prius-alpha.jpeg', 'Extended Cargo Space, Smart Key, Cruise Control, Leather Accents, ABS', 'Versatile hybrid station wagon with generous luggage capacity.'),
(4, 'Honda', 'CR-V', 2023, 'suv', 'Automatic', 'Petrol', 5, 4, 18500.00, 111000.00, 1, 2, 'WP-CBA-9012', 'assets/images/fleet/honda-crv.jpeg', 'Panoramic Sunroof, All-Wheel Drive, Honda Sensing, Power Tailgate, 360 Camera', 'Premium modern SUV for long-distance cruising and hill country.'),
(5, 'Toyota', 'Rush', 2023, 'suv', 'Automatic', 'Petrol', 7, 3, 15500.00, 93000.00, 1, 3, 'WP-CBF-4421', 'assets/images/fleet/toyota-rush.jpeg', '7-Seater Configuration, High Ground Clearance, Roof Rails, Rear AC Vents', 'Rugged 7-passenger compact SUV for heritage sites and rural Sri Lanka.'),
(6, 'Toyota', 'Land Cruiser Prado', 2022, 'suv', 'Automatic', 'Diesel', 7, 5, 36000.00, 216000.00, 1, 1, 'WP-KX-5500', 'assets/images/fleet/toyota-land-cruiser-prado.jpeg', 'Full-time 4WD, Multi-Terrain Monitor, Cool Box, Premium JBL Audio', 'Full-size 4WD SUV for safari routes and mountain expeditions.'),
(7, 'Toyota', 'KDH Super GL Van', 2022, 'van', 'Automatic', 'Diesel', 10, 8, 19500.00, 117000.00, 1, 3, 'WP-ND-7821', 'assets/images/fleet/toyota-kdh-van.jpeg', '10 Plush Captain Seats, Dual-Zone AC, Dual Sliding Doors, Large Luggage Bay', 'Trusted 10-seater tourist transport van.'),
(8, 'Nissan', 'Caravan NV350 High Roof', 2021, 'van', 'Automatic', 'Diesel', 12, 10, 22000.00, 132000.00, 1, 2, 'WP-NE-3109', 'assets/images/fleet/nissan-caravan-nv350.jpeg', '12-Seater Layout, High Ceiling Walk-through, Rear Passenger AC', 'Spacious executive shuttle for large tour groups.'),
(9, 'Mercedes-Benz', 'C 200 AMG Line', 2023, 'luxury', 'Automatic', 'Petrol', 5, 3, 27000.00, 162000.00, 1, 2, 'WP-CBD-2299', 'assets/images/fleet/mercedes-benz-c200.jpeg', 'AMG Styling, Ambient Lighting, Burmester Sound, MBUX Navigation', 'Executive saloon for VIP BIA arrivals and resort transfers.'),
(10, 'BMW', '520d M Sport', 2023, 'luxury', 'Automatic', 'Diesel', 5, 4, 32000.00, 192000.00, 1, 1, 'WP-CBE-7711', 'assets/images/fleet/bmw-520d.jpeg', 'Live Cockpit Professional, Harman Kardon Surround, Head-Up Display', 'Executive tourer for expressway and coastal travel.'),
(11, 'Hyundai', 'Ioniq 5 Long Range EV', 2024, 'ev', 'Automatic', 'Electric', 5, 4, 21000.00, 126000.00, 1, 2, 'WP-CBK-6612', 'assets/images/fleet/hyundai-ioniq-5.jpeg', '480km Range, 800V Fast Charging, V2L Outlet, Bose Audio', 'All-electric crossover with fast-charging support.'),
(12, 'MG', 'ZS EV Trophy', 2023, 'ev', 'Automatic', 'Electric', 5, 3, 16000.00, 96000.00, 1, 3, 'WP-CBJ-9943', 'assets/images/fleet/mg-zs-ev.jpeg', '440km Range, Panoramic Sunroof, CCS2 Charger', 'Approachable electric SUV with depot charging pass.'),
(13, 'Nissan', 'Leaf e+ 62kWh', 2022, 'ev', 'Automatic', 'Electric', 5, 3, 13500.00, 81000.00, 1, 2, 'WP-CBI-3301', 'assets/images/fleet/nissan-leaf.jpeg', '385km Range, e-Pedal, ProPILOT Assist', 'All-electric hatchback for Negombo coastal commutes.'),
(14, 'Suzuki', 'Alto 800 LXi', 2022, 'economy', 'Manual', 'Petrol', 4, 2, 5500.00, 33000.00, 1, 4, 'WP-CAY-1928', 'assets/images/fleet/suzuki-alto.jpeg', '5-Speed Manual, Air Conditioning, Power Steering', 'Budget manual runabout for city and coastal lanes.'),
(15, 'Suzuki', 'Jimny AllGrip 4x4', 2023, 'suv', 'Manual', 'Petrol', 4, 2, 17500.00, 105000.00, 1, 2, 'WP-CBG-8314', 'assets/images/fleet/suzuki-jimny.jpeg', '5-Speed Manual 4x4, Low-Range Transfer Gear, Hill Hold', 'Compact 4x4 for highland and adventure trails.'),
(16, 'Toyota', 'HiAce Commuter GL', 2021, 'van', 'Manual', 'Diesel', 12, 8, 18500.00, 111000.00, 1, 3, 'WP-NC-6429', 'assets/images/fleet/toyota-hiace-commuter.jpeg', '5-Speed Manual, 3.0L Turbo Diesel, 12-Seater, Dual AC', 'Heavy-duty manual diesel van for group tours.'),
(17, 'Land Rover', 'Discovery', 2024, 'luxury', 'Automatic', 'Diesel', 7, 5, 38000.00, 228000.00, 1, 2, 'WP-LD-2024', 'assets/images/fleet/land-rover-discovery.jpeg', 'Terrain Response 2, Air Suspension, Meridian Audio, 7-Seat Cabin', 'Flagship luxury 7-seat SUV for executive transfers.'),
(18, 'Tesla', 'Model Y', 2024, 'ev', 'Automatic', 'Electric', 5, 4, 26000.00, 156000.00, 1, 2, 'WP-EV-2024', 'assets/images/fleet/tesla-model-y.jpeg', 'Dual Motor AWD, Glass Roof, Autopilot', 'All-electric performance crossover.');

INSERT INTO `bookings` (`id`, `booking_ref`, `user_id`, `vehicle_id`, `pickup_branch`, `return_branch`, `pickup_date`, `return_date`, `total_days`, `daily_rate`, `base_amount`, `deposit_amount`, `total_amount`, `payment_method`, `driver_licence_number`, `booking_status`, `payment_status`, `special_requests`, `pickup_odometer`, `fuel_level_pickup`) VALUES
(1, 'SWD-2027-0841', 3, 2, 'Negombo City Branch', 'Negombo City Branch', '2027-01-08', '2027-01-17', 9, 9500.00, 85500.00, NULL, 85500.00, NULL, 'WP-B441902', 'pending', 'paid', 'Child safety seat requested.', 45200, 100),
(2, 'SWD-2026-1120', 3, 4, 'BIA Bandaranaike International Airport', 'BIA Bandaranaike International Airport', '2026-12-24', '2026-12-30', 6, 18500.00, 111000.00, NULL, 111000.00, NULL, 'WP-B441902', 'active', 'paid', 'Flight UL 102 arrival.', 28410, 100),
(3, 'SWD-2027-0105', 3, 11, 'Negombo City Branch', 'BIA Bandaranaike International Airport', '2027-02-01', '2027-02-05', 4, 21000.00, 84000.00, NULL, 84000.00, NULL, 'WP-B441902', 'pending', 'unpaid', 'Pre-charge to 100%.', 11200, 100);

INSERT INTO `blog_posts` (`id`, `title`, `slug`, `excerpt`, `content`, `author`, `cover_image`, `category`, `reading_time_mins`, `is_published`) VALUES
(1, 'Essential Guide to Driving in Sri Lanka: Rules, Permits & Negombo Routes', 'driving-in-sri-lanka-rules-permits-negombo', 'Everything international visitors need to know about Sri Lankan driving licences and expressways.', 'Driving in Sri Lanka requires an AAC-endorsed IDP or DMT temporary permit.', 'Kapila Wijesinghe', 'assets/images/guide/guide-1.jpeg', 'Travel Tips', 6, 1),
(2, 'Exploring Sri Lanka in an Electric Vehicle: Charging Map & High-Altitude Range', 'exploring-sri-lanka-electric-vehicle-ev-charging-guide', 'Field test notes with the Hyundai Ioniq 5 and MG ZS EV.', 'Modern EVs handle coastal and highland routes well.', 'Dilshan Fernando', 'assets/images/guide/guide-2.jpeg', 'Green Travel', 5, 1),
(3, 'BIA Airport Pickup vs Negombo City Depot: How Collection Works', 'bia-airport-pickup-vs-negombo-depot-collection', 'How our 24/7 airport meet-and-greet service works.', 'Choose BIA Arrivals meet-and-greet or Negombo City depot.', 'SwiftDrive Concierge', 'assets/images/guide/guide-3.jpeg', 'Guides', 4, 1);

INSERT INTO `inquiries` (`id`, `full_name`, `email`, `phone`, `subject`, `message`, `status`) VALUES
(1, 'Marcus Vance', 'marcus.vance@gmail.com', '+44 7911 123456', 'Toyota KDH Van for 10 Days in March', 'Does the KDH van accommodate 8 luggage bags and 2 surfboards?', 'new'),
(2, 'Sarah Jenkins', 'sarah.j@outlook.com.au', '+61 400 987654', 'IDP endorsement assistance', 'Can you process AAC endorsement before Friday?', 'replied');

INSERT INTO `reviews` (`id`, `booking_id`, `user_id`, `vehicle_id`, `rating`, `comment`, `is_approved`) VALUES
(1, 1, 3, 2, 5, 'Clean Toyota Axio and smooth Negombo handover.', 1),
(2, 2, 3, 4, 5, 'Honda CR-V handled Nuwara Eliya roads effortlessly.', 1),
(3, 3, 3, 11, 5, 'Hyundai Ioniq 5 was great with depot charging support.', 1);

UPDATE `bookings` SET `booking_status` = 'pending' WHERE `booking_status` = 'confirmed';
