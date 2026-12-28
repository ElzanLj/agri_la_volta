-- Fase WP 6: ogni foto della libreria ha il suo allegato nella libreria media di WordPress (uno a uno).
ALTER TABLE `{{media}}`
  ADD COLUMN `attachment_id` bigint(20) unsigned DEFAULT NULL,
  ADD UNIQUE KEY `uq_media_attachment` (`attachment_id`);
