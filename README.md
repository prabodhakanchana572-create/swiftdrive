# SwiftDrive Rentals (Fixed Build)

Self-drive car rental web application built for **Negombo & BIA Airport, Sri Lanka** using **PHP 8+, MySQLi (prepared statements), Bootstrap 5.3, and Vanilla ES6 JS**.

## What Was Fixed in This Build
- **Security / CSRF:** Added `csrf_field()` and `verify_csrf_token()` checks on `login.php`, `register.php`, `contact.php`, `profile.php`, `booking.php`, `dashboards/staff.php`, and `dashboards/fleet_manage.php`.
- **Authentication:** Removed plaintext password backdoors from `login.php`; added `session_regenerate_id(true)` on login and removed double `htmlspecialchars()` escaping in flash messages.
- **Database Integrity:** Fixed the broken `bind_param` signature in `dashboards/fleet_manage.php` (`"ssisssiddi s"` → `"ssisssiddiss"`).
- **Dynamic Booking Conflicts:** Replaced the hardcoded `vehicle_id == 2` lockout in `booking.php` with a real SQL date-overlap query against `bookings`.
- **Relative Paths:** Fixed `includes/footer.php` asset and navigation URLs using `app_base_url()` so nested dashboard pages load `assets/js/app.js` and footer links correctly.
- **Image Consistency:** Unified vehicle fallback image paths to `assets/images/fleet/...` across `booking.php`, `dashboards/fleet_manage.php`, and `dashboards/customer.php`.

## XAMPP Setup
1. Copy the contents of this folder into `C:\xampp\htdocs\swiftdrive\` (keep your existing `assets/images/` folder, `index.php`, `fleet.php`, `guides.php`, `terms.php`, `assets/css/custom.css`, and `assets/js/app.js`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. In **phpMyAdmin**, import your canonical `sql/swiftdrive.sql` database dump (drop/ignore the duplicate `db.sql`).
4. Ensure seeded user passwords in `users.password_hash` are generated with `password_hash('YourPassword', PASSWORD_DEFAULT)`.
5. Visit `http://localhost/swiftdrive/`.
