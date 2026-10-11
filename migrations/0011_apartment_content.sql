-- 0011 Photos, amenities and details of the apartments (prompt 20, docs/CMS_DESIGN.md sections 3.3-3.5).
--
--   apartment_photos      the gallery of an apartment: photos of the library (table media), in order; the first is the cover.
--                         media is referenced with ON DELETE RESTRICT: a photograph in use can never be deleted.
--   amenities             the catalogue of amenities ("servizi"), Italian and English names, active or not.
--   apartment_amenities   which amenities an apartment has (an amenity in use cannot be deleted: RESTRICT).
--   apartments            floor, "step free" (NULL = not stated, 1 = yes, 0 = no) and row_version (optimistic lock).
--   apartment_translations short_description, the line shown on the cards.
--
-- Nothing here is an invented fact about an apartment: no photo is inserted, no amenity is assigned to any apartment,
-- floor and accessibility are empty. The catalogue is seeded with the amenities the old site listed (swimming pool,
-- parking, terrace or porch, TV, barbecue, pets, electric car charging) as INACTIVE entries: they appear nowhere on the
-- public site until the owner activates and assigns them (prompt 20, decision D1 = B).
--
-- Needs MySQL 8.0.16+ or MariaDB 10.2+ for the CHECK constraints (earlier MySQL accepts but ignores them).

ALTER TABLE apartments
    ADD COLUMN floor VARCHAR(50) NULL AFTER beds,
    ADD COLUMN step_free TINYINT(1) NULL AFTER floor,
    ADD COLUMN row_version INT UNSIGNED NOT NULL DEFAULT 1,
    ADD CONSTRAINT chk_apartments_step_free CHECK (step_free IS NULL OR step_free IN (0, 1));

ALTER TABLE apartment_translations
    ADD COLUMN short_description VARCHAR(160) NULL AFTER description;

CREATE TABLE amenities (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name_it VARCHAR(60) NOT NULL,
    name_en VARCHAR(60) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    row_version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_amenities_name_it (name_it),
    CONSTRAINT chk_amenities_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE apartment_amenities (
    apartment_id INT UNSIGNED NOT NULL,
    amenity_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (apartment_id, amenity_id),
    KEY idx_apartment_amenities_amenity (amenity_id),
    CONSTRAINT fk_apartment_amenities_apartment FOREIGN KEY (apartment_id) REFERENCES apartments (id) ON DELETE CASCADE,
    CONSTRAINT fk_apartment_amenities_amenity FOREIGN KEY (amenity_id) REFERENCES amenities (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE apartment_photos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    apartment_id INT UNSIGNED NOT NULL,
    media_id INT UNSIGNED NOT NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_apartment_photos_pair (apartment_id, media_id),
    KEY idx_apartment_photos_order (apartment_id, sort_order),
    KEY idx_apartment_photos_media (media_id),
    CONSTRAINT fk_apartment_photos_apartment FOREIGN KEY (apartment_id) REFERENCES apartments (id) ON DELETE CASCADE,
    CONSTRAINT fk_apartment_photos_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The catalogue of the old site, INACTIVE until the owner confirms each entry (English labels are provisional).
INSERT INTO amenities (name_it, name_en, is_active, sort_order) VALUES
    ('Piscina', 'Swimming pool', 0, 10),
    ('Posto auto', 'Parking', 0, 20),
    ('Terrazzo o portico', 'Terrace or porch', 0, 30),
    ('Televisione', 'TV', 0, 40),
    ('Barbecue', 'Barbecue', 0, 50),
    ('Animali ammessi', 'Pets allowed', 0, 60),
    ('Ricarica auto elettriche', 'Electric car charging', 0, 70);

INSERT IGNORE INTO schema_migrations (version) VALUES ('0011_apartment_content');
