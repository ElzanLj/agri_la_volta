-- 0009 Site settings (prompt 18, docs/CMS_DESIGN.md section 3.1).
--
-- One row (id = 1) with the global settings the owner edits from Admin > Impostazioni: contact
-- details, company data, links, the site-wide notice and the arrival/departure times and house
-- rules shared by all apartments. The row is created EMPTY: every field is NULL and no value is
-- invented here. While a field is empty the public site omits it (contact details fall back to the
-- PUBLIC_* / WHATSAPP_NUMBER environment variables when those are set).
--
-- row_version is the counter used by the "somebody else changed this" check (optimistic lock).
--
-- Needs MySQL 8.0.16+ or MariaDB 10.2+ for the CHECK constraints (earlier MySQL accepts but ignores them).

CREATE TABLE site_settings (
    id TINYINT UNSIGNED NOT NULL,
    phone_landline VARCHAR(30) NULL,
    phone_mobile VARCHAR(30) NULL,
    email VARCHAR(254) NULL,
    address VARCHAR(300) NULL,
    whatsapp VARCHAR(30) NULL,
    phone_hours_it VARCHAR(100) NULL,
    phone_hours_en VARCHAR(100) NULL,
    company_name VARCHAR(200) NULL,
    vat_number CHAR(11) NULL,
    rea_number VARCHAR(30) NULL,
    maps_url VARCHAR(500) NULL,
    tripadvisor_url VARCHAR(500) NULL,
    google_reviews_url VARCHAR(500) NULL,
    instagram_url VARCHAR(500) NULL,
    facebook_url VARCHAR(500) NULL,
    notice_active TINYINT(1) NOT NULL DEFAULT 0,
    notice_text_it VARCHAR(200) NULL,
    notice_text_en VARCHAR(200) NULL,
    notice_until DATE NULL,
    default_check_in_from TIME NULL,
    default_check_in_until TIME NULL,
    default_check_out_until TIME NULL,
    house_rules_it TEXT NULL,
    house_rules_en TEXT NULL,
    row_version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_site_settings_single_row CHECK (id = 1),
    CONSTRAINT chk_site_settings_notice CHECK (notice_active = 0 OR notice_text_it IS NOT NULL),
    CONSTRAINT chk_site_settings_check_in CHECK (
        default_check_in_from IS NULL OR default_check_in_until IS NULL OR default_check_in_from < default_check_in_until
    ),
    CONSTRAINT chk_site_settings_vat CHECK (vat_number IS NULL OR vat_number REGEXP '^[0-9]{11}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO site_settings (id) VALUES (1);

INSERT IGNORE INTO schema_migrations (version) VALUES ('0009_site_settings');
