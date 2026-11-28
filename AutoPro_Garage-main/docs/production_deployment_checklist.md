# ALPHA GARAGE — Production Deployment Checklist

**Status:** Planning document. Do not execute on production until the change is approved and the High findings in `docs/production_hardening_assessment.md` are closed.  
**Rule:** No step in this checklist authorizes a `DROP DATABASE`, a production restore, an account deletion, or an HSTS change on an unverified host.

Use a change ticket and a maintenance window. Record the operator, date/time, release checksum, database snapshot name, and approval before starting.

---

## 0. Pre-flight gates

- [ ] Release package built with `scripts/build_release_package.php`; SHA-256 sidecar recorded.
- [ ] Package inspected: no `tests/`, `DemoSeeder.php`, `local.php`, `.env`, logs, uploads, private keys, or `database-demo.sql`.
- [ ] Latest encrypted database backup exists, is off-site, and its SHA-256 sidecar verifies.
- [ ] A restore into a disposable scratch database has passed using `docs/backup_restore_procedure.md` (never against production).
- [ ] Staging runs the full integration suite and browser smoke checks on the candidate release.
- [ ] Production `.env` is **not** assumed to work. Choose the supported injection path in §2.
- [ ] Rollback release and previous database snapshot are identified.
- [ ] The person approving the change understands that HSTS and TLS changes affect every hostname.

**Stop if:** the only backup is on the production host, the restore test has not passed, or the deployment requires dropping the live database.

---

## 1. Host, TLS and HSTS

### 1.1 TLS listener

- [ ] Certificate covers every production hostname; chain is complete; private key is mode `0600` and owned by root.
- [ ] Apache `mod_ssl` and `mod_headers` are enabled (both are present in the reviewed MAMP config).
- [ ] Port 443 vhost is enabled; `DocumentRoot` points only to the `public/` directory.
- [ ] Port 80 vhost redirects to HTTPS **before** application routing; do not rely on a PHP redirect.
- [ ] If TLS terminates at a load balancer, the origin firewall accepts traffic only from the balancer, and PHP receives a trusted HTTPS signal.

Example redirect (adapt `ServerName` and paths; do not copy blindly):

```apache
<VirtualHost *:80>
    ServerName garage.example.com
    Redirect permanent / https://garage.example.com/
</VirtualHost>
```

### 1.2 HSTS — only after HTTPS is verified

- [ ] Every hostname that serves the application is verified over HTTPS.
- [ ] No mixed-content or HTTP asset remains (check browser console and `curl`).
- [ ] Start with a short lifetime at the HTTPS vhost:

```apache
Header always set Strict-Transport-Security "max-age=300"
```

- [ ] After an agreed observation period, progress to `max-age=86400`, then `max-age=31536000`.
- [ ] Do **not** add `includeSubDomains` until every subdomain is HTTPS-capable.
- [ ] Do **not** add `preload` without the domain owner’s explicit long-term commitment.
- [ ] Never enable HSTS on the unverified local/staging host.

### 1.3 Verification

```bash
curl -sI http://garage.example.com/ | grep -Ei '^(HTTP|location)'
curl -sI https://garage.example.com/ | grep -Ei '^(HTTP|strict-transport-security)'
openssl s_client -connect garage.example.com:443 -servername garage.example.com </dev/null 2>/dev/null | openssl x509 -noout -subject -issuer -dates
```

- [ ] HTTP returns `301`/`308` to HTTPS; HTTPS returns `200`.
- [ ] HSTS is present on HTTPS responses and absent from the HTTP redirect response as appropriate for the chosen policy.
- [ ] Session cookie is `Secure`, `HttpOnly`, `SameSite=Lax`.
- [ ] Login and one POST form work over HTTPS; no database exception.

---

## 2. Secrets and environment injection

**Do not create or symlink `.env` for the current codebase.** The application does not load it. Use one of the two supported paths below.

### Option A — PHP-FPM pool environment (preferred)

In the pool for the application (example path; adjust version):

```ini
; /etc/php/8.3/fpm/pool.d/alpha-garage.conf
env[GMS_DB_HOST] = 127.0.0.1
env[GMS_DB_PORT] = 3306
env[GMS_DB_NAME] = garage_management_system
env[GMS_DB_USER] = garage_app
env[GMS_DB_PASS] = <APP_DB_PASSWORD>
env[GMS_DB_TZ] = +03:00
env[GMS_APP_URL] = https://garage.example.com
env[GMS_DEBUG] = false
; Mail: exact names read by MailService
env[SMTP_HOST] = smtp.example.com
env[SMTP_PORT] = 587
env[SMTP_USERNAME] = <SMTP_USER>
env[SMTP_PASSWORD] = <SMTP_PASSWORD>
env[SMTP_FROM_EMAIL] = no-reply@garage.example.com
env[SMTP_FROM_NAME] = Alpha Garage
env[SMTP_ENCRYPTION] = tls
```

- [ ] Values are set in the FPM pool, not in a web-accessible file.
- [ ] `php-fpm` is restarted; the pool is the only runtime that sees the secrets.
- [ ] CLI migration credentials (`GMS_MIGRATION_DB_*`) are exported only in the migration shell, never in the web pool.
- [ ] `GMS_DEBUG` is absent or exactly `false`.
- [ ] SMTP is configured so `storage/mail_spool` is not used in production.

### Option B — `app/config/local.php`

Only if FPM environment injection is not available:

```php
<?php
declare(strict_types=1);

return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'name' => 'garage_management_system',
    'user' => 'garage_app',
    'pass' => '<APP_DB_PASSWORD>',
    'tz'   => '+03:00',
    'app_url' => 'https://garage.example.com',
    'mail' => [
        'host' => 'smtp.example.com',
        'port' => 587,
        'username' => '<SMTP_USER>',
        'password' => '<SMTP_PASSWORD>',
        'from_email' => 'no-reply@garage.example.com',
        'from_name' => 'Alpha Garage',
        'encryption' => 'tls',
    ],
];
```

- [ ] File is outside the web root, git-ignored and never committed.
- [ ] Owner is `root`, group is the FPM group, mode `0640`; or owner is the FPM user and mode `0600`.
- [ ] No backup or release archive includes `local.php`.
- [ ] After rotation, restart FPM and re-test login and mail.

### Verification

- [ ] `curl -I https://garage.example.com/login.php` returns `200` and no configuration exception.
- [ ] Controlled staging error shows a generic page, not a stack trace or secret.
- [ ] Password-reset email is delivered by SMTP; no new `mail_spool` file appears.
- [ ] `git ls-files` and `git log --all -- .env app/config/local.php` remain empty for real secret files.

---

## 3. Database provisioning and least privilege

### 3.1 Schema

- [ ] Import **only** `database/database.sql` (and the approved migrations), never `database-demo.sql`.
- [ ] Confirm 35 tables and the audit triggers exist.
- [ ] Do not use the MySQL `root` account for the application.

### 3.2 Correct the grants before applying

The current `database/least_privilege.sql` is missing `sms_logs` and uses `@'localhost'` while the documented DSN is `127.0.0.1`. Apply the reviewed corrections on staging first (do not execute this checklist against production in this phase):

```sql
-- Match the host used by GMS_DB_HOST. Use @'localhost' only for a socket connection.
GRANT SELECT, INSERT, UPDATE ON garage_management_system.sms_logs
  TO 'garage_app'@'127.0.0.1';

-- If the application connects through the local socket as well, create a second,
-- identically scoped account for @'localhost'; do not broaden the TCP account.
```

- [ ] `garage_app` has only table-level DML needed by the application.
- [ ] `garage_app` cannot `DROP`, `ALTER`, `CREATE`, `GRANT`, or access other schemas.
- [ ] `garage_migrator` is used only for CLI migrations and only during the migration window.
- [ ] A dedicated backup account exists with only dump privileges; a restore account is separate.
- [ ] Backup credentials are in a `0600` defaults file outside the web root.

### 3.3 Verification

```sql
SELECT USER(), CURRENT_USER();
SHOW GRANTS FOR 'garage_app'@'127.0.0.1';
SHOW GRANTS FOR 'garage_migrator'@'127.0.0.1';
```

- [ ] `CURRENT_USER()` matches the granted host (not a surprise `@localhost` mismatch).
- [ ] `sms_logs` appears in the runtime grants.
- [ ] `mysqldump --no-data` succeeds with the backup account.
- [ ] A forbidden DDL attempt with the backup account is denied.
- [ ] On staging, send a test SMS and confirm a row is written and the SMS log page loads.

### 3.4 SMS status consistency

- [ ] Decide whether `sms_logs.status` uses `sent`/`queued`/`failed` or adds `delivered`.
- [ ] Align `app/services/SmsService.php` and the schema in one reviewed change.
- [ ] Staging test confirms the latest row has an allowed status and no strict-mode error.

---

## 4. Accounts and RBAC

- [ ] Production starts with no user rows from `database.sql`; no demo, QA, or test accounts.
- [ ] Create the first administrator interactively with `php scripts/create_admin.php` (avoid `--password` on the command line).
- [ ] Verify the account has the intended `administrator`/`super_admin` role and can sign in.
- [ ] Confirm the audit log records the creation.
- [ ] Do not delete or overwrite any existing production account automatically.
- [ ] If recovery is ever needed, `database/recover_admin.php` must refuse while an active administrator exists; use it only under a change ticket.
- [ ] Search for test-only names (`qa_visual_*`, demo usernames) and remove nothing until ownership is confirmed.
- [ ] Require a password change on first login if policy mandates it; recommend MFA for administrators as a follow-up.

**Verification**

```sql
SELECT u.username, r.name AS role_name, u.is_active
FROM users u JOIN roles r ON r.id = u.role_id
ORDER BY u.id;
```

- [ ] Only approved accounts exist.
- [ ] RBAC smoke: each role sees only its permitted pages; an unauthorized role receives `403`, not a blank page or data leak.

---

## 5. Uploads, payment proofs and media

### 5.1 Storage

- [ ] `storage/` is outside the web root; uploads are served only through controllers.
- [ ] Owner is the FPM user; directories `0750` or stricter; files `0640` or stricter.
- [ ] `storage/uploads`, `storage/private`, `storage/logs`, `storage/sms`, `storage/mail_spool` are not web-readable (deny rules plus filesystem permissions).
- [ ] Backup includes encrypted uploads; no plaintext upload copy remains on the host.

### 5.2 Antivirus / content inspection

- [ ] Decide whether ClamAV or an approved scanning service is available before launch.
- [ ] If enabled, scan payment proofs and media before staff access; quarantine infected files.
- [ ] If not enabled, document the residual risk and restrict payment-proof access to the minimum roles.
- [ ] Do not install a new dependency without authorization.

### 5.3 Delivery headers

- [ ] Payment proofs remain authenticated and ownership-checked.
- [ ] PDFs use `Content-Disposition: attachment` unless a documented preview requirement exists.
- [ ] Add `frame-ancestors 'none'` to the proof response CSP; remove `style-src 'unsafe-inline'` if the viewer still works.
- [ ] `X-Content-Type-Options: nosniff` and short private caching remain.

### 5.4 Media streaming

- [ ] Define the policy: public published videos may be unauthenticated; unpublished/private videos require login and permission/ownership.
- [ ] Enforce the policy by looking up the `videos` row before streaming; do not rely on random filenames.
- [ ] Preserve range requests and MIME whitelisting for legitimate playback.

### 5.5 Verification

- [ ] Upload a valid JPEG, PNG, WebP and PDF on staging; payment workflow still completes.
- [ ] Upload the harmless EICAR test file if scanning is enabled; it is rejected/quarantined and audited.
- [ ] Unauthorized proof request returns `403/404`; authorized request downloads/previews correctly.
- [ ] Published/unpublished media tests match the policy; seeking still works.

---

## 6. Backup configuration

- [ ] Encryption is enabled: GPG recipient or passphrase-backed AES-256-GCM. Never allow plaintext backups in production.
- [ ] `GMS_BACKUP_PASSPHRASE_FILE` is root-owned `0600` and stored outside the backup directory; or the GPG private key is escrowed offline.
- [ ] The backup uses the dedicated backup account, not `root` and not a schema-wide administrator.
- [ ] The schedule matches the documented RPO. The current docs claim `< 1 hour` but show a daily 02:00 job; correct one or the other before launch.
- [ ] Encrypted backups and `.sha256` sidecars are copied off-site with immutable/object-lock retention where available.
- [ ] Retention is documented and deletes plaintext temporary files securely; `.hmac` sidecars are included in cleanup.
- [ ] A restore test is scheduled and recorded, not just backup success.

**Verification**

```bash
# Read-only inventory; do not print secrets
ls -l /var/backups/alpha-garage | tail
sha256sum -c <latest>.sha256
# Restore only into a disposable scratch database using the procedure document.
```

- [ ] Latest local and off-site copies exist.
- [ ] Sidecar verifies.
- [ ] Scratch restore passes the checks in `docs/backup_restore_procedure.md`.
- [ ] RTO/RPO from the drill are recorded and match the service objective.

---

## 7. Logging, monitoring and redaction

- [ ] Production SMTP is configured; the development mail spool is not used.
- [ ] `storage/logs`, `storage/sms` and any spool are `0700` directories / `0600` files.
- [ ] Logs do not contain raw passwords, CSRF tokens, session IDs, API keys, full reset links, or unnecessary PII.
- [ ] Email addresses and phone numbers are masked where operational logs do not require the full value.
- [ ] `logrotate` (or equivalent) covers `app.log`, PHP error logs, SMS spool, mail spool and backup logs; retention is approved.
- [ ] Alerts exist for 5xx rate, login failures/lockouts, CSRF/authorization denials, rate-limit storage failures, backup age/failure, disk usage and audit-chain failure.
- [ ] `AuditLogger::verifyChain()` is scheduled; alert on `ok=false`.
- [ ] Decide whether authentication rate limiting must fail closed when storage is unavailable; if fail-open is accepted, alert on it.
- [ ] A minimal health check exists and exposes no secrets or stack traces.

**Verification**

- [ ] Force a staging 5xx, failed-login burst and (in a disposable test) rate-limit storage failure; confirm alerts.
- [ ] Search a day of staging logs for raw PII/secrets; confirm only masked values.
- [ ] Run the audit-chain verifier; confirm `ok=true`.
- [ ] Confirm log rotation and secure deletion after the retention period.

---

## 8. Application smoke tests

Run on staging with a disposable test database and a disposable storage path; never point them at production.

- [ ] Full integration suite: **141/141 passing**, zero failures.
- [ ] Browser matrix: public pages at 375/768/1024/1440, light/dark; authenticated roles for dashboard and permitted modules.
- [ ] Zero CSP violations, zero console/page errors, zero scrollable overflow.
- [ ] Login, logout, session timeout and remember-me behavior.
- [ ] CSRF rejection on a tokenless POST returns `419`; no security control is bypassed for the test.
- [ ] RBAC: administrator, receptionist, mechanic, inventory manager, accountant, customer boundaries.
- [ ] Create/read/update a job card; open its claim ticket and print preview.
- [ ] Payment proof upload and authorized download; unauthorized denial.
- [ ] Invoice/payment views and CSV export (formula-injection guard).
- [ ] Published video playback and the chosen unpublished-media policy.
- [ ] SMS test (if gateway available) and SMS log page; no missing-grant error.
- [ ] Backup job completes; encrypted artifact and checksum are produced; no plaintext remains.
- [ ] Audit chain verifies after the smoke tests.

---

## 9. Go-live and rollback

### Go-live

- [ ] Maintenance window announced; application writes paused or load balancer drained.
- [ ] Final encrypted backup taken and verified off-site.
- [ ] Release archive checksum matches the approved artifact.
- [ ] Deploy to a new immutable release directory; switch the symlink atomically.
- [ ] Run the §8 smoke tests against the switched release.
- [ ] Monitor errors, login failures, DB connections, backup age and disk for at least the agreed observation window.

### Rollback

- [ ] Keep the previous release directory and symlink target.
- [ ] Switch the symlink back; reload PHP-FPM/Apache only as needed.
- [ ] Do **not** drop or restore over the production database as a rollback shortcut.
- [ ] If a migration must be reversed, use a reviewed down-migration with a verified backup and approval; otherwise restore to a new database and cut over deliberately.
- [ ] Record the rollback reason, time, data impact and follow-up owner.

---

## 10. Final sign-off

| Gate | Owner | Evidence | Date |
|---|---|---|---|
| TLS/HSTS verified | | `curl`/`openssl` output | |
| Env injection verified | | staging boot + mail test | |
| Grants verified | | `SHOW GRANTS` + SMS test | |
| Restore drill passed | | scratch restore report | |
| Backup off-site verified | | checksum + object listing | |
| Logs redacted/rotated | | log sample + rotation config | |
| Smoke tests passed | | suite/browser output | |
| Change approval | | ticket ID | |

**Production remains NO-GO until every High finding in the assessment is checked and evidenced. This checklist does not itself authorize any production change.**