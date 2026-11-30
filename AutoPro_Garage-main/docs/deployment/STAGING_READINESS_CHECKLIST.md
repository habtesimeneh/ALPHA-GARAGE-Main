# Staging Readiness Checklist

**Date:** 2026-11-29
**Verdict:** application code is **READY FOR STAGING**, but the checklist below is not complete. No staging deployment was performed.

Use this as an operator-owned change checklist. Do not place passwords, tokens or secret values in this file.

---

## 1. Pre-deployment governance

- [x] Baseline and final security reports written.
- [x] Two-layer test DB guard implemented and verified.
- [x] Guarded regression suite executed against `garage_management_system_test`.
- [x] 46 changed/new PHP files pass syntax check.
- [ ] Staging change ticket, owner, window and rollback owner assigned.
- [ ] Explicit operator approval to deploy to staging recorded.
- [ ] `git status` reviewed; no unintended files, `local.php`, `.env`, keys, logs, screenshots or backups included.
- [ ] Release package manifest generated and independently reviewed.

## 2. Credentials and environment

- [ ] Rotate the previously exposed staging DB credential; verify the old credential no longer authenticates.
- [ ] Create/confirm a dedicated non-root staging DB user with only application privileges.
- [ ] Create a separate migration DB user; do not grant it to the web runtime.
- [ ] Set `GMS_DB_HOST`, `GMS_DB_PORT`, `GMS_DB_NAME`, `GMS_DB_USER`, `GMS_DB_PASS`, `GMS_DB_TZ` in the staging secret store.
- [ ] Confirm `GMS_DB_NAME` is a dedicated staging database and does **not** contain production data.
- [ ] Set `GMS_APP_URL` to the absolute staging HTTPS URL (no trailing slash).
- [ ] Set `GMS_DEBUG=false`.
- [ ] Configure `SMTP_*` secrets and sender domain (SPF/DKIM/DMARC); test reset mail.
- [ ] Configure SMS provider secrets if real delivery is required; otherwise document local spool mode explicitly.
- [ ] Set `GMS_ENCRYPTION_KEY`/key-file policy and verify permissions; never commit the key.
- [ ] Confirm `.env.example` and documentation contain placeholders only.

## 3. Database preparation

- [ ] Take a staging logical backup and record checksum/location.
- [ ] Rehearse restore into an isolated `_test` database.
- [ ] Confirm migration runner uses the separate migration principal.
- [ ] Check whether `users.session_version` already exists; apply `database/migrations/add_session_version_to_users.sql` only if absent.
- [ ] Apply `database/migrations/extend_job_updates_types.sql`.
- [ ] Apply any other pending tracked migrations in dependency order and record each result.
- [ ] Verify schema with `SHOW CREATE TABLE users`, `SHOW CREATE TABLE job_updates`, and a FK/orphan check.
- [ ] Do not run test suites against staging. Tests must use a separate `_test` database on loopback with the guard.

## 4. Code and filesystem

- [ ] Deploy the reviewed release package atomically.
- [ ] Confirm DocumentRoot points to `public/`; no installer exists under `public/`.
- [ ] Confirm writable runtime dirs: `storage/logs`, `storage/private`, `storage/uploads`, `storage/mail_spool`, `storage/sessions`, `storage/backups` as appropriate.
- [ ] Confirm `storage/private` and upload directories are not publicly downloadable.
- [ ] Confirm PHP 8.3 extensions required by the app are enabled (`pdo_mysql`, `mbstring`, `openssl`, `curl`, `gd`/image support as used).
- [ ] Confirm file ownership/permissions and no world-writable secrets.

## 5. Security and runtime smoke tests

- [ ] HTTPS redirect works; certificate chain valid; TLS versions approved.
- [ ] Security headers present: CSP, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, Referrer-Policy, Permissions-Policy, no-store where expected.
- [ ] HSTS configured only after HTTPS validation; cookie Secure flag verified in browser.
- [ ] Session cookie is HttpOnly, SameSite=Lax and uses the configured staging session name.
- [ ] Login with each of six roles; verify dashboard navigation and direct-URL/AJAX denials.
- [ ] Confirm payment success-view behaviour: customer own allowed, other customer denied, admin allowed, staff uses payments desk.
- [ ] Create a test booking; verify notification ownership and no cross-user disclosure.
- [ ] Create/complete a test job; verify finance/release/delivery/customer-call timeline writes without ENUM truncation.
- [ ] Record a test payment/refund with idempotency key; verify duplicate replay does not double-credit.
- [ ] Verify audit append-only trigger and chain verification after smoke operations.
- [ ] Password change: current device remains signed in, second device is invalidated, remember-me token revoked.
- [ ] Staff password reset and self-service recovery: both invalidate other devices and persistent tokens.
- [ ] Verify SMTP reset delivery to a controlled mailbox.
- [ ] Verify SMS delivery/status or explicitly record spool-only mode.
- [ ] Verify upload/media access and denied cross-user access.
- [ ] Check application error log contains no secrets, raw reset tokens or PII dumps.

## 6. Data safety acceptance

- [ ] Confirm staging contains no production customer/payment data.
- [ ] Confirm no test account is enabled on a production-facing system.
- [ ] Confirm `storage_test/` and `storage/testing/` are absent from the release package and ignored by Git.
- [ ] Confirm `git check-ignore -v storage_test` passes in the release workspace.
- [ ] Confirm no `.env`, `app/config/local.php`, encryption key, backup, log, session, mail spool or screenshot is tracked or packaged.

## 7. Rollback readiness

- [ ] Previous release package available and checksummed.
- [ ] Database backup/restore procedure tested.
- [ ] Decision point recorded for schema rollback: after `session_version` exists, code rollback is compatible because the column is nullable-by-additive-design (it is `NOT NULL DEFAULT 0`); do not drop it casually.
- [ ] Credential rollback does not re-enable the compromised old principal; restore via newly rotated credentials.
- [ ] Smoke-test evidence captured before acceptance.

## 8. Staging sign-off

| Gate | Owner | Status | Evidence / ticket |
|---|---|---|---|
| Code review |  |  |  |
| Staging DB backup/restore |  |  |  |
| Credential rotation |  |  |  |
| Migration |  |  |  |
| Security smoke |  |  |  |
| External mail/SMS |  |  |  |
| Product acceptance |  |  |  |
| Rollback readiness |  |  |  |

**Go/no-go:** staging may proceed only when all required gates are complete and evidence is attached. Passing local tests is not a substitute for staging smoke tests.