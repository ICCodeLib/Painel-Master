-- PAINEL Master v1.3.1 — Banco de Dados Local SQLite (Zero Configuração MySQL no FTP)
-- Licença: MIT

CREATE TABLE IF NOT EXISTS ext_users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'auditor',
  theme_preference TEXT NOT NULL DEFAULT 'system',
  active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at TEXT NULL,
  totp_secret_enc TEXT NULL,
  totp_enabled_at INTEGER NULL,
  totp_last_step INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS ext_installations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  url TEXT NOT NULL,
  mapos_version TEXT NOT NULL DEFAULT '6.0.0',
  responsible TEXT NOT NULL DEFAULT '',
  environment TEXT NOT NULL DEFAULT 'Producao',
  status TEXT NOT NULL DEFAULT 'Ativa',
  base_type VARCHAR(40) NOT NULL DEFAULT 'mapos',
  api_docs_path TEXT NOT NULL DEFAULT '/api/docs/openapi.json',
  api_token_enc TEXT NULL,
  mapos_login_email TEXT NULL,
  mapos_login_pass_enc TEXT NULL,
  mapos_root_path TEXT NULL,
  notes TEXT NULL,
  last_tested_at TEXT NULL,
  last_test_status TEXT NOT NULL DEFAULT 'untested',
  last_test_message TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS ext_modules (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  slug TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  display_name TEXT NULL,
  description TEXT NOT NULL,
  category TEXT NOT NULL DEFAULT 'Customizado',
  author TEXT NOT NULL DEFAULT 'Comunidade MapOS',
  license TEXT NOT NULL DEFAULT 'MIT',
  version TEXT NOT NULL DEFAULT '2.0.0',
  status TEXT NOT NULL DEFAULT 'published',
  connection_status TEXT NOT NULL DEFAULT 'disconnected',
  compatibility_note TEXT NULL,
  manifest_json TEXT NOT NULL,
  config_json TEXT NOT NULL,
  console_json TEXT NULL,
  readme_md TEXT NULL,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS ext_module_deployments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  module_id INTEGER NOT NULL,
  installation_id INTEGER NOT NULL,
  installed_version TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'active',
  connection_status TEXT NOT NULL DEFAULT 'connected',
  compatibility_note TEXT NULL,
  last_backup_uid TEXT NULL,
  deployed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(module_id, installation_id)
);

CREATE TABLE IF NOT EXISTS ext_subscriptions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  installation_id INTEGER NOT NULL UNIQUE,
  client_name TEXT NOT NULL,
  plan_name TEXT NOT NULL DEFAULT 'Profissional',
  monthly_price_cents INTEGER NOT NULL DEFAULT 14900,
  billing_cycle TEXT NOT NULL DEFAULT 'mensal',
  due_day INTEGER NOT NULL DEFAULT 10,
  status TEXT NOT NULL DEFAULT 'em_dia',
  modules_limit INTEGER NOT NULL DEFAULT 10,
  notes TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS ext_invoices (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  subscription_id INTEGER NOT NULL,
  installation_id INTEGER NOT NULL,
  reference_month TEXT NOT NULL,
  amount_cents INTEGER NOT NULL,
  due_date TEXT NOT NULL,
  paid_at TEXT NULL,
  status TEXT NOT NULL DEFAULT 'aberto',
  payment_method TEXT NOT NULL DEFAULT 'PIX',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS ext_backups (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  backup_uid TEXT NOT NULL UNIQUE,
  label TEXT NOT NULL,
  scope TEXT NOT NULL DEFAULT 'full',
  trigger_type TEXT NOT NULL DEFAULT 'manual',
  module_slug TEXT NULL,
  installation_id INTEGER NULL,
  file_name TEXT NOT NULL,
  size_bytes INTEGER NOT NULL DEFAULT 0,
  checksum_sha256 TEXT NOT NULL,
  summary_json TEXT NULL,
  created_by TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS ext_audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  level TEXT NOT NULL DEFAULT 'INFO',
  category TEXT NOT NULL,
  action TEXT NOT NULL,
  message TEXT NOT NULL,
  actor_name TEXT NOT NULL,
  actor_email TEXT NOT NULL,
  actor_role TEXT NOT NULL,
  metadata_json TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_audit_created_at ON ext_audit_logs(created_at);

CREATE TABLE IF NOT EXISTS ext_settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS ext_module_keys (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  installation_id INTEGER NOT NULL,
  module_slug TEXT NOT NULL,
  key_hash TEXT NOT NULL UNIQUE,
  active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_at TEXT NULL,
  last_used_at TEXT NULL
);

-- Telemetria anônima com consentimento (1.6.24m): só recebe ping se o
-- módulo privado mapos-uso-painel-privado estiver ativo; sem IP/UA.
CREATE TABLE IF NOT EXISTS ext_telemetry_installs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  install_id TEXT NOT NULL UNIQUE,
  first_seen TEXT NOT NULL,
  last_seen TEXT NOT NULL,
  panel_version TEXT NOT NULL DEFAULT '',
  server_os TEXT NOT NULL DEFAULT 'other',
  server_kind TEXT NOT NULL DEFAULT 'web',
  php_version TEXT NOT NULL DEFAULT '',
  modules_json TEXT NOT NULL DEFAULT '[]',
  ping_count INTEGER NOT NULL DEFAULT 0,
  rate_window_start TEXT NULL,
  rate_window_count INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_telemetry_last_seen ON ext_telemetry_installs(last_seen);

-- Essenciais do Core: sessões ativas, recuperação de senha, 2FA, trava de login.
CREATE TABLE IF NOT EXISTS ext_user_sessions (
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  session_hash TEXT NOT NULL UNIQUE, ip TEXT NOT NULL DEFAULT '',
  user_agent TEXT NOT NULL DEFAULT '', created_at INTEGER NOT NULL,
  last_seen_at INTEGER NOT NULL, revoked_at INTEGER NULL
);
CREATE TABLE IF NOT EXISTS ext_password_resets (
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  token_hash TEXT NOT NULL UNIQUE, expires_at INTEGER NOT NULL,
  used_at INTEGER NULL, created_ip TEXT NOT NULL DEFAULT '', created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS ext_totp_recovery (
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  code_hash TEXT NOT NULL, used_at INTEGER NULL, created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS ext_auth_attempts (
  id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL DEFAULT '',
  ip TEXT NOT NULL DEFAULT '', success INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL
);
