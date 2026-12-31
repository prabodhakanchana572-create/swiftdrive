# SwiftDrive Rentals — Operations & Security Documentation

SwiftDrive Rentals is a PHP and MySQL vehicle rental platform supporting Negombo and Bandaranaike International Airport (BIA) dispatch operations. It provides public fleet browsing, reservation checkout with overlap protection, role-based dashboards, inspection settlements, and database-backed rate management.

## Directory Structure

```text
swiftdrive/
├── assets/
│   ├── css/custom.css
│   ├── js/
│   ├── images/
│   └── uploads/
│       ├── .htaccess
│       ├── conditions/
│       └── inspections/
├── config/
│   └── db.php
├── dashboards/
│   ├── admin.php
│   ├── customer.php
│   ├── fleet_manage.php
│   └── staff.php
├── docs/
│   ├── ASSIGNMENT_COVERAGE_MATRIX.md
│   ├── CSE5009_EXCELLENCE_CHECKLIST.md
│   └── UPGRADE_AND_TEST_NOTES.md
├── includes/
│   ├── api_fleet_availability.php
│   ├── api_rates.php
│   ├── auth.php
│   ├── condition_upload.php
│   ├── footer.php
│   ├── header.php
│   ├── image_helper.php
│   ├── inquiry_helper.php
│   ├── live_rates.php
│   ├── rental_calculator.php
│   ├── staff_inquiries_panel.php
│   └── vehicle_availability.php
├── sql/
│   ├── migrations/
│   │   ├── 001_bookings_inspection_and_penalties.sql
│   │   └── 002_rate_settings_seed.sql
│   └── swiftdrive_rentals.sql
├── booking.php
├── contact.php
├── fleet.php
├── guides.php
├── index.php
├── login.php
├── logout.php
├── profile.php
├── register.php
├── rental_calculator.php
└── terms.php
```

## Local Setup (XAMPP)

1. Place the project folder at `C:\xampp\htdocs\swiftdrive`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Create the `swiftdrive_rentals` database in phpMyAdmin or MySQL CLI.
4. Import the schema and migrations in order:
   - `sql/swiftdrive_rentals.sql`
   - `sql/migrations/001_bookings_inspection_and_penalties.sql`
   - `sql/migrations/002_rate_settings_seed.sql`
5. Configure environment variables or defaults in `config/db.php` (`SWIFTDRIVE_DB_HOST`, `SWIFTDRIVE_DB_USER`, `SWIFTDRIVE_DB_PASS`, `SWIFTDRIVE_DB_NAME`).
6. Open `http://localhost/swiftdrive/` in a browser.

## Core Modules & Features

- **Storefront & Policies:** `index.php`, `fleet.php`, `guides.php`, `contact.php`, and `terms.php` render fleet listings, branch information, and dynamic rental/penalty terms.
- **Authentication & RBAC:** `login.php`, `register.php`, `logout.php`, `profile.php`, and `includes/auth.php` manage sessions, role checks (`admin`, `staff`, `fleet_manager`, `customer`), and CSRF tokens.
- **Booking & Conflict Prevention:** `booking.php`, `includes/vehicle_availability.php`, and `includes/api_fleet_availability.php` validate date ranges, prevent overlapping reservations, and synchronize available vehicle units.
- **Live Rate Management:** MySQL `rate_settings` (`id = 1`) serves as the single source of truth via `swiftdrive_load_merged_rates(true)` and `swiftdrive_save_merged_rates()` in `config/db.php`, consumed by `dashboards/admin.php`, `includes/api_rates.php`, `includes/live_rates.php`, and `terms.php`.
- **Staff Dispatch & Settlement:** `dashboards/staff.php`, `assets/js/staff.js`, `includes/rental_calculator.php`, and `includes/condition_upload.php` handle odometer/fuel inspections, grace periods, late fees, condition penalties, and draft persistence.

## Security & Documentation Audit

### Access Control & Session Integrity
- Passwords use `password_hash()` and verification checks.
- Session fixation is mitigated with `session_regenerate_id(true)` on login.
- Protected dashboard and state-changing endpoints enforce role checks and CSRF token validation (`csrf_token()`, `csrf_field()`, `verify_csrf_token()`).
- Local database error details are masked for non-local requests in `config/db.php`.

### Database & Transaction Safety
- Queries use prepared statements via `db_prepare_bind()`, `db_fetch_all()`, `db_fetch_one()`, and `db_execute()`.
- Multi-step updates and booking/unit adjustments support transactional rollback via `db_run_transaction()` and row locking where needed.

### Upload & Web Server Hardening
- Condition and inspection photo uploads validate MIME types (`finfo`), enforce size limits, and store files under randomized names in `assets/uploads/`.
- Script execution inside upload directories is restricted via `assets/uploads/.htaccess` and root `.htaccess` rules.

### Release & Documentation Hygiene
- Remove temporary debug scripts, test artifacts, and nested archives before deployment.
- Keep `docs/` files aligned with the active schema, migrations, and dashboard workflows.
- Verify no legacy file overrides remain active when `rate_settings` is enabled.

## Verification Checks

1. **Rates Propagation:** Update a value in `dashboards/admin.php`, confirm row `id = 1` in `rate_settings`, and verify `includes/api_rates.php` and `terms.php` reflect the change.
2. **Overlap Guard:** Submit a booking in `booking.php`, then attempt an overlapping range for the same vehicle and confirm rejection.
3. **Settlement & Upload:** Complete a return inspection in `dashboards/staff.php` with odometer, fuel percentage, return timestamp, and an image file; verify penalty totals and upload storage.
4. **Role Boundaries:** Confirm unauthenticated visitors redirect to `login.php` and non-admin accounts cannot access `dashboards/admin.php`.