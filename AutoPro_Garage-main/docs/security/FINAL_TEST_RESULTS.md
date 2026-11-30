# Final Test Results — Guarded Test Database

**Date:** 2026-11-29
**Database used for every execution:** `garage_management_system_test` on `127.0.0.1` (loopback only)
**Storage used for every execution:** `<repo>/storage/testing`
**PHP:** 8.3.1 (`C:/MAMP/bin/php/php8.3.1/php.exe -c C:/MAMP/conf/php8.3.1/php.ini`)
**MySQL:** 5.7.24 (local MAMP)
**Test HTTP server:** `php -S 127.0.0.1:8080 -t public`, started with the same test environment. Confirmed test-mode by the `Set-Cookie: GMSSESSID_TEST=...` response.
**Production/staging access:** none. No command in this run targeted `garage_management_system` or `garage_management_system_staging`.

---

## 1. Environment contract

Values below are placeholders; the operator supplies real test-only values. They are not recorded in source or in this report.

```bash
GMS_TEST_MODE=1
GMS_ALLOW_DESTRUCTIVE_TESTS=1
GMS_DB_NAME=garage_management_system_test
GMS_DB_HOST=127.0.0.1
GMS_DB_USER=<test-db-user>
GMS_DB_PASS=<test-db-password>
GMS_STORAGE_PATH=<repo>/storage/testing
TEST_CUSTOMER_PASS=<test-customer-password>
TEST_ADMIN_PASS=<test-admin-password>
TEST_DEMO_PASS=<test-demo-password>
ADMIN_PASS=<same-as-TEST_ADMIN_PASS>
DEMO_PASS=<same-as-TEST_DEMO_PASS>
BASE=http://127.0.0.1:8080
```

`tests/_guard.php` printed the identity line for every suite (to STDERR):
`TEST GUARD OK — DB: garage_management_system_test @ 127.0.0.1 | storage: <repo>/storage/testing`.

---

## 2. Suite results

| Suite | Assertions | Passed | Failed | Log |
|---|---:|---:|---:|---|
| `tests/phase3_security_suite.php` | 17 | 17 | 0 | `storage/testing/logs/phase3.out` |
| `tests/bilingual_i18n_suite.php` | 170 | 170 | 0 | `storage/testing/logs/bilingual.out` |
| `tests/customer_booking_suite.php` | 44 | 44 | 0 | `storage/testing/logs/customer_booking_suite.out` |
| `tests/operational_workflow_suite.php` | 12 | 12 | 0 | `storage/testing/logs/operational_workflow_suite.out` |
| `tests/manager_approval_removal_suite.php` | 14 | 14 | 0 | `storage/testing/logs/manager_approval_removal_suite.out` |
| `tests/role_dashboards_1_10_suite.php` | 23 | 23 | 0 | `storage/testing/logs/role_dashboards_1_10_suite.out` |
| `tests/security_regression_suite.php` | 54 | 54 | 0 | `storage/testing/logs/security_regression_suite.out` |
| `tests/session_invalidation_suite.php` | 19 | 19 | 0 | `storage/testing/logs/session_invalidation_suite.out` |
| `tests/security_remediation_1_9d_suite.php` | 17 | 16 | 1 | `storage/testing/logs/security_remediation_1_9d_suite.out` |
| `tests/run_tests.php` | 141 | 141 | 0 | `storage/testing/logs/run_tests.out` |
| `tests/safety_validation.php` | 6 | 6 | 0 | `storage/testing/logs/safety.out` |
| `tests/p3_audit/test_migration_gates.php` | 5 gates | 5 | 0 | `storage/testing/logs/p3-gates.out` |
| `tests/manual_payment_system_suite.php` | 100 | 100 | 0 | `storage/testing/logs/manual_payment_system_suite.out` |
| `tests/priority10_dashboard_ui_ux_suite.php` | 44 | 43 | 1 | `storage/testing/logs/priority10_dashboard_ui_ux_suite.out` |
| `tests/chart_payload_contract_1_11e_suite.php` | 23 | 23 | 0 | `storage/testing/logs/chart_payload_contract_1_11e_suite.out` |
| `tests/customer_identity_1_10c_suite.php` | 15 | 15 | 0 | `storage/testing/logs/customer_identity_1_10c_suite.out` |
| `tests/customer_identity_1_10e_suite.php` | 17 | 17 | 0 | `storage/testing/logs/customer_identity_1_10e_suite.out` |
| `tests/payment_idempotency_1_9e_suite.php` | 14 | 14 | 0 | `storage/testing/logs/payment_idempotency_1_9e_suite.out` |
| `tests/payment_idempotency_1_9f_hardening_suite.php` | 12 | 12 | 0 | `storage/testing/logs/payment_idempotency_1_9f_hardening_suite.out` |
| `tests/scroll_animations_1_12_suite.php` | 144 | 144 | 0 | `storage/testing/logs/scroll_animations_1_12_suite.out` |
| `tests/video_management_suite.php` | 65 | 65 | 0 | `storage/testing/logs/video_management_suite.out` |
| `tests/auth_unit.php` | unit | pass | 0 | `storage/testing/logs/auth_unit.out` |
| `tests/inventory_unit.php` | unit | pass | 0 | `storage/testing/logs/inventory_unit.out` |
| `tests/security_hardening_unit.php` | unit | pass | 0 | `storage/testing/logs/security_hardening_unit.out` |

**Total counted assertions:** 956 · **Passed:** 954 · **Failed:** 2 (both stale test expectations, §4).

PHP syntax check: all 46 changed/new PHP files passed `php -l` with the MAMP PHP 8.3.1 configuration.

---

## 3. Session invalidation evidence (`session_invalidation_suite.php`, 19/19)

Verified end-to-end over HTTP with three independent cookie jars plus service-level checks:

- `users.session_version` exists and increments on password change.
- Device A changes its password; Device A stays signed in.
- Device B (same account, different jar) is redirected to `login.php` on its next request.
- Remember-me jar R is invalidated; the stored remember token is cleared in the database.
- A stale `sv` value is rejected by `current_user(true) === null`; the current `sv` is accepted.
- `PasswordResetService::completeReset()` bumps the version, installs the new hash, and revokes the remember token.
- The seeded test password is restored at the end; jars are deleted.

No production account or password was changed.

---

## 4. Two failing assertions — root cause, no assertion weakened

### 4.1 `security_remediation_1_9d_suite.php` — REM-APP-04

- **Failure:** expects `scripts/legacy_setup.php` present and `public/setup.php` absent.
- **Actual:** `public/setup.php` absent (correct); `scripts/legacy_setup.php` also absent.
- **Git evidence:** `public/setup.php` added in `2fc66f0`, moved to `scripts/legacy_setup.php` in `b4e2a54`, then deleted in `fd5db3f`. Current HEAD `5f80342` contains neither file.
- **Assessment:** the legacy installer was intentionally removed after the move. The security requirement (no installer in the DocumentRoot) is satisfied. The test carries a stale expectation that the moved file must be preserved.
- **Action:** assertion left unchanged. Recommended disposition to the maintainer: retire or rewrite REM-APP-04 in a separately reviewed change.

### 4.2 `priority10_dashboard_ui_ux_suite.php` — CSS check 3

- **Failure:** requires the literal `#64748B` inside `public/assets/css/forms.css`.
- **Actual:** `forms.css:49` uses `color: var(--text-muted)`; `variables.css:57` defines `--text-muted: #5F7267`, and `variables.css:62` defines `--input-border: #64748B`.
- **Assessment:** the placeholder colour is token-based, not a missing style. The literal assertion is stale relative to the current stylesheet and does not represent a visual or accessibility regression.
- **Action:** assertion left unchanged.

Neither failure is in application runtime code and neither was fixed by weakening an assertion.

---

## 5. Failures found and fixed during this run (harness defects)

| Symptom | Root cause | Fix | Final result |
|---|---|---|---|
| `run_tests.php` 2 session-cookie failures | Guard banner on STDOUT made CLI treat headers as sent; `session_name('GMSSESSID_TEST')` silently failed, so the CLI expected `PHPSESSID` while the server used `GMSSESSID_TEST` | Guard banner moved to STDERR | 141/141 |
| `run_tests.php` markRead-own failure | Harness set `$_SESSION['uid']` without the new `sv` key; the session-version check correctly rejected the synthetic session | Harness now sets `$_SESSION['sv']` to the current DB version (what a real login does) | 141/141 |
| `chart_payload_contract_1_11e_suite.php` EMPTY-DATA-01 `null` | Pre-existing `test_unlinked_mech` account carried a password that did not match `TEST_DEMO_PASS`, so login redirected and the dashboard payload was absent | `bin/seed_test_staff.php` now resets/creates the fixture account with the operator demo password | 23/23 |
| `operational_workflow_suite.php` 7/12 (`Data truncated for update_type`) | Application defect: `JobService::addUpdate()` writes `finance`, `release`, `delivery`, `customer_call`, absent from the original ENUM | Added `database/migrations/extend_job_updates_types.sql`; mirrored in `database/database.sql` and `database/database-demo.sql`; applied to test DB only | 12/12 |
| `security_regression_suite.php` INP-01/02/04 302 | New session-version bump invalidated the long-lived admin jar mid-suite | Harness re-authenticates the admin jar after the password-reset test reverts the password | 54/54 |
| `run_tests.php` hard-coded cookie name | Harness looked for `GMSSESSID` | Uses `session_name()` | 141/141 |
| `bilingual_i18n_suite.php` hard-coded PHP 8.2.14 paths | Not portable | PHP binary/ini/ext derived from `PHP_BINARY` | 170/170 |

No application assertion was modified to force a pass. Harness changes only align fixtures with the new session contract or the actual installed PHP.

---

## 6. Guard and safety verification

- `tests/safety_validation.php`: 6/6 (production target rejection, no fallback, storage separation, session separation, explicit destructive opt-in, DB identity).
- `tests/p3_audit/test_migration_gates.php`: all 5 gates pass (up, rollback, data restore, re-apply) on the test DB only.
- `tests/capture_video_screenshots.php` without `GMS_ALLOW_DESTRUCTIVE_TESTS=1`: exit 2 with the guard message.
- `tests/p3_audit/run_production_migration.php` without `GMS_APPROVED_PRODUCTION_MIGRATION=1`: exit 2 with the approval refusal.
- Layer B missing DB name: non-zero fail-closed confirmed via safety assertion 2.

## 7. Database and repository state after tests

- All writes were confined to `garage_management_system_test` and `storage/testing`.
- `PRESERVE DATA` constraints were respected: audit logs 384/385, the incident rows, user 7 and all production records were not touched by any command in this run.
- No commit, push, merge, tag or deployment was performed. Working tree remains uncommitted (see `git status` in the security report).
- Test logs remain under the ignored `storage/testing/logs/` directory.

## 8. Limits of this evidence

- Tests exercise a local MAMP MySQL 5.7.24; production database version and configuration are external and unverified.
- Real SMTP delivery, real SMS delivery, HTTPS/HSTS at the hosting edge, backups and DNS were not exercised; they are listed as external-configuration items in the deployment checklists.
- Two stale assertions remain (REM-APP-04, CSS literal); they are documented above and deliberately not rewritten.