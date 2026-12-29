-- Fase WP 8: diritti e punto d'interesse delle foto, video del sito.
ALTER TABLE `{{media}}`
  ADD COLUMN `rights_status` varchar(10) NOT NULL DEFAULT 'verified',
  ADD COLUMN `credit_url` varchar(300) DEFAULT NULL,
  ADD COLUMN `focus` varchar(13) NOT NULL DEFAULT 'center-center',
  ADD CONSTRAINT `chk_media_rights` CHECK (`rights_status` in ('verified','to_verify')),
  ADD CONSTRAINT `chk_media_credit_url` CHECK (`credit_url` like 'https://%'),
  ADD CONSTRAINT `chk_media_focus` CHECK (`focus` regexp '^(left|center|right)-(top|center|bottom)$');

CREATE TABLE `{{videos}}` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `file_key` char(32) NOT NULL,
  `bytes` int(10) unsigned NOT NULL,
  `width` smallint(5) unsigned NOT NULL,
  `height` smallint(5) unsigned NOT NULL,
  `duration_ms` int(10) unsigned NOT NULL,
  `content_hash` char(64) NOT NULL,
  `poster_media_id` int(10) unsigned NOT NULL,
  `label_it` varchar(100) NOT NULL,
  `label_en` varchar(100) DEFAULT NULL,
  `credit` varchar(150) DEFAULT NULL,
  `rights_status` varchar(10) NOT NULL DEFAULT 'verified',
  `provenance_declared` tinyint(1) NOT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_videos_file_key` (`file_key`),
  KEY `idx_videos_content_hash` (`content_hash`),
  CONSTRAINT `chk_videos_file_key` CHECK (`file_key` regexp '^[0-9a-f]{32}$'),
  CONSTRAINT `chk_videos_rights` CHECK (`rights_status` in ('verified','to_verify')),
  CONSTRAINT `chk_videos_provenance` CHECK (`provenance_declared` = 1),
  CONSTRAINT `{{_}}fk_videos_poster` FOREIGN KEY (`poster_media_id`) REFERENCES `{{media}}` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
