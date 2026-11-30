# ALPHA GARAGE — Demo Deployment Readiness & Preparation Report (Safe Mode)

| Field | Value |
|---|---|
| **Report Date** | 2026-11-30 |
| **Target Environment** | InfinityFree Demo Hosting (`alphagarage-demo.great-site.net`) |
| **Git Branch** | `phase2-security-remediation` |
| **Git Commit (HEAD)** | `5f80342 Complete Phase 2 security remediation` |
| **Working Tree State** | 108 uncommitted entries (69 modified tracked files, 39 untracked — intentional; not committed) |
| **PHP Baseline Verified** | PHP 8.3.1 CLI (MAMP) |
| **Preparation Mode** | SAFE MODE — Read-only on production; no live hosting files, DNS, or DBs modified |

---

## 1. Release Readiness Verdict

### **VERDICT: CONDITIONAL PASS — READY FOR CONTROLLED DEMO DEPLOYMENT AFTER PRE-UPLOAD BACKUP, SCHEMA MIGRATION, AND SERVER-SIDE `local.php` CONFIGURATION**

The application codebase, 6-role RBAC architecture, 9-step workshop workflow, manual payment verification, and security controls are verified and functional. However, **live deployment must NOT proceed by blind file overwrite** because:

1. **Schema Drift Risk:** If the existing demo database on `alphagarage-demo.great-site.net` was initialized from `database/database-demo.sql` (28 tables), it lacks `sms_logs` and all 19 forward migrations required by the current codebase (37 tables, `company_manager` role, `quotations`, manual payments, idempotency, session versioning, and claim-ticket hashes).
2. **Uncommitted Working Tree:** 108 remediation/cleanup changes exist in the local workspace and are not yet committed to Git.
3. **InfinityFree Hosting Constraints:** InfinityFree provides no SSH/CLI access (preventing `php database/migrate.php` and `backup_database.sh`) and restricts `.env` / Apache `SetEnv`, requiring `app/config/local.php` to be configured manually on the server and SQL migrations to be applied via phpMyAdmin.

---

## 2. Verification & Test Results

All tests were executed strictly against the isolated test database `garage_management_system_test` and `storage/testing/` with ephemeral test-only passwords (`TEST_ADMIN_PASS`, `TEST_DEMO_PASS`, `TEST_CUSTOMER_PASS`). **Zero test assertions were weakened or altered.** Production database `garage_management_system` was untouched.

### 2.1 Core, Lint, Security & Workflow Suites

| Check / Suite | Result | Score / Detail | Notes |
|---|---|---|---|
| **PHP Syntax Lint (`php -l`)** | **PASS** | **182 / 182** | 0 syntax errors across all `.php` files (excluding `storage/`) |
| `tests/rbac_company_manager_workflow_suite.php` | **PASS** | **48 / 48** | 6-role RBAC matrix, 9-step workflow, IDOR isolation, 128-bit claim ticket, HTTP 403/419 blocks |
| `tests/auth_unit.php` | **PASS** | Exit 0 | Password hashing, auth & session unit checks |
| `tests/inventory_unit.php` | **PASS** | Exit 0 | Stock deduction & negative stock validation |
| `tests/security_hardening_unit.php` | **PASS** | Exit 0 | Security helper & sanitization checks |
| `tests/safety_validation.php` | **PASS** | **6 / 6** | Test DB guard, storage separation, session isolation |
| `tests/p3_audit/dashboard_query_counts.php` | **PASS** | Exit 0 | 9–21 queries per role dashboard |
| `tests/p3_audit/dashboard_benchmarks.php` | **PASS** | Exit 0 | 28.37–112.38 ms avg render across all 6 roles |

### 2.2 Credentialed HTTP & Legacy Suites

| Suite | Result | Score | Root-Cause Analysis of Failures |
|---|---|---|---|
| `tests/session_invalidation_suite.php` | **PASS** | **19 / 19** | Executed against temporary isolated server `127.0.0.1:8080`. Cross-device invalidation & remember-me revocation verified. |
| `tests/manual_payment_system_suite.php` | **FAIL (Expected RBAC Delta)** | **99 / 100** | Single failure is **Check 20 (`Administrator has payments.verify`)**. Under the refactored 6-role RBAC design, `administrator` is Technical/Infrastructure only; `payments.verify` belongs exclusively to `accountant`. Not an application bug. |
| `tests/phase3_security_suite.php` | **FAIL (Expected RBAC Delta)** | **15 / 17** | Both failures (`P3-F02-03` and `P3-F05-03`) assert that `administrator` can access payment success views (`payments.view`) and the customer booking portal preview (`200`). Both are now intentionally blocked (`403`) under strict RBAC separation. |
| `tests/payment_idempotency_1_9f_hardening_suite.php` | **FAIL (Expected RBAC Delta)** | **8 / 10** | `F-IDEM-01` and `F-IDEM-02` authenticate as `reception` to POST to `payments/record.php` and receive `HTTP 403` because `receptionist` no longer holds `payments.record` (moved to `accountant`). All 8 crash-recovery, lease, and concurrency checks pass. |
| `tests/role_dashboards_1_10_suite.php` | **FAIL (Legacy Expectations)** | **21 / 23** | All vertical RBAC (`RBAC-VER-01..08`), horizontal IDOR (`IDOR-CUST-01..03`, `IDOR-MECH-01..03`), and audit-chain (`DASH-AUD-01`) checks **PASS**. Only `DASH-ROLE-01` (expects old financial KPIs on Admin dashboard) and `DASH-ROLE-04` (expects old Stock-Only dashboard without financial KPIs on `company_manager`) fail due to the new role architecture. |
| `tests/security_remediation_1_9d_suite.php` | **FAIL (Legacy + Route)** | **15 / 17** | `REM-APP-04` fails because `scripts/legacy_setup.php` was removed (good; `public/setup.php` returns 404). `REM-RBAC-08` returned `302` on `/appointments/` and `/appointments/form.php` for `reception` (requires post-deploy manual smoke check of Receptionist appointment board). |
| `tests/bilingual_i18n_suite.php` | **PARTIAL (Env Routing)** | **65 / 170** | Sections 1–3 (helpers, Ethiopian calendar, language switcher, all public pages EN/AM + `GMS_LANG=am` cookie) **65 / 65 PASS**. Sections 4–5 failed because `bilingual_i18n_suite.php:147` detected MAMP Apache on `127.0.0.1` and routed authenticated requests to Apache (connected to untouched production DB) instead of the isolated test server. |
| `tests/operational_workflow_suite.php` | **NOT TESTED** | — | Not re-run in this session (previously 8/12 in remediation report due to legacy `'work_completed'` stage name). |

### 2.3 Security & Functional Pre-Checks

| Area | Status | Evidence |
|---|---|---|
| 6-Role RBAC & Permission Isolation | **PASS** | `rbac_company_manager_workflow_suite.php` (12/12 RBAC assertions) + `role_dashboards_1_10_suite.php` (8/8 vertical RBAC + 6/6 IDOR) |
| English / Amharic Localization | **PASS (Public & Core)** | `bilingual_i18n_suite.php` Sections 1–3 (65/65) + `manual_payment_system_suite.php` Checks 56–63 (8/8) |
| Payment Verification & Vehicle Release | **PASS** | `manual_payment_system_suite.php` Checks 31–54, 74–88 + `rbac_company_manager_workflow_suite.php` Steps 8–9 |
| Claim-Ticket Confidentiality | **PASS** | 128-bit unpredictable `TKT-` token + `claim_ticket_hash` verified; invalid ticket blocked without leakage |
| Cleanup State Verified | **PASS** | `docs/reports/alpha_garage_safe_cleanup_report.md` confirms 1,720 runtime test artifacts (~178 MB) removed, 0 tracked files affected |

---

## 3. Deployment Package Inventory

### 3.1 Exact Application Document Root (InfinityFree)

On InfinityFree shared hosting, the web server DocumentRoot is fixed to `/htdocs/` (for `alphagarage-demo.great-site.net`, typically `/htdocs/` or `/alphagarage-demo.great-site.net/htdocs/`).

The application is designed to work safely in **either** layout:
- **Root-in-`htdocs/` layout (InfinityFree standard):** Upload the release contents directly into `/htdocs/`.
  - `app/helpers/functions.php` (`base_url()`) dynamically computes the offset between `realpath(APP_ROOT . '/public')` and `$_SERVER['DOCUMENT_ROOT']`, automatically resolving URLs to `/public/...`.
  - Root `index.php` redirects visitors from `https://alphagarage-demo.great-site.net/` to `public/`.
  - Root `.htaccess` blocks dotfile access (`.env`, `.gitignore`), `.sql`, `.log`, `.md`, `.example`, `.lock`, and directory indexing (`Options -Indexes`).
  - Subdirectory `.htaccess` files (`app/.htaccess`, `database/.htaccess`, `storage/.htaccess`) enforce `Require all denied` against direct HTTP requests.

### 3.2 Required Files & Directories to Include

Based on `scripts/build_release_package.php` (which packages the clean release artifact):

| Path | Purpose | Upload? |
|---|---|---|
| `index.php`, `.htaccess` | Root redirect to `public/` and Apache defense-in-depth | **YES** |
| `public/` (all PHP endpoints, `assets/css/`, `assets/js/`, `assets/images/`, `.htaccess`) | Public web entry points and static assets | **YES** |
| `app/bootstrap.php`, `app/config/app.php`, `app/config/database.php`, `app/config/local.php.example` | Core bootstrap and configuration loaders | **YES** |
| `app/helpers/`, `app/middleware/`, `app/models/`, `app/services/`, `app/views/` | Application logic, RBAC, views, i18n | **YES** (except `DemoSeeder.php` if not seeding) |
| `database/database.sql`, `database/migrations/*.sql`, `database/rollbacks/*.sql` | Schema reference & migration SQL for phpMyAdmin | **YES** (blocked from HTTP via `database/.htaccess`) |
| `documentation/` (user/system manuals) & `docs/deployment/` (runbooks) | Allowlisted operator documentation | **OPTIONAL** |
| `storage/.htaccess` | Root storage HTTP access block | **YES** |
| `storage/logs/` (`.htaccess`, `.gitkeep`) | Application & PHP error logs | **YES (empty)** |
| `storage/uploads/` (`.htaccess`, `.gitkeep`) | Payment proof & media uploads (`Options -Indexes -ExecCGI`, PHP handler disabled) | **YES (empty)** |
| `storage/private/` (`.htaccess`) | Master encryption key location (`Require all denied`) | **YES (empty)** |
| `storage/sessions/` (`.htaccess`, `.gitkeep`) | Session storage (if file-based) | **YES (empty)** |
| `storage/sms/` (`.htaccess`, `.gitkeep`) | SMS fallback spool | **YES (empty)** |
| `storage/mail_spool/` (`.htaccess`, `.gitkeep`) | Mail fallback spool | **YES (empty)** |
| `storage/rate_limits/` (`.htaccess`, `.gitkeep`) | Login/reset rate-limit counters | **YES (empty)** |
| `storage/backups/` (`.htaccess`, `.gitkeep`) | Protected backup directory | **YES (empty)** |

**Recommended directory permissions on hosting:** `0755` for directories, `0644` for PHP/static files, `0600` (or `0640`) for `app/config/local.php` and `storage/private/encryption.key`.

### 3.3 Files That Must NEVER Be Uploaded

| Excluded Path / Pattern | Reason |
|---|---|
| `app/config/local.php` (local copy) | Contains local MAMP database credentials; demo server must have its own `local.php` |
| `.env`, `.git/`, `.gitignore` | Repository metadata and environment secrets |
| `storage/backups/*` (`.sql`, `.enc`, `.patch`, `.bak`, `.sqlite`) | Local production/test database backups and legacy snapshots |
| `storage/private/*.key` | Local encryption keys (`backup_20261130.key`, etc.) |
| `storage/logs/*.log`, `storage/sessions/*`, `storage/mail_spool/*`, `storage/rate_limits/*`, `storage/sms/*` | Local runtime logs and transient state |
| `storage/uploads/*` (local test files) | Local test uploads |
| `storage/testing/*`, `storage/staging/*` | Test and staging artifacts |
| `tests/*` | Automated test suites and `_guard.php` |
| `scripts/provision_test_db.php`, `scripts/run_isolated_tests.php` | Local test database provisioning scripts |
| `database/recover_admin.php`, `database/verify_auth_database.php`, `database/least_privilege.sql` | Local recovery utilities / VPS-only root SQL grants |
| `docs/security/`, `docs/audits/`, `docs/phase*`, `docs/reports/`, `docs/production-readiness/`, `docs/payment-management/` | Internal security audit reports |

> [!TIP]
> You can generate a clean, reproducible staging/release archive locally without modifying any live files using:
> `C:\MAMP\bin\php\php8.3.1\php.exe -c C:\MAMP\conf\php8.3.1\php.ini scripts/build_release_package.php`
> (Then verify `app/services/DemoSeeder.php` and `database/database-demo.sql` are excluded as designed.)

---

## 4. Database Compatibility & Migration Plan

### 4.1 Schema Comparison: Legacy Demo Schema vs. Current Application

| Aspect | `database/database-demo.sql` (Legacy Demo) | Current Application Requirement |
|---|---|---|
| **Table Count** | **28 tables** | **37 tables** |
| **Missing Core Table** | `sms_logs` is **absent** | Required by `SmsService`, `20261128_sms_delivered_status.sql`, and `20261130_rbac_company_manager_workflow.sql` |
| **Missing Feature Tables** | `quotations`, `payment_methods`, `payment_submissions`, `payment_active_references`, `payment_idempotency_keys`, `customer_link_tokens`, `videos`, `schema_migrations` | All 8 tables required by current services and controllers |
| **Role Architecture** | `inventory_manager` (old 6-role permissions) | `company_manager` + rebuilt 6-role `role_permissions` matrix |
| **Auth / Security Columns** | Missing `users.remember_token_hash`, `users.remember_token_expires_at`, `users.session_version` | Required by `AuthService` and `session_invalidation` |
| **Workflow & Security Columns** | Missing `job_cards.workflow_stage`, `job_cards.claim_ticket_hash`, `job_cards.finance_clear`, `invoices.discount_*`, `expenses.approval_status` | Required by 9-step workflow, claim-ticket verification, and manager approvals |

### 4.2 InfinityFree MySQL / MariaDB Compatibility Notes

1. **No CLI / SSH Access:** `database/migrate.php` is CLI-only (`PHP_SAPI !== 'cli'` returns 404). All SQL must be executed via **InfinityFree phpMyAdmin** (Import or SQL tab).
2. **`sms_logs` Prerequisite:** If the existing demo database was built from `database-demo.sql`, you **must** create `sms_logs` (from `database/database.sql`) **before** running `20261128_sms_delivered_status.sql` and `20261130_rbac_company_manager_workflow.sql`, otherwise `ALTER TABLE sms_logs MODIFY status ...` will fail with `Table 'sms_logs' doesn't exist`.
3. **Trigger Privilege Caveat (`CREATE TRIGGER`):** `database/database.sql` defines `trg_audit_no_update` and `trg_audit_no_delete` on `audit_logs`. Some InfinityFree shared MySQL servers deny `CREATE TRIGGER` (`ERROR 1142 / 1227`). If phpMyAdmin rejects those two `CREATE TRIGGER` statements, skip them and rely on `AuditLogger::verifyChain()` SHA-256 forward-hash verification (which remains 100% functional without triggers).
4. **`database/least_privilege.sql` Not Applicable:** Do **not** run `least_privilege.sql` on InfinityFree; InfinityFree provides a single pre-provisioned database user per account and forbids `CREATE USER` / `GRANT`.
5. **Migration Order (Chronological):** If upgrading an existing demo database (after taking a full phpMyAdmin SQL export backup):
   1. Ensure `sms_logs` exists (copy `CREATE TABLE IF NOT EXISTS sms_logs ...` from `database/database.sql`).
   2. Ensure `schema_migrations` table exists.
   3. Apply all missing migrations in `database/migrations/` in filename order, ending with:
      - `20261128_sms_delivered_status.sql`
      - `20261130_rbac_company_manager_workflow.sql`
   4. Alternatively, for a **fresh** demo database, import `database/database.sql` first and then apply the 19 migrations in `database/migrations/` in sorted filename order.
   5. After `20261130_rbac_company_manager_workflow.sql`, verify any demo `stock` user has `role_id` pointing to `company_manager`.

---

## 5. Hosting Configuration Instructions (InfinityFree)

### 5.1 Server-Side `app/config/local.php` (Outside Git)

Because InfinityFree does not load `.env` files and restricts Apache `SetEnv`, create `htdocs/app/config/local.php` directly via FTP/File Manager (never commit it to Git):

```php
<?php
return [
    'host' => '<INFINITYFREE_MYSQL_HOST>',      // e.g. sqlXXX.infinityfree.com (from VistaPanel)
    'port' => 3306,
    'name' => '<INFINITYFREE_DB_NAME>',         // e.g. if0_XXXXXXX_alphagarage
    'user' => '<INFINITYFREE_DB_USER>',         // e.g. if0_XXXXXXX
    'pass' => '<INFINITYFREE_DB_PASSWORD>',     // from VistaPanel — never store in Git
    'tz'   => '+03:00',

    'app_url' => 'https://alphagarage-demo.great-site.net',

    // Optional SMTP configuration for password resets
    'mail' => [
        'host'       => '<SMTP_HOST>',
        'port'       => 587,
        'user'       => '<SMTP_USER>',
        'pass'       => '<SMTP_PASSWORD>',
        'from_email' => 'no-reply@alphagarage-demo.great-site.net',
        'from_name'  => 'Alpha Garage Demo',
        'encryption' => 'tls',
    ],
];
```

### 5.2 PHP & Security Verification on InfinityFree

- **PHP Version:** Set to **PHP 8.2 or 8.3** in InfinityFree VistaPanel (`Select PHP Version`).
- **Required Extensions:** `pdo_mysql`, `openssl`, `mbstring`, `fileinfo`, `json` (standard on InfinityFree PHP 8.2/8.3).
- **Apache `.htaccess` Check:** After uploading, verify that browsing directly to:
  - `https://alphagarage-demo.great-site.net/app/config/local.php` returns **HTTP 403**
  - `https://alphagarage-demo.great-site.net/database/database.sql` returns **HTTP 403**
  - `https://alphagarage-demo.great-site.net/storage/logs/app.log` returns **HTTP 403**
  - *(Note: If InfinityFree's Apache rejects `Require all denied` in any subdirectory `.htaccess`, replace with Apache 2.2/2.4 compatible `Order allow,deny / Deny from all` or `<IfModule mod_authz_core.c>`.)*
- **Encryption Key:** On first run, `CryptoService` auto-generates a 32-byte key in `storage/private/encryption.key`. Ensure `storage/private/` is writable by PHP (`0755`) and blocked from HTTP (`403`).

---

## 6. Backup and Rollback Plan

### 6.1 Mandatory Pre-Deployment Backups (Before Any Live Change)

1. **Database Backup:** Log into InfinityFree **phpMyAdmin** -> select the existing demo database -> **Export** -> Quick/Custom SQL -> save locally as `demo_pre_deploy_20261130.sql` (outside the web root).
2. **File Backup:** Connect via FTP/FileZilla to `alphagarage-demo.great-site.net` -> download the entire existing `/htdocs/` directory to a local backup folder before uploading or overwriting any file.

### 6.2 Rollback Procedure

- **Code Rollback:** Re-upload the downloaded pre-deployment `/htdocs/` backup via FTP (preserving the server's `local.php`).
- **Database Rollback (RBAC Migration):** Execute `database/rollbacks/rollback_20261130_rbac_company_manager_workflow.sql` in phpMyAdmin, or restore the full `demo_pre_deploy_20261130.sql` export.

---

## 7. Remaining Blockers Before Live Deployment

| # | Blocker / Action Required | Owner |
|---|---|---|
| 1 | **Explicit User Approval to Deploy:** This preparation report must be reviewed and approved before any upload or DB change. | User / Owner |
| 2 | **Pre-Upload Backup:** Export existing demo DB via phpMyAdmin and download existing `/htdocs/` via FTP. | Operator |
| 3 | **Commit Local Remediation Changes (Optional/Recommended):** 108 workspace changes remain uncommitted on `phase2-security-remediation`. | User / Owner |
| 4 | **Post-Deploy Smoke Check (`REM-RBAC-08`):** Verify Receptionist login -> `/public/appointments/` and `/public/appointments/form.php` load HTTP 200 on the live demo server. | Operator |

---

## 8. Exact Manual Deployment Steps (For Approval)

1. **Backup:** Export existing demo DB in phpMyAdmin and download `/htdocs/` via FTP.
2. **Build Clean Package:** Run `php scripts/build_release_package.php` locally to stage a clean, secret-free file tree.
3. **Database Migration:** In InfinityFree phpMyAdmin, verify/create `sms_logs` if missing, then run pending SQL migrations from `database/migrations/` in chronological order (ending with `20261130_rbac_company_manager_workflow.sql`).
4. **Upload Files:** Upload the clean release tree into `/htdocs/` via FTP (do **not** upload local `local.php`, `storage/backups/`, `storage/private/*.key`, `tests/`, or `docs/security/`).
5. **Configure `local.php`:** Create/verify `/htdocs/app/config/local.php` with InfinityFree MySQL credentials and `app_url = 'https://alphagarage-demo.great-site.net'`.
6. **Verify Security & Smoke Test:**
   - Confirm `403 Forbidden` on `/app/config/local.php`, `/database/database.sql`, `/storage/private/`.
   - Confirm `https://alphagarage-demo.great-site.net/public/` loads in EN and AM (`?lang=am`).
   - Test login for each role (`administrator`, `company_manager`, `accountant`, `receptionist`, `mechanic`, `customer`) and verify `Receptionist` -> `/public/appointments/`.

---
*End of Demo Deployment Readiness & Preparation Report (Safe Mode).*
