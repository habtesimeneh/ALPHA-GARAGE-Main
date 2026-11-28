# ALPHA GARAGE — Production Hardening Assessment (Phase 1)

**Date:** 2026-11-28  
**Scope:** Existing PHP 8.3 / MySQL / Apache application in `AutoPro_Garage-main`  
**Mode:** Read-only audit. No production configuration, database, DNS, hosting, account or application file was changed.  
**Baseline carried into this phase:** 141/141 integration tests passed; 296 browser page loads; zero CSP violations; zero console errors; zero layout overflow; verdict **READY FOR STAGING, NOT PRODUCTION READY**.

---

## 1. Executive summary

The application is materially stronger than a typical pre-production PHP application: prepared statements are enforced, a global CSRF check covers every POST, authorization is permission-based, audit records are hash-chained, uploads use MIME whitelists and randomized names, and backups are encrypted with authenticated AES-256-GCM or GPG. Those controls were re-checked during this audit and remain intact.

Production deployment is **NO-GO** at this time. The blocking issues are deployment and operational, not a single remotely exploitable application vulnerability:

1. No HTTPS listener or HSTS policy exists in the current environment, and HSTS is deliberately absent from application headers.
2. The documented production environment contract does not match the application: the app never loads `.env`, while the runbook tells operators to create and symlink one using variable names the app does not read.
3. The least-privilege grant script omits `sms_logs`, so SMS logging and the SMS audit page fail under the intended runtime account. The SMS status value also violates the column enum.
4. The published restore runbook drops the production database in place and uses a non-existent `Database::getInstance()` API for post-restore verification.
5. Backup RPO documentation claims under one hour while the only scheduled job runs daily; off-site replication and key custody are not automated or fully documented.

**GO/NO-GO**

- **Production deployment:** **NO-GO** until the High findings in §3 are closed and verified on staging.
- **Implementing the approved hardening changes:** **GO**, subject to explicit authorization. This phase intentionally stops before any change.
- **Staging:** remains **READY FOR STAGING**. The staging fixes already verified in the prior engagement are not invalidated by this assessment.

---

## 2. Method and evidence limits

Reviewed read-only:

- Apache configuration (`C:\MAMP\conf\apache\httpd.conf`), all project `.htaccess` files, and current listener state.
- `app/bootstrap.php`, `app/config/app.php`, `app/config/database.php`, `app/config/local.php` (presence and permissions only; contents not reproduced), `app/helpers/functions.php`, `app/models/Database.php`, `app/services/AuditLogger.php`.
- `database/database.sql`, `database/database-demo.sql`, `database/least_privilege.sql`, `database/migrate.php`, `scripts/create_admin.php`, `database/recover_admin.php`.
- `scripts/backup_database.sh`, `scripts/backup_crypto.php`, `scripts/build_release_package.php`, and the deployment/backup runbooks.
- Upload paths: `app/services/ManualPaymentService.php`, `app/services/VideoService.php`, `public/payments/proof.php`, `public/media-stream.php`.
- Logging and messaging: `app/services/MailService.php`, `app/services/SmsService.php`, `public/notifications/sms-logs.php`.
- Git tracking/ignore state and git history for `.env` and `app/config/local.php` (presence only).

Evidence limits:

- The audit did not execute `least_privilege.sql`, migrations, backups, restores, or any DML/DDL against a database.
- No real customer, payment, account or production data was read or modified.
- No actual password, API key, SMTP credential or encryption key is reproduced in this report.
- Host-level controls outside this repository (firewall, TLS terminator, WAF, OS hardening, off-site storage) cannot be verified from source and must be confirmed by the operator.

---

## 3. Findings

Severity scale: **Critical** = immediate exploitable compromise or unrecoverable loss; **High** = production blocker or likely serious exposure/loss; **Medium** = material risk requiring a planned fix; **Low** = defense-in-depth or documentation debt.

### SEC-01 — HTTPS is not enforced and HSTS is absent

**Severity:** High (production blocker)

**Evidence**

- `C:\MAMP\conf\apache\httpd.conf` loads `mod_ssl` (line 152) and `mod_headers` (line 128), but there is no `Listen 443`, no SSL vhost include and no `gms-ssl.conf`; `netstat` shows no local listener on port 443.
- `curl -sI http://127.0.0.1/` returns `HTTP/1.1 302 Found` with no `Strict-Transport-Security` header.
- `app/bootstrap.php` lines 40–45 set `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, a strict CSP and `Cache-Control`, but no HSTS. HSTS must be set by the HTTPS virtual host, not by a PHP response.
- `docs/phase-1.5/HTTPS_CONFIGURATION_GUIDE.md` line 298 states HSTS is intentionally absent, and lines 298–302 define a staged policy (`max-age=300` → `86400` → `31536000`) only after HTTPS is verified.

**Impact**

Credentials and session cookies can cross the network in clear text if the production vhost is reachable over HTTP. Without HSTS, a browser that has once visited over HTTP remains open to SSL-stripping. Session cookies use `secure` only when PHP sees HTTPS (`app/bootstrap.php` line 66), so a mis-terminated proxy can silently produce non-secure cookies.

**Recommended fix**

1. Terminate TLS at the target host (Apache vhost or trusted load balancer) with a valid certificate chain for every hostname used by the application.
2. Redirect all HTTP requests to HTTPS at the vhost, before application routing.
3. Set `Strict-Transport-Security` at the HTTPS vhost only after every production hostname and subdomain is verified HTTPS. Start with `max-age=300`, then increase. Do not add `includeSubDomains` or `preload` until the domain owner accepts the commitment.
4. Ensure the HTTPS-detection path used by PHP is correct behind a proxy (trusted `X-Forwarded-Proto` handling only at the proxy; do not trust client-supplied headers).
5. Do not enable HSTS on the current unverified local/staging host.

**Verification procedure**

- `curl -sI http://garage.example.com/` returns `301` or `308` to the HTTPS URL.
- `curl -sI https://garage.example.com/` returns `200` and a `Strict-Transport-Security` header with the approved `max-age`.
- `openssl s_client -connect garage.example.com:443 -servername garage.example.com` shows a valid chain and the expected protocol/cipher policy.
- Browser devtools show the session cookie with `Secure`, `HttpOnly` and `SameSite=Lax`; login, logout and a POST form work over HTTPS only.
- Repeat the check for each hostname; only then add stronger HSTS directives.

---

### SEC-02 — The documented `.env` contract is not implemented by the application

**Severity:** High (production blocker / misconfiguration risk)

**Evidence**

- `.env.example` line 3 explicitly says: “Reference only: PHP does not load this file automatically.”
- `app/config/database.php` lines 5–26 resolve credentials from the git-ignored `app/config/local.php` or from `getenv('GMS_DB_*')`; it throws a `RuntimeException` when neither is configured.
- `app/services/MailService.php` lines 12–24 read `SMTP_*` environment variables or a `mail` array inside `local.php`.
- `docs/deployment/UBUNTU_24_04_DEPLOYMENT_RUNBOOK.md` lines 185–227 create and symlink `/var/www/alpha-garage/shared/.env` and populate it with `DB_HOST`, `DB_PASS`, `APP_ENV`, `APP_DEBUG`, `APP_KEY` and similar names. None of those names are read by the application, and the file itself is never loaded.
- `docs/deployment/ENVIRONMENT_CONFIGURATION.md` correctly lists `GMS_*` names but still says to store them in `.env`, which does not make them visible to PHP-FPM or Apache.

**Impact**

An operator who follows the runbook exactly will get a database configuration exception (or will “fix” it by hardcoding secrets in a web-readable location). Mail will silently fall back to the development spool, which writes password-reset messages to disk. The mismatch also makes secret rotation unreliable and encourages ad-hoc environment edits.

**Recommended fix**

Choose one supported injection path and document it consistently:

- **Preferred:** PHP-FPM pool `env[GMS_DB_HOST]`, `env[GMS_DB_NAME]`, `env[GMS_DB_USER]`, `env[GMS_DB_PASS]`, `env[GMS_DB_TZ]`, `env[GMS_APP_URL]`, `env[GMS_DEBUG]=false`, and `env[SMTP_*]`; restart FPM and confirm the values are visible to the pool.
- **Alternative:** generate `app/config/local.php` on the server with owner `root`, group `www-data`, mode `0640` (or owner `www-data`, mode `0600`), containing the database array and, if needed, a `mail` array. The file is already git-ignored and must never be committed.
- Do not create or symlink `.env` unless an explicit dotenv loader is added and tested. If one is added, keep it outside the document root, mode `0600`, and never expose it via a web response.
- Remove `APP_DEBUG`/`APP_ENV`/`APP_KEY` from production instructions unless the application actually consumes them. `GMS_DEBUG` must be absent or `false`; `app/config/app.php` line 13 defaults to `false`, and line 37 permits an environment override.

**Verification procedure**

- In staging, start PHP-FPM with the approved pool configuration; `curl -I https://staging.example.com/login.php` returns `200`, not a database exception.
- Run a one-off CLI check with the same non-secret variables: `GMS_DB_NAME=... php -r 'var_dump(getenv("GMS_DB_NAME"));'` (do not print passwords).
- Confirm `GMS_DEBUG` is unset or `false`; force a controlled test error on staging and verify the browser receives a generic error page while details go only to the protected log.
- Send a staging password-reset email; verify SMTP delivery and that no new file appears in `storage/mail_spool`. If SMTP is intentionally disabled, verify the spool is protected and purged (see LOG-01).
- `git ls-files` and `git log --all -- .env app/config/local.php` must remain empty for secret files.

---

### DB-01 — `least_privilege.sql` omits the `sms_logs` grant

**Severity:** High (functional break under the intended runtime account)

**Evidence**

- `database/database.sql` defines 35 tables, including `sms_logs` at line 471.
- `database/least_privilege.sql` grants privileges on 34 tables but contains no `sms_logs` grant. An automated comparison produced `SCHEMA_TABLES=35 GRANTED_TABLES=34 MISSING_GRANTS=sms_logs`.
- `app/services/SmsService.php` line 44 inserts into `sms_logs`; line 60 updates it. The insert is wrapped in `try/catch` and the failure is only written to `error_log`, so the application may continue while SMS audit records are silently missing.
- `public/notifications/sms-logs.php` lines 60–64 select from `sms_logs`; the page will fail for the runtime account without `SELECT`.

**Impact**

Under the intended `garage_app` account, SMS sends lose their database audit trail, delivery status cannot be updated, and the SMS log page returns an error. Tests that use a privileged account will not reveal this. This is a production-only failure mode.

**Recommended fix**

After the host-matching issue in DB-03 is resolved, add the minimum runtime grant in the migration/privilege script (do not execute it in this phase):

```sql
GRANT SELECT, INSERT, UPDATE ON garage_management_system.sms_logs TO 'garage_app'@'127.0.0.1';
```

If a future retention job deletes old SMS rows, add `DELETE` only for that job and document the retention rule; do not grant it pre-emptively.

**Verification procedure**

- On staging, apply the corrected grant script with a privileged administrator.
- `SHOW GRANTS FOR 'garage_app'@'127.0.0.1';` lists `sms_logs`.
- Send a test SMS on staging; confirm a row appears in `sms_logs` and the SMS log page loads for an authorized administrator.
- Confirm `garage_app` still cannot `DROP`, `ALTER`, `GRANT`, or write to unrelated schemas.

---

### DB-02 — SMS status value violates the `sms_logs.status` enum

**Severity:** Medium

**Evidence**

- `database/database.sql` line 480 defines `status ENUM('sent', 'queued', 'failed')`.
- `app/services/SmsService.php` line 61 writes `'delivered'` when dispatch succeeds.
- `app/models/Database.php` line 22 sets `sql_mode = 'STRICT_ALL_TABLES,...'`, so the update fails rather than truncating; the surrounding `try/catch` at lines 59–64 ignores the failure.

**Impact**

Successful external delivery is never recorded as delivered; status remains `sent` or the row is left at its initial state. Operators cannot rely on the SMS log for delivery evidence. The missing grant in DB-01 would mask this even if the enum were correct.

**Recommended fix**

Choose one canonical status set and update both sides in a reviewed migration:

- Change the code to write `'sent'` (or `'queued'` before dispatch and `'sent'` after success) to match the existing schema; or
- Add the intended status to the enum with a schema migration and update the UI labels.

Do not silently ignore the update error in production; log a structured, non-PII warning or surface it to the SMS log page.

**Verification procedure**

- On staging, dispatch a test SMS with a mock/available gateway.
- `SELECT status FROM sms_logs ORDER BY id DESC LIMIT 1;` returns an allowed enum value that matches the documented state machine.
- Confirm no `SQLSTATE`/strict-mode error appears in the staging PHP error log during the send.

---

### DB-03 — Grant host does not match the documented DSN; backup account is over-privileged

**Severity:** Medium

**Evidence**

- `database/least_privilege.sql` lines 8–11 create `garage_app` and `garage_migrator` at `@'localhost'`.
- `.env.example` line 28 uses `GMS_DB_HOST=127.0.0.1`, and `docs/deployment/UBUNTU_24_04_DEPLOYMENT_RUNBOOK.md` line 204 uses `DB_HOST=127.0.0.1`.
- With `skip_name_resolve` enabled (a common production hardening setting), a TCP connection to `127.0.0.1` is matched as host `127.0.0.1`, not `localhost`; the `@'localhost'` grants then do not apply.
- `database/least_privilege.sql` line 81 grants `ALL PRIVILEGES` on the schema to `garage_migrator`.
- `docs/deployment/BACKUP_AND_DISASTER_RECOVERY.md` lines 49–58 configure backups to use `garage_migrator`, so the routine backup job carries schema-wide DDL/DROP privileges it does not need.

**Impact**

The runtime account may be denied even after the grant script appears to succeed. A compromised backup credential has far more power than a dump requires, increasing the blast radius of a backup-host compromise.

**Recommended fix**

- Match the account host to the actual DSN. Prefer a single explicit host (`@'127.0.0.1'` for TCP loopback) and document it; if both socket and TCP are used, create both accounts with the same least-privilege grants.
- Keep `garage_migrator` for CLI migrations only, restricted to the application schema and only for the migration window.
- Create a dedicated backup account with only the privileges `mysqldump` needs (typically `SELECT`, `LOCK TABLES`, `SHOW VIEW`, `TRIGGER`, `EVENT`, and `PROCESS` if required by the chosen dump options). A dedicated restore account should be separate again.
- Do not place backup credentials in a web-accessible directory; keep the defaults file at mode `0600`, owned by the backup user/root.

**Verification procedure**

- On staging, connect with the application DSN and run `SELECT USER(), CURRENT_USER();`; the `CURRENT_USER()` host must match a granted account.
- `SHOW GRANTS FOR 'garage_app'@'<actual-host>';` shows only the intended table-level grants.
- Run `mysqldump --no-data` with the backup account; it succeeds without DDL privileges.
- Attempt a harmless forbidden operation (for example `CREATE TABLE` in a rolled-back/scratch session) and confirm the backup account is denied.

---

### OPS-01 — Restore runbook instructs an in-place production drop and uses a non-existent API

**Severity:** High (data-loss risk)

**Evidence**

- `docs/deployment/BACKUP_AND_DISASTER_RECOVERY.md` line 121 executes `DROP DATABASE IF EXISTS garage_management_system;` and recreates it in place.
- The same document’s post-restore check at line 144 calls `\Database::getInstance()`. The actual class exposes `Database::pdo()`, `Database::one()`, `Database::all()`, `Database::value()`, `Database::run()` and `Database::insert()`; there is no `getInstance()`.
- The runbook does not restore into a scratch database first, does not compare row counts to a manifest before cutover, and does not define an abort/rollback gate before the drop.

**Impact**

A restore mistake can destroy the only production copy. A failed verification snippet can make a successful restore look broken, encouraging further destructive retries. This is the highest operational risk in the package.

**Recommended fix**

- Replace the restore section with the scratch-database procedure in `docs/backup_restore_procedure.md`: verify checksum, decrypt to an isolated directory, restore into `garage_restore_test_*`, run invariants and audit-chain verification, then perform a separately approved cutover.
- Use `Database::pdo()`/`Database::value()` and `AuditLogger::verifyChain()` for checks.
- Never drop a production database until a verified backup exists, the restore has passed in scratch, and a change approval explicitly authorizes the cutover.
- Preserve the old database (rename or snapshot) until post-cutover verification completes.

**Verification procedure**

- Execute the new procedure end-to-end against a disposable MySQL instance/database only.
- Confirm the scratch restore reports the expected table count, row counts, audit-chain `ok=true`, and a working login/RBAC smoke test.
- Confirm the old production database is never referenced by the scratch commands; use a distinct `GMS_DB_NAME` and a separate defaults file.
- Record checksums, command output and the approving change ticket before any production cutover.

---

### OPS-02 — Backup RPO, off-site copy and key custody are not matched by the automation

**Severity:** Medium (High impact if realized)

**Evidence**

- `docs/deployment/BACKUP_AND_DISASTER_RECOVERY.md` line 7 claims an RPO of under one hour.
- The only documented schedule is `0 2 * * *` (daily at 02:00) at line 78 of the same document.
- `scripts/backup_database.sh` writes encrypted backups, SHA-256 sidecars and retention locally (lines 81–124 and 177), but performs no off-site replication and does not test restores.
- Encryption itself is strong: GPG or AES-256-GCM with PBKDF2 (`scripts/backup_crypto.php`), fail-closed when decryption fails. Key custody, escrow and rotation are not specified in the runbook.

**Impact**

Up to 24 hours of data can be lost despite the one-hour claim. A host loss can take the only backup with it. A lost passphrase or GPG private key makes every encrypted backup unrecoverable.

**Recommended fix**

- Define the real RPO. If under one hour is required, schedule dumps more frequently and/or archive binlogs; otherwise correct the documented RPO to the actual daily schedule.
- Copy encrypted backups and sidecars to an independent off-site location with immutable/object-lock retention where available.
- Store the passphrase/GPG private key in an approved secret store or offline escrow, with at least two authorized custodians and a documented recovery drill. Never store the key beside the backup.
- Run a restore test on a schedule and record the result, not just backup success.
- Align retention with the data-retention policy; the current script removes `.gz`, `.enc`, `.gpg` and `.sha256` by age but does not explicitly remove `.hmac` sidecars.

**Verification procedure**

- Inspect the scheduler and confirm the documented RPO matches it.
- Confirm an off-site object exists for the latest backup and that its SHA-256 matches the local sidecar.
- Recover one backup on a clean host using only escrowed key material; record RTO.
- Confirm the backup credential is the narrowed account from DB-03, not a schema-wide administrator.

---

### UPL-01 — No antivirus/content inspection for uploaded files

**Severity:** Medium

**Evidence**

- `app/services/ManualPaymentService.php` enforces JPEG/PNG/WebP/PDF MIME types, a 5 MB cap, `finfo` detection and randomized names (lines 13, 21, 348–368, 953–957). It does not scan content for malware.
- `app/services/VideoService.php` enforces extension/MIME whitelists, 50 MB video / 5 MB thumbnail caps and mode `0640` (lines 21–36, 319–386). It does not scan content.
- Files are stored outside the public root and served through controllers, which reduces direct execution risk but does not remove malware from payment proofs or videos.

**Impact**

A malicious PDF or media file can be stored and later opened by staff. The application’s MIME checks prevent obvious executable uploads but not weaponized documents. This is a defense-in-depth gap, not evidence of a current compromise.

**Recommended fix**

- Add host-level ClamAV (or an approved scanning service) for payment proofs and uploaded media. Scan before the file becomes available to staff, or quarantine and scan asynchronously with a clear pending state.
- Reject or quarantine infected files; record the event without storing the file content or PII in logs.
- Keep the existing MIME/size/random-name controls; do not replace them with antivirus alone.
- If scanning cannot be deployed before launch, document the residual risk and restrict payment-proof access to the minimum roles until it is available.

**Verification procedure**

- On staging, upload the EICAR antivirus test file (a harmless test string) and confirm rejection/quarantine and an audit event.
- Upload a valid JPEG, PNG, WebP and PDF and confirm normal payment workflow still works.
- Confirm the scanner service is monitored and its signature database updates successfully.

---

### UPL-02 — Payment proofs are served inline with a relaxed per-endpoint CSP

**Severity:** Low (defense-in-depth)

**Evidence**

- `public/payments/proof.php` requires login (line 6), checks submission ownership/permission (lines 12–39), resolves the file inside the storage root with `realpath` (lines 46–47), re-detects the MIME type (line 57) and then sends `Content-Disposition: inline` (line 75).
- Its per-endpoint CSP is `default-src 'none'; style-src 'unsafe-inline'` (line 77). The global `X-Frame-Options: DENY` from `app/bootstrap.php` still applies, so framing is not opened by this header.
- Inline PDFs can invoke a browser PDF viewer; inline images are normally safe. The relaxed style directive is only needed by the browser’s built-in viewer, not by application HTML.

**Impact**

Low. The endpoint is authenticated and MIME-checked. The main residual concern is a malicious PDF being opened in the browser context and the broader-than-necessary style allowance.

**Recommended fix**

- Serve PDFs with `Content-Disposition: attachment` (and a safe filename) so the browser downloads rather than renders them. Keep inline only for image MIME types if the workflow requires preview.
- Add `frame-ancestors 'none'` explicitly to the endpoint CSP and remove `style-src 'unsafe-inline'` if the PDF viewer still works; otherwise document why it remains.
- Keep `X-Content-Type-Options: nosniff` and the short private cache lifetime.
- Do not change the authorization or storage path logic.

**Verification procedure**

- `curl -sI -b <staging-session> 'https://staging.example.com/payments/proof.php?id=<id>'` shows the expected `Content-Disposition` for PDF versus image.
- Confirm an unauthorized user receives `403/404` and an authorized user can still open/download the proof.
- Browser test: PDF downloads (or renders without the inline style exception, if retained), image preview works, and the global framing protection is still present.

---

### UPL-03 — Media streaming has no authentication or publication check

**Severity:** Medium

**Evidence**

- `public/media-stream.php` requires `app/bootstrap.php` but never calls `require_login()` or `require_permission()`.
- It validates the filename pattern, extension and MIME map, then resolves the file under `storage/uploads/videos` or `storage/uploads/thumbnails` (lines 1–80) and streams it.
- `app/services/VideoService.php` applies `is_published = 1` when listing public videos (line 107) and when resolving a public slug (line 143), but the stream controller does not consult the `videos` table or publication status.
- An unauthenticated probe to a random non-existent media filename returned `404` from the controller rather than a login redirect, confirming the route is reachable without a session.

**Impact**

Anyone who knows or obtains a stored filename can stream that file, including an unpublished video or thumbnail. Random filenames reduce discoverability but are not an authorization control. Public published videos are presumably intended to be public; the gap is the lack of an explicit policy and check.

**Recommended fix**

- Decide the media access policy explicitly:
  - For public marketing videos, allow unauthenticated access only when the `videos` row is `is_published = 1`.
  - For unpublished/private videos, require login and the appropriate permission/ownership.
- Resolve the requested file to a database row and enforce the policy before streaming; do not rely on filename secrecy.
- Preserve HTTP range support and the existing MIME whitelist for legitimate playback.
- Do not expose storage paths or stack traces on denial.

**Verification procedure**

- On staging, request a published video unauthenticated (if public playback is intended) and confirm `200` with the expected MIME.
- Request an unpublished video unauthenticated and confirm `403/404`; request it as an authorized user and confirm success.
- Confirm a recorded/private video is not reachable by guessing a filename or by reusing another user’s URL.
- Verify video seeking still works in the browser (range requests).

---

### LOG-01 — PII and sensitive message content are written to plaintext spools with broad permissions

**Severity:** Medium

**Evidence**

- `app/helpers/functions.php` line 295 appends free-form messages to `storage/logs/app.log`; there is no rotation or redaction in this helper.
- `app/services/MailService.php` logs the recipient email at lines 96 and 113, and when SMTP is not configured writes the full HTML body (including password-reset links) to `storage/mail_spool/mail_*.html` at lines 104–109.
- `app/services/SmsService.php` writes phone number, recipient name/role and message text to `storage/sms/sms_spool.log` (lines 370–384). The directory is created `0755` and the file uses the process umask; on the audited host the observed file was `0644` and 96,268 bytes, with 335 lines matching common PII patterns (no values are reproduced here).
- `storage/.htaccess` denies web access and `.gitignore` covers `*.log`, `storage/mail_spool/` and uploads, so the files are not web-served or tracked. They are still readable by local OS users if directory traversal allows it, and they have no retention limit.
- `AuditLogger` does redact named secret keys (`password`, `token`, `_csrf`, `secret`, `api_key`, etc.; `app/services/AuditLogger.php` lines 18–20 and 126–136), which is a positive control. It does not redact PII such as email addresses or phone numbers, and it does not scrub arbitrary string values whose key is not in the secret list.

**Impact**

Local disclosure of customer phone numbers, email addresses, message bodies and password-reset links. Password-reset links are time-limited and stored hashed in the database, but a live link in a spool file can still be used before expiry. Unbounded logs can exhaust disk and complicate incident response.

**Recommended fix**

- Configure production SMTP so the development spool is never used; if a spool is required as a break-glass mechanism, write it with mode `0600` under a `0700` directory and purge it on a short schedule.
- Change SMS spool creation to `0700`/`0600` and define retention; consider storing only a hash or masked recipient in the spool while keeping the database record for authorized audit.
- Mask email addresses and phone numbers in application logs (for example `a***@example.com`, last four digits) and never log message bodies containing reset links.
- Add log rotation and retention (`logrotate` for `storage/logs/*.log`, `storage/sms/*.log`, `storage/mail_spool/*`), with size/time limits and secure deletion.
- Keep the audit log’s secret-key redaction and extend it where sensitive keys are added.
- Restrict `storage/` ownership to the web-server account and a privileged operator group; verify no world-readable files.

**Verification procedure**

- On staging, set permissions and retention, send an SMS and a password-reset email, then confirm:
  - no new mail spool file when SMTP is configured;
  - any SMS spool file is `0600` in a `0700` directory;
  - `app.log` contains masked, not raw, email/phone values;
  - rotation moves old files and deletes them after the approved period.
- Search the staging logs for representative raw PII patterns and confirm zero matches outside the database.
- Confirm the audit log still redacts password/token fields and the chain verifies.

---

### LOG-02 — No production log monitoring, alerting or rotation automation

**Severity:** Low

**Evidence**

- `app_log()` appends without rotation (`app/helpers/functions.php` line 295); `docs/phase-1.5/PHASE_1_5_REMAINING_RISKS.md` lines 196–198 already record R25 for this gap.
- The rate limiter fails open when `storage/rate_limits` is missing/unwritable, and that behavior is documented at line 84 of the same risks document. If storage breaks, authentication throttling silently stops.
- There is no health endpoint, no alert on repeated 5xx responses, no scheduled audit-chain verification, and no documented on-call procedure in the reviewed deployment docs.

**Impact**

Failures and attacks can go unnoticed; disk exhaustion and rate-limit bypass are possible without an operator noticing. The audit chain is only useful if it is verified.

**Recommended fix**

- Add `logrotate` (or an equivalent) for application, PHP, SMS, mail-spool and backup logs; retain per policy and alert on rotation failures.
- Monitor at least: HTTP 5xx rate, login failures/lockouts, CSRF/authorization denials, rate-limiter storage errors, backup success/age, restore-test results, disk usage, PHP-FPM pool health, and audit-chain verification.
- Schedule `AuditLogger::verifyChain()` and alert on `ok=false`.
- Decide whether authentication endpoints should fail closed when rate-limit storage is unavailable; if availability requires fail-open, alert loudly and document the accepted risk.
- Add a minimal health check that does not disclose secrets or stack traces.

**Verification procedure**

- On staging, force a 5xx and a failed login burst; confirm alerts/metrics fire and logs rotate.
- Remove write access to `storage/rate_limits` in a disposable test; confirm the documented fail-open behavior and alert, then restore permissions.
- Run the audit-chain verifier on a schedule and confirm a clean result appears in monitoring.

---

### ACC-01 — Demo SQL is packaged; setup documentation drift

**Severity:** Low

**Evidence**

- `scripts/build_release_package.php` whitelists the whole `database` directory (line 62) and does not blacklist `database-demo.sql`; the internal docs and `DemoSeeder.php` are excluded.
- `database/database.sql` contains no user accounts; `database-demo.sql` adds sample services/suppliers (lines 553 and 564) but no users.
- `database/database.sql` line 6 says the first administrator is created through `public/setup.php`, but `public/setup.php` does not exist in the repository; the actual supported path is `scripts/create_admin.php` (`docs/deployment/PRODUCTION_RELEASE_CHECKLIST.md` line 49 and the runbook line 259).
- `app/services/DemoSeeder.php` is blacklisted from the release package, and test-only `qa_visual_*` users exist only in the disposable test database, not in a production seed.

**Impact**

An operator could import demo sample data into production or waste time looking for a setup page that is intentionally absent. Demo sample data does not create accounts, so this is not an account-hygiene failure, but it is avoidable production noise.

**Recommended fix**

- Keep only `database/database.sql`, migrations and `least_privilege.sql` in the production package; omit `database-demo.sql` or rename it with an explicit `DO-NOT-IMPORT-IN-PRODUCTION` marker and exclude it from the package.
- Update the `database.sql` comment to point to `scripts/create_admin.php` (CLI) and the recovery script.
- The deployment checklist must say: import `database.sql` only; never import demo/test SQL; verify no demo/QA usernames before go-live.

**Verification procedure**

- `tar -tzf release.tar.gz | grep -i demo` returns nothing for production.
- On staging, import only `database.sql`; `SELECT username FROM users;` is empty until `create_admin.php` runs.
- Confirm no `qa_visual_*`, `admin` demo, or `DemoSeeder` records exist; do not delete unknown production accounts automatically.

---

### ACC-02 — Administrator creation accepts the password on the command line

**Severity:** Low

**Evidence**

- `scripts/create_admin.php` accepts `--password:` via `getopt` (line 24) and uses it if supplied; it does prompt interactively when omitted (lines 30–48). Command-line arguments can be captured in shell history, process listings and CI logs.
- The script otherwise applies NIST-style length/complexity checks, uses the application’s hashing, and creates an `administrator`/`super_admin` role binding. `database/recover_admin.php` refuses to create a second active administrator (lines 23, 64).

**Impact**

A one-time admin password can leak to other local users or logs. The interactive path is safer but is not the documented default in every runbook example.

**Recommended fix**

- Remove the `--password` option or restrict it to a non-interactive secret file descriptor/stdin path that does not appear in `ps` or shell history.
- Document interactive execution on the production host (or via a secrets manager), then rotate the bootstrap password after first login if policy requires it.
- Keep `recover_admin.php` gated on “no active administrator exists”; never auto-delete or overwrite existing accounts.

**Verification procedure**

- On staging, create an admin interactively; confirm the password is not present in shell history or process args.
- Verify the new account can sign in, has the intended role, and produces an audit record.
- Run `recover_admin.php` while an active administrator exists and confirm it refuses; do not test this on production.

---

### INFO-01 — HTTPS documentation describes a local configuration that is not present

**Severity:** Low (documentation drift)

**Evidence**

- `docs/phase-1.5/HTTPS_CONFIGURATION_GUIDE.md` describes a self-signed localhost HTTPS setup and a production vhost template, but `C:\MAMP\conf\apache\extra\gms-ssl.conf` is absent and no 443 listener is active.
- The same guide correctly says HSTS is absent locally and must be staged; that part remains valid.

**Impact**

An operator may believe local HTTPS is already verified and skip the TLS smoke test, or may copy a template without validating the certificate/hostnames.

**Recommended fix**

- Treat the guide as a template, not evidence of the current host state. Add a “verify before use” step that checks the vhost, certificate, listener and redirect.
- Update the local-state description after the next environment rebuild; do not enable HSTS on localhost.

**Verification procedure**

- Run the SEC-01 verification commands on the target host before relying on the guide.
- Confirm the guide’s template paths and hostnames match the actual deployment.

---

## 4. Task-area conclusions

| Area | Conclusion | Blocking findings |
|---|---|---|
| 1. HTTPS and HSTS | TLS/HSTS not configured; staged policy exists in docs but is not applied. | SEC-01 |
| 2. Production secrets | No live secrets tracked or in git history; `local.php` is ignored. Debug defaults to false. The `.env` deployment contract is wrong. | SEC-02 |
| 3. MySQL least privilege | Per-table model is sound but incomplete (`sms_logs`), host matching is fragile, migrator/backup account is over-privileged. | DB-01, DB-02, DB-03 |
| 4. Account hygiene | No demo/QA users in the production seed; release excludes `DemoSeeder`; admin creation is CLI-only and recovery is guarded. Demo SQL packaging and `--password` argv are minor gaps. | ACC-01, ACC-02 |
| 5. Backup and recovery | Encryption/checksum/retention implementation is strong; RPO claim, off-site copy, key custody and restore procedure are not production-safe. | OPS-01, OPS-02 |
| 6. Upload security | Validation and storage isolation are good; no antivirus; payment proofs inline; media streaming lacks an explicit access/publication check. | UPL-01, UPL-02, UPL-03 |
| 7. Monitoring | Audit-chain and secret-key redaction are good; PII spools, no rotation/alerting, and fail-open rate limiting remain. | LOG-01, LOG-02 |

---

## 5. Positive controls verified (do not weaken)

- Global CSRF verification on every POST (`app/bootstrap.php` lines 84–87; `app/helpers/functions.php` lines 164–176), with a two-hour token lifetime.
- Strict CSP with no inline script/style allowances (`app/bootstrap.php` line 44); `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`.
- PDO prepared statements with `ATTR_EMULATE_PREPARES => false` and strict SQL mode (`app/models/Database.php` lines 15–22).
- Permission checks and ownership checks in the reviewed payment, SMS, job-card and media-adjacent paths; `require_login()` is present on payment proofs and SMS logs (the media-stream exception is UPL-03).
- Hash-chained, append-only audit logging with secret-key redaction and a `verifyChain()` verifier.
- Upload MIME/extension/size validation and randomized names in payment and video services; storage outside the public root with deny-all `.htaccess`.
- Backup encryption fail-closed behavior, SHA-256 sidecars, test-database refusal, and encrypted uploads archive.
- `.gitignore` excludes `.env`, `app/config/local.php`, storage logs/spools/uploads/backups; git history contains no `.env` or `local.php` objects. No live credential was found in tracked source; only placeholders in examples.
- Release packaging excludes `tests/`, `DemoSeeder.php`, `local.php`, logs, uploads and private keys, and scans for known demo secrets.

---

## 6. Not assessed / residual risk

- Multi-factor authentication for administrators (not required by this phase, recommended for production).
- Full dependency/supply-chain audit, OS hardening, WAF/DDoS protection, firewall and network segmentation.
- TLS configuration details of the eventual hosting provider/load balancer (must be verified on the target, not from this repo).
- A full git-history secret scan beyond the targeted `.env`/`local.php` checks; recommend a dedicated scanner before publishing any mirror.
- Real mail/SMS gateway behavior, backup media rotation, and disaster-recovery timing on the target infrastructure.

---

## 7. GO/NO-GO recommendation

**NO-GO for production deployment now.** The application should not receive real customer, payment or account data until SEC-01, SEC-02, DB-01, OPS-01 and the related Medium items are closed and re-verified on staging.

**GO for implementing the approved hardening changes**, in this order, after explicit authorization:

1. Correct the environment injection contract and remove the invalid `.env` path (SEC-02).
2. Fix the least-privilege grants, host matching, SMS status enum and narrow the backup/migration accounts (DB-01/02/03).
3. Replace the destructive restore section with the scratch-database procedure and correct verification API (OPS-01).
4. Add TLS redirect and staged HSTS at the target host only after HTTPS verification (SEC-01).
5. Close the backup RPO/off-site/key-custody gaps and the logging/upload/media access items (OPS-02, LOG-01/02, UPL-01/02/03).
6. Re-run the full integration suite, the visual/browser matrix, a staging restore drill, and the security smoke tests in `docs/production_deployment_checklist.md`.

No production configuration, database record, account, DNS or hosting change was made in this phase. Await explicit authorization before modifying files or applying any remediation.