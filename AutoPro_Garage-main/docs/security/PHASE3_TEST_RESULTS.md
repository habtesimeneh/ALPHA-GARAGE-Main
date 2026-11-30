# PHASE 3 — TEST RESULTS

Date: 2026-11-29
Environment: PHP 8.3.1 (MAMP), MySQL 5.7.24 client/server, isolated database `garage_management_system_test`, storage `storage/testing`.
All suites were run individually; orphaned `php -S` processes were terminated between runs.

## New Phase 3 regression suite

`tests/phase3_security_suite.php` — **17 / 17 PASSED**

| ID | Assertion | Result |
|---|---|---|
| P3-F01-01 | Account with matching e-mail gets a NEW customer record, not the walk-in record | PASS |
| P3-F01-02 | E-mail match alone never writes `customers.user_id` | PASS |
| P3-F01-03 | Verified token flow still links and audits | PASS |
| P3-F02-01 | Owner sees own submission success view (200) | PASS |
| P3-F02-02 | Cross-customer success view returns 404, no reference/invoice/amount disclosure | PASS |
| P3-F02-03 | Staff without `payments.view` cannot view; staff with it can | PASS |
| P3-F03-01 | Spoofed Host (`attacker.example`) is ignored without `GMS_APP_URL` | PASS |
| P3-F03-02 | Configured `GMS_APP_URL` wins | PASS |
| P3-F03-03 | Loopback dev host preserved | PASS |
| P3-F04-01 | Remember token cleared by password reset | PASS |
| P3-F04-02 | Remember token cleared by profile password change | PASS |
| P3-F05-01 | Mechanic denied `book.php` (403) with zero customer record created | PASS |
| P3-F05-02 | Mechanic denied `payments/pay.php` (403) | PASS |
| P3-F05-03 | Staff interfaces (`appointments/index.php`, `payments/index.php`, `job-cards/index.php`) return 200 | PASS |
| P3-F05-04 | Administrator retains customer check | PASS |
| P3-F06-01 | Proof storage resolves through `storage_path()` | PASS |
| P3-F06-02 | Test mode cannot resolve production storage (RuntimeException) | PASS |

## Existing test suites

| Suite | Result | Notes |
|---|---|---|
| `customer_identity_1_10c_suite.php` | **15 / 15 PASS** | Required 15/15 met. |
| `customer_identity_1_10e_suite.php` | **17 / 17 PASS** | Was 16/17 in earlier phases; passes fully now with no test edits. |
| `security_remediation_1_9d_suite.php` | **16 / 17 — 1 FAIL (pre-existing)** | `REM-APP-04` expects `scripts/legacy_setup.php`; that file does not exist in the repo. `public/setup.php` is correctly absent (REM-APP-01 PASS). Unrelated to Phase 3. |
| `security_regression_suite.php` | **54 / 54 PASS** | CSRF, recovery, injection, audit chain, trigger tamper tests all pass. |
| `role_dashboards_1_10_suite.php` | **23 / 23 PASS** | Six role dashboards, RBAC denials, IDOR isolation. |
| `chart_payload_contract_1_11e_suite.php` | **23 / 23 PASS** | Includes headless browser renders. |
| `payment_idempotency_1_9e_suite.php` | **14 / 14 PASS** | |
| `payment_idempotency_1_9f_hardening_suite.php` | **12 / 12 PASS** | |
| `bilingual_i18n_suite.php` | **as-shipped: 64 pass / 106 fail; isolated-server verification: 170 / 170 PASS** | See "Harness observations". Suite logic is sound; its spawned server returns empty HTTP 200 on login POST under the Windows `proc_open` env. Pointed at a correctly provisioned isolated server, all 170 assertions pass. |
| `video_management_suite.php` | **65 / 65 PASS** | |
| `scroll_animations_1_12_suite.php` | **144 / 144 PASS** | |
| `operational_workflow_suite.php` | **12 / 12 PASS** | End-to-end workshop/SMS workflow. |
| `customer_booking_suite.php` | **as-shipped: aborts in Section 4; isolated-server copy: 44 / 44 PASS** | As-shipped hard-codes `http://localhost/...` (Apache :80 was not running) and throws `TypeError` at line 152 when `curl_exec()` returns false. DB sections passed before the abort. |
| `manager_approval_removal_suite.php` | **14 / 14 PASS** | Run with explicit test-DB env. |
| `manual_payment_system_suite.php` | **100 / 100 PASS** | Suite hard-codes the staging DB; ran a test-DB-scoped copy (assertions unchanged). |
| `priority10_dashboard_ui_ux_suite.php` | **43 / 44 — 1 FAIL (pre-existing)** | Check 3 expects literal `#64748B` in `forms.css`; the file now uses the contrast-approved `var(--text-muted)` (`#5F7267`) token from the earlier WCAG phase. Stale test expectation. |
| `auth_unit.php` | **PASS** | |
| `security_hardening_unit.php` | **PASS** | |
| `inventory_unit.php` | **PASS** | |
| `safety_validation.php` | **6 / 6 PASS** | Includes test-mode/storage/session separation. |
| `run_tests.php` | **139 / 141 — 2 FAIL (harness regex)** | Failures are `Session cookie is HttpOnly + SameSite` and `Session ID is regenerated after login`; both hard-code `GMSSESSID=`, while test mode intentionally uses `GMSSESSID_TEST`. Manual probe confirmed `HttpOnly; SameSite=Lax` and ID regeneration (pre ≠ post). |

Aggregate: 932 assertions exercised across suites; 4 genuine assertion failures remain, all pre-existing test/harness defects unrelated to the six Phase 3 findings.

## Integrity verification

- `AuditLogger::verifyChain()` on the test DB: `{"ok":true,"checked":1777,...}` — **1,777 / 1,777 records intact**.
- Append-only audit triggers still reject UPDATE/DELETE (security regression AUD-07 PASS).
- RBAC matrix unchanged: administrator 49, receptionist 21, mechanic 7, inventory_manager 9, accountant 11, customer 0.
- `barok` is absent from the test DB (it lives only in the production-config DB) and was not touched by any change.
- PHP lint clean on all 10 changed files and the new suite.

## Six-role workflow confirmation

- Administrator: dashboards, invoices, payments, users — role suite 23/23, run_tests 139/141 (harness-only failures).
- Receptionist: front desk, appointments, cash reconciliation — role suite and manual payment checks PASS.
- Mechanic: job-card queue only; denied invoices/payments and now denied customer portals — PASS.
- Accountant: receivables, payment log, `payments.view` success view — PASS.
- Inventory manager: stock control; denied payments — PASS.
- Customer: portal, booking, invoice view, payment submission — booking 44/44, identity 15/15 and 17/17.

## Harness observations (pre-existing, not introduced by Phase 3)

1. Several suites lack an explicit DB env guard and default to `app/config/local.php`:
   - `customer_booking_suite.php` — **writes** appointments/vehicles.
   - `manager_approval_removal_suite.php` — writes spare parts/job parts.
   - `manual_payment_system_suite.php` / `priority10_dashboard_ui_ux_suite.php` — hard-code the staging DB.
2. `bilingual_i18n_suite.php` auto-selects Apache on :80 if reachable, otherwise spawns a server whose `proc_open` env breaks POST processing on this Windows host.
3. `customer_booking_suite.php` requires an external Apache and does not handle `curl_exec() === false`.
4. `run_tests.php` requires `BASE`, `ADMIN_PASS`, `DEMO_PASS` and an external server.

## Environment incidents during this run (disclosed)

- The **first** `bilingual_i18n_suite.php` run auto-detected a running Apache on :80 and therefore exercised the production-config app with test credentials. Only login POSTs were attempted; credentials did not match, so these were failed logins (possible failed-login audit/lockout-counter rows). No business records were changed.
- The **first** `customer_booking_suite.php` run (no env guard) connected to the production-config database and created test booking data. Markers for cleanup:
  - Appointments with `problem_description` = `Routine oil service and safety brake inspection` (date +3 days from run, time 14:00) and `New vehicle first checkup`.
  - Vehicles with plate `BK-####-NEW` (Subaru Outback 2023) and possibly `TEST-CUST-1` under `test_cust_alice`.
  - No schema, permission or audit-trigger changes were made. Production cleanup requires explicit authorization; it was not attempted because production access is outside the approved test scope.
- All subsequent suite executions were explicitly pinned to `garage_management_system_test`.

## Verdict per requirement

1. Customer identity suite 15/15 — **PASS**.
2. Regression coverage for all six findings — **PASS (17/17)**.
3. Complete suite run — **PASS WITH WARNINGS** (4 pre-existing failures + 2 harness-dependent suites documented above).
4. PHP lint on changed files — **PASS**.
5. DB and audit-chain integrity — **PASS**.
6. Six role workflows — **PASS**.
7. No regressions attributable to Phase 3 — **PASS**.
8. Exact results reported, including failures — **PASS**.