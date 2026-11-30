# Phase 4 — Remediation Plan (Proposal, Not Started)

**Date:** 2026-11-29
**Status:** Design only. No code, database, configuration, or Git change has been made. Every P0/P1 item below that touches data or credentials requires explicit approval.

---

## 1. Entry criteria

- `PHASE3_FINAL_VERIFICATION.md` published (payments contradiction resolved; session review recorded).
- `PRODUCTION_TEST_DATA_INCIDENT.md` inventory accepted by the owner.
- `TEST_DATABASE_SAFETY_AUDIT.md` guard design accepted.
- A verified backup of DB-A and of the staging database exists **before** any P0 data/credential action.

---

## 2. P0 — Release blockers (do first)

| ID | Action | Files / systems | Acceptance | Risk / rollback |
|---|---|---|---|---|
| **P4-01** | **Rotate the staging database credential** (exposed in tracked tests + 6 docs + an on-disk log). Issue a new credential, update the staging server, revoke the old one. Purge the literal from `tests/manual_payment_system_suite.php`, `tests/priority10_dashboard_ui_ux_suite.php` and the six tracked documents; replace with env lookups / `<redacted>` placeholders. | staging DB server; 2 tests; 6 docs; `storage/testing/logs/app.log` | No tracked file matches the old credential; suites read `GMS_DB_USER`/`GMS_DB_PASS` from env; staging still connects | Rotation is reversible until old credential is revoked; do not commit until purge verified |
| **P4-02** | **Disable the seeded test login** in DB-A (user 7, role customer) and remove its hard-coded default-password path. Preferred: `is_active=0` + password rotation; full deletion only after the dependent `JOB-TEST-fd1012`/customer 8 decision. | DB-A (write); `bin/seed_test_customer.php` | User 7 cannot authenticate; seed script no longer writes production-config DB | Fully reversible (re-enable); backup first; **approval required** |
| **P4-03** | **Clean the 2026-11-29 incident rows** per the approved plan (sms_logs 195–198, notifications 132–133 → appointments 17/18 → vehicle 18 → disable user 7; preserve audit rows 384/385; add a corrective audit entry). | DB-A (write) | Counts restored (appointments 1, vehicles 2); no SMS/notification rows for 17/18; no orphans; audit chain verifies | Restore backup; rows fully captured in the incident report; **approval required** |
| **P4-04** | **Prevent committing test artifacts:** add `/storage_test/` to `.gitignore`; verify no `encryption.key`, session file, or mail-spool item is tracked; scan the index before any commit. | `.gitignore`; Git index | `git status` shows no `storage_test/`; `git ls-files storage_test` empty | Trivial; no history rewrite |
| **P4-05** | **Correct the Phase 3 documentation** (payments role statement, staff workflow routing). Optionally add the clarifying comment at `pay.php:34`. | 6 Phase 3 docs (+ optional 1-line comment) | Docs match observed code behaviour | Documentation only |

**P0 exit gate:** credential rotated; test login neutralized; incident cleaned; `.gitignore` fixed; docs corrected. Until then: **production NOT READY**.

---

## 3. P1 — Test harness hardening

| ID | Action | Files | Acceptance |
|---|---|---|---|
| **P4-06** | Implement the two-layer fail-closed guard (`tests/_guard.php` + `app/config/database.php` test-mode branch) exactly as specified in `TEST_DATABASE_SAFETY_AUDIT.md` §4. | new `tests/_guard.php`; `app/config/database.php` | Behaviour matrix §4.3 passes for **every** input, including "GMS_DB_NAME unset" and "staging/production name"; no connection opened on failure |
| **P4-07** | Convert the 18 writing suites: require the guard first, delete every `putenv('GMS_DB_NAME=…')`, keep assertions unchanged. Derive `BASE` from the spawned server; pass the validated env to `proc_open`. | 18 suites listed in the safety audit §5 | Every suite runs only when the operator supplies a `*_test` DB; no suite can select staging/production |
| **P4-08** | Fix harness defects: `run_tests.php` cookie assertions must use `session_name()` (`GMSSESSID_TEST` in test mode); `bilingual_i18n_suite.php` must not hard-code a PHP 8.2.14 ini path; `customer_booking_suite.php` must not hard-code the Apache URL. | 3 suites | Full suite matrix passes without per-run hand edits |
| **P4-09** | Relocate `tests/p3_audit/run_production_migration.php` to `scripts/ops/` and require an explicit `--confirm-production` flag plus a backup check. Harden `bin/seed_test_customer.php` to refuse non-`_test` targets and to never set a default password. | 2 scripts | Neither can run by accident as part of tests |
| **P4-10** | Quarantine `storage_test/`: delete (test artifacts) or move under `storage/testing/`, after confirming nothing is needed; re-run the session pruning utility. | `storage_test/` | 200 stale files removed/moved; no key material remains outside ignored paths | **deletion approval required** |

**P1 exit gate:** all suites pass only against an operator-supplied `_test` database; every failure input exits 2 before connecting; no staging/production name or credential remains in tracked test files.

---

## 4. P2 — Security hardening (non-blocking for staging)

| ID | Action | Detail | Acceptance |
|---|---|---|---|
| **P4-11** | **Session invalidation on password change** | Add `session_version` (or `password_changed_at`) to `users`; increment on self-change, reset-by-token, and staff reset; store in `$_SESSION` at login; compare in `require_login()` and destroy on mismatch; test-mode `?test_user=` sets it from DB. | Changing a password on device A logs out device B at next request; no effect on unchanged sessions |
| **P4-12** | **Payments desk clarity** | Keep the customer portal gate (customer + administrator). If staff need to review a submission success page, add a read-only review screen to the payments desk; do **not** widen `pay.php`. Update help text. | Receptionist/accountant have a documented path; portal remains customer-only |
| **P4-13** | **Secret hygiene automation** | CI/pre-commit checks: deny production/staging DB names and credential literals in `tests/`; deny `putenv('GMS_DB_NAME=`; entropy scan on tracked files; `.env.example` kept placeholder-only. | CI fails on a synthetic leak commit |
| **P4-14** | **Least-privilege test DB user** | Replace `root`/`root` in suites with a dedicated `*_test` user granted only DML/DDL on the test schema. | Suites pass with the restricted user |

---

## 5. P3 — Documentation & closure

1. Update the six Phase 3 documents and `PHASE3_STAGING_ACCEPTANCE_CHECKLIST.md` for the corrected payments wording and the incident outcome.
2. Record the guard implementation and the rotated credential (reference only, never the value).
3. Publish an incident closure note once P4-02/P4-03 are verified: what was written, what was removed, what was preserved (audit 384/385), and the corrective audit entry ID.
4. Re-run the complete regression matrix (Phase 3 suite + all guarded suites + `run_tests.php`) against `garage_management_system_test` and attach the results.

---

## 6. Release gates

| Gate | Requirement |
|---|---|
| **Staging sign-off** | P0 complete + P1 complete + full matrix green; pay.php documentation corrected; staging credential rotated; no test artifacts staged. |
| **Production sign-off** | Staging sign-off + P2-11 (session invalidation) delivered or formally risk-accepted + CI secret gate live + production deployment checklist (backups, TLS, least privilege, monitoring) verified independently. |

Current state: **staging conditionally ready; production not ready.**

---

## 7. Explicit approvals requested

1. **Approve P4-01** (rotate staging credential and purge from tests/docs/log).
2. **Approve P4-02** (disable seeded test user 7 in DB-A) — database write.
3. **Approve P4-03** (delete appointments 17/18 and vehicle 18, preserve audit rows) — database write.
4. **Approve P4-10** (delete or relocate `storage_test/`).
5. **Approve P4-06/P4-07 implementation** (guard + suite conversion).
6. Confirm whether staff are expected to open customer payment *success views* (business decision behind P4-12).

Nothing above has been started. No commit, push, merge, deploy, migration, or data change has been performed.