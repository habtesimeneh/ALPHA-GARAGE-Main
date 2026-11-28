# ALPHA GARAGE — ENVIRONMENT CONFIGURATION GUIDE
## APPLICATION CONFIGURATION, LEAST-PRIVILEGE CREDENTIALS & SECRET MANAGEMENT

**Application:** ALPHA GARAGE (`AutoPro_Garage-main`)  
**Architecture:** Non-committed secrets, environment-variable precedence, least-privilege database separation.

---

## 1. CONFIGURATION LOADING HIERARCHY (ACTUAL BEHAVIOUR)

ALPHA GARAGE does **not** load `.env` files. There is no dotenv parser in `app/bootstrap.php`.
Configuration is resolved per key as follows:

```text
[ PHP-FPM pool env[...] / Apache SetEnv (getenv) ]   <-- highest precedence
                       │
                       ▼
[ app/config/local.php (git-ignored, PHP array) ]
                       │
                       ▼
[ Defaults in app/config/app.php and app/config/database.php ]
                       │
                       ▼
[ Application runtime ]
```

Rules:
- `GMS_DB_*` variables always win over `local.php`.
- `GMS_APP_URL` wins over `local.php['app_url']`.
- `SMTP_*` variables win over `local.php['mail']`.
- `GMS_DEBUG` overrides the `debug` default.
- If no valid database host/port/name/user/pass comes from either source, `database.php`
  throws and the request stops; there is no silent root/blank fallback.
- `.env.example` is a reference list only. Copying it to `.env` has no effect.

`.env` is therefore **not** a supported deployment mechanism; the authoritative options are
`local.php` or PHP-FPM environment injection.

---

## 2. SUPPORTED VARIABLES

### 2.1 Database (web runtime)
| Variable | Required | Notes |
| :--- | :---: | :--- |
| `GMS_DB_HOST` | yes | Use `127.0.0.1` for a TCP connection, matching `database/least_privilege.sql`. Use `localhost` only if the accounts were created as `@'localhost'` for socket auth. |
| `GMS_DB_PORT` | yes | Integer TCP port, normally `3306`. |
| `GMS_DB_NAME` | yes | `garage_management_system` (letters, digits and underscores only). |
| `GMS_DB_USER` | yes | Runtime account `garage_app`; never the migrator or root account. |
| `GMS_DB_PASS` | yes | High-entropy runtime password. |
| `GMS_DB_TZ` | no | Signed offset such as `+03:00`; default `+03:00`. |

### 2.2 Application and outbound mail
| Variable | Required | Notes |
| :--- | :---: | :--- |
| `GMS_DEBUG` | no | Must be `false`/unset in staging and production. |
| `GMS_APP_URL` | yes for e-mail links | Absolute HTTPS base URL without a trailing slash. |
| `GMS_ENCRYPTION_KEY` | recommended | 64 hex characters (32 bytes) for AES-256-GCM. If omitted, `storage/private/encryption.key` is generated; losing it makes encrypted backups unrecoverable. |
| `SMTP_HOST` | for e-mail | SMTP server hostname. |
| `SMTP_PORT` | no | Default `587`. |
| `SMTP_USERNAME` | for e-mail | SMTP user (not `SMTP_USER`). |
| `SMTP_PASSWORD` | for e-mail | SMTP password (not `SMTP_PASS`). |
| `SMTP_FROM_EMAIL` | no | Verified sender address; defaults to `no-reply@<GMS_APP_URL host>`. |
| `SMTP_FROM_NAME` | no | Display name. |
| `SMTP_ENCRYPTION` | no | `tls`, `ssl` or `none`. |

### 2.3 CLI-only variables (never configured in the web pool)
| Variable | Used by | Notes |
| :--- | :--- | :--- |
| `GMS_MIGRATION_DB_USER` | `database/migrate.php` | `garage_migrator`; schema-scoped DDL account. |
| `GMS_MIGRATION_DB_PASS` | `database/migrate.php` | Migration password. |
| `GMS_ADMIN_PASSWORD` | `scripts/create_admin.php` | One-shot bootstrap password. Unset after use. Never pass `--password` on argv. |
| `GMS_MYSQL_DEFAULTS` | `scripts/backup_database.sh` | MySQL option file using `garage_backup`. |
| `GMS_BACKUP_PASSPHRASE_FILE` | backup script | Passphrase file for AES-256-GCM. |
| `GMS_BACKUP_GPG_RECIPIENT` | backup script | Optional asymmetric alternative. |

### 2.4 Test-only variables (must never leak into staging/production)
| Variable | Effect |
| :--- | :--- |
| `GMS_TEST_MODE=1` | Enables test-mode behaviour in `bootstrap.php`. |
| `GMS_STORAGE_PATH` | Redirects storage to a disposable test directory. |
| `GMS_ALLOW_DESTRUCTIVE_TESTS=1` | Allows destructive test fixtures; never set on a real deployment. |

### 2.5 Variables documented elsewhere but not read by the code
`GMS_NAME`, `GMS_TIMEZONE`, `GMS_SESSION_LIFETIME` and `GMS_LOCKOUT_MINUTES` are not read by
the current application. Session idle/absolute timeouts and lockout thresholds are defined in
`app/config/app.php` (`session`, `security`). Do not rely on those environment variables until
config wiring is added and tested.

---

## 3. RECOMMENDED CONFIGURATION METHOD

### 3.1 `app/config/local.php` (portable, no FPM changes)
Create from `app/config/local.php.example`, keep it outside the release (for example
`/var/www/alpha-garage/shared/local.php`) and symlink it into the release:

```php
<?php
return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'name' => 'garage_management_system',
    'user' => 'garage_app',
    'pass' => 'REPLACE_WITH_HIGH_ENTROPY_APP_PASSWORD',
    'tz'   => '+03:00',
    'app_url' => 'https://garage.example.com',
    'mail' => [
        'host' => 'smtp.example.com',
        'port' => 587,
        'user' => 'alerts@garage.example.com',
        'pass' => 'REPLACE_WITH_SMTP_PASSWORD',
        'from_email' => 'no-reply@garage.example.com',
        'from_name'  => 'ALPHA GARAGE',
        'encryption' => 'tls',
    ],
];
```

```bash
sudo chown root:www-data /var/www/alpha-garage/shared/local.php
sudo chmod 640 /var/www/alpha-garage/shared/local.php
```
`app/config/local.php` is git-ignored; the `app/` tree is blocked from web access.

### 3.2 PHP-FPM environment injection (secrets outside the document root)
In `/etc/php/8.3/fpm/pool.d/www.conf`:
```ini
env[GMS_DB_HOST] = 127.0.0.1
env[GMS_DB_PORT] = 3306
env[GMS_DB_NAME] = garage_management_system
env[GMS_DB_USER] = garage_app
env[GMS_DB_PASS] = REPLACE_WITH_HIGH_ENTROPY_APP_PASSWORD
env[GMS_DB_TZ] = +03:00
env[GMS_APP_URL] = https://garage.example.com
env[GMS_DEBUG] = false
env[GMS_ENCRYPTION_KEY] = REPLACE_WITH_64_HEX_CHARACTERS
env[SMTP_HOST] = smtp.example.com
env[SMTP_PORT] = 587
env[SMTP_USERNAME] = alerts@garage.example.com
env[SMTP_PASSWORD] = REPLACE_WITH_SMTP_PASSWORD
env[SMTP_FROM_EMAIL] = no-reply@garage.example.com
```
Then reload FPM and confirm the values actually reach PHP:
```bash
sudo systemctl reload php8.3-fpm
sudo -u www-data php -r 'var_dump(getenv("GMS_DB_HOST"), getenv("GMS_APP_URL"));'
```
FPM's default `clear_env = yes` strips the parent shell environment, so `export` in a shell
profile is **not** sufficient; use the pool `env[...]` entries or `local.php`.

---

## 4. SECRET ROTATION & LEAST-PRIVILEGE PROTOCOLS

1. **Three-account database separation** (`database/least_privilege.sql`):
   - `garage_app`: runtime DML only on the operational tables; no DDL, no `GRANT OPTION`.
     Engine triggers freeze payment financial columns and audit rows.
   - `garage_migrator`: CLI-only schema-scoped DDL/DML for `database/migrate.php`; never
     placed in the web runtime configuration.
   - `garage_backup`: dump-only (`SELECT`, `LOCK TABLES`, `SHOW VIEW`, `TRIGGER`, `EVENT`);
     used through `/etc/mysql/backup.cnf`, not by the application.
2. **Host matching**:
   - The grants are created for `@'127.0.0.1'`. Configure `GMS_DB_HOST=127.0.0.1` and use
     `mysql --protocol=TCP -h 127.0.0.1` for CLI work.
   - If the host must connect over the Unix socket, create a separate matching set of
     `@'localhost'` accounts (or change every host in `least_privilege.sql`) and set
     `GMS_DB_HOST=localhost`. Do not mix a socket client with `127.0.0.1` grants.
3. **Master encryption key**:
   - Provided through `GMS_ENCRYPTION_KEY` or `storage/private/encryption.key` (`0600`,
     `www-data:www-data`, directory denied by `.htaccess`).
   - Keep an offline copy in a password manager; the key is required for backup recovery.
4. **No secrets in version control**:
   - `.gitignore` excludes `.env`, `.env.*`, `app/config/local.php`, `*.key`, backups and
     storage test artifacts.
   - `scripts/create_admin.php` rejects `--password` on argv; use `GMS_ADMIN_PASSWORD` or
     the hidden interactive prompt.
5. **Rotation cadence**:
   - Rotate `garage_app`, `garage_migrator`, `garage_backup` and SMTP secrets on a documented
     schedule or after any suspected exposure; update `local.php`/FPM env and retest login,
     migration and backup before revoking the old secret.

---

## 5. SENSITIVE LOG AND SPOOL HANDLING

Application logs and development spools can contain recipient addresses, phone numbers,
password-reset links and message bodies. Treat them as confidential data.

### 5.1 Runtime permissions
The application now enforces these modes on creation (and re-applies them on write):
| Path | Mode | Contents |
| :--- | :---: | :--- |
| `storage/logs/` | `0700` | `app.log`, `php-error.log` |
| `storage/logs/app.log` | `0600` | Application warnings/errors (PII reduced with `mask_email`/`mask_phone`) |
| `storage/logs/php-error.log` | `0600` | PHP fatal/parse errors |
| `storage/mail_spool/` | `0700` | Development-only RFC822 copies |
| `storage/mail_spool/*.html` | `0600` | Contains reset links; never produced when SMTP succeeds |
| `storage/sms/` | `0700` | SMS dispatch spool |
| `storage/sms/sms_spool.log` | `0600` | Event, masked phone, name/role, message |

Production must still rely on SMTP and a real SMS gateway. A populated `mail_spool` in
production means mail delivery is failing; investigate, then securely delete the spool.

### 5.2 Rotation and retention
Example `/etc/logrotate.d/alpha-garage` (adapt the retention to the approved policy):
```conf
/var/www/alpha-garage/shared/storage/logs/*.log
/var/www/alpha-garage/shared/storage/sms/*.log {
    weekly
    rotate 8
    missingok
    notifempty
    compress
    delaycompress
    copytruncate
    create 0600 www-data www-data
    su www-data www-data
}

/var/log/alpha_garage_backup.log {
    monthly
    rotate 6
    missingok
    notifempty
    compress
    copytruncate
    create 0600 root root
}
```
Mail spools are timestamped files, not a growing log; a daily `tmpwatch`/`find -mtime`
cleanup is safer than logrotate:
```bash
find /var/www/alpha-garage/shared/storage/mail_spool -type f -mtime +7 -delete
```
Review retention with the data owner. If audit obligations require longer retention, move
logs to encrypted, access-controlled storage instead of keeping them indefinitely on the
web host. Never publish logs or spools through the web root; the `storage/.htaccess`
deny rule and the `0700` directory mode are both required.