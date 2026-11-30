# Test Database Guard — Implementation and Verification

**Date:** 2026-11-29
**Scope:** Layer A (`tests/_guard.php`), Layer B (`app/config/database.php`), storage isolation, and every DB-writing test/utility converted in this phase.
**Production/staging data:** not accessed, not modified. All executions in this phase used `garage_management_system_test @ 127.0.0.1` with `GMS_STORAGE_PATH=<repo>/storage/testing`.

---

## 1. Why the guard exists

Before this phase the suites selected the database through whatever `app/config/local.php` contained. `tests/customer_booking_suite.php` therefore wrote appointments, a vehicle, audit rows, SMS log rows and notifications into the configuration-target database on 2026-11-29 (see `PRODUCTION_TEST_DATA_INCIDENT.md`). The guard makes the test environment fail closed **before bootstrap and before any PDO connection**.

## 2. Layer A — `tests/_guard.php`

Required first line of every DB-writing test/utility, before `app/bootstrap.php`.

| Check | Rule | Failure |
|---|---|---|
| CLI only | `PHP_SAPI === 'cli'` | HTTP 404, exit |
| Test mode | `GMS_TEST_MODE=1` | `TEST GUARD: GMS_TEST_MODE=1 is required.` exit 2 |
| Destructive opt-in | `GMS_ALLOW_DESTRUCTIVE_TESTS=1` | `TEST GUARD: GMS_ALLOW_DESTRUCTIVE_TESTS=1 is required.` exit 2 |
| Explicit DB name | `GMS_DB_NAME` non-empty; regex `^[a-z0-9_]{1,60}_test$` | exit 2 |
| Denylist | `garage_management_system`, `garage_management_system_staging` refused | exit 2 |
| Loopback host | `GMS_DB_HOST` in `127.0.0.1`, `localhost`, `::1` | exit 2 |
| Explicit credentials | `GMS_DB_USER` and `GMS_DB_PASS` non-empty | exit 2 |
| Optional port | integer 1–65535 when set | exit 2 |
| Isolated storage | `GMS_STORAGE_PATH` set/created; must contain `test`; must not equal production storage; must not be under `public/` | exit 2 |

The success line is printed to **STDERR**, not STDOUT:

```
TEST GUARD OK — DB: <db>_test @ 127.0.0.1 | storage: <repo>/storage/testing
```

Reason for STDERR: any STDOUT output before `app/bootstrap.php` makes PHP treat headers as sent; in CLI that silently prevents `session_name('GMSSESSID_TEST')` from taking effect, which broke the session-cookie assertions in `tests/run_tests.php`. Moving the banner to STDERR preserves the guard message and keeps session isolation correct. No assertion was changed to accommodate this.

## 3. Layer B — `app/config/database.php`

Independent of Layer A. It runs when the config file is loaded, before `Database` opens a connection.

- Test mode is detected by `GMS_TEST_MODE=1` **or** `GMS_ALLOW_DESTRUCTIVE_TESTS=1`.
- Requires explicit `GMS_DB_NAME`; no `local.php` fallback.
- Refuses the production/staging names and any name not ending in `_test`.
- Requires loopback `GMS_DB_HOST` and explicit `GMS_DB_USER` / `GMS_DB_PASS`.
- Throws `RuntimeException` on violation. Any uncaught throw exits non-zero; `tests/safety_validation.php` verifies the fail-closed behaviour (exit code 3 for the missing-DB case).
- Non-test execution is unchanged: environment or `local.php` is used exactly as before.

Layer B protects child processes and utilities that forget Layer A.

## 4. Storage isolation

- `storage_path()` still rejects production storage in test mode.
- `GMS_STORAGE_PATH` is forced to `<repo>/storage/testing` by the guard when unset.
- Session name in test mode is `GMSSESSID_TEST`; session files live under `storage/testing/sessions`.
- `storage_test/` is now ignored by `.gitignore:18` (`storage_test/`), verified with `git check-ignore -v`.
- `storage/testing/` was already ignored; no file or folder was deleted.

## 5. Converted test/utility inventory

| File | Guard | DB identity source | Result |
|---|---|---|---|
| `tests/customer_booking_suite.php` | Layer A | operator env | 44/44 PASS |
| `tests/manager_approval_removal_suite.php` | Layer A | operator env | 14/14 PASS |
| `tests/operational_workflow_suite.php` | Layer A | operator env | 12/12 PASS |
| `tests/run_tests.php` | Layer A | operator env | 141/141 PASS |
| `tests/bilingual_i18n_suite.php` | Layer A | operator env | 170/170 PASS |
| `tests/phase3_security_suite.php` | Layer A | operator env | 17/17 PASS |
| `tests/chart_payload_contract_1_11e_suite.php` | Layer A | operator env | 23/23 PASS |
| `tests/customer_identity_1_10c_suite.php` | Layer A | operator env | 15/15 PASS |
| `tests/customer_identity_1_10e_suite.php` | Layer A | operator env | 17/17 PASS |
| `tests/payment_idempotency_1_9e_suite.php` | Layer A | operator env | 14/14 PASS |
| `tests/payment_idempotency_1_9f_hardening_suite.php` | Layer A | operator env | 12/12 PASS |
| `tests/role_dashboards_1_10_suite.php` | Layer A | operator env | 23/23 PASS |
| `tests/security_regression_suite.php` | Layer A | operator env | 54/54 PASS |
| `tests/security_remediation_1_9d_suite.php` | Layer A | operator env | 16/17 (stale REM-APP-04 expectation, §7) |
| `tests/scroll_animations_1_12_suite.php` | Layer A | operator env | 144/144 PASS |
| `tests/manual_payment_system_suite.php` | Layer A | operator env | 100/100 PASS |
| `tests/priority10_dashboard_ui_ux_suite.php` | Layer A | operator env | 43/44 (stale CSS literal, §7) |
| `tests/video_management_suite.php` | Layer A | operator env | 65/65 PASS |
| `tests/p3_audit/test_migration_gates.php` | Layer A | operator env | all gates PASS |
| `tests/safety_validation.php` | Layer A | operator env | 6/6 PASS |
| `tests/capture_customer_bilingual_screenshots.php` | Layer A | operator env | guard verified statically; not executed |
| `tests/capture_phase_1_13_screenshots.php` | Layer A | operator env | guard verified statically; not executed |
| `tests/capture_video_screenshots.php` | Layer A | operator env | guard exit 2 without destructive opt-in |
| `bin/seed_test_customer.php` | Layer A | operator env | seeds only `_test` DB; verified |
| `bin/seed_test_staff.php` | Layer A | operator env | staff + unlinked-mechanic fixture; verified |
| `scripts/run_isolated_tests.php` | Layer A | operator env | requires `GMS_DB_USER`/`GMS_DB_PASS`; lint OK |
| `tests/p3_audit/run_production_migration.php` | n/a | requires `GMS_APPROVED_PRODUCTION_MIGRATION=1` | exit 2 without approval (verified) |

Read-only audit utilities under `tests/p3_audit/` and `tests/p5_audit/` were left unguarded because they contain no INSERT/UPDATE/DELETE statements; they are diagnostic only. `scripts/create_admin.php` is an intentional production provisioning tool, not a test.

## 6. Negative-path evidence

| Check | Command shape | Observed |
|---|---|---|
| Guard without destructive opt-in | `GMS_TEST_MODE=1 php tests/capture_video_screenshots.php` | exit 2, `TEST GUARD: GMS_ALLOW_DESTRUCTIVE_TESTS=1 is required.` |
| Production migration without approval | `php tests/p3_audit/run_production_migration.php` (with valid test env) | exit 2, explicit refusal message |
| Layer A production DB name | `safety_validation` assertion 1 | exit 2, production target rejected |
| Layer B missing DB name | `safety_validation` assertion 2 | exit 3, fail-closed confirmed |
| Production storage in test mode | `safety_validation` assertion 3 | `RuntimeException` |
| Session isolation | `safety_validation` assertion 4 | `GMSSESSID_TEST`, `storage/testing/sessions` |
| Active DB identity | `safety_validation` assertion 6 | `garage_management_system_test` only |

## 7. Known stale test expectations (not guard defects)

1. **`security_remediation_1_9d_suite.php` — REM-APP-04 (16/17).** The test requires `scripts/legacy_setup.php` to exist and `public/setup.php` to be absent. Git history shows `public/setup.php` was added in `2fc66f0`, moved to `scripts/legacy_setup.php` in `b4e2a54`, then the moved file was deleted in `fd5db3f`. Current HEAD `5f80342` has neither file, so the security intent (no installer in the DocumentRoot) is satisfied more strongly than the test expects. The assertion was **not** modified.
2. **`priority10_dashboard_ui_ux_suite.php` — CSS check 3 (43/44).** The test requires the literal `#64748B` in `public/assets/css/forms.css`. The current rule uses `color: var(--text-muted)` (`forms.css:49`); the palette defines `--text-muted: #5F7267` and `--input-border: #64748B` (`variables.css:57,62`). The placeholder remains styled and accessible; the assertion is a stale implementation check. The assertion was **not** modified.

Both are pre-existing harness expectations, not regressions introduced by this phase, and neither affects runtime behaviour.

## 8. How to run (operator procedure)

```bash
export GMS_TEST_MODE=1
export GMS_ALLOW_DESTRUCTIVE_TESTS=1
export GMS_DB_NAME=<dedicated>_test
export GMS_DB_HOST=127.0.0.1
export GMS_DB_USER=<test-db-user>
export GMS_DB_PASS=<test-db-password>
export GMS_STORAGE_PATH="$PWD/storage/testing"
export TEST_CUSTOMER_PASS=<test-customer-password>
export TEST_ADMIN_PASS=<test-admin-password>
export TEST_DEMO_PASS=<test-demo-password>
export BASE=http://127.0.0.1:8080
"C:/MAMP/bin/php/php8.3.1/php.exe" -c "C:/MAMP/conf/php8.3.1/php.ini" tests/<suite>.php
```

Passwords are operator-supplied and are not stored in source or reports. The test HTTP server must be started with the same environment plus `-t public`; test sessions then use `GMSSESSID_TEST`.

## 9. Residual risks

- A developer who runs the application normally against the production-config database is not affected by the test guard; that is intended application behaviour.
- Direct `PDO` scripts that bypass both guard layers are not covered. The known test-focused direct-PDO scripts (`scripts/provision_test_db.php` and `scripts/run_isolated_tests.php`) now require explicit environment credentials. `scripts/create_admin.php` is intentionally a production provisioning tool.
- The guard cannot stop an operator from deliberately exporting production credentials into test variables. The loopback + `_test` + denylist rules limit the blast radius.
- `storage_test/` content was preserved. Deletion requires explicit approval.

## 10. Files

- `tests/_guard.php` (new)
- `app/config/database.php` (Layer B)
- `.gitignore` (`storage_test/`)
- Converted suites/utilities listed in §5
- `bin/seed_test_customer.php`, `bin/seed_test_staff.php`
- `scripts/provision_test_db.php`, `scripts/run_isolated_tests.php`

**Verification status:** implemented and exercised against the isolated test database only. No production or staging database was contacted by any test in this phase.