# Final Remediation — Baseline Report

**Date:** 2026-11-29
**Created before any code change in this phase.** This file records the verified starting state; it is not a completion claim.

## 1. Repository state (verified)

| Item | Value |
|---|---|
| Branch | `phase2-security-remediation` |
| HEAD | `5f80342 Complete Phase 2 security remediation` |
| Staged changes | none (`git diff --cached` empty) |
| Tracked modifications | 10 files (Phase 3 findings P3-F-01…F3-F-06): `app/helpers/functions.php`, `app/services/AuthService.php`, `app/services/CustomerIdentityService.php`, `app/services/ManualPaymentService.php`, `app/services/PasswordResetService.php`, `public/book.php`, `public/invoices/view.php`, `public/payments/pay.php`, `public/profile.php`, `public/users/form.php` |
| Untracked | 6 Phase 3 reports, 4 audit reports (this phase), `tests/phase3_security_suite.php`, `storage_test/` |
| Phase 3 diff size | 10 files, +82 / −28; reviewed, no secrets or unrelated edits |
| Ignored | `app/config/local.php`, `storage/*`, `storage/testing/*` (with tracked `.gitignore`) |

## 2. Application baseline

- **Stack:** PHP 8.x, MySQL (tested against 5.7.24 on MAMP), zero framework, PDO with prepared statements.
- **Entrypoints:** `public/*.php`; shared bootstrap `app/bootstrap.php` (config, autoloader, error handling, session isolation).
- **Layers:** `app/services` (Auth, CustomerIdentity, ManualPayment, Invoice, Appointment, Inventory, Audit…), `app/models/Database.php` (lazy PDO), `app/middleware/{auth,permissions}.php`, `app/views/layout.php`.
- **Database config:** `app/config/database.php` resolves `GMS_DB_*` env first, then `app/config/local.php`; validates name/port/timezone. `local.php.example` contains placeholders only; `.env.example` verified placeholder-only for all password fields.
- **Auth:** `AuthService::attempt()` (rate limit, password verify, session regeneration, remember-me), `current_user()` re-reads the user row each request, `require_login()` enforces idle 30 min / absolute 8 h / UA hash. No per-user session version exists in the baseline.
- **RBAC:** verified in the configuration DB — `administrator`, `receptionist`, `accountant` each hold `payments.view`, `payments.record`, `invoices.view`; `mechanic` and `inventory_manager` hold none; `customer` holds none.
- **Audit:** hash-chained `audit_logs` with append-only triggers; `AuditLogger::verifyChain()`.
- **Bilingual:** English/Amharic dictionary and per-role dashboards.
- **Payments:** customer portal `payments/pay.php` gated to `customer` + `administrator`; staff use `payments/record.php` (payments desk). Documented contradiction resolved as a documentation defect (see `PHASE3_FINAL_VERIFICATION.md` §1).

## 3. Required reports — re-verified

| Report | Status | Notes |
|---|---|---|
| `PHASE3_FINAL_VERIFICATION.md` | Present, verified | Payments gate order and per-role expectations match source |
| `TEST_DATABASE_SAFETY_AUDIT.md` | Present, verified | No central guard at baseline; fallback table added |
| `PRODUCTION_TEST_DATA_INCIDENT.md` | Present, verified | Includes SMS 195–198 and notifications 132–133 added after deeper check |
| `PHASE4_REMEDIATION_PLAN.md` | Present, verified | P0/P1 scope used for this phase |

## 4. Confirmed blockers at baseline

1. Plaintext staging DB credential in 2 tracked test suites and 6 tracked documents (values redacted).
2. `storage_test/` untracked and not ignored; contains `encryption.key`, sessions, mail-spool material.
3. No central fail-closed test DB guard; 4 unguarded DB-writing suites + 2 staging-target suites.
4. Incident test rows present in the configuration-target DB (appointments 17/18, vehicle 18, audit 384/385, SMS 195–198, notifications 132–133; seeded identity user 7/customer 8/vehicle 8).
5. No cross-device session invalidation on password change/reset.
6. Harness defects: `run_tests.php` hard-codes `GMSSESSID`; `bilingual_i18n_suite.php` hard-codes PHP 8.2.14 paths; `customer_booking_suite.php` hard-codes an Apache URL.

## 5. Baseline test evidence (prior runs, carried forward)

- `tests/phase3_security_suite.php`: 17/17 pass against the isolated `_test` DB.
- `customer_booking_suite.php` (temp copy with test env): 44/44; as shipped it targets `local.php` and caused the incident.
- `bilingual_i18n_suite.php`: 170/170 when pointed at a manually started test server; as shipped fails on the hard-coded PHP 8.2.14 path.
- `run_tests.php`: 2 cookie assertions fail in test mode because of the session-name mismatch.
- `manual_payment_system_suite.php` / `priority10_dashboard_ui_ux_suite.php`: targeted staging at baseline.

## 6. Scope of this phase

Authorized: non-destructive application fixes, the two-layer test guard, test-safety changes, documentation, regression tests, test-DB-only execution, precise `.gitignore` rules.

Not authorized and not performed: production record deletion/modification, disabling user 7, production SQL/migrations, deleting `storage_test/`, history rewrite, force-push, commit/push, deployment. Rotation of the exposed credential requires the operator.

## 7. Evidence limits

- No live HTTP probes were issued for the payment role matrix; behaviour is derived from source order.
- Git history was not scanned for prior credential values (`git log -p`), by design (no history rewrite).
- External SMS delivery cannot be confirmed from the database.