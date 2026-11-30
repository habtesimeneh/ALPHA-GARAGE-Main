# PHASE 3 — IMPLEMENTATION REPORT

Date: 2026-11-29
Branch: `phase2-security-remediation` (baseline `5f80342`)
Status: implemented, not committed, not pushed, not deployed.

## Changed files (10) + new regression suite

| File | Finding | Change |
|---|---|---|
| `app/services/CustomerIdentityService.php` | P3-F-01 | Removed the e-mail auto-link step; a matching `customers.email` is never treated as ownership. Token flow and self-created-legacy resolution preserved. |
| `public/payments/pay.php` | P3-F-02, P3-F-05 | Success-view ownership check (staff `payments.view` or linked customer, else 404 + audit). Role gate: customer/administrator only, other staff 403 + audit. |
| `app/helpers/functions.php` | P3-F-03 | `app_url()` ignores non-loopback Host headers when no base URL is configured; logs once; loopback dev preserved. |
| `app/services/AuthService.php` | P3-F-04 | New `revokeRememberForUser(int)` clears DB token and browser cookie. |
| `app/services/PasswordResetService.php` | P3-F-04 | Reset UPDATE nulls `remember_token` / `remember_expires_at`; calls revoke after completion. |
| `public/profile.php` | P3-F-04 | Self password change clears remember-me before session regeneration. |
| `public/users/form.php` | P3-F-04 | Staff password reset nulls remember-me columns. |
| `app/services/ManualPaymentService.php` | P3-F-06 | `getStorageDir()` now `storage_path('uploads/payment_proofs')`. |
| `public/book.php` | P3-F-05 | Role gate customer/administrator; other staff 403 + `role_scope_denied` audit. |
| `public/invoices/view.php` | P3-F-05 | "Pay via Bank/Telebirr" link only for customer/administrator. |
| `tests/phase3_security_suite.php` | new | 17 regression assertions covering P3-F-01…P3-F-06 on the isolated test DB. |

Diff: 82 insertions, 28 deletions across the 10 application files (plus the new suite).

## Safeguards honoured

- No schema changes.
- No migration executed (development or production).
- Audit hash chain and append-only triggers untouched.
- RBAC, CSRF, CSP, session and authentication logic unchanged apart from the approved remember-me revocation.
- `barok` account not modified (no user-record writes to production; test DB does not contain `barok`).
- No commit / push / merge / deploy.
- All test execution against `garage_management_system_test`.

## Behavioural notes

- Staff roles that legitimately hold `payments.view` (receptionist, accountant) still pass the success-view check; mechanics/inventory managers lose only the customer portal, which they were not supposed to use.
- Host header fallback now yields `http://localhost/...` outside configured environments; therefore `GMS_APP_URL` is a production/staging prerequisite (reset and linking links would otherwise point at `localhost`).
- Remember-me revocation covers reset, self-change and staff reset; session remains valid for the active browser until regeneration, as intended.