# Phase 3 — Final Verification & Test Safety Audit

**Date:** 2026-11-29
**Mode:** STRICT READ-ONLY (static analysis + SELECT-only database inspection). No source, configuration, database, or Git changes were made during this audit.
**Auditor role:** Senior Security QA Engineer / Database Integrity Auditor.

---

## 0. Verdict summary

| Area | Verdict |
|---|---|
| **Phase 3 code verification** | **PASS**, with one documentation defect. All six Phase 3 findings are implemented as described in code. The claim that receptionists/accountants with `payments.view` can open payment *success views* is **factually wrong** for the shipped controller (see §1). This is a report/documentation error, not a code regression. |
| **Database incident status** | **CONFIRMED test data in the production-config target database.** Two appointments, one vehicle, two audit rows, four SMS-log rows, and two receptionist notifications were created on 2026-11-29 10:53:36–37 by the unguarded booking test suite. No updates or deletes to pre-existing records were detected. Cleanup plan prepared, **not executed**. See `PRODUCTION_TEST_DATA_INCIDENT.md`. |
| **Test harness safety** | **NOT SAFE AS SHIPPED.** There is no central fail-closed database guard. Four DB-writing suites have no guard at all; two suite files and six tracked documents embed a plaintext staging DB credential; one script under `tests/` intentionally writes to the production schema. Manual env discipline prevented a larger incident only by luck. See `TEST_DATABASE_SAFETY_AUDIT.md`. |
| **Staging readiness** | **CONDITIONALLY READY** (unchanged from Phase 3), subject to: (a) correct the payments documentation, (b) rotate the exposed staging credential, (c) exclude `storage_test/` from any commit, (d) resolve the pay.php documentation contradiction in release notes. |
| **Production readiness** | **NOT READY.** New blockers: exposed staging credential in tracked files/docs; active seeded test customer in the production-config database; unguarded destructive test scripts; no session invalidation on password reset (accepted as Phase 4 hardening, not a Phase 3 blocker). See `PHASE4_REMEDIATION_PLAN.md`. |

---

## 1. TASK 1 — Payment role-restriction contradiction

### 1.1 What the code actually does

`public/payments/pay.php` executes in this exact order:

1. `require_login()` — [pay.php:7](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/payments/pay.php#L7)
2. `$u = current_user();` — [pay.php:9](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/payments/pay.php#L9)
3. **Role gate (hard 403):** only `customer` and `administrator` proceed — [pay.php:11-22](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/payments/pay.php#L11)
   - Denial is audited as `role_scope_denied` with `reason=customer_payment_portal`.
4. `$isStaff = $role !== 'customer' && can_any('payments.view','payments.record','invoices.view');` — [pay.php:24](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/payments/pay.php#L24). After the gate, this is **true only for `administrator`**.
5. Success-view check `success=1 & sub_id>0` — [pay.php:29-46](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/payments/pay.php#L29). `$mayView = can('payments.view') || linked-customer match`.
6. Invoice anti-IDOR check only when `!$isStaff` (i.e. customers only) — [pay.php:50-64](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/payments/pay.php#L50).
7. POST submission/CSRF handling — [pay.php:67+](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/payments/pay.php#L67).

`public/book.php` uses the identical pre-gate pattern for the customer booking portal — [book.php:19-28](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/book.php#L19).

`public/invoices/view.php` is different and correct: customers are checked against linked identities (`idor_invoice_view_blocked`), all other roles require `invoices.view` — [view.php:11-27](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/invoices/view.php#L11). The "Pay" button is rendered only for `customer`/`administrator` — [view.php:35](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/invoices/view.php#L35).

### 1.2 Authorization order — the decisive finding

**The role gate runs BEFORE the success-view permission check.** It is not a role gate plus a permission gate; it is a role gate that makes the `payments.view` staff path unreachable. The `can('payments.view')` arm of `$mayView` can only ever evaluate true for `administrator`. For `customer` accounts the linked-identity arm provides the ownership check, so the branch is not dead code — but the report's staff interpretation is impossible.

### 1.3 Expected HTTP behaviour per scenario

Role permissions verified read-only in the configuration target: `administrator`, `receptionist`, `accountant` each hold all three of `payments.view`, `payments.record`, `invoices.view`; `mechanic` and `inventory_manager` hold none; `customer` holds none.

| # | Scenario | Expected status | Exact path |
|---|---|---|---|
| 0 | Unauthenticated request | 302 → `login.php` | `require_login()` |
| 1 | Customer, own submission (`success=1&sub_id=<own>`) | **200** | gate passes → `$mayView` via linked IDs |
| 2a | Customer, another customer's existing submission | **404** (`Payment submission not found.`) | gate passes → `$mayView` false → audited `idor_payment_submission_view_blocked` |
| 2b | Customer, nonexistent `sub_id` | **200** (generic page, no details) | `getSubmission()` returns null, no disclosure |
| 2c | Customer, another customer's `invoice_id` | **403** | `idor_payment_pay_blocked` |
| 3 | Administrator, any success/invoice view | **200** | gate passes; `$isStaff=true`, IDOR skipped (support preview) |
| 4 | Receptionist (has `payments.view`) | **403** | role gate; audited `role_scope_denied` |
| 5 | Accountant (has `payments.view`) | **403** | role gate; audited `role_scope_denied` |
| 6 | Mechanic (no payment permission) | **403** | role gate; audited `role_scope_denied` |
| 7 | Inventory manager (no payment permission) | **403** | role gate; audited `role_scope_denied` |

### 1.4 Is any legitimate staff workflow blocked?

**No — confirmed by code path.** Staff payment operations live in the payments desk (`payments/record.php`, rendered from `invoices/view.php` for holders of `payments.record`). Receptionist/accountant are not expected to use the *customer* portal. The 403 message explicitly directs staff to the payments desk.

The blocked path is the ability of a receptionist/accountant to open a customer's *submission success page* via `pay.php?success=1&sub_id=…`. If that was a real support workflow, the correct fix is a staff review screen in the payments desk — **not** weakening the portal gate, because `pay.php` also accepts POST submissions and would turn the portal back into a staff-accessible payment channel.

### 1.5 Minimal recommended correction

1. **Documentation only (recommended, zero code risk):** correct the Phase 3 reports and staging checklist to state: *the customer payment/booking portals are scoped to customer + administrator; staff with `payments.view` are denied at the portal and use the payments desk.* The six Phase 3 docs are untracked, so this is a safe edit. Do not reword the code comment unless desired.
2. **Optional code hygiene (not required):** add a one-line comment at [pay.php:34](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/payments/pay.php#L34) noting that, post-gate, `can('payments.view')` can only be true for administrators.
3. **Do not** widen the gate to `payments.view` holders unless a written business requirement exists.

### 1.6 Evidence limits

- This verification is **static**. No HTTP requests were issued during this audit, so the table above is the code's determined behaviour, not a live probe result.
- The earlier Phase 3 suite (17/17 pass) asserted the IDOR and success-view logic at service/controller level; it **did not** exercise the receptionist/accountant HTTP matrix. The contradiction was therefore invisible to that suite.
- `INV-UNVERIFIED-1`: whether any operational runbook tells staff to open `pay.php` success links is unknown (not in code).

---

## 2. TASK 4 — Session invalidation on password reset

### Confirmed facts

- `require_login()` enforces idle (30 min), absolute (8 h) and User-Agent-hash binding, then redirects — [auth.php:47-72](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/middleware/auth.php#L47). It does **not** compare any per-user credential generation.
- `current_user()` re-reads the user row every request (so role/deactivation changes apply immediately) but stores only `id`, profile fields, role, and permissions — [auth.php:29-43](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/middleware/auth.php#L29).
- The `users` table has **no** `session_version` / `password_changed_at` column (verified read-only: `id, role_id, username, full_name, email, phone, password_hash, is_active, must_change_password, last_login_at, last_login_ip, remember_token, remember_expires_at, created_at, updated_at`).
- Phase 3 **does** revoke persistent remember-me tokens on password reset and staff reset — [PasswordResetService.php:160](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/services/PasswordResetService.php#L160), [users/form.php:40](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/public/users/form.php#L40), [AuthService.php:180-184](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/services/AuthService.php#L180).
- `AuthService::destroySession()` exists but is invoked for the **current** browser only (timeout, logout) — [AuthService.php:276](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/services/AuthService.php#L276).

### Conclusion

**Active authenticated sessions on other devices survive a password reset.** An attacker holding a stolen session keeps access until idle timeout (30 min of inactivity) or absolute expiry (max 8 h). Remember-me cookies are dead, so re-entry after expiry is blocked — the exposure is bounded by the session window.

### Is a safe mechanism feasible?

Yes, with low complexity and no UX regression beyond "you must sign in again after changing your password":

1. Add `session_version INT UNSIGNED NOT NULL DEFAULT 0` (or `password_changed_at`).
2. Increment it in `PasswordResetService`, `profile.php` password change, and `users/form.php` staff reset.
3. Store it in `$_SESSION['sv']` at login; in `require_login()`, compare with the DB value (the user row is already re-read) and destroy/re-prompt on mismatch.
4. `?test_user=` must set `sv` from the DB too (test mode only).

### Classification

- **Not a Phase 3 release blocker.** Phase 3 delivered remember-me revocation; active-session revocation is a distinct hardening item.
- **Phase 4 hardening — P2.** It is the standard control expected before production for an admin-assisted password reset. No authentication behaviour was changed during this audit.

---

## 3. TASK 5 — Git and secret safety

Read-only inspection only. Nothing staged, committed, pushed, or rewritten.

### 3.1 Repository state

- Branch: `phase2-security-remediation`; HEAD `5f80342 Complete Phase 2 security remediation`.
- Working tree: exactly the 10 Phase 3 source modifications + 6 untracked Phase 3 documents + `tests/phase3_security_suite.php` + `storage_test/`.
- `git diff --cached` is **empty** — nothing staged.
- `run_all.ps1` / `run_tunnel.ps1`: **not present and not tracked** (no `.ps1` file is tracked anywhere in the repo).
- Phase 3 diff scope: 10 files, +82 / −28. Reviewed line-by-line; changes are limited to the six approved findings. No debug code, no credentials, no unrelated edits.
- `app/config/local.php` is ignored (`AutoPro_Garage-main/.gitignore:5`). `storage/testing/*` is ignored with a tracked `.gitignore` placeholder.

### 3.2 Secret findings (values deliberately not reproduced)

| ID | Severity | Finding | Location |
|---|---|---|---|
| **SEC-01** | **HIGH** | A plaintext staging database username + password are hard-coded in **tracked** test suites (3 occurrences). | `tests/manual_payment_system_suite.php` (lines 19–21), `tests/priority10_dashboard_ui_ux_suite.php` (lines 16–18) |
| **SEC-02** | **HIGH** | The same staging credential appears in **6 tracked documents** (payment-management, production-readiness, ui-ux reports). Treat as publicly exposed if the repository has been shared. | `docs/payment-management/*`, `docs/production-readiness/*`, `docs/ui-ux/*` |
| **SEC-03** | MEDIUM | The same credential appears in an ignored but on-disk log. Git-safe, but readable by anyone with file access. | `storage/testing/logs/app.log` |
| **SEC-04** | MEDIUM | `storage_test/` is **untracked and not ignored** (200 files) and contains `private/encryption.key`, ~session files, and mail-spool HTML (45 lines matched `reset/token`). A `git add .` would commit a key and reset-token material. | `storage_test/` |
| **SEC-05** | MEDIUM | `bin/seed_test_customer.php` (tracked) unconditionally seeds a **customer login with a hard-coded default password** into the production-config database and resets that password on every run. The account is active today (user id 7). | `bin/seed_test_customer.php:63` |
| **SEC-06** | LOW | `.env.example` (tracked) is placeholder-only for all password fields (verified without printing values); it does reveal staging topology (DB name/user shape). | `.env.example` |
| **SEC-07** | INFO | Many suites hard-code `root`/`root` for the local test DB. Acceptable for a local-only test DB, but incompatible with a least-privilege test account. | 14 suites |

**No secret values are included in this report deliberately.** Rotation of SEC-01/SEC-02 is required regardless of whether the repository has left this workstation; assume exposure.

### 3.3 Verdict

The working tree itself is **clean of secrets in the Phase 3 diff**, and nothing is staged. However, **the repository as a whole already contains an exposed staging credential in tracked files**, and `storage_test/` is a commit-accident waiting to happen. These block production readiness even though they are outside the Phase 3 change set.

---

## 4. Required follow-ups (approval needed)

1. Correct the payments statements in the six Phase 3 documents (no code change).
2. Rotate the staging DB credential; purge it from the 2 test files and 6 docs (Phase 4).
3. Add `storage_test/` to `.gitignore` before any commit.
4. Implement the shared fail-closed test guard (`TEST_DATABASE_SAFETY_AUDIT.md`).
5. Approve the production-config test-data cleanup (`PRODUCTION_TEST_DATA_INCIDENT.md`).

No corrective database operation and no Phase 4 implementation has been started. Explicit approval is requested before either.

---

## 5. UNVERIFIED items

| ID | Item | Why unverified |
|---|---|---|
| **UV-1** | Live HTTP status codes for the seven role scenarios | No requests were issued in this read-only audit; the §1.3 table is derived from source execution order, not probes |
| **UV-2** | Whether any staff runbook/documentation instructs opening `pay.php?success=1` links | Not found in code; documentation not exhaustively searched |
| **UV-3** | Whether the exposed staging credential was ever used outside this workstation, or appears in prior Git history | Working tree + tracked docs were searched; `git log -p` history scan was **not** performed (and history must not be rewritten) |
| **UV-4** | Origin and owner of `storage_test/` | Only timestamps and contents are known (created 2026-11-28); no provenance record |
| **UV-5** | Whether `operational_workflow_suite.php` or `manager_approval_removal_suite.php` were ever executed against the production-config DB | No marker rows were found, but absence of markers is not proof of non-execution |