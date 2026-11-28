# ALPHA GARAGE — Phase 2 Controlled Security Remediation Report

- Date: 2026-11-28
- Branch: `phase2-security-remediation`
- Environment: local MAMP staging (Windows 10, PHP 8.3.1, MySQL 8, Apache on :80)
- Production status: **NOT deployed, NOT migrated, NOT modified.** Changes exist only in the working tree and in the local test database.
- Overall verdict: Phase 2 remediation items are implemented and verified in staging. The application remains **READY FOR STAGING, NOT PRODUCTION READY** until the items in `phase2_remaining_risks.md` are closed.

## 1. Scope and status

| ID | Item | Status | Evidence location |
|----|------|--------|-------------------|
| SEC-01 | HTTPS / HSTS plan | Plan delivered; HSTS intentionally **OFF** | `docs/deployment/SEC_01_HTTPS_HOSTING_IMPLEMENTATION_PLAN.md` |
| SEC-02 | Production configuration / env injection docs | Implemented | `docs/deployment/ENVIRONMENT_CONFIGURATION.md`, runbook §4 |
| DB-01 | SMS log least-privilege grants | Script corrected; **not executed** against any server | `database/least_privilege.sql` |
| DB-02 | SMS status/schema mismatch | Fixed; migration applied to **test DB only** | `database/migrations/20261128_sms_delivered_status.sql` |
| DB-03 | DB host matching / account scope | Documented and scripted for `127.0.0.1` TCP | `database/least_privilege.sql`, `app/config/local.php.example` |
| OPS-01 | Non-destructive restore procedure | Implemented and exercised on throwaway databases | `docs/deployment/BACKUP_AND_DISASTER_RECOVERY.md` §3 |
| LOG-01 | Sensitive logs / mail and SMS spool | Implemented (masking + 0700/0600) | `app/helpers/functions.php`, `app/bootstrap.php`, `MailService.php`, `SmsService.php` |
| UPL-02 | Payment proof response headers | Implemented and verified | `public/payments/proof.php` |
| UPL-03 | Media publication / authorization | Implemented and verified | `public/media-stream.php` |
| ACC-01 | Demo SQL / test artifacts excluded from packages | Implemented (assertion added) | `scripts/build_release_package.php` |
| ACC-02 | Administrator password handling | Implemented | `scripts/create_admin.php`, `database/database.sql` |

## 2. Modified files (Phase 2 only)

Code and configuration:

1. `app/bootstrap.php` — log directory created `0700`; `php-error.log` touched and `chmod 0600` before use.
2. `app/helpers/functions.php` — `app_log()` uses `0700` directory and `0600` file; `mask_email()` / `mask_phone()` helpers.
3. `app/services/MailService.php` — recipient addresses masked in spool metadata; spool directory `0700`, files `0600`.
4. `app/services/SmsService.php` — phone numbers masked in spool output; spool directory `0700`, files `0600`.
5. `app/config/local.php.example` — TCP host `127.0.0.1`, `garage_app` account placeholder, explicit note about `@'localhost'` socket accounts; no real credentials.
6. `database/database.sql` — first admin is created via `scripts/create_admin.php` using `GMS_ADMIN_PASSWORD` or the hidden prompt; SMS `status` enum includes `delivered`.
7. `database/least_privilege.sql` — three accounts (`garage_app`, `garage_migrator`, `garage_backup`) all `@'127.0.0.1'`; per-table runtime grants including `sms_logs` SELECT/INSERT/UPDATE; schema-scoped migrator grants; dump-only backup grants; no `GRANT OPTION`.
8. `scripts/create_admin.php` — rejects `--password`; reads `GMS_ADMIN_PASSWORD` or interactive hidden prompt; confirmation compared with `hash_equals`; environment copy scrubbed after use; NIST length checks and bcrypt cost 12 unchanged.
9. `scripts/build_release_package.php` — blacklists `database/database-demo.sql`, `database/recover_admin.php`, `database/verify_auth_database.php`; hard failure if `database-demo.sql` is ever packaged.
10. `public/payments/proof.php` — PDF forced to `attachment`; images `inline`; `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, sandboxed `default-src 'none'` CSP, `private, no-store`.
11. `public/media-stream.php` — media must be referenced by a `videos` row; drafts require login plus `videos.view`; published assets `public, max-age=604800, immutable`; drafts `private, no-store`; `nosniff`/`DENY` added. Range/206 and MIME whitelist logic unchanged.

Documentation:

12. `docs/deployment/ENVIRONMENT_CONFIGURATION.md` — rewritten around the real loading hierarchy (no `.env`), supported vs unread variables, FPM `env[...]`, three-account least privilege, sensitive spool handling.
13. `docs/deployment/UBUNTU_24_04_DEPLOYMENT_RUNBOOK.md` — config via `shared/local.php` or FPM env; TCP `-h 127.0.0.1` migrations; three placeholder passwords; admin creation without `--password`; HSTS line commented out.
14. `docs/deployment/BACKUP_AND_DISASTER_RECOVERY.md` — realistic 24h RPO; `garage_backup` dump account; scratch-only restore that refuses the production database name.
15. `docs/deployment/SEC_01_HTTPS_HOSTING_IMPLEMENTATION_PLAN.md` — new; hosting capability inspection first, staged HSTS rollout, cases for VPS/cPanel/free shared/reverse proxy, HSTS explicitly off until verified.

Database migration (new file):

16. `database/migrations/20261128_sms_delivered_status.sql` — `MODIFY status ENUM('sent','queued','delivered','failed') NOT NULL DEFAULT 'sent'`.

## 3. Database operations performed

| Operation | Target | Result |
|-----------|--------|--------|
| `database/migrate.php` with `GMS_DB_NAME=garage_management_system_test` | Test DB only | Applied `20261128_sms_delivered_status.sql`; recorded in `schema_migrations` |
| Enum verification | Test DB | `enum('sent','queued','delivered','failed')` |
| Read-only `mysqldump --single-transaction` | Test DB | Dump used as restore source |
| `CREATE DATABASE garage_restore_phase2_*` (2 databases) | Scratch only | Imported, verified, then dropped |
| Synthetic fixture cleanup | Test DB only | Identity/booking fixtures removed after suites |

No SQL was executed against `garage_management_system` (production) or `garage_management_system_staging`. No `DROP`/`TRUNCATE` was run outside the two scratch restore databases.

## 4. Preserved invariants

- CSP unchanged and still without `unsafe-inline` (`app/bootstrap.php:54`); UPL-02 adds a stricter per-response policy for proof files only.
- CSRF remains global on every POST; no endpoint bypass added.
- RBAC and all existing roles/permissions unchanged; administrator `barok` untouched.
- Payment workflows, audit hash chain, and the `trg_payments_immutable` trigger unchanged.
- English and Amharic strings unchanged; bilingual suites pass.
- No new dependencies installed; no Supabase integration.
- No production DNS, hosting, database, or credentials changed.

## 5. Verification summary

- Full baseline: **141/141 passed** after all Phase 2 code changes.
- PHP syntax: **172 files, 0 failures**.
- Feature suites: 1.10E 17/17, role dashboards 23/23, chart payload 23/23, scroll animations 144/144, manager approval 14/14, customer booking 44/44, payment idempotency 14/14 + 12/12, video 65/65, manual payments 100/100 (staging DB).
- OPS-01: crypto round trip and tamper fail-closed verified; restored test dump reported 36 tables, 28 users, 1,351 audit records with `verifyChain()` intact; scratch databases dropped.
- UPL-02/UPL-03 verified live against disposable servers (see `phase2_test_results.md`).

## 6. New finding (pre-existing, out of Phase 2 scope)

`CustomerIdentityService::resolveCustomer()` step 3 (`app/services/CustomerIdentityService.php:88`) auto-links a walk-in customer to any registered account that shares its email, without the verification-token flow. Suite `customer_identity_1_10c_suite.php` fails 8 assertions because of this. The file is unmodified on this branch, so this is a pre-existing defect, not a Phase 2 regression. It is recorded as a release blocker in `phase2_remaining_risks.md`.

## 7. Change control

- No commit, no push, no deployment performed; all changes remain uncommitted in the working tree on `phase2-security-remediation`.
- Temporary verification scripts in `%TEMP%` were removed; only the dedicated local test server on `127.0.0.1:8080` remains running.
- Approval is required before applying `least_privilege.sql` or the SMS migration to staging/production, and before any HTTPS/HSTS change.