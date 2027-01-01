-- SwiftDrive Rentals - Fuel Tracker (Depot Refuel Receipts Table)
USE `swiftdrive_rentals`;

CREATE TABLE IF NOT EXISTS `fuel_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED DEFAULT NULL,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `logged_by` INT UNSIGNED DEFAULT NULL,
  `log_type` ENUM('pickup_check', 'return_check', 'depot_refuel') NOT NULL DEFAULT 'depot_refuel',
  `fuel_pct` TINYINT UNSIGNED DEFAULT NULL,
  `liters` DECIMAL(8,2) DEFAULT NULL,
  `cost_lkr` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `station_or_note` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fuel_vehicle` (`vehicle_id`),
  KEY `idx_fuel_booking` (`booking_id`),
  CONSTRAINT `fk_fuel_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fuel_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
