# PHASE 3 — REMEDIATION PLAN

Status: APPROVED and IMPLEMENTED (Phase C). See `PHASE3_IMPLEMENTATION_REPORT.md`.
Date: 2026-11-29

## Principles

- Minimal, targeted changes; no schema changes; no new dependencies.
- Preserve `barok` administrator, existing business records and workflows.
- Do not weaken RBAC, CSRF, CSP, authentication, session or audit integrity.
- All testing on `garage_management_system_test` only.
- No commit, push, merge, deploy or production migration without further approval.

## Planned remediation per finding

### P3-F-01 — Remove email auto-link
- Delete the e-mail matching step in `CustomerIdentityService::resolveCustomer()`.
- Keep: (1) explicit `users.id` linkage, (2) self-created legacy record healing (`created_by`), (3) creation of a dedicated customer record.
- Verified linking remains only through `requestLinking()` / `confirmLinking()` (single-use SHA-256 token, 30 min, bound to verified e-mail).
- Tests: matching e-mail alone must not establish ownership; verified token flow still links; audit chain intact.

### P3-F-02 — Success-view ownership enforcement
- On `pay.php`, when `success=1&sub_id=N`, allow only staff with `payments.view` or a customer whose `getLinkedCustomerIds()` contains the submission's `customer_id`.
- Unauthorized access returns 404 (no existence disclosure) and writes a denied audit event.
- Tests: owner 200, admin 200, cross-customer 404, no leakage of reference/invoice/amount.

### P3-F-03 — Host header hardening
- `app_url()` uses `GMS_APP_URL` / `app_url` when configured.
- Without configuration, only loopback hosts (`localhost`, `127.0.0.1`, `::1`) are used; any other Host is replaced with `localhost` and a single warning is logged.
- Staging/production must set `GMS_APP_URL`.
- Tests: spoofed Host (`attacker.example`) produces a loopback base URL; configured URL wins; loopback dev preserved.

### P3-F-04 — Remember-me revocation
- Reset flow clears `remember_token` / `remember_expires_at` in the same UPDATE that sets the new hash.
- `AuthService::revokeRememberForUser()` clears DB fields and the browser cookie; called after `completeReset`.
- Self-service change calls `clearRememberForCurrentUser()` before session regeneration.
- Staff password reset nulls the token columns.
- Tests: old token cannot restore a session after reset/change.

### P3-F-05 — Customer-portal role scoping
- `book.php` and `payments/pay.php` allow only `customer` and `administrator`; other authenticated staff receive 403 plus a `role_scope_denied` audit event.
- No customer record or side effect is created for denied roles.
- Staff keep their existing interfaces (`appointments/index.php`, `payments/index.php`, `payments/record.php`, `job-cards/index.php`).
- Invoice "Pay" button shown only for customer/administrator to avoid dead links.

### P3-F-06 — Storage guard
- `getStorageDir()` returns `storage_path('uploads/payment_proofs')`.
- Test mode cannot write to production storage; traversal and public-root guards apply.

## Verification plan

Existing suites + new `tests/phase3_security_suite.php` (17 assertions), PHP lint on every changed file, audit-chain verification, RBAC matrix check, six-role workflow verification.