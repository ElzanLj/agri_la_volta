-- 0012 Editable pages and sections (prompt 21, docs/CMS_DESIGN.md section 3.2).
--
--   pages                      the seven FIXED pages of the public site (home, farm, apartments, around, contact, privacy,
--                              cookies): inserted here, never created, renamed or deleted from the admin. The URLs stay in
--                              App\Site\Routes::PATHS. hero_media_id (home only) references media with ON DELETE RESTRICT.
--   page_translations          title, introduction and search-engine texts per language. A row that does not exist, or an
--                              empty column, means "use the text of content/<lang>.php" (nothing is moved into the database).
--   page_sections              the text sections of a page: order, visible or hidden, an optional photograph (RESTRICT) and an
--                              optional external link (https only, text + address together).
--   page_section_translations  title, text and link text per language.
--
-- Nothing is invented: no section is inserted, no title or introduction is written, so with these tables empty the public
-- pages are identical to the ones before this migration. The only data is the list of the seven pages, and the "draft" flag
-- (the notice shown on the privacy and cookie pages) which starts ON for the two legal pages, as it is today (decision of
-- prompt 16, D6).
--
-- Needs MySQL 8.0.16+ or MariaDB 10.2+ for the CHECK constraints (earlier MySQL accepts but ignores them).

CREATE TABLE pages (
    page_key VARCHAR(20) NOT NULL,
    -- Numeric identity, only for the change log (audit_log.entity_id is a number).
    id TINYINT UNSIGNED NOT NULL,
    is_draft TINYINT(1) NOT NULL DEFAULT 0,
    hero_media_id INT UNSIGNED NULL,
    row_version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (page_key),
    UNIQUE KEY uq_pages_id (id),
    KEY idx_pages_hero (hero_media_id),
    CONSTRAINT fk_pages_hero_media FOREIGN KEY (hero_media_id) REFERENCES media (id) ON DELETE RESTRICT,
    CONSTRAINT chk_pages_key CHECK (page_key IN ('home', 'farm', 'apartments', 'around', 'contact', 'privacy', 'cookies')),
    CONSTRAINT chk_pages_draft CHECK (is_draft IN (0, 1) AND (is_draft = 0 OR page_key IN ('privacy', 'cookies'))),
    CONSTRAINT chk_pages_hero CHECK (hero_media_id IS NULL OR page_key = 'home')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pages (page_key, id, is_draft) VALUES
    ('home', 1, 0), ('farm', 2, 0), ('apartments', 3, 0), ('around', 4, 0), ('contact', 5, 0), ('privacy', 6, 1), ('cookies', 7, 1);

CREATE TABLE page_translations (
    page_key VARCHAR(20) NOT NULL,
    locale CHAR(2) NOT NULL,
    title VARCHAR(120) NULL,
    intro VARCHAR(1000) NULL,
    meta_title VARCHAR(120) NULL,
    meta_description VARCHAR(300) NULL,
    PRIMARY KEY (page_key, locale),
    CONSTRAINT fk_page_translations_page FOREIGN KEY (page_key) REFERENCES pages (page_key) ON DELETE CASCADE,
    CONSTRAINT chk_page_translations_locale CHECK (locale IN ('it', 'en'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE page_sections (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    page_key VARCHAR(20) NOT NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    is_visible TINYINT(1) NOT NULL DEFAULT 0,
    media_id INT UNSIGNED NULL,
    link_url VARCHAR(500) NULL,
    row_version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_page_sections_order (page_key, sort_order),
    KEY idx_page_sections_media (media_id),
    CONSTRAINT fk_page_sections_page FOREIGN KEY (page_key) REFERENCES pages (page_key) ON DELETE CASCADE,
    CONSTRAINT fk_page_sections_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE RESTRICT,
    CONSTRAINT chk_page_sections_visible CHECK (is_visible IN (0, 1)),
    CONSTRAINT chk_page_sections_page CHECK (page_key IN ('home', 'farm', 'around', 'privacy', 'cookies'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE page_section_translations (
    section_id INT UNSIGNED NOT NULL,
    locale CHAR(2) NOT NULL,
    title VARCHAR(120) NULL,
    body TEXT NULL,
    link_text VARCHAR(60) NULL,
    PRIMARY KEY (section_id, locale),
    CONSTRAINT fk_page_section_translations_section FOREIGN KEY (section_id) REFERENCES page_sections (id) ON DELETE CASCADE,
    CONSTRAINT chk_page_section_translations_locale CHECK (locale IN ('it', 'en'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0012_pages');
