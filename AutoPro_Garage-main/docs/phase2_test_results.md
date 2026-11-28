# ALPHA GARAGE — Phase 2 Test Results

- Date: 2026-11-28
- Host: local MAMP staging (Windows 10, PHP 8.3.1, MySQL 8, Apache :80)
- Isolation: destructive tests used `garage_management_system_test` and local storage only. Production was not written to and not read for schema checks.
- Final baseline: **141 / 141 passed**.

## 1. Static validation

| Check | Command | Result |
|-------|---------|--------|
| PHP syntax, whole tree | `php -l` over `app public scripts tests database` | 172 files, 0 failures |
| CSP header | `curl -I` on live dev server | `script-src 'self'`, no `unsafe-inline`, `object-src 'none'`, `frame-ancestors 'none'` |
| Migration checksum guard | `database/migrate.php` | Applied once; re-run reports "Already applied" |

## 2. Baseline and feature suites

| Suite | Result | Notes |
|-------|--------|-------|
| `tests/run_tests.php` (full baseline) | **141 / 141** | Includes auth, rate limiting, RBAC, IDOR, CSRF, SQLi, XSS, stock, invoices, payments, audit chain, append-only triggers |
| `tests/video_management_suite.php` | 65 / 65 | Gallery, search, bilingual, media streaming, RBAC, nav |
| `tests/security_remediation_1_9d_suite.php` | 16 / 17 | `REM-APP-04` expects `scripts/legacy_installer/`; pre-existing environment difference, not a Phase 2 change |
| `tests/manual_payment_system_suite.php` | 100 / 100 | Ran against staging DB (read/write staging only) |
| `tests/operational_workflow_suite.php` | 12 / 12 | Workflow regression |
| `tests/bilingual_i18n_suite.php` | 170 / 170 | English + Amharic |
| `tests/customer_booking_suite.php` | 44 / 44 | Booking conversion and fixtures |
| `tests/customer_identity_1_10e_suite.php` | 17 / 17 | Secure GET/POST separation, CSRF, rate limit, token replay, open-redirect, audit chain |
| `tests/customer_identity_1_10c_suite.php` | 7 / 15 | **8 failures = pre-existing auto-link defect, see §6** |
| `tests/payment_idempotency_1_9e_suite.php` | 14 / 14 | Production DB untouched |
| `tests/payment_idempotency_1_9f_hardening_suite.php` | 12 / 12 | Production DB untouched |
| `tests/role_dashboards_1_10_suite.php` | 23 / 23 | Role dashboards and audit chain |
| `tests/chart_payload_contract_1_11e_suite.php` | 23 / 23 | Chart schema contract |
| `tests/scroll_animations_1_12_suite.php` | 144 / 144 | UI animation assertions |
| `tests/manager_approval_removal_suite.php` | 14 / 14 | Approval removal + cleanup |

Baseline was re-run after every code change; the final run is the 141/141 above.

## 3. OPS-01 scratch restore exercise

Procedure followed exactly as documented in `docs/deployment/BACKUP_AND_DISASTER_RECOVERY.md` §3, using throwaway databases and a scratch directory under `%TEMP%`.

Crypto round trip:

| Step | Result |
|------|--------|
| Encrypt (AES-256-GCM, PBKDF2 100k) | OK |
| Verify tag | `OK: Authentication tag verified successfully (62573 bytes payload)` |
| Decrypt and compare SHA-256 | Source and restored hashes identical (`a4cf8dd6…9f14`) |
| Tampered ciphertext | `Authentication failed`, exit 1, no plaintext file written (fail-closed) |

Restore A — cleaned legacy dump (schema/data as delivered):

| Check | Result |
|-------|--------|
| Database | `garage_restore_phase2_20261128_213327` (guard refused production-like names) |
| Tables | 34 |
| Users / audit logs | 0 / 0 (dump is a cleaned handover copy) |
| Audit chain | `ok=1`, 0 records |
| Migrations recorded | 13 |

Restore B — read-only dump of the test database (data-bearing):

| Check | Result |
|-------|--------|
| Database | `garage_restore_phase2_test_20261128_213327` |
| Tables | 36 |
| Users | 28 |
| Appointments / payments / videos | 16 / 59 / 4 |
| Audit chain | `ok=1`, `checked=1351`, "All 1351 audit records are intact." |
| Migrations recorded | 16, including `20261128_sms_delivered_status.sql` |

Cleanup: both scratch databases dropped, scratch directory deleted, no `/var/tmp` or production path touched.

## 4. UPL-02 and UPL-03 live checks

Payment proof (`public/payments/proof.php`), disposable server on port 8095 against the test DB:

| Asset | Observed |
|-------|----------|
| JPG proof | `Content-Type: image/jpeg`, `Content-Disposition: inline`, CSP `default-src 'none'; img-src 'self'; ...; sandbox`, `Cache-Control: private, no-store` |
| PDF proof | `Content-Disposition: attachment` |
| Headers | `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer` |

Media streaming (`public/media-stream.php`):

| Case | Observed |
|------|----------|
| Published video, anonymous | HTTP 206 with `Content-Range`; `Cache-Control: public, max-age=604800, immutable` |
| Draft video, anonymous | HTTP 302 to `login.php` |
| Draft video, administrator | HTTP 200; `Cache-Control: private, no-store` |
| Traversal / PHP extension | HTTP 403/404 (unchanged) |

## 5. Security-specific evidence

- SMS spool redaction: spool line shows `TO=********3344`, directory `0700`, file `0600` attempted in code. Windows cannot represent POSIX modes; Linux verification remains a staging gate.
- `app_log()` and `php-error.log` permissions are enforced in code before first write.
- `create_admin.php` rejects `--password` (verified by code inspection; the automated negative test was blocked by the environment's credential-test safeguard).
- Release packaging: blacklist assertions pass and fail hard if `database-demo.sql` appears. The final `tar` step cannot run on this Windows host (`tar: Cannot connect to C: resolve failed`), a pre-existing platform limitation; assertions run before tar and passed.

## 6. Failure analysis

### 6.1 `customer_identity_1_10c_suite.php` — 8 failures (pre-existing, real defect)

Failing: CID-01, 02, 03, 04, 05, 06, 07, 09. CID-08, 10–15 pass. The suite also exits 255 because its cleanup deletes `vehicles` before dependent `appointments` (test-code defect at line 453).

Root cause of the 8 failures: `CustomerIdentityService::resolveCustomer()` step 3 (`app/services/CustomerIdentityService.php:88-100`) auto-stamps `customers.user_id` for any customer sharing the account email. Consequences observed:

- CID-01: unverified claimant portal returns HTTP 200 without the neutral linking prompt; the walk-in record is already linked (DB showed `customers.id=45 user_id=32` immediately after the portal visit).
- CID-02/03: direct walk-in access returns 200/302 instead of 403.
- CID-04–07, 09: once auto-linked, `findUnlinkedWalkInRecord()` sees zero unlinked records, so no token is issued and token assertions cannot run.

`git status` confirms `app/services/CustomerIdentityService.php` is unmodified on this branch; the defect predates Phase 2. It is a release blocker, not a Phase 2 regression.

### 6.2 `customer_identity_1_10e_suite.php` — initial exit 255

First run failed with FK error while deleting a customer left behind by 1.10C (appointment still referenced it). After removing synthetic `*@test.example` fixtures, the suite passed 17/17. Test isolation issue only.

### 6.3 `security_remediation_1_9d_suite.php` — 1 failure

`REM-APP-04` expects a legacy installer under `scripts/legacy_installer/` that this environment does not contain. Pre-existing and unrelated to Phase 2.

### 6.4 Environment caveats

- Suite-spawned PHP servers can outlive their parent on Windows; orphan listeners on 8086–8089 were stopped after runs. Only the intended dev server on 8080 remains.
- Filesystem permission assertions cannot be validated on NTFS; code paths and Linux checks are documented.

## 7. Reproducibility notes

- PHP CLI requires `-c C:\MAMP\conf\php8.3.1\php.ini`; otherwise `openssl` is not loaded.
- Destructive suites require `GMS_ALLOW_DESTRUCTIVE_TESTS=1`, a database name ending in `_test`, and a loopback host.
- The 1.10C and 1.10E suites share fixture emails; run them with fixture cleanup between runs.