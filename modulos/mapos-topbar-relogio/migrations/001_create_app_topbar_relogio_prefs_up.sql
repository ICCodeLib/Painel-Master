CREATE TABLE IF NOT EXISTS `app_topbar_relogio_prefs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'America/Sao_Paulo',
  `show_seconds` TINYINT(1) NOT NULL DEFAULT 1,
  `show_date` TINYINT(1) NOT NULL DEFAULT 1,
  `show_weather` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `app_topbar_relogio_prefs` (`id`, `timezone`, `show_seconds`, `show_date`, `show_weather`)
VALUES (1, 'America/Sao_Paulo', 1, 1, 1);
