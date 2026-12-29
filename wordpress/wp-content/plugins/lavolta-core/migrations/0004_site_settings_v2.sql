-- Fase WP 8: codice CIN, marchio nel piè di pagina e immagine della mappa scelti dal pannello.
ALTER TABLE `{{site_settings}}`
  ADD COLUMN `cin_code` varchar(30) DEFAULT NULL,
  ADD COLUMN `footer_mark_media_id` int(10) unsigned DEFAULT NULL,
  ADD COLUMN `map_media_id` int(10) unsigned DEFAULT NULL,
  ADD CONSTRAINT `{{_}}fk_settings_footer_mark` FOREIGN KEY (`footer_mark_media_id`) REFERENCES `{{media}}` (`id`),
  ADD CONSTRAINT `{{_}}fk_settings_map_media` FOREIGN KEY (`map_media_id`) REFERENCES `{{media}}` (`id`);
