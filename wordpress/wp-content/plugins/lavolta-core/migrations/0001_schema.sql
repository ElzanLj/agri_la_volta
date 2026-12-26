-- Plugin lavolta-core: schema consolidato (stato finale delle migrazioni 0001-0014 del progetto PHP,
-- che restano nella cronologia Git in migrations/). Generato dal database migrato il 2026-12-26.
-- {{name}} = tabella con il prefisso del sito (wp_lavolta_name); {{_}} = solo il prefisso (nomi delle chiavi
-- esterne, unici in tutto il database). Convenzioni: intervalli [check_in, check_out), importi in centesimi
-- interi, DATETIME in UTC (la connessione del plugin imposta time_zone = '+00:00').
-- La tabella admin non esiste piu': l'account e' un utente WordPress.

CREATE TABLE IF NOT EXISTS `{{schema_migrations}}` (
  `version` varchar(100) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{apartments}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(100) NOT NULL,
  `name` varchar(100) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `management_mode` varchar(20) NOT NULL DEFAULT 'direct',
  `managing_agency` varchar(100) DEFAULT NULL,
  `accepts_online_requests` tinyint(1) NOT NULL DEFAULT 1,
  `max_guests` tinyint(3) unsigned DEFAULT NULL,
  `min_guests_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `min_guests` tinyint(3) unsigned DEFAULT NULL,
  `max_children` tinyint(3) unsigned DEFAULT NULL,
  `max_pets` tinyint(3) unsigned DEFAULT NULL,
  `bedrooms` tinyint(3) unsigned DEFAULT NULL,
  `beds` tinyint(3) unsigned DEFAULT NULL,
  `floor` varchar(50) DEFAULT NULL,
  `step_free` tinyint(1) DEFAULT NULL,
  `check_in_from` time DEFAULT NULL,
  `check_in_until` time DEFAULT NULL,
  `check_out_until` time DEFAULT NULL,
  `indicative_price_cents` int(10) unsigned DEFAULT NULL,
  `sort_order` smallint(6) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_apartments_slug` (`slug`),
  CONSTRAINT `chk_apartments_management_mode` CHECK (`management_mode` in ('direct','agency')),
  CONSTRAINT `chk_apartments_step_free` CHECK (`step_free` is null or `step_free` in (0,1)),
  CONSTRAINT `chk_apartments_min_guests` CHECK (`min_guests_enabled` in (0,1) and (`min_guests_enabled` = 0 or `min_guests` is not null) and (`min_guests` is null or `min_guests` >= 1) and (`min_guests` is null or `max_guests` is null or `min_guests` <= `max_guests`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{apartment_translations}}` (
  `apartment_id` int(10) unsigned NOT NULL,
  `locale` char(2) NOT NULL,
  `description` text DEFAULT NULL,
  `short_description` varchar(160) DEFAULT NULL,
  `rules` text DEFAULT NULL,
  `amenities` text DEFAULT NULL,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` varchar(300) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`apartment_id`,`locale`),
  CONSTRAINT `{{_}}fk_apartment_translations_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_apartment_translations_locale` CHECK (`locale` in ('it','en'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{media}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `file_key` char(32) NOT NULL,
  `width` smallint(5) unsigned NOT NULL,
  `height` smallint(5) unsigned NOT NULL,
  `source_type` varchar(10) NOT NULL,
  `variant_widths` varchar(40) NOT NULL,
  `has_webp` tinyint(1) NOT NULL DEFAULT 0,
  `bytes_total` int(10) unsigned NOT NULL,
  `content_hash` char(64) NOT NULL,
  `alt_it` varchar(150) NOT NULL,
  `alt_en` varchar(150) DEFAULT NULL,
  `credit` varchar(150) DEFAULT NULL,
  `provenance_declared` tinyint(1) NOT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_media_file_key` (`file_key`),
  KEY `idx_media_content_hash` (`content_hash`),
  CONSTRAINT `chk_media_file_key` CHECK (`file_key` regexp '^[0-9a-f]{32}$'),
  CONSTRAINT `chk_media_provenance` CHECK (`provenance_declared` = 1),
  CONSTRAINT `chk_media_source_type` CHECK (`source_type` in ('jpeg','png','webp'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{amenities}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name_it` varchar(60) NOT NULL,
  `name_en` varchar(60) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` smallint(6) NOT NULL DEFAULT 0,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_amenities_name_it` (`name_it`),
  CONSTRAINT `chk_amenities_active` CHECK (`is_active` in (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{apartment_amenities}}` (
  `apartment_id` int(10) unsigned NOT NULL,
  `amenity_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`apartment_id`,`amenity_id`),
  KEY `idx_apartment_amenities_amenity` (`amenity_id`),
  CONSTRAINT `{{_}}fk_apartment_amenities_amenity` FOREIGN KEY (`amenity_id`) REFERENCES `{{amenities}}` (`id`),
  CONSTRAINT `{{_}}fk_apartment_amenities_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{apartment_photos}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `apartment_id` int(10) unsigned NOT NULL,
  `media_id` int(10) unsigned NOT NULL,
  `sort_order` smallint(6) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_apartment_photos_pair` (`apartment_id`,`media_id`),
  KEY `idx_apartment_photos_order` (`apartment_id`,`sort_order`),
  KEY `idx_apartment_photos_media` (`media_id`),
  CONSTRAINT `{{_}}fk_apartment_photos_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{{_}}fk_apartment_photos_media` FOREIGN KEY (`media_id`) REFERENCES `{{media}}` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{booking_requests}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(20) NOT NULL,
  `submission_key` char(64) DEFAULT NULL,
  `apartment_id` int(10) unsigned NOT NULL,
  `check_in` date NOT NULL,
  `check_out` date NOT NULL,
  `adults` tinyint(3) unsigned NOT NULL,
  `children` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `pets` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(254) NOT NULL,
  `phone` varchar(40) NOT NULL,
  `notes` text DEFAULT NULL,
  `locale` char(2) NOT NULL DEFAULT 'it',
  `quoted_total_cents` int(10) unsigned DEFAULT NULL,
  `price_breakdown` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `privacy_accepted_at` datetime NOT NULL,
  `decided_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_booking_requests_reference` (`reference`),
  UNIQUE KEY `uq_booking_requests_submission_key` (`submission_key`),
  KEY `idx_booking_requests_status_created` (`status`,`created_at`),
  KEY `idx_booking_requests_apartment_dates` (`apartment_id`,`check_in`,`check_out`),
  KEY `idx_booking_requests_check_in` (`check_in`),
  CONSTRAINT `{{_}}fk_booking_requests_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`),
  CONSTRAINT `chk_booking_requests_dates` CHECK (`check_out` > `check_in`),
  CONSTRAINT `chk_booking_requests_adults` CHECK (`adults` >= 1),
  CONSTRAINT `chk_booking_requests_status` CHECK (`status` in ('pending','confirmed','rejected','cancelled')),
  CONSTRAINT `chk_booking_requests_locale` CHECK (`locale` in ('it','en')),
  CONSTRAINT `chk_booking_requests_decided_at` CHECK (`status` = 'pending' and `decided_at` is null or `status` <> 'pending' and `decided_at` is not null),
  CONSTRAINT `chk_booking_requests_guests` CHECK (`adults` between 1 and 20 and `children` <= 20 and `pets` <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{bookings}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `apartment_id` int(10) unsigned NOT NULL,
  `booking_request_id` int(10) unsigned DEFAULT NULL,
  `origin` varchar(20) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'confirmed',
  `check_in` date NOT NULL,
  `check_out` date NOT NULL,
  `adults` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `children` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `pets` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `guest_name` varchar(200) NOT NULL,
  `email` varchar(254) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `total_cents` int(10) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancellation_reason` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `modified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bookings_booking_request` (`booking_request_id`),
  KEY `idx_bookings_availability` (`apartment_id`,`status`,`check_in`,`check_out`),
  KEY `idx_bookings_check_in` (`check_in`),
  CONSTRAINT `{{_}}fk_bookings_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`),
  CONSTRAINT `{{_}}fk_bookings_booking_request` FOREIGN KEY (`booking_request_id`) REFERENCES `{{booking_requests}}` (`id`),
  CONSTRAINT `chk_bookings_dates` CHECK (`check_out` > `check_in`),
  CONSTRAINT `chk_bookings_origin` CHECK (`origin` in ('website','phone','email','agency','novasol','other')),
  CONSTRAINT `chk_bookings_status` CHECK (`status` in ('confirmed','cancelled')),
  CONSTRAINT `chk_bookings_cancelled_at` CHECK (`status` = 'cancelled' and `cancelled_at` is not null or `status` <> 'cancelled' and `cancelled_at` is null),
  CONSTRAINT `chk_bookings_guests` CHECK (`adults` between 1 and 20 and `children` <= 20 and `pets` <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{availability_blocks}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `apartment_id` int(10) unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_availability_blocks_apartment_dates` (`apartment_id`,`start_date`,`end_date`),
  CONSTRAINT `{{_}}fk_availability_blocks_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_availability_blocks_dates` CHECK (`end_date` > `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{seasonal_rates}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `apartment_id` int(10) unsigned NOT NULL,
  `label` varchar(100) NOT NULL,
  `label_en` varchar(100) DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `nightly_rate_cents` int(10) unsigned NOT NULL,
  `min_nights` tinyint(3) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_seasonal_rates_apartment_dates` (`apartment_id`,`start_date`,`end_date`),
  CONSTRAINT `{{_}}fk_seasonal_rates_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_seasonal_rates_dates` CHECK (`end_date` > `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{pricing_rules}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `apartment_id` int(10) unsigned DEFAULT NULL,
  `applies_to` varchar(10) NOT NULL,
  `charge_basis` varchar(10) NOT NULL,
  `free_units` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `amount_cents` int(10) unsigned NOT NULL,
  `valid_from` date DEFAULT NULL,
  `valid_to` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` smallint(6) NOT NULL DEFAULT 0,
  `label_it` varchar(100) NOT NULL,
  `label_en` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_pricing_rules_lookup` (`is_active`,`apartment_id`),
  KEY `fk_pricing_rules_apartment` (`apartment_id`),
  CONSTRAINT `{{_}}fk_pricing_rules_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_pricing_rules_applies_to` CHECK (`applies_to` in ('adult','child','pet','stay')),
  CONSTRAINT `chk_pricing_rules_basis` CHECK (`charge_basis` in ('per_night','per_stay')),
  CONSTRAINT `chk_pricing_rules_window` CHECK (`valid_from` is null or `valid_to` is null or `valid_to` > `valid_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{audit_log}}` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `entity_type` varchar(50) NOT NULL,
  `entity_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `summary` varchar(255) DEFAULT NULL,
  `old_values` text DEFAULT NULL,
  `new_values` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_audit_log_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_log_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{rate_limit_hits}}` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `bucket` varchar(50) NOT NULL,
  `key_hash` char(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rate_limit_hits_lookup` (`bucket`,`key_hash`,`created_at`),
  KEY `idx_rate_limit_hits_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{email_outbox}}` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(30) NOT NULL,
  `booking_request_id` int(10) unsigned DEFAULT NULL,
  `booking_id` int(10) unsigned DEFAULT NULL,
  `locale` char(2) NOT NULL DEFAULT 'it',
  `subject` varchar(255) DEFAULT NULL,
  `body` text DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'pending',
  `attempts` smallint(5) unsigned NOT NULL DEFAULT 0,
  `error_code` varchar(40) DEFAULT NULL,
  `error_message` varchar(255) DEFAULT NULL,
  `retryable` tinyint(1) NOT NULL DEFAULT 1,
  `next_attempt_at` datetime DEFAULT NULL,
  `locked_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_email_outbox_due` (`status`,`next_attempt_at`),
  KEY `idx_email_outbox_request` (`booking_request_id`),
  KEY `idx_email_outbox_booking` (`booking_id`),
  CONSTRAINT `{{_}}fk_email_outbox_booking` FOREIGN KEY (`booking_id`) REFERENCES `{{bookings}}` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{{_}}fk_email_outbox_request` FOREIGN KEY (`booking_request_id`) REFERENCES `{{booking_requests}}` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_email_outbox_type` CHECK (`type` in ('new_request_admin','request_confirmed','request_rejected','cancellation')),
  CONSTRAINT `chk_email_outbox_status` CHECK (`status` in ('pending','sending','sent','failed','skipped')),
  CONSTRAINT `chk_email_outbox_locale` CHECK (`locale` in ('it','en')),
  CONSTRAINT `chk_email_outbox_sent_at` CHECK (`status` <> 'sent' or `sent_at` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{site_settings}}` (
  `id` tinyint(3) unsigned NOT NULL,
  `phone_landline` varchar(30) DEFAULT NULL,
  `phone_mobile` varchar(30) DEFAULT NULL,
  `email` varchar(254) DEFAULT NULL,
  `address` varchar(300) DEFAULT NULL,
  `whatsapp` varchar(30) DEFAULT NULL,
  `phone_hours_it` varchar(100) DEFAULT NULL,
  `phone_hours_en` varchar(100) DEFAULT NULL,
  `company_name` varchar(200) DEFAULT NULL,
  `vat_number` char(11) DEFAULT NULL,
  `rea_number` varchar(30) DEFAULT NULL,
  `maps_url` varchar(500) DEFAULT NULL,
  `tripadvisor_url` varchar(500) DEFAULT NULL,
  `google_reviews_url` varchar(500) DEFAULT NULL,
  `instagram_url` varchar(500) DEFAULT NULL,
  `facebook_url` varchar(500) DEFAULT NULL,
  `notice_active` tinyint(1) NOT NULL DEFAULT 0,
  `notice_text_it` varchar(200) DEFAULT NULL,
  `notice_text_en` varchar(200) DEFAULT NULL,
  `notice_until` date DEFAULT NULL,
  `default_check_in_from` time DEFAULT NULL,
  `default_check_in_until` time DEFAULT NULL,
  `default_check_out_until` time DEFAULT NULL,
  `house_rules_it` text DEFAULT NULL,
  `house_rules_en` text DEFAULT NULL,
  `media_quota_mb` smallint(5) unsigned DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `min_notice_days` tinyint(3) unsigned DEFAULT NULL,
  `conditions_it` text DEFAULT NULL,
  `conditions_en` text DEFAULT NULL,
  `tourist_tax_note_it` varchar(300) DEFAULT NULL,
  `tourist_tax_note_en` varchar(300) DEFAULT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `chk_site_settings_single_row` CHECK (`id` = 1),
  CONSTRAINT `chk_site_settings_notice` CHECK (`notice_active` = 0 or `notice_text_it` is not null),
  CONSTRAINT `chk_site_settings_check_in` CHECK (`default_check_in_from` is null or `default_check_in_until` is null or `default_check_in_from` < `default_check_in_until`),
  CONSTRAINT `chk_site_settings_vat` CHECK (`vat_number` is null or `vat_number` regexp '^[0-9]{11}$'),
  CONSTRAINT `chk_site_settings_media_quota` CHECK (`media_quota_mb` is null or `media_quota_mb` between 200 and 20000),
  CONSTRAINT `chk_site_settings_min_notice` CHECK (`min_notice_days` is null or `min_notice_days` <= 30)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{pages}}` (
  `page_key` varchar(20) NOT NULL,
  `id` tinyint(3) unsigned NOT NULL,
  `is_draft` tinyint(1) NOT NULL DEFAULT 0,
  `hero_media_id` int(10) unsigned DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`page_key`),
  UNIQUE KEY `uq_pages_id` (`id`),
  KEY `idx_pages_hero` (`hero_media_id`),
  CONSTRAINT `{{_}}fk_pages_hero_media` FOREIGN KEY (`hero_media_id`) REFERENCES `{{media}}` (`id`),
  CONSTRAINT `chk_pages_key` CHECK (`page_key` in ('home','farm','apartments','around','contact','privacy','cookies')),
  CONSTRAINT `chk_pages_draft` CHECK (`is_draft` in (0,1) and (`is_draft` = 0 or `page_key` in ('privacy','cookies'))),
  CONSTRAINT `chk_pages_hero` CHECK (`hero_media_id` is null or `page_key` = 'home')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{page_translations}}` (
  `page_key` varchar(20) NOT NULL,
  `locale` char(2) NOT NULL,
  `title` varchar(120) DEFAULT NULL,
  `intro` varchar(1000) DEFAULT NULL,
  `meta_title` varchar(120) DEFAULT NULL,
  `meta_description` varchar(300) DEFAULT NULL,
  PRIMARY KEY (`page_key`,`locale`),
  CONSTRAINT `{{_}}fk_page_translations_page` FOREIGN KEY (`page_key`) REFERENCES `{{pages}}` (`page_key`) ON DELETE CASCADE,
  CONSTRAINT `chk_page_translations_locale` CHECK (`locale` in ('it','en'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{page_sections}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `page_key` varchar(20) NOT NULL,
  `sort_order` smallint(6) NOT NULL DEFAULT 0,
  `is_visible` tinyint(1) NOT NULL DEFAULT 0,
  `media_id` int(10) unsigned DEFAULT NULL,
  `link_url` varchar(500) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_page_sections_order` (`page_key`,`sort_order`),
  KEY `idx_page_sections_media` (`media_id`),
  CONSTRAINT `{{_}}fk_page_sections_media` FOREIGN KEY (`media_id`) REFERENCES `{{media}}` (`id`),
  CONSTRAINT `{{_}}fk_page_sections_page` FOREIGN KEY (`page_key`) REFERENCES `{{pages}}` (`page_key`) ON DELETE CASCADE,
  CONSTRAINT `chk_page_sections_visible` CHECK (`is_visible` in (0,1)),
  CONSTRAINT `chk_page_sections_page` CHECK (`page_key` in ('home','farm','around','privacy','cookies'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{{page_section_translations}}` (
  `section_id` int(10) unsigned NOT NULL,
  `locale` char(2) NOT NULL,
  `title` varchar(120) DEFAULT NULL,
  `body` text DEFAULT NULL,
  `link_text` varchar(60) DEFAULT NULL,
  PRIMARY KEY (`section_id`,`locale`),
  CONSTRAINT `{{_}}fk_page_section_translations_section` FOREIGN KEY (`section_id`) REFERENCES `{{page_sections}}` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_page_section_translations_locale` CHECK (`locale` in ('it','en'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
