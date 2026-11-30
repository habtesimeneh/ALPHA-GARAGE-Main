# Test Database Safety Audit & Fail-Closed Guard Design

**Date:** 2026-11-29
**Mode:** READ-ONLY. No test was executed, no guard was implemented, no file was modified (this document is new).
**Scope:** every database-writing script under `tests/`, plus `bin/` and `scripts/` helpers that the test workflow invokes.

---

## 1. Why this audit exists

The 2026-11-29 booking-suite run wrote appointment and vehicle rows into the **production-config database** because the suite has no guard and `app/config/database.php` silently falls back to `app/config/local.php`. The incident was small; the systemic defect is large: **there is no central, fail-closed "this is a test database" gate.** Protection today depends on each suite remembering to hard-code a test DB name, and on the operator remembering not to run the four suites that don't.

---

## 2. Inventory of test/utility scripts

Legend — **Guard**: `verified` = suite asserts `SELECT DATABASE()` equals the literal test DB; `coerced` = suite `putenv()`s a target but does not verify; `suffix` = name-suffix + loopback check only; `none` = inherits `local.php`.

### 2.1 DB-writing suites

| File | Target DB | Guard | Writes | Notes |
|---|---|---|---|---|
| `tests/phase3_security_suite.php` | `garage_management_system_test` | verified ([L36-56](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/phase3_security_suite.php#L36)) | users, customers, vehicles, job cards, invoices, submissions, tokens | New in Phase 3; self-checks + cleans by marker prefix |
| `tests/security_regression_suite.php` | same | verified | users, attempts, resets, audits | |
| `tests/security_remediation_1_9d_suite.php` | same | verified | users, customers, vehicles, resets | |
| `tests/chart_payload_contract_1_11e_suite.php` | same | verified | users, attempts | |
| `tests/customer_identity_1_10c_suite.php` | same | verified | customers, vehicles, appointments, users, tokens | cleans by marker |
| `tests/customer_identity_1_10e_suite.php` | same | verified | same | |
| `tests/payment_idempotency_1_9e_suite.php` | same | verified | job cards, invoices, idempotency keys | |
| `tests/payment_idempotency_1_9f_hardening_suite.php` | same | verified | same | |
| `tests/role_dashboards_1_10_suite.php` | same | verified | users, customers, vehicles, appointments, job cards | |
| `tests/scroll_animations_1_12_suite.php` | same | verified ([L219-220](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/scroll_animations_1_12_suite.php#L219)) | HTTP login/audit only | |
| `tests/video_management_suite.php` | same | **coerced** (no `SELECT DATABASE()` assertion) | HTTP login/audit, media checks | |
| `tests/bilingual_i18n_suite.php` | same | **coerced** ([L11-18](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/bilingual_i18n_suite.php#L11)) | HTTP login/audit | Also hard-codes a PHP 8.2.14 ini/ext path that does not exist on this MAMP (8.3.1) — harness failure source |
| `tests/p3_audit/test_migration_gates.php` | same | verified (strong, refuses prod) | schema_migrations | |
| **`tests/customer_booking_suite.php`** | **`local.php` (production-config)** | **NONE** ([L8](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/customer_booking_suite.php#L8)) | vehicles, appointments | **Cause of the 2026-11-29 incident** |
| **`tests/manager_approval_removal_suite.php`** | **`local.php`** | **NONE** ([L14](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/manager_approval_removal_suite.php#L14)) | spare parts, part requests, inventory transactions (then deletes its own rows) | Unguarded JSON/boolean output |
| **`tests/operational_workflow_suite.php`** | **`local.php`** | **NONE** ([L24](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/operational_workflow_suite.php#L24)) | customers, vehicles, mechanics, appointments, job cards, invoices, SMS logs; **commits** ([transaction commits on success](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/models/Database.php#L28)) | **Persistent rows, no cleanup seen** |
| **`tests/run_tests.php`** | whatever `GMS_DB_NAME`/`local.php` | **suffix + loopback only** ([L15-22](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/run_tests.php#L15)) | appointments, customers, vehicles, users, resets, notifications | Does not require `GMS_TEST_MODE`; also hard-codes `GMSSESSID` cookie assertions while test mode uses `GMSSESSID_TEST` ([bootstrap:75](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/bootstrap.php#L75)) |
| **`tests/manual_payment_system_suite.php`** | **`garage_management_system_staging`** | coerced + **plaintext staging credential** ([L17-21](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/manual_payment_system_suite.php#L17)) | customers, vehicles, job cards, invoices, payment methods | **Violates "no hard-coded staging name" and leaks a secret** |
| **`tests/priority10_dashboard_ui_ux_suite.php`** | **`garage_management_system_staging`** | coerced + **plaintext staging credential** ([L14-18](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/priority10_dashboard_ui_ux_suite.php#L14)) | vehicles | Same |
| `tests/capture_video_screenshots.php` | **`garage_management_system` (production) — by design** ([L28](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/capture_video_screenshots.php#L28)) | coerced, production-intent | login POST → login_attempts/audit; uses `?test_user=admin` | A **test utility that writes to production** |
| `tests/capture_customer_bilingual_screenshots.php` | test | coerced | login/audit | |
| `tests/capture_phase_1_13_screenshots.php` | test | coerced | login/audit | |

### 2.2 Scripts outside `tests/`

| File | Target | Guard | Writes |
|---|---|---|---|
| `bin/seed_test_customer.php` | **production-config DB *and* test** | **NONE** ([L63-64](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/bin/seed_test_customer.php#L63)) | users, customers, vehicles; resets password every run |
| `tests/p3_audit/run_production_migration.php` | **production** | verified production check ([L19](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/p3_audit/run_production_migration.php#L19)) | ALTER/CREATE INDEX, schema_migrations |
| `scripts/provision_test_db.php` | `*_test` only | **strong** (refuses prod, requires `_test`, sets `GMS_TEST_MODE=1`) ([L23-45](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/scripts/provision_test_db.php#L23)) | drop/create test DB, seed |
| `scripts/run_isolated_tests.php` | `garage_management_system_test` | sets full env for children ([L52-59](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/scripts/run_isolated_tests.php#L52)) | orchestration only |
| `tests/p3_audit/prune_test_sessions.php` | files only | path guard (`storage/testing/sessions`) | deletes old session files |

### 2.3 Read-only / non-DB scripts (no guard needed)

`tests/auth_unit.php`, `tests/inventory_unit.php`, `tests/security_hardening_unit.php` (pure unit tests); `tests/safety_validation.php` (meta safety assertions); `tests/p3_audit/{schema_audit,storage_audit,query_baseline,dashboard_benchmarks,dashboard_query_counts,explain_specific,index_dump}.php`; `tests/p5_audit/{db_diagnostics,perf_diagnostics,rbac_matrix}.php`; `tests/p5_audit/sqli_audit.php` (static scan). Note: `tests/p5_audit/list_users.php` is read-only but prints user accounts from the production-config DB — remove/move before production.

### 2.4 Every script that can fall back to `app/config/local.php`

**Rule:** any process that loads `app/bootstrap.php` or `app/config/database.php` **without `GMS_DB_NAME` in its own environment** resolves the local config. `putenv()` inside a suite protects only that process and the children it explicitly passes the environment to. Suites that call `putenv('GMS_DB_NAME=…')` before bootstrap are **coerced**, not operator-selected (TD-03), but they are not fallback risks in-process.

| File | Fallback in its own process? | Writes if it falls back? | Evidence / limit |
|---|---|---|---|
| `tests/customer_booking_suite.php` | **YES** — bootstrap at L8, no env set | **YES** — vehicles + appointments; HTTP to hard-coded Apache URL | Confirmed incident |
| `tests/manager_approval_removal_suite.php` | **YES** — bootstrap at L14 | **YES** — spare parts / part requests / inventory transactions; deletes its own rows | Code inspection |
| `tests/operational_workflow_suite.php` | **YES** — bootstrap at L24 | **YES** — customers, vehicles, mechanics, appointments, job cards, invoices, SMS logs; **commits** | Code inspection; no marker rows found in DB-A |
| `tests/run_tests.php` | **YES**, but the guard rejects a `local.php` name that does not end `_test` or is not loopback — **if the local DB is itself named `*_test`, it proceeds** | **YES** — appointments, customers, vehicles, users, resets, notifications | Guard at L15-22 |
| `bin/seed_test_customer.php` | **YES** for bootstrap; writes bypass config with raw PDO literals | **YES** — intentionally writes the production-config DB **and** the test DB; resets a password | L63-64 |
| `tests/capture_phase_1_13_screenshots.php` | **YES** in the parent (bootstrap at L10); child server gets test env | Parent: screenshots/HTTP only; child: test DB | Code inspection; runtime not executed |
| `tests/capture_customer_bilingual_screenshots.php` | **YES** in the parent; child gets test env | Same | Code inspection; runtime not executed |
| `tests/capture_video_screenshots.php` | **YES** in the parent; **child explicitly targets production** | Child logs in → login_attempts/audit rows in production | L28 |
| `tests/safety_validation.php` | **YES** — clears `GMS_DB_NAME` at L116, bootstraps at L174; DB access is lazy and each assertion runs in a subprocess with explicit env | None observed in the parent | Code inspection |
| `tests/p3_audit/run_production_migration.php` | **YES**; then verifies identity equals production before ALTER | **YES** — production schema + `schema_migrations` | L19 |
| `tests/p3_audit/{schema_audit,storage_audit,query_baseline,dashboard_benchmarks,dashboard_query_counts,explain_specific,index_dump}.php` | **YES** (bootstrap only) | **NO** (read-only / filesystem) | Code inspection |
| `tests/p5_audit/{db_diagnostics,perf_diagnostics,rbac_matrix}.php` | **YES** | **NO** | Code inspection |
| `tests/p5_audit/list_users.php` | **YES** | **NO**, but discloses account list | Code inspection |
| `scripts/create_admin.php` | **YES** — loads `app/config/database.php` at L117 with no test guard | **YES** — writes administrator accounts to the `local.php` target | Administrative tool, not a test; guard recommended |
| `scripts/provision_test_db.php` | **NO** — sets `GMS_DB_NAME` before bootstrap (L310/L317) and refuses production | Test DB only | Strong existing guard |
| `scripts/run_isolated_tests.php` | **NO** — sets full test env at L52-59 before spawning children | Orchestration only | Existing runner |

All other suites in §2.1 call `putenv('GMS_DB_NAME=…')` before bootstrap, so they cannot fall back **in-process**, but they still ignore an operator-supplied DB and two of them hard-code staging (TD-03, TD-04).

---

## 3. Deficiencies (confirmed)

| ID | Deficiency | Consequence |
|---|---|---|
| **TD-01** | No central DB guard; `app/config/database.php` silently falls back to `local.php` | Any script can write to the production-config DB |
| **TD-02** | 3 writing suites (`customer_booking`, `manager_approval_removal`, `operational_workflow`) have **no guard**; `run_tests.php` has only a suffix check | Incident class reproduced easily |
| **TD-03** | Suites **force** `putenv('GMS_DB_NAME=…')`, so an operator-supplied DB is ignored; two force **staging** | Cannot satisfy "explicit test DB supplied"; staging writes are one keystroke away |
| **TD-04** | Staging credential hard-coded in tracked tests and docs | Secret exposure (see `PHASE3_FINAL_VERIFICATION.md` §3.2) |
| **TD-05** | `tests/p3_audit/run_production_migration.php` lives beside tests and writes production schema | Accidental execution risk |
| **TD-06** | `bin/seed_test_customer.php` seeds production-config DB and resets a login password | Active test login in production-config data |
| **TD-07** | `tests/capture_video_screenshots.php` targets production and authenticates | Writes login/audit rows to production |
| **TD-08** | `customer_booking_suite.php` sends HTTP to a hard-coded Apache URL ([L141](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/customer_booking_suite.php#L141)) independent of the PHP process DB | Direct writes and HTTP writes can hit **different** databases |
| **TD-09** | No `GMS_TEST_MODE` requirement in `run_tests.php`; cookie assertions hard-code `GMSSESSID` | Two known false failures; test-mode identity not enforced |
| **TD-10** | `storage_test/` (200 files incl. `encryption.key`, sessions, mail spool) is untracked **and not ignored** | A broad `git add` would commit key + reset-token material |
| **TD-11** | Hard-coded PHP 8.2.14 ini/ext paths in `bilingual_i18n_suite.php` | Suite fails for environmental reasons, encouraging ad-hoc workarounds |

---

## 4. Shared fail-closed guard — design (NOT implemented)

### 4.1 Two enforcement layers

**Layer 1 — `tests/_guard.php` (new, ~60 lines).** Required as the **first statement** of every executable test/utility, before `app/bootstrap.php`. It reads only environment variables and filesystem paths; it **opens no database connection**.

**Layer 2 — `app/config/database.php` defense in depth.** When `GMS_TEST_MODE=1` or `GMS_ALLOW_DESTRUCTIVE_TESTS=1`, apply the same DB-name rules and `throw RuntimeException` before returning config. This catches any script that forgets Layer 1. Rationale: the existing storage guard already uses this pattern ([functions.php:269-274](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/helpers/functions.php#L269)).

### 4.2 Contract

| Requirement | Enforcement |
|---|---|
| Test mode explicit | `GMS_TEST_MODE` must equal `1` |
| Destructive tests explicit | Writing suites require `GMS_ALLOW_DESTRUCTIVE_TESTS=1` |
| **Test DB explicitly supplied** | `getenv('GMS_DB_NAME')` must be present and non-empty **before** config load. A value that only exists in `local.php` is rejected. |
| Name shape | `/^[a-z0-9_]{1,60}_test$/` |
| Known production/staging names rejected | Denylist: `garage_management_system`, `garage_management_system_staging` (exact match; also reject any name not ending `_test`) |
| Local host only | `GMS_DB_HOST` ∈ {`127.0.0.1`, `localhost`, `::1`}; reject remote hosts and empty SSH/port-forward aliases |
| Storage isolation | `GMS_STORAGE_PATH` required, must not resolve to `<APP_ROOT>/storage`, must be outside `public/` |
| Config agreement | After loading `app/config/database.php`, assert resolved `name` === env value and endswith `_test` |
| Fail before any write | All checks run before `Database::pdo()` / `mysqli` / `PDO` construction |
| No credentials printed | Print `Target DB: <name> @ <host> | storage: <path>` only |
| Exit semantics | `exit(2)` with a one-line reason on any violation |

### 4.3 Behaviour matrix (acceptance criteria)

| Input | Expected |
|---|---|
| `GMS_TEST_MODE` unset | exit 2, no connection |
| `GMS_TEST_MODE=1`, `GMS_DB_NAME` unset (local.php would supply prod) | exit 2, "explicit test database required" |
| `GMS_DB_NAME=garage_management_system` | exit 2, "production database refused" |
| `GMS_DB_NAME=garage_management_system_staging` | exit 2, "staging database refused" |
| `GMS_DB_NAME=garage_management_system_test2` | exit 2 (suffix shape) |
| Valid `_test` but remote `GMS_DB_HOST` | exit 2 |
| `GMS_STORAGE_PATH` unset or = `<root>/storage` | exit 2 / RuntimeException |
| Writing suite without `GMS_ALLOW_DESTRUCTIVE_TESTS=1` | exit 2 |
| `GMS_TEST_MODE=1`, `GMS_DB_NAME=garage_management_system_test`, loopback, `storage/testing` | prints target (no creds) and proceeds |

### 4.4 Reference behaviour

```
$ GMS_TEST_MODE=1 GMS_ALLOW_DESTRUCTIVE_TESTS=1 \
  GMS_DB_NAME=garage_management_system_test GMS_DB_HOST=127.0.0.1 \
  GMS_STORAGE_PATH="$PWD/storage/testing" php tests/phase3_security_suite.php
Target DB: garage_management_system_test @ 127.0.0.1 | storage: .../storage/testing
```

No suite may call `putenv('GMS_DB_NAME=…')` anymore. Suites that spawn child PHP servers must pass the already-validated env to `proc_open` and derive `BASE` from the spawned port.

### 4.5 CI / pre-commit gate (recommended)

- Fail if any file under `tests/`, `bin/`, `scripts/` contains `garage_management_system` or `garage_management_system_staging` except inside the guard denylist.
- Fail if any test contains `putenv('GMS_DB_NAME=`.
- Fail if any tracked file contains high-entropy DB password literals (allow `root` in tests only with an explicit allow-list).
- `.gitignore`: add `/storage_test/`.

---

## 5. Affected-file list (implementation scope — not started)

**New (1):** `tests/_guard.php`.

**Guard/defense in depth (2):** `app/config/database.php`, `.gitignore`.

**Suites to convert to the shared guard and remove `putenv` (18):**
`tests/phase3_security_suite.php`, `security_regression_suite.php`, `security_remediation_1_9d_suite.php`, `chart_payload_contract_1_11e_suite.php`, `customer_identity_1_10c_suite.php`, `customer_identity_1_10e_suite.php`, `payment_idempotency_1_9e_suite.php`, `payment_idempotency_1_9f_hardening_suite.php`, `role_dashboards_1_10_suite.php`, `scroll_animations_1_12_suite.php`, `video_management_suite.php`, `bilingual_i18n_suite.php`, `customer_booking_suite.php`, `manager_approval_removal_suite.php`, `operational_workflow_suite.php`, `run_tests.php`, `manual_payment_system_suite.php`, `priority10_dashboard_ui_ux_suite.php`.

**Utilities to convert / relocate (4):**
`tests/capture_video_screenshots.php` (test DB or hard refuse), `tests/capture_customer_bilingual_screenshots.php`, `tests/capture_phase_1_13_screenshots.php`, `tests/p3_audit/run_production_migration.php` (move to `scripts/ops/`, require `--confirm-production`).

**Seeding / orchestration (3):**
`bin/seed_test_customer.php` (delete production call; require test guard; no default password), `scripts/run_isolated_tests.php` (inject guard vars; document operator-supplied DB), `scripts/provision_test_db.php` (align env contract; keep strong guard).

**Read-only utilities to review (5):**
`tests/p3_audit/{schema_audit,storage_audit,index_dump,query_baseline,explain_specific}.php`, `tests/p5_audit/{db_diagnostics,list_users,perf_diagnostics,rbac_matrix}.php` — keep read-only; `list_users.php` should not exist against production.

**Separate secret fix (5):** the 2 test suites above + 6 tracked documents containing the staging credential.

---

## 6. Migration order (proposal)

1. Land the guard + config defense-in-depth + `.gitignore` change (no behaviour change in production mode).
2. Convert the 18 suites; keep each suite's existing assertions untouched.
3. Fix `run_tests.php` cookie/session-name assertions and `customer_booking_suite.php` BASE derivation.
4. Relocate the production migration script; harden the seed script.
5. Rotate the staging credential and purge it from tests/docs.
6. Run the full matrix twice: once with a valid test DB (must pass) and once with each failure input in §4.3 (must exit 2 before connecting).

## 7. Verdict

The test harness is **not safe as shipped** and must not be used as evidence of production readiness until TD-01…TD-11 are closed. Staging can proceed only with the manual environment contract used for the Phase 3 test runs, and only after the incident data and exposed credential are addressed. No guard code has been written.

---

## 8. UNVERIFIED items

| ID | Item | Why unverified |
|---|---|---|
| UV-S1 | Whether `manual_payment_system_suite.php` or `priority10_dashboard_ui_ux_suite.php` actually ran against staging recently | No staging access was attempted; only code inspection |
| UV-S2 | Whether any unguarded writer other than `customer_booking_suite.php` has written to the production-config DB historically | Row-level history is unavailable; only current markers were searched |
| UV-S3 | Whether the `capture_*` parent processes issue authenticated HTTP requests themselves (vs only spawning children) | Spawn logic inspected; scripts were not executed |
| UV-S4 | Whether a CI system exists to enforce the proposed pre-commit/CI gate | No CI configuration was found in the repository; team tooling unknown |