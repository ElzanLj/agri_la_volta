-- 0014 Booking rules and price-list tools (prompt 23).
--
--   apartments        min_guests_enabled + min_guests: the "at least N people" rule, switched on or off per apartment
--                     (D3 = A). Switching it off keeps the number, so it is valid again when switched on. The people counted
--                     are adults + children, like the capacity (D1 = A, D5 = A). The rule starts ON with 2 people on every
--                     apartment (D3b = A; the owner gave "at least 2 people per apartment" on 2026-10-07).
--   site_settings     min_notice_days (days between today and the arrival; empty = 1, D7 = B), conditions_it/en (cancellation
--                     and payment conditions, D11 = A), tourist_tax_note_it/en (a plain note, no calculation, D12 = A).
--   seasonal_rates,   row_version: the counter of the "somebody else changed this" check (optimistic lock).
--   pricing_rules
--   bookings          row_version and modified_at: a booking changed from the admin says so (modify booking, D13).
--
-- Only the rule above is a value written for the owner; no price, text or condition is inserted. Needs MySQL 8.0.16+ or
-- MariaDB 10.2+ for the CHECK constraints (earlier MySQL accepts but ignores them).

ALTER TABLE apartments
    ADD COLUMN min_guests_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER max_guests,
    ADD COLUMN min_guests TINYINT UNSIGNED NULL AFTER min_guests_enabled,
    ADD CONSTRAINT chk_apartments_min_guests CHECK (
        min_guests_enabled IN (0, 1)
        AND (min_guests_enabled = 0 OR min_guests IS NOT NULL)
        AND (min_guests IS NULL OR min_guests >= 1)
        AND (min_guests IS NULL OR max_guests IS NULL OR min_guests <= max_guests)
    );

UPDATE apartments SET min_guests_enabled = 1, min_guests = 2 WHERE min_guests IS NULL;

ALTER TABLE site_settings
    ADD COLUMN min_notice_days TINYINT UNSIGNED NULL,
    ADD COLUMN conditions_it TEXT NULL,
    ADD COLUMN conditions_en TEXT NULL,
    ADD COLUMN tourist_tax_note_it VARCHAR(300) NULL,
    ADD COLUMN tourist_tax_note_en VARCHAR(300) NULL,
    ADD CONSTRAINT chk_site_settings_min_notice CHECK (min_notice_days IS NULL OR min_notice_days <= 30);

ALTER TABLE seasonal_rates ADD COLUMN row_version INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE pricing_rules ADD COLUMN row_version INT UNSIGNED NOT NULL DEFAULT 1;

ALTER TABLE bookings
    ADD COLUMN row_version INT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN modified_at DATETIME NULL;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0014_booking_rules');
