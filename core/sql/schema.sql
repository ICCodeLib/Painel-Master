-- PAINEL Master v1.3.1 (PHP 7.4-8.4 + MySQLi · Módulo Core Multi-Ambiente MapOS)
-- Licença: MIT

CREATE TABLE IF NOT EXISTS `ext_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('super_admin', 'admin', 'operator', 'auditor') NOT NULL DEFAULT 'auditor',
  `theme_preference` ENUM('system', 'light', 'dark') NOT NULL DEFAULT 'system',
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_login_at` DATETIME NULL,
  `totp_secret_enc` TEXT NULL,
  `totp_enabled_at` BIGINT NULL,
  `totp_last_step` BIGINT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_installations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(140) NOT NULL,
  `url` VARCHAR(255) NOT NULL,
  `mapos_version` VARCHAR(32) NOT NULL DEFAULT '6.0.0',
  `responsible` VARCHAR(120) NOT NULL DEFAULT '',
  `environment` ENUM('Producao', 'Homologacao', 'Desenvolvimento') NOT NULL DEFAULT 'Producao',
  `status` ENUM('Ativa', 'Manutencao', 'Inativa') NOT NULL DEFAULT 'Ativa',
  `base_type` VARCHAR(40) NOT NULL DEFAULT 'mapos',
  `api_docs_path` VARCHAR(120) NOT NULL DEFAULT '/api/docs/openapi.json',
  `api_token_enc` TEXT NULL,
  `mapos_login_email` VARCHAR(180) NULL,
  `mapos_login_pass_enc` TEXT NULL,
  `mapos_root_path` VARCHAR(255) NULL,
  `notes` TEXT NULL,
  `last_tested_at` DATETIME NULL,
  `last_test_status` VARCHAR(20) NOT NULL DEFAULT 'untested',
  `last_test_message` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_modules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(100) NOT NULL UNIQUE,
  `name` VARCHAR(160) NOT NULL,
  `display_name` VARCHAR(120) NULL,
  `description` TEXT NOT NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Customizado',
  `author` VARCHAR(120) NOT NULL DEFAULT 'Comunidade MapOS',
  `license` VARCHAR(40) NOT NULL DEFAULT 'MIT',
  `version` VARCHAR(32) NOT NULL DEFAULT '2.0.0',
  `status` ENUM('published', 'installed', 'disabled') NOT NULL DEFAULT 'published',
  `connection_status` VARCHAR(40) NOT NULL DEFAULT 'disconnected',
  `compatibility_note` TEXT NULL,
  `manifest_json` LONGTEXT NOT NULL,
  `config_json` LONGTEXT NOT NULL,
  `console_json` LONGTEXT NULL,
  `readme_md` LONGTEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_module_deployments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module_id` INT UNSIGNED NOT NULL,
  `installation_id` INT UNSIGNED NOT NULL,
  `installed_version` VARCHAR(32) NOT NULL,
  `status` ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
  `connection_status` VARCHAR(40) NOT NULL DEFAULT 'connected',
  `compatibility_note` TEXT NULL,
  `last_backup_uid` VARCHAR(64) NULL,
  `deployed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_mod_inst` (`module_id`, `installation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_subscriptions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `installation_id` INT UNSIGNED NOT NULL UNIQUE,
  `client_name` VARCHAR(160) NOT NULL,
  `plan_name` ENUM('Basico', 'Profissional', 'Enterprise') NOT NULL DEFAULT 'Profissional',
  `monthly_price_cents` INT UNSIGNED NOT NULL DEFAULT 14900,
  `billing_cycle` ENUM('mensal', 'anual') NOT NULL DEFAULT 'mensal',
  `due_day` TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `status` ENUM('em_dia', 'pendente', 'atrasado', 'suspenso') NOT NULL DEFAULT 'em_dia',
  `modules_limit` SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  `notes` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_invoices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `installation_id` INT UNSIGNED NOT NULL,
  `reference_month` VARCHAR(10) NOT NULL,
  `amount_cents` INT UNSIGNED NOT NULL,
  `due_date` DATE NOT NULL,
  `paid_at` DATETIME NULL,
  `status` ENUM('pago', 'aberto', 'atrasado', 'cancelado') NOT NULL DEFAULT 'aberto',
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'PIX',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_backups` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `backup_uid` VARCHAR(64) NOT NULL UNIQUE,
  `label` VARCHAR(200) NOT NULL,
  `scope` VARCHAR(30) NOT NULL DEFAULT 'full',
  `trigger_type` VARCHAR(30) NOT NULL DEFAULT 'manual',
  `module_slug` VARCHAR(100) NULL,
  `installation_id` INT UNSIGNED NULL,
  `file_name` VARCHAR(160) NOT NULL,
  `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `checksum_sha256` CHAR(64) NOT NULL,
  `summary_json` TEXT NULL,
  `created_by` VARCHAR(160) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_audit_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `level` ENUM('INFO', 'SUCCESS', 'WARN', 'ERROR') NOT NULL DEFAULT 'INFO',
  `category` VARCHAR(40) NOT NULL,
  `action` VARCHAR(80) NOT NULL,
  `message` TEXT NOT NULL,
  `actor_name` VARCHAR(120) NOT NULL,
  `actor_email` VARCHAR(160) NOT NULL,
  `actor_role` VARCHAR(40) NOT NULL,
  `metadata_json` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_settings` (
  `setting_key` VARCHAR(80) PRIMARY KEY,
  `setting_value` TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ext_module_keys` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `installation_id` INT NOT NULL,
  `module_slug` VARCHAR(120) NOT NULL,
  `key_hash` VARCHAR(64) NOT NULL UNIQUE,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_module_keys_installation` (`installation_id`, `module_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Telemetria anônima com consentimento (1.6.24m): só recebe ping se o
-- módulo privado mapos-uso-painel-privado estiver ativo; sem IP/UA.
CREATE TABLE IF NOT EXISTS `ext_telemetry_installs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `install_id` VARCHAR(36) NOT NULL,
  `first_seen` DATETIME NOT NULL,
  `last_seen` DATETIME NOT NULL,
  `panel_version` VARCHAR(32) NOT NULL DEFAULT '',
  `server_os` VARCHAR(16) NOT NULL DEFAULT 'other',
  `server_kind` VARCHAR(16) NOT NULL DEFAULT 'web',
  `php_version` VARCHAR(16) NOT NULL DEFAULT '',
  `modules_json` TEXT NOT NULL,
  `ping_count` BIGINT NOT NULL DEFAULT 0,
  `rate_window_start` DATETIME NULL,
  `rate_window_count` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_telemetry_install` (`install_id`),
  KEY `idx_telemetry_last_seen` (`last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Essenciais do Core: sessões ativas, recuperação de senha, 2FA, trava de login.
CREATE TABLE IF NOT EXISTS `ext_user_sessions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `user_id` INT UNSIGNED NOT NULL,
  `session_hash` CHAR(64) NOT NULL UNIQUE, `ip` VARCHAR(45) NOT NULL DEFAULT '',
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '', `created_at` BIGINT NOT NULL,
  `last_seen_at` BIGINT NOT NULL, `revoked_at` BIGINT NULL,
  PRIMARY KEY (`id`), KEY `idx_user_sessions_user` (`user_id`, `revoked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `ext_password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `user_id` INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL UNIQUE, `expires_at` BIGINT NOT NULL,
  `used_at` BIGINT NULL, `created_ip` VARCHAR(45) NOT NULL DEFAULT '', `created_at` BIGINT NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_password_resets_user` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `ext_totp_recovery` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `user_id` INT UNSIGNED NOT NULL,
  `code_hash` CHAR(64) NOT NULL, `used_at` BIGINT NULL, `created_at` BIGINT NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_totp_recovery_user` (`user_id`, `used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `ext_auth_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `email` VARCHAR(180) NOT NULL DEFAULT '',
  `ip` VARCHAR(45) NOT NULL DEFAULT '', `success` TINYINT(1) NOT NULL DEFAULT 0, `created_at` BIGINT NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_auth_attempts` (`email`, `ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
