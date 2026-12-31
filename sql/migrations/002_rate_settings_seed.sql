CREATE TABLE IF NOT EXISTS rate_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    free_km_per_day DOUBLE NOT NULL DEFAULT 110,
    extra_km_rate_lkr DOUBLE NOT NULL DEFAULT 60,
    fuel_penalty_per_pct DOUBLE NOT NULL DEFAULT 350,
    grace_period_mins INT NOT NULL DEFAULT 60,
    late_penalty_per_hour DOUBLE NOT NULL DEFAULT 1500,
    super_cdw_daily_lkr DOUBLE NOT NULL DEFAULT 2500,
    deposit_rate_pct DOUBLE NOT NULL DEFAULT 20,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO rate_settings (
    id, free_km_per_day, extra_km_rate_lkr, fuel_penalty_per_pct,
    grace_period_mins, late_penalty_per_hour, super_cdw_daily_lkr, deposit_rate_pct
) VALUES (1, 110, 60, 250, 60, 1500, 2500, 20)
ON DUPLICATE KEY UPDATE
    free_km_per_day = VALUES(free_km_per_day),
    extra_km_rate_lkr = VALUES(extra_km_rate_lkr),
    fuel_penalty_per_pct = VALUES(fuel_penalty_per_pct),
    grace_period_mins = VALUES(grace_period_mins),
    late_penalty_per_hour = VALUES(late_penalty_per_hour),
    super_cdw_daily_lkr = VALUES(super_cdw_daily_lkr),
    deposit_rate_pct = VALUES(deposit_rate_pct);
