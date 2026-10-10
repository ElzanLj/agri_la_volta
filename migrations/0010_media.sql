-- 0010 Photo library (prompt 19, docs/CMS_DESIGN.md section 3.3).
--
-- One row per uploaded photograph. The files themselves are NOT in the database:
--   * the "master" (re-encoded JPEG, no EXIF/GPS, long side at most 2400 px) is storage/media/<file_key>.jpg,
--     outside the web root;
--   * the responsive variants are public/media/<aa>/<file_key>-<width>.webp and .jpg (aa = first two
--     characters of the key).
-- file_key is 128 random bits in hexadecimal: no date, no id, nothing taken from the uploaded file name.
-- No photograph is inserted here: the owner uploads them.
--
-- A photograph cannot be linked to apartments or pages yet (prompts 20 and 21 add those tables with
-- ON DELETE RESTRICT, so a photo in use can never be deleted).
--
-- media_quota_mb is the maximum space for photographs (masters + variants), edited in Admin > Impostazioni;
-- NULL means the default (1500 MB, a warning is shown at 80%).
--
-- Needs MySQL 8.0.16+ or MariaDB 10.2+ for the CHECK constraints (earlier MySQL accepts but ignores them).

CREATE TABLE media (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    file_key CHAR(32) NOT NULL,
    -- Size of the master, in pixels.
    width SMALLINT UNSIGNED NOT NULL,
    height SMALLINT UNSIGNED NOT NULL,
    -- Format of the file that was uploaded (the master is always a JPEG).
    source_type VARCHAR(10) NOT NULL,
    -- Comma separated widths of the variants that exist, e.g. "480,800,1200"; has_webp tells whether .webp files exist too.
    variant_widths VARCHAR(40) NOT NULL,
    has_webp TINYINT(1) NOT NULL DEFAULT 0,
    -- Master + all variants, for the space quota.
    bytes_total INT UNSIGNED NOT NULL,
    -- SHA-256 of the uploaded file: to warn "this photo is already in the library".
    content_hash CHAR(64) NOT NULL,
    alt_it VARCHAR(150) NOT NULL,
    alt_en VARCHAR(150) NULL,
    credit VARCHAR(150) NULL,
    provenance_declared TINYINT(1) NOT NULL,
    row_version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_media_file_key (file_key),
    KEY idx_media_content_hash (content_hash),
    CONSTRAINT chk_media_file_key CHECK (file_key REGEXP '^[0-9a-f]{32}$'),
    CONSTRAINT chk_media_provenance CHECK (provenance_declared = 1),
    CONSTRAINT chk_media_source_type CHECK (source_type IN ('jpeg', 'png', 'webp'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE site_settings
    ADD COLUMN media_quota_mb SMALLINT UNSIGNED NULL AFTER house_rules_en,
    ADD CONSTRAINT chk_site_settings_media_quota CHECK (media_quota_mb IS NULL OR media_quota_mb BETWEEN 200 AND 20000);

INSERT IGNORE INTO schema_migrations (version) VALUES ('0010_media');
