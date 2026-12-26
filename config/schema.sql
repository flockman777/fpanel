-- FPanel schema v1 (SQLite). Principle: quota in the package, runtime in the domain,
-- all destructive actions go into audit_log, heavy work goes into jobs.

CREATE TABLE IF NOT EXISTS schema_migrations (
  version     TEXT PRIMARY KEY,
  applied_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

-- ============ PACKAGES & USERS ============
CREATE TABLE IF NOT EXISTS packages (
  id                INTEGER PRIMARY KEY,
  name              TEXT NOT NULL UNIQUE,
  max_domains       INTEGER NOT NULL DEFAULT 5,
  max_subdomains    INTEGER NOT NULL DEFAULT 20,
  max_databases     INTEGER NOT NULL DEFAULT 3,
  max_db_users      INTEGER NOT NULL DEFAULT 3,
  max_apps          INTEGER NOT NULL DEFAULT 3,
  max_wp_sites      INTEGER NOT NULL DEFAULT 2,
  max_cron          INTEGER NOT NULL DEFAULT 10,
  max_disk_mb       INTEGER NOT NULL DEFAULT 2048,
  max_bandwidth_mb  INTEGER NOT NULL DEFAULT 10240,
  max_memory_mb     INTEGER NOT NULL DEFAULT 256,
  max_node_apps     INTEGER NOT NULL DEFAULT 1,
  max_python_apps   INTEGER NOT NULL DEFAULT 1,
  php_versions      TEXT NOT NULL DEFAULT '["8.3"]',  -- JSON allow-list
  node_versions     TEXT NOT NULL DEFAULT '["22"]',
  resources         TEXT NOT NULL DEFAULT '{}',      -- JSON toggle: {"email":false,"cron":true}
  is_default        INTEGER NOT NULL DEFAULT 0,
  created_at        TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS users (
  id              INTEGER PRIMARY KEY,
  username        TEXT NOT NULL UNIQUE,
  email           TEXT NOT NULL UNIQUE,
  password_hash   TEXT NOT NULL,
  role            TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('admin','user')),
  status          TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','suspended')),
  package_id      INTEGER REFERENCES packages(id) ON DELETE SET NULL,
  resource_toggles TEXT NOT NULL DEFAULT '{}',
  shell           TEXT NOT NULL DEFAULT '/usr/sbin/nologin',
  totp_secret     TEXT,
  totp_enabled    INTEGER NOT NULL DEFAULT 0,
  ssh_keys        TEXT NOT NULL DEFAULT '[]',        -- JSON
  language        TEXT NOT NULL DEFAULT 'en',
  contact_email   TEXT,
  failed_logins   INTEGER NOT NULL DEFAULT 0,
  locked_until    TEXT,
  last_login_at   TEXT,
  last_login_ip   TEXT,
  created_at      TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at      TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_users_role ON users(role);

-- ============ DOMAIN & RUNTIME ============
-- type determines how nginx serves it: root / fastcgi / proxy_pass
CREATE TABLE IF NOT EXISTS domains (
  id             INTEGER PRIMARY KEY,
  user_id        INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name           TEXT NOT NULL UNIQUE,
  -- Only two types. Node.js and Python are not domain types: they are runtime
  -- apps attached to a domain through runtime_apps.domain_id.
  type           TEXT NOT NULL DEFAULT 'php'
                 CHECK (type IN ('static','php')),
  is_subdomain   INTEGER NOT NULL DEFAULT 0,
  parent_domain  TEXT,
  docroot        TEXT NOT NULL,
  php_version    TEXT,               -- filled in when type=php
  php_ini        TEXT,               -- per-domain php.ini overrides (key=value lines)
  node_version   TEXT,               -- Node version for the attached app
  runtime_port   INTEGER,            -- port of the attached runtime app
  app_id         TEXT,               -- catalog id when deployed from the App Catalog
  status         TEXT NOT NULL DEFAULT 'active'
                 CHECK (status IN ('active','suspended','error')),
  has_wellknown  INTEGER NOT NULL DEFAULT 0,   -- .well-known is not blocked for HTTPS
  ssl_status     TEXT NOT NULL DEFAULT 'none'
                 CHECK (ssl_status IN ('none','pending','active','error','revoked')),
  ssl_issued_at  TEXT,               -- when the certificate was last issued
  ssl_error      TEXT,               -- last error message (shown to the user)
  created_at     TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at     TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_domains_user ON domains(user_id);
CREATE INDEX IF NOT EXISTS ix_domains_port ON domains(runtime_port);

-- ============ DATABASE ============
CREATE TABLE IF NOT EXISTS databases (
  id          INTEGER PRIMARY KEY,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name        TEXT NOT NULL,
  quota_mb    INTEGER NOT NULL DEFAULT 256,
  used_mb     INTEGER NOT NULL DEFAULT 0,
  charset     TEXT NOT NULL DEFAULT 'utf8mb4',
  UNIQUE (name)
);
CREATE INDEX IF NOT EXISTS ix_db_user ON databases(user_id);

CREATE TABLE IF NOT EXISTS db_users (
  id            INTEGER PRIMARY KEY,
  database_id   INTEGER NOT NULL REFERENCES databases(id) ON DELETE CASCADE,
  name          TEXT NOT NULL,
  password_hash TEXT NOT NULL,
  host          TEXT NOT NULL DEFAULT 'localhost',
  privileges    TEXT NOT NULL DEFAULT 'ALL PRIVILEGES',
  UNIQUE (database_id, name, host)
);

-- Remote Database Access hosts (per panel account) with comments.
CREATE TABLE IF NOT EXISTS remote_db_hosts (
  id         INTEGER PRIMARY KEY,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  host       TEXT NOT NULL,
  comment    TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (user_id, host)
);

-- ============ SSL ============
CREATE TABLE IF NOT EXISTS mail_accounts (
  id           INTEGER PRIMARY KEY,
  user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  domain_id    INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  address      TEXT NOT NULL,
  password_enc TEXT,
  quota_mb     INTEGER NOT NULL DEFAULT 256,
  used_mb      INTEGER NOT NULL DEFAULT 0,
  status       TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','suspended')),
  created_at   TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (address)
);
CREATE TABLE IF NOT EXISTS ssl_certs (
  id           INTEGER PRIMARY KEY,
  domain_id    INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  provider     TEXT NOT NULL DEFAULT 'letsencrypt',
  challenge    TEXT NOT NULL DEFAULT 'dns-01' CHECK (challenge IN ('dns-01','http-01')),
  san          TEXT NOT NULL DEFAULT '',
  status       TEXT NOT NULL DEFAULT 'pending'
               CHECK (status IN ('pending','issuing','active','failed','expired','revoked')),
  cert_path    TEXT,
  key_path     TEXT,
  fullchain_path TEXT,
  auto_renew   INTEGER NOT NULL DEFAULT 1,
  issued_at    TEXT,
  expires_at   TEXT,
  last_error   TEXT,
  created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_ssl_domain ON ssl_certs(domain_id);

-- ============ JOB QUEUE ============
-- Everything slow/heavy MUST go through here, it must not block an HTTP request.
CREATE TABLE IF NOT EXISTS jobs (
  id            INTEGER PRIMARY KEY,
  user_id       INTEGER REFERENCES users(id) ON DELETE CASCADE,
  type          TEXT NOT NULL,
  payload       TEXT NOT NULL DEFAULT '{}',
  status        TEXT NOT NULL DEFAULT 'queued'
                CHECK (status IN ('queued','running','done','failed','cancelled')),
  priority      INTEGER NOT NULL DEFAULT 100,
  attempts      INTEGER NOT NULL DEFAULT 0,
  max_attempts  INTEGER NOT NULL DEFAULT 3,
  progress      INTEGER NOT NULL DEFAULT 0,
  progress_msg  TEXT,
  stdout        TEXT,
  stderr        TEXT,
  exit_code     INTEGER,
  started_at    TEXT,
  finished_at   TEXT,
  created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_jobs_pick ON jobs(status, priority, id);
CREATE INDEX IF NOT EXISTS ix_jobs_user ON jobs(user_id, id DESC);

-- ============ SECURITY & AUDIT ============
CREATE TABLE IF NOT EXISTS sessions (
  id           INTEGER PRIMARY KEY,
  user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash   TEXT NOT NULL UNIQUE,
  -- 'auth' = a real signed-in session. Other kinds (e.g. 'totp') are
  -- intermediate sessions that are not logged in yet.
  kind         TEXT NOT NULL DEFAULT 'auth',
  ip           TEXT,
  user_agent   TEXT,
  created_at   TEXT NOT NULL DEFAULT (datetime('now')),
  last_seen_at TEXT NOT NULL DEFAULT (datetime('now')),
  expires_at   TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_sessions_user ON sessions(user_id);
CREATE INDEX IF NOT EXISTS ix_sessions_exp  ON sessions(expires_at);

CREATE TABLE IF NOT EXISTS login_attempts (
  id        INTEGER PRIMARY KEY,
  ip        TEXT NOT NULL,
  username  TEXT,
  success   INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_attempts ON login_attempts(ip, created_at DESC);

-- One-time login links (magic links generated from the CLI, e.g. to recover
-- access). Only the hash is stored.
CREATE TABLE IF NOT EXISTS login_links (
  id         INTEGER PRIMARY KEY,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  ip_hint    TEXT,
  used_at    TEXT,
  expires_at TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_login_links_user ON login_links (user_id);

-- "Remember this device" tokens. Leaving the password step behind still keeps
-- a per-device token so a stolen session cannot silently spread.
CREATE TABLE IF NOT EXISTS remember_devices (
  id           INTEGER PRIMARY KEY,
  user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash   TEXT NOT NULL UNIQUE,
  ip           TEXT,
  user_agent   TEXT,
  revoked_at   TEXT,
  expires_at   TEXT NOT NULL,
  last_used_at TEXT,
  created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_remember_devices_user ON remember_devices (user_id);

-- Recovery codes for TOTP. The code is stored hashed; a deleted user takes
-- their codes with them (ON DELETE CASCADE).
CREATE TABLE IF NOT EXISTS totp_recovery (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  code_hash  TEXT NOT NULL,
  used_at    TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_totp_recovery_user ON totp_recovery (user_id);

CREATE TABLE IF NOT EXISTS audit_log (
  id          INTEGER PRIMARY KEY,
  actor_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
  actor_name  TEXT NOT NULL DEFAULT 'system',
  action      TEXT NOT NULL,
  target_type TEXT,
  target_id   TEXT,
  ip          TEXT,
  result      TEXT NOT NULL DEFAULT 'ok' CHECK (result IN ('ok','denied','error')),
  meta        TEXT NOT NULL DEFAULT '{}',
  created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_audit_created ON audit_log(id DESC);
CREATE INDEX IF NOT EXISTS ix_audit_actor   ON audit_log(actor_id, id DESC);

-- ============ BACKUP, CRON, APPS ============
CREATE TABLE IF NOT EXISTS backups (
  id          INTEGER PRIMARY KEY,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  domain_id   INTEGER REFERENCES domains(id) ON DELETE CASCADE,
  kind        TEXT NOT NULL CHECK (kind IN ('full','files','db')),
  status      TEXT NOT NULL DEFAULT 'queued'
              CHECK (status IN ('queued','running','done','failed')),
  size_bytes  INTEGER NOT NULL DEFAULT 0,
  path        TEXT,
  keep_forever INTEGER NOT NULL DEFAULT 0,
  error       TEXT,
  created_at  TEXT NOT NULL DEFAULT (datetime('now')),
  finished_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_backup_user ON backups(user_id, id DESC);

CREATE TABLE IF NOT EXISTS cron_jobs (
  id         INTEGER PRIMARY KEY,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name       TEXT NOT NULL,
  command    TEXT NOT NULL,
  schedule   TEXT NOT NULL,           -- 5-field cron
  enabled    INTEGER NOT NULL DEFAULT 1,
  next_run   TEXT,
  last_run   TEXT,
  last_exit  INTEGER,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_cron_next ON cron_jobs(enabled, next_run);

CREATE TABLE IF NOT EXISTS apps_installed (
  id          INTEGER PRIMARY KEY,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  domain_id   INTEGER REFERENCES domains(id) ON DELETE CASCADE,
  app_id      TEXT NOT NULL,
  app_version TEXT,
  state       TEXT NOT NULL DEFAULT 'installed'
              CHECK (state IN ('installing','installed','updating','failed','removing')),
  health      TEXT NOT NULL DEFAULT 'unknown',
  config      TEXT NOT NULL DEFAULT '{}',
  installed_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_apps_user ON apps_installed(user_id);

-- Cache of plugin & theme metadata from api.wordpress.org (pulled by the worker)
CREATE TABLE IF NOT EXISTS catalog_items (
  id            INTEGER PRIMARY KEY,
  kind          TEXT NOT NULL CHECK (kind IN ('plugin','theme')),
  slug          TEXT NOT NULL,
  name          TEXT NOT NULL,
  author        TEXT,
  latest        TEXT,
  versions      TEXT NOT NULL DEFAULT '[]',   -- JSON array, descending
  last_updated  TEXT,
  tested_up_to  TEXT,
  downloads     INTEGER NOT NULL DEFAULT 0,
  active_installs INTEGER NOT NULL DEFAULT 0,
  rating        REAL NOT NULL DEFAULT 0,
  closed        INTEGER NOT NULL DEFAULT 0,
  synced_at     TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (kind, slug)
);

CREATE TABLE IF NOT EXISTS wp_sites (
  id           INTEGER PRIMARY KEY,
  user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  domain_id    INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  core_version TEXT NOT NULL,
  is_staging   INTEGER NOT NULL DEFAULT 0,
  production_id INTEGER REFERENCES wp_sites(id) ON DELETE SET NULL,
  in_dir       TEXT NOT NULL DEFAULT '',
  last_backup_at TEXT,
  created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS wp_templates (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name       TEXT NOT NULL,
  data_json  TEXT NOT NULL DEFAULT '{}',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_wp_user ON wp_sites(user_id);

-- ============ USAGE & ALERTS ============
CREATE TABLE IF NOT EXISTS resource_usage (
  user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  disk_bytes   INTEGER NOT NULL DEFAULT 0,
  bandwidth_bytes INTEGER NOT NULL DEFAULT 0,
  measured_at  TEXT NOT NULL DEFAULT (datetime('now')),
  PRIMARY KEY (user_id)
);

-- Per-domain usage, collected from nginx access logs (see `usage:collect`).
CREATE TABLE IF NOT EXISTS domain_usage (
  domain_id       INTEGER PRIMARY KEY,
  measured_at     TEXT NOT NULL DEFAULT (datetime('now')),
  disk_bytes      INTEGER NOT NULL DEFAULT 0,
  bandwidth_bytes INTEGER NOT NULL DEFAULT 0,
  requests        INTEGER NOT NULL DEFAULT 0,
  errors_4xx      INTEGER NOT NULL DEFAULT 0,
  errors_5xx      INTEGER NOT NULL DEFAULT 0,
  log_updated_at  TEXT,
  top_paths       TEXT NOT NULL DEFAULT '[]'
);

CREATE TABLE IF NOT EXISTS alerts (
  id         INTEGER PRIMARY KEY,
  user_id    INTEGER REFERENCES users(id) ON DELETE CASCADE,
  severity   TEXT NOT NULL CHECK (severity IN ('info','warn','critical')),
  kind       TEXT NOT NULL,
  message    TEXT NOT NULL,
  action_url TEXT,
  resolved   INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_alerts_open ON alerts(resolved, id DESC);

CREATE TABLE IF NOT EXISTS settings (
  key        TEXT PRIMARY KEY,
  value      TEXT NOT NULL,
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- App runtime per domain (Node.js / Python). One app = one systemd unit
-- fpanel-app-<name>.service; nginx uses the port to proxy to that app.
CREATE TABLE IF NOT EXISTS runtime_apps (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  username TEXT NOT NULL,
  -- Domain where this app is served. ON DELETE CASCADE so the app goes away
  -- with its domain. This column is the source of truth for the runtime, not
  -- domains.type.
  domain_id INTEGER REFERENCES domains(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  kind TEXT NOT NULL,
  root TEXT NOT NULL,
  entry TEXT NOT NULL,
  node_version TEXT,
  port INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'stopped',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_runtime_apps_user_name ON runtime_apps (user_id, name);
CREATE UNIQUE INDEX IF NOT EXISTS idx_runtime_apps_port ON runtime_apps (port);

-- ============ DOMAIN EXTRAS (cPanel: Aliases, Redirects) ============
-- A parked/alias domain: extra names served by the SAME vhost/docroot.
CREATE TABLE IF NOT EXISTS domain_aliases (
  id         INTEGER PRIMARY KEY,
  domain_id  INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  name       TEXT NOT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_domain_aliases_domain ON domain_aliases (domain_id);

-- Path redirects rendered into the vhost. path '/old' is exact,
-- '/old/*' matches the whole /old/ prefix.
CREATE TABLE IF NOT EXISTS domain_redirects (
  id         INTEGER PRIMARY KEY,
  domain_id  INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  path       TEXT NOT NULL,
  target     TEXT NOT NULL,
  code       INTEGER NOT NULL DEFAULT 301,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_domain_redirects_domain ON domain_redirects (domain_id);

-- Directory privacy (password-protected folders). `file` is the htpasswd path
-- written by the panel; nginx reads it through auth_basic_user_file.
CREATE TABLE IF NOT EXISTS dir_privacy (
  id         INTEGER PRIMARY KEY,
  domain_id  INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  path       TEXT NOT NULL,
  user       TEXT NOT NULL,
  hash       TEXT NOT NULL,
  file       TEXT NOT NULL,
  label      TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (domain_id, path, user)
);
CREATE INDEX IF NOT EXISTS idx_dir_privacy_domain ON dir_privacy (domain_id);

-- FTP accounts (pure-ftpd virtual users, chrooted to the account home).
CREATE TABLE IF NOT EXISTS ftp_accounts (
  id         INTEGER PRIMARY KEY,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name       TEXT NOT NULL UNIQUE,
  home       TEXT NOT NULL,
  domain_id  INTEGER REFERENCES domains(id) ON DELETE SET NULL,
  rel_dir    TEXT NOT NULL DEFAULT '',
  quota_mb   INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_ftp_accounts_user ON ftp_accounts (user_id);

-- Web Disk accounts (WebDAV, port 2078). The primary account is the panel
-- user; additional accounts map a login like sales@example.com to a folder.
CREATE TABLE IF NOT EXISTS webdisk_accounts (
  id          INTEGER PRIMARY KEY,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name        TEXT NOT NULL UNIQUE,
  domain_id   INTEGER REFERENCES domains(id) ON DELETE SET NULL,
  rel_dir     TEXT NOT NULL,
  permissions TEXT NOT NULL DEFAULT 'rw' CHECK (permissions IN ('rw','ro')),
  password_hash TEXT NOT NULL DEFAULT '',
  created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_webdisk_accounts_user ON webdisk_accounts (user_id);

-- Authoritative DNS (NSD) — Zone Editor data. The zone file is generated
-- from dns_records on every change.
CREATE TABLE IF NOT EXISTS dns_zones (
  id         INTEGER PRIMARY KEY,
  name       TEXT NOT NULL UNIQUE,
  ip         TEXT NOT NULL,
  serial     INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS dns_records (
  id         INTEGER PRIMARY KEY,
  zone_id    INTEGER NOT NULL REFERENCES dns_zones(id) ON DELETE CASCADE,
  name       TEXT NOT NULL,
  type       TEXT NOT NULL,
  content    TEXT NOT NULL,
  ttl        INTEGER NOT NULL DEFAULT 300,
  priority   INTEGER,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_dns_records_zone ON dns_records (zone_id, name, type);

-- Per-domain feature toggles (Force HTTPS, CSP, hotlink, XML-RPC block, autoindex).
CREATE TABLE IF NOT EXISTS domain_features (
  domain_id    INTEGER PRIMARY KEY REFERENCES domains(id) ON DELETE CASCADE,
  force_https  INTEGER NOT NULL DEFAULT 1,
  csp          INTEGER NOT NULL DEFAULT 0,
  hotlink      INTEGER NOT NULL DEFAULT 0,
  xmlrpc_block INTEGER NOT NULL DEFAULT 0,
  autoindex    INTEGER NOT NULL DEFAULT 0,
  page_cache   INTEGER NOT NULL DEFAULT 0
);

-- API tokens (used by Dynamic DNS and future integrations). Only hashes stored.
-- Per-domain security headers configured from the Security Headers page.
CREATE TABLE IF NOT EXISTS domain_security_headers (
  domain_id    INTEGER PRIMARY KEY REFERENCES domains(id) ON DELETE CASCADE,
  enabled_json TEXT NOT NULL DEFAULT '[]',
  values_json  TEXT NOT NULL DEFAULT '{}',
  updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS api_tokens (
  id           INTEGER PRIMARY KEY,
  user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name         TEXT NOT NULL,
  token_hash   TEXT NOT NULL UNIQUE,
  created_at   TEXT NOT NULL DEFAULT (datetime('now')),
  last_used_at TEXT,
  expires_at   TEXT
);

-- Hotlink Protection per-domain settings.
CREATE TABLE IF NOT EXISTS hotlink_settings (
  domain_id      INTEGER PRIMARY KEY REFERENCES domains(id) ON DELETE CASCADE,
  urls           TEXT NOT NULL DEFAULT '',
  extensions     TEXT NOT NULL DEFAULT 'jpg,jpeg,gif,png,bmp',
  allow_direct   INTEGER NOT NULL DEFAULT 0,
  redirect_url   TEXT NOT NULL DEFAULT '',
  updated_at     TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Leech Protection rules (login rate limit + redirect) and login log.
CREATE TABLE IF NOT EXISTS leech_rules (
  id                 INTEGER PRIMARY KEY,
  domain_id          INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  path               TEXT NOT NULL DEFAULT '',
  max_logins         INTEGER NOT NULL DEFAULT 4,
  redirect_url       TEXT NOT NULL DEFAULT '',
  alert_email        TEXT NOT NULL DEFAULT '',
  disable_compromised INTEGER NOT NULL DEFAULT 0,
  enabled            INTEGER NOT NULL DEFAULT 1,
  created_at         TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (domain_id, path)
);
CREATE TABLE IF NOT EXISTS leech_logins (
  id         INTEGER PRIMARY KEY,
  rule_id    INTEGER NOT NULL REFERENCES leech_rules(id) ON DELETE CASCADE,
  username   TEXT NOT NULL,
  ip         TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_leech_login ON leech_logins (rule_id, username, created_at);
CREATE INDEX IF NOT EXISTS idx_api_tokens_user ON api_tokens (user_id);

-- PostgreSQL databases (cPanel: Databases > PostgreSQL Databases)
CREATE TABLE IF NOT EXISTS pg_databases (
  id         INTEGER PRIMARY KEY,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name       TEXT NOT NULL,
  dbname     TEXT NOT NULL UNIQUE,
  dbuser     TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_pg_databases_user ON pg_databases (user_id);

-- Git Deploy: repository + branch deployed to a domain docroot.
CREATE TABLE IF NOT EXISTS git_deploys (
  id             INTEGER PRIMARY KEY,
  domain_id      INTEGER NOT NULL UNIQUE REFERENCES domains(id) ON DELETE CASCADE,
  repo           TEXT NOT NULL,
  branch         TEXT NOT NULL DEFAULT 'main',
  last_deploy_at TEXT,
  last_status    TEXT,
  last_log       TEXT,
  ci_enabled     INTEGER NOT NULL DEFAULT 0,
  webhook_token  TEXT,
  created_at     TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Preferences columns on users (added to fresh installs here; upgrades run
-- ALTER TABLE from db:migrate-prefs).
-- users.language TEXT NOT NULL DEFAULT 'en', users.contact_email TEXT

-- ============ SSL/TLS CERTIFICATES (SSL/TLS Certificates page) ============
-- Certificates known to the panel: Let's Encrypt (mirrored from certbot),
-- uploaded and self-signed bundles. Files for upload/self-signed live under
-- var/ssl; Let's Encrypt files stay in /etc/letsencrypt.
CREATE TABLE IF NOT EXISTS ssl_certificates (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id          INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  name             TEXT NOT NULL DEFAULT '',
  description      TEXT NOT NULL DEFAULT '',
  source           TEXT NOT NULL DEFAULT 'upload',
  provider         TEXT NOT NULL DEFAULT '',
  cert_path        TEXT NOT NULL,
  key_path         TEXT NOT NULL,
  domains          TEXT NOT NULL DEFAULT '',
  issuer           TEXT NOT NULL DEFAULT '',
  key_type         TEXT NOT NULL DEFAULT '',
  serial           TEXT NOT NULL DEFAULT '',
  valid_from       TEXT,
  valid_to         TEXT,
  auto_renew       INTEGER NOT NULL DEFAULT 0,
  letsencrypt_name TEXT,
  created_at       TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at       TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_ssl_cert_le ON ssl_certificates(letsencrypt_name) WHERE letsencrypt_name IS NOT NULL;
CREATE INDEX IF NOT EXISTS ix_ssl_cert_user ON ssl_certificates(user_id);

-- Which certificate is installed on which domain (one SSL host per domain).
CREATE TABLE IF NOT EXISTS ssl_installs (
  domain_id    INTEGER PRIMARY KEY REFERENCES domains(id) ON DELETE CASCADE,
  user_id      INTEGER NOT NULL,
  cert_id      INTEGER REFERENCES ssl_certificates(id) ON DELETE SET NULL,
  cert_path    TEXT NOT NULL,
  key_path     TEXT NOT NULL,
  installed_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_ssl_installs_cert ON ssl_installs(cert_id);

-- Private keys generated from the Keys tab.
CREATE TABLE IF NOT EXISTS ssl_keys (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  description TEXT NOT NULL DEFAULT '',
  key_type    TEXT NOT NULL DEFAULT '',
  key_path    TEXT NOT NULL,
  created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_ssl_keys_user ON ssl_keys(user_id);

-- Certificate Signing Requests generated from the Requests tab.
CREATE TABLE IF NOT EXISTS ssl_csrs (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  domains     TEXT NOT NULL DEFAULT '',
  description TEXT NOT NULL DEFAULT '',
  key_id      INTEGER,
  key_path    TEXT,
  csr_path    TEXT NOT NULL,
  created_at  TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_ssl_csrs_user ON ssl_csrs(user_id);

-- Per-user default key type for certificate/CSR generation.
CREATE TABLE IF NOT EXISTS ssl_settings (
  user_id          INTEGER PRIMARY KEY,
  default_key_type TEXT NOT NULL DEFAULT 'system',
  updated_at       TEXT NOT NULL DEFAULT (datetime('now'))
);

-- ============ BILLING REQUESTS (Billing page) ============
CREATE TABLE IF NOT EXISTS billing_requests (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  kind       TEXT NOT NULL DEFAULT 'other',
  message    TEXT NOT NULL,
  status     TEXT NOT NULL DEFAULT 'open',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS ix_billing_requests_user ON billing_requests(user_id, id DESC);

-- Site Quality Monitoring projects + per-user UI/notification preferences.
CREATE TABLE IF NOT EXISTS site_quality_projects (
  id         INTEGER PRIMARY KEY,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  domain_id  INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  email      TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (user_id, domain_id)
);
CREATE TABLE IF NOT EXISTS user_preferences (
  user_id    INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
  prefs_json TEXT NOT NULL DEFAULT '{}',
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Per-folder directory index mode (Advanced › Indexes).
CREATE TABLE IF NOT EXISTS dir_indexes (
  domain_id  INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
  path       TEXT NOT NULL DEFAULT '',
  index_type TEXT NOT NULL DEFAULT 'inherit' CHECK (index_type IN ('inherit','none','name','name_desc')),
  PRIMARY KEY (domain_id, path)
);
