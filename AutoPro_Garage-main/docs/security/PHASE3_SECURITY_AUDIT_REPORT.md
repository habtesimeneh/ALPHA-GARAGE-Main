# PHASE 3 — SECURITY AUDIT REPORT

Project: ALPHA GARAGE (AutoPro_Garage-main)
Branch: `phase2-security-remediation`
Baseline commit: `5f80342` (Phase 2 remediation)
Audit date: 2026-11-29
Scope: customer identity, payment-submission exposure, outbound URL generation, remember-me lifecycle, test-mode storage, customer-only controller scoping.

## Method

- Manual code review of authentication, identity linking, payment submission, URL helpers, storage helpers and customer portals.
- Verification against the isolated database `garage_management_system_test` only.
- No exploitation against production data; no schema changes; no hosting changes.

## Findings

### P3-F-01 — Unverified email auto-linking of walk-in customer records (Critical / IDOR)

`CustomerIdentityService::resolveCustomer()` contained a third step that matched an authenticated user to an existing `customers` row by e-mail and stamped `customers.user_id` without any proof of e-mail ownership. Any self-registered account using an e-mail that a receptionist had previously recorded on a walk-in customer would inherit that customer's vehicles, appointments, invoices and payment history.

Evidence: previous `resolveCustomer()` step 3 (`SELECT * FROM customers WHERE email = ? ... UPDATE customers SET user_id = ?`), reachable from the customer portal and `book.php`.

### P3-F-02 — Payment submission success view IDOR (High)

`public/payments/pay.php?success=1&sub_id=N` loaded a payment submission by sequential ID and rendered its reference, invoice number, amount and transaction reference with no ownership check. A customer could read another customer's submission by changing `sub_id`.

### P3-F-03 — Host header influence on e-mailed security links (High)

`app_url()` fell back to the request `Host` header whenever `GMS_APP_URL` / `app_url` was unset. Password-reset and account-linking links are generated through `app_url()`, so a spoofed Host header could deliver a valid reset/link token pointed at an attacker-controlled domain (classic password-reset poisoning).

### P3-F-04 — Remember-me tokens survive password reset/change (High)

Password reset (`PasswordResetService::completeReset`), self-service password change (`profile.php`) and staff-initiated password reset (`users/form.php`) changed the password hash but left `users.remember_token` / `remember_expires_at` intact. An attacker holding a stolen remember-me cookie could restore authentication after the victim reset the password.

### P3-F-05 — Customer-only controllers reachable by unrelated staff (Medium)

`book.php` and `payments/pay.php` required only a login. Mechanics, inventory managers and accountants could open the customer booking portal and the customer payment portal, causing customer-side effects and bypassing the intended staff workflows.

### P3-F-06 — Payment-proof storage bypassed the centralized storage guard (Medium)

`ManualPaymentService::getStorageDir()` composed its own path from `GMS_STORAGE_PATH` / `APP_ROOT` instead of `storage_path()`, bypassing the traversal checks, the public-root prohibition and the test-mode production-storage guard.

## Audit conclusion

All six findings were confirmed by code review and were reproduced by regression tests before/after the fix (see `PHASE3_TEST_RESULTS.md` and `tests/phase3_security_suite.php`).