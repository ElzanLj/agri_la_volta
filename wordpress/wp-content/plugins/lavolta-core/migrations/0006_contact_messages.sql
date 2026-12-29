-- Fase WP 8: messaggi di "Scriveteci" e campi nuovi delle richieste.
CREATE TABLE `{{contact_messages}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(20) NOT NULL,
  `submission_key` char(64) DEFAULT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(254) NOT NULL,
  `phone` varchar(40) NOT NULL,
  `city` varchar(100) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `check_in` date DEFAULT NULL,
  `check_out` date DEFAULT NULL,
  `adults` tinyint(3) unsigned NOT NULL,
  `children` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `pets` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `children_ages` varchar(80) DEFAULT NULL,
  `apartment_id` int(10) unsigned DEFAULT NULL,
  `message` text DEFAULT NULL,
  `locale` char(2) NOT NULL DEFAULT 'it',
  `privacy_accepted_at` datetime NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'new',
  `handled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `anonymised_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_contact_messages_reference` (`reference`),
  UNIQUE KEY `uq_contact_messages_submission_key` (`submission_key`),
  KEY `idx_contact_messages_status_created` (`status`,`created_at`),
  CONSTRAINT `{{_}}fk_contact_messages_apartment` FOREIGN KEY (`apartment_id`) REFERENCES `{{apartments}}` (`id`),
  CONSTRAINT `chk_contact_messages_dates` CHECK (`check_in` is null and `check_out` is null or `check_in` is not null and `check_out` is not null and `check_out` > `check_in`),
  CONSTRAINT `chk_contact_messages_guests` CHECK (`adults` between 1 and 20 and `children` <= 20 and `pets` <= 10),
  CONSTRAINT `chk_contact_messages_status` CHECK (`status` in ('new','handled')),
  CONSTRAINT `chk_contact_messages_locale` CHECK (`locale` in ('it','en'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `{{booking_requests}}`
  ADD COLUMN `city` varchar(100) DEFAULT NULL AFTER `phone`,
  ADD COLUMN `country` varchar(100) DEFAULT NULL AFTER `city`,
  ADD COLUMN `children_ages` varchar(80) DEFAULT NULL AFTER `pets`;

ALTER TABLE `{{email_outbox}}`
  ADD COLUMN `contact_message_id` int(10) unsigned DEFAULT NULL AFTER `booking_id`,
  ADD CONSTRAINT `{{_}}fk_email_outbox_contact_message` FOREIGN KEY (`contact_message_id`) REFERENCES `{{contact_messages}}` (`id`);

ALTER TABLE `{{email_outbox}}` DROP CONSTRAINT `chk_email_outbox_type`;

ALTER TABLE `{{email_outbox}}`
  ADD CONSTRAINT `chk_email_outbox_type` CHECK (`type` in ('new_request_admin','request_confirmed','request_rejected','cancellation','contact_admin'));
