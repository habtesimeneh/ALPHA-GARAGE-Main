# ALPHA GARAGE — Demo Release Package & Migration Review Report

| Field | Value |
|---|---|
| **Report Date** | 2026-11-30 |
| **Target Environment** | InfinityFree Demo Hosting (`alphagarage-demo.great-site.net`) |
| **Release Tag** | `v1.0.3-staging` |
| **Git Branch** | `phase2-security-remediation` |
| **Git Commit (HEAD)** | `5f80342 Complete Phase 2 security remediation` |
| **Execution Mode** | BUILD & VERIFY ONLY — No uploads, no DB execution, no commits |

---

## 1. Release Builder Inspection (`scripts/build_release_package.php`)

Before execution, `scripts/build_release_package.php` (377 lines) was inspected and confirmed **SAFE**:
- **Reads:** `app/`, `database/`, `public/`, root files (`.env.example`, `README.md`, `.htaccess`, `index.php`), `storage/.htaccess`, 3 scripts (`backup_database.sh`, `backup_crypto.php`, `create_admin.php`), and 11 allowlisted documentation files.
- **Does NOT modify source:** Copies files into `$releaseDir` (passed via `$argv[1]`) without modifying any source file.
- **Does NOT overwrite existing packages:** When invoked with a dedicated output directory (`storage/staging/demo_20261130`), existing packages in `storage/staging/releases/` (`v1.0.0`–`v1.0.3`) remained untouched.
- **Excludes sensitive files:** Blacklists `app/config/local.php`, `app/services/DemoSeeder.php`, `database/database-demo.sql`, `database/recover_admin.php`, `database/verify_auth_database.php`, `tests/`, `storage/backups/`, `storage/logs/*.log`, `storage/uploads/*`, `storage/private/encryption.key`, `scripts/provision_test_db.php`, `scripts/run_isolated_tests.php`, `.git/`, and `.bak`/`.tmp` files.
- **Built-in secret scan:** Halts packaging if any hardcoded demo credentials or test shortcuts appear in packaged files.

---

## 2. Package Output, Size & SHA-256 Manifest

| Artifact | Value |
|---|---|
| **Staged Directory** | `c:\MAMP\htdocs\ALPHA-GARAGE - Copy\AutoPro_Garage-main\storage\staging\demo_20261130\alpha-garage-v1.0.3-staging` |
| **Tarball Archive** | `c:\MAMP\htdocs\ALPHA-GARAGE - Copy\AutoPro_Garage-main\storage\staging\demo_20261130\alpha-garage-v1.0.3-staging.tar.gz` |
| **Checksum Sidecar** | `c:\MAMP\htdocs\ALPHA-GARAGE - Copy\AutoPro_Garage-main\storage\staging\demo_20261130\alpha-garage-v1.0.3-staging.sha256` |
| **Total Packaged Files** | **222 files** |
| **Uncompressed Size** | **2.42 MB** (`2,534,879` bytes) |
| **Compressed Tarball Size** | **0.58 MB** (`608,789` bytes) |
| **Tarball SHA-256** | `1c6cf6dda26f40b0229ad3dc1f826ee43688517b21fd5fa0650a7cde5f63bbff` |

### Key Packaged File SHA-256 Checksums

| File | SHA-256 |
|---|---|
| `index.php` | `e552e57913586cda3a09cdfa8412b4c991050911fea635fd3a730c94abccb996` |
| `.htaccess` | `fb64f97662c6234587089dea12cc07c95a48878b8095e0eeaf8f548fcc2d5ed3` |
| `app/bootstrap.php` | `a6f5b97e18b4ef1826891d651d13e004f5e77283abee104418e8d64bc92895f8` |
| `app/config/app.php` | `fa756479fdc068964a6060f9b929f24e13e4dbd17e24eb896b49b49b8610` |
| `app/config/database.php` | `7d80b19bd1d0be31360891cc2b6cdfc3e0a669cddf821edd20eb16319e3fed61` |
| `app/config/local.php.example` | `b26b82c3a7ae5189570575a60e590466e81a284298aebf1ebf82709b1341cfba` |
| `app/helpers/functions.php` | `85e4102a7a1d7388f36419415e0b91700ff2cf20e78a80cd411ee669a4e70d21` |
| `app/helpers/i18n.php` | `5540042508fae5c90f91aa4a7f1efd7ac5552616619f93e4051b0a43f934bd49` |
| `app/middleware/auth.php` | `f19bf9d396d61d5adb9d33992b1fdb3bd55996ab496cfff4883e0e19ad1d5968` |
| `app/middleware/permissions.php` | `c0b1e0d472e57581a0ab1ee0ec852b0b478e5c199fc33016ca17092bff6d343f` |
| `public/index.php` | `3c23e8a89942dd912fa691f5cee6a118d43ed198e2232d973d4697fd0d477149` |
| `public/login.php` | `6050b84d0bf075976f2e2f736dcf13cb27fb9bb064ace95bd7610893b3674eb3` |
| `public/dashboard.php` | `59539e865dbf1598215abcd5bb8cb47279bfcc23c450ceee8936a913e243f6e5` |
| `database/database.sql` | `8bb7b6a5a9ba08e2b3ba03e90bc4b4ce8536999ce01fd3f7e5df72b819f2b0e0` |
| `database/migrations/20261128_sms_delivered_status.sql` | `c41a8c5f820f631120ca9f5f6039364d39e263088b5c7c6b0534dbb779126098` |
| `database/migrations/20261130_rbac_company_manager_workflow.sql` | `5ced15d87af5b9aeb9b54aaaea0a7bb9726f3701c3f55619da58d63bfd0e1e04` |

---

## 3. Package Verification Results

### 3.1 PHP Syntax Lint
- **Result:** **PASS — 129 / 129 `.php` files inside the package passed `php -l` with 0 failures.**

### 3.2 Included & Excluded Files

| Category | Status | Details |
|---|---|---|
| Core App (`app/`) | **INCLUDED** | Services, models, middleware, views, `i18n.php`, `ethiopian_calendar.php`, `app.php`, `database.php`, `local.php.example` |
| Public Web (`public/`) | **INCLUDED** | All PHP endpoints, **22 CSS files**, **13 JS files**, **1 image** (`logo.svg`), `public/.htaccess` |
| Database (`database/`) | **INCLUDED** | `database.sql`, all 19 `migrations/*.sql`, `rollbacks/rollback_20261130_rbac_company_manager_workflow.sql`, `migrate.php`, `run_workflow_migration.php` |
| Storage Skeleton (`storage/`) | **INCLUDED (empty)** | `backups/`, `logs/`, `mail_spool/`, `private/`, `rate_limits/`, `sessions/`, `uploads/` (each with `.htaccess` & `.gitkeep`, except `private/` with `.htaccess` only) |
| Scripts (`scripts/`) | **INCLUDED (allowlisted)** | `backup_database.sh`, `backup_crypto.php`, `create_admin.php` |
| Docs (`docs/deployment/`, `documentation/`) | **INCLUDED (allowlisted)** | 5 deployment runbooks + 6 user/design manuals |
| `app/config/local.php` | **EXCLUDED** | Local machine DB credentials — must be created separately on InfinityFree |
| `.env`, `.git/`, `.gitignore` | **EXCLUDED** | Secrets and repository metadata |
| `storage/backups/*`, `storage/private/*.key` | **EXCLUDED** | Local DB backups, `.bak` snapshots, and encryption keys |
| `storage/testing/`, `storage_test/`, `tests/` | **EXCLUDED** | Test runtime artifacts and test suites |
| `app/services/DemoSeeder.php`, `database/database-demo.sql` | **EXCLUDED** | Blacklisted by `build_release_package.php` to prevent accidental demo credential seeding |
| `docs/security/`, `docs/audits/`, `docs/phase*`, `docs/reports/` | **EXCLUDED** | Internal security audits and phase reports |

### 3.3 Secret-Exposure Scan
- **Result:** **PASS** — Zero credentials, zero test shortcuts (`quickLogin`, `demo-role-card`, hardcoded test passwords), zero `.key`, `.bak`, `.tmp`, `.log`, or `.enc` files found in the package.

### 3.4 Routing & Access-Protection Checks
- **Root routing:** Root `index.php` redirects to `public/`. `app/helpers/functions.php` (`base_url()`) dynamically detects `/public` when deployed into `/htdocs/`.
- **`.htaccess` guards verified (12 files):**
  - `.htaccess` (426 B): `Options -Indexes`, blocks `.sql`, `.log`, `.md`, `.example`, `.lock`, and dotfiles.
  - `app/.htaccess` (20 B): `Require all denied`
  - `database/.htaccess` (20 B): `Require all denied`
  - `public/.htaccess` (101 B): `Options -Indexes`, `DirectoryIndex index.php`, blocks dotfiles.
  - `storage/.htaccess` (20 B) + `backups/`, `logs/`, `mail_spool/`, `private/`, `rate_limits/`, `sessions/` `.htaccess` (19 B each): `Require all denied`
  - `storage/uploads/.htaccess` (155 B): `Options -Indexes -ExecCGI`, `RemoveHandler`/`RemoveType` for `.php`/`.phtml`/`.php8`, `Require all granted` (safe static/proof serving without PHP execution).

---

## 4. Database Migration Review (NO EXECUTION)

Moving an existing demo database (28 tables from `database-demo.sql`) to the 37-table target schema requires careful ordering because `database-demo.sql` omits `sms_logs` and all 19 forward migrations.

### Ordered Migration Plan

| Order | Migration / Step | Predecessor / Dependency | Tables / Columns Affected | Idempotent? | MySQL / Privilege Notes | Data Impact & Rollback |
|---|---|---|---|---|---|---|
| **0** | **Pre-check: `sms_logs` table** (from `database/database.sql`) | `users` | Creates `sms_logs` (`CREATE TABLE IF NOT EXISTS`) | **YES** | Standard InnoDB DDL; **REQUIRED before #17 & #19** | No existing data altered |
| **1** | `20261108_expense_ledger.sql` | `users`, `roles`, `permissions` | Creates `expenses`; inserts `expenses.*` permissions & `role_permissions` | **YES** (`IF NOT EXISTS`, `INSERT IGNORE`) | Standard DDL/DML; **do NOT run comment-only `GRANT` line on InfinityFree** | Additive only |
| **2** | `20261109_job_card_priority.sql` | `job_cards` | Adds `job_cards.priority` ENUM | **YES** (`information_schema` guard) | Uses `PREPARE/EXECUTE` (supported on MySQL 5.7+/8.0 & MariaDB 10.3+) | Additive; defaults `'Normal'` |
| **3** | `20261113_payment_idempotency.sql` | `invoices`, `users` | Creates `payment_idempotency_keys` | **YES** (`IF NOT EXISTS`) | Standard InnoDB DDL | Additive only |
| **4** | `20261117_customer_identity_verification.sql` | `customers`, `users` | Adds `customers.user_id` + FK; creates `customer_link_tokens`; backfills `customers.user_id` | **YES** (`information_schema` + `IF NOT EXISTS`) | Uses `PREPARE/EXECUTE` | Updates `customers.user_id` where matched; additive |
| **5** | `20261121_create_videos_table.sql` | `users`, `roles`, `permissions` | Creates `videos`; seeds `videos.manage` & 4 video rows | **YES** (`IF NOT EXISTS`, `ON DUPLICATE KEY UPDATE`) | Standard DDL/DML | Upserts video titles on duplicate slug |
| **6** | `20261122_manual_payment_system.sql` | `invoices`, `customers`, `payments`, `users` | Creates `payment_methods`, `payment_submissions`; seeds 26+ Ethiopian providers & `payments.verify`/`payments.methods` | **YES** (`IF NOT EXISTS`, `INSERT IGNORE`, `ON DUPLICATE KEY UPDATE`) | Standard InnoDB DDL/DML | Updates provider metadata on duplicate `code` |
| **7** | `20261122_payment_system_enhancements.sql` | `payment_methods`, `payment_submissions` (#6) | Adds `merchant_number`, `till_number`, `branch`, `account_type`, `icon`, `snapshot_*` columns; creates `payment_active_references` | **YES** (`information_schema` + `IF NOT EXISTS`) | Uses `PREPARE/EXECUTE` | Additive only |
| **8** | `alpha_garage_brand.sql` | `garage_settings` | Updates `garage_settings` branding text | **YES** | Standard `UPDATE` | Overwrites `garage_name`/tagline in `garage_settings` |
| **9** | `contact_inquiries.sql` | None | Creates `contact_inquiries` | **YES** (`IF NOT EXISTS`) | Standard InnoDB DDL | Additive only |
| **10** | `enterprise_upgrade.sql` | `vehicles`, `job_cards`, `mechanics`, `customers`, `spare_parts` | Adds `vehicles.vehicle_type`, `vehicles.notes`, `spare_parts.supplier_id`; creates `suppliers`, `services`, `job_services`, `appointments`, `notifications`; seeds catalog | **YES** (`information_schema`, `IF NOT EXISTS`, `INSERT IGNORE`) | Uses `PREPARE/EXECUTE` | Additive only |
| **11** | `password_resets.sql` | `users`, `roles`, `permissions` | Adds `users.phone`; creates `password_resets`; ensures `customer` role | **YES** (`information_schema`, `IF NOT EXISTS`, `INSERT IGNORE`) | Uses `PREPARE/EXECUTE` | Additive only |
| **12** | `add_remember_token_to_users.sql` | `users` | Adds `users.remember_token`, `users.remember_expires_at` | **NO** (bare `ALTER TABLE`) | Will fail if columns already exist; check `DESCRIBE users` first | Additive; irreversible without `DROP COLUMN` |
| **13** | `add_session_version_to_users.sql` | `users` | Adds `users.session_version` | **YES** (`information_schema` guard) | Uses `PREPARE/EXECUTE` | Additive; defaults `0` |
| **14** | `extend_job_updates_types.sql` | `job_updates` | Expands `job_updates.update_type` ENUM | **YES** (`MODIFY` ENUM superset) | Standard `ALTER TABLE` | Preserves existing rows |
| **15** | `revoke_customer_staff_access.sql` | `roles`, `role_permissions` | Deletes any `role_permissions` for `customer`; updates `roles.description` | **YES** | Standard `DELETE`/`UPDATE` | Removes staff perms from `customer` role |
| **16** | `widen_login_attempt_username.sql` | `login_attempts` | Widens `login_attempts.username` to `VARCHAR(150)` | **YES** | Standard `ALTER TABLE` | Non-destructive |
| **17** | `20261122_priority3_performance_indexes.sql` | `appointments` (#10), `password_resets` (#11), `job_cards`, `invoices`, `vehicles`, `inventory_transactions`, `part_requests` | Adds 8 composite indexes; drops `password_resets.idx_pr_hash` | **NO** (bare `CREATE INDEX` & `DROP INDEX`) | Will fail if indexes already exist or `idx_pr_hash` is absent | Reversible via commented `DOWN` SQL |
| **18** | `20261128_sms_delivered_status.sql` | `sms_logs` (#0) | Modifies `sms_logs.status` ENUM to add `'delivered'` | **YES** | **Fails if `sms_logs` does not exist** | Non-destructive |
| **19** | `20261130_rbac_company_manager_workflow.sql` | `roles`, `permissions`, `role_permissions`, `expenses` (#1), `invoices`, `job_cards`, `sms_logs` (#0) | Renames `inventory_manager` -> `company_manager`; rebuilds all 6 `role_permissions`; creates `quotations`; adds `expenses.approval_*`, `invoices.discount_*`, `job_cards.claim_ticket_hash`, `job_cards.finance_clear`; updates `sms_logs.status` | **YES** (uses `information_schema`, `INSERT IGNORE`, `IF NOT EXISTS`) | **Fails if `sms_logs` does not exist** | Rebuilds `role_permissions` (reversible via `database/rollbacks/rollback_20261130_rbac_company_manager_workflow.sql`) |

> [!WARNING]
> **Do NOT run `database/least_privilege.sql` on InfinityFree.** It is included in `database/` for dedicated VPS setups, but InfinityFree forbids `CREATE USER` / `GRANT` / `CREATE TRIGGER` on shared MySQL accounts. Also note: if `CREATE TRIGGER` (`trg_audit_no_update`, `trg_audit_no_delete` in `database.sql`) is rejected by InfinityFree phpMyAdmin, skip those 2 statements and rely on `AuditLogger::verifyChain()`.

---

## 5. Known Limitations & Git State

1. **Missing `storage/sms/` in Package Skeleton:** `build_release_package.php` creates 7 subdirectories under `storage/` (`backups`, `logs`, `mail_spool`, `private`, `rate_limits`, `sessions`, `uploads`) but omits `storage/sms/` (used by `SmsService` for `sms_spool.log`). Parent `storage/.htaccess` still blocks HTTP access, and `SmsService` auto-creates `storage/sms/`, or it can be created manually with `.htaccess` (`Require all denied`) during upload.
2. **InfinityFree Apache `.htaccess` Syntax:** All packaged `.htaccess` files use Apache 2.4 `Require all denied`. Verify post-upload that `/app/config/local.php` and `/database/database.sql` return HTTP 403.
3. **Git Status Before & After Build:**
   - **Before build:** Branch `phase2-security-remediation`, HEAD `5f80342`, `108` status entries.
   - **After build:** Branch `phase2-security-remediation`, HEAD `5f80342`, `108` status entries (unchanged; `storage/staging/` is git-ignored).
4. **Confirmation:** Zero live hosting files, DNS/network settings, or database records/schemas were modified.

---
*Package build and verification complete. Awaiting your explicit approval before any upload, migration, or commit.*
