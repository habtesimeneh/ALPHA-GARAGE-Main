# PHASE 3 — STAGING ACCEPTANCE CHECKLIST

Date: 2026-11-29
Scope: Phase 3 remediation (P3-F-01 … P3-F-06). Production promotion requires every item below.

## Code and configuration

- [ ] Phase 3 branch reviewed and approved; working tree committed per change-control (not done yet — awaiting approval).
- [ ] `GMS_APP_URL` set to the staging public HTTPS base URL in the web-server environment.
- [ ] `app/config/local.php` contains no test credentials/artifacts; secrets are environment-provided.
- [ ] No `storage_test/` or test fixtures included in the release package.
- [ ] `run_all.ps1`, `run_tunnel.ps1`, `storage_test/` reviewed before packaging.

## Functional acceptance

- [ ] `tests/phase3_security_suite.php` → 17/17 PASS against staging DB.
- [ ] `tests/customer_identity_1_10c_suite.php` → 15/15 PASS.
- [ ] `tests/customer_identity_1_10e_suite.php` → 17/17 PASS.
- [ ] Unverified e-mail registration creates a NEW customer record and does not inherit walk-in history (manual check).
- [ ] Verified token link from a real e-mail inbox links history correctly.
- [ ] Payment success view: owner and `payments.view` staff see details; another customer gets 404.
- [ ] Forgot-password and linking e-mails contain the staging host, not `localhost` or a spoofed host.
- [ ] Password reset and password change invalidate remember-me (old cookie cannot restore session).
- [ ] Customer portals (`book.php`, `payments/pay.php`) return 403 for mechanic/inventory/accountant; receptionist uses payments desk.
- [ ] Payment proof uploads land under the configured storage path with restrictive permissions.

## Security regression

- [ ] `tests/security_regression_suite.php` → 54/54 PASS.
- [ ] `tests/role_dashboards_1_10_suite.php` → 23/23 PASS.
- [ ] CSRF token validation active on all state-changing POSTs.
- [ ] CSP, X-Frame-Options, X-Content-Type-Options, Permissions-Policy headers present.
- [ ] Audit hash chain verified on staging (`verifyChain()` ok).
- [ ] Append-only audit triggers reject UPDATE/DELETE.
- [ ] RBAC matrix unchanged (administrator 49, receptionist 21, mechanic 7, inventory 9, accountant 11, customer 0).
- [ ] `barok` administrator account present and functional; credentials not disclosed.

## Database and operations

- [ ] Verified backup taken before any migration.
- [ ] Pending migrations (incl. `20261128_sms_delivered_status.sql`) applied through the staging gate.
- [ ] Production-config DB test rows from the unguarded booking-suite run removed under change control (markers in `PHASE3_TEST_RESULTS.md`).
- [ ] MySQL 8 behaviour verified (triggers, collations, JSON) or deviation accepted and documented.
- [ ] SMTP delivery verified end-to-end (reset and linking e-mails arrive, links work).
- [ ] SMS spool and delivered-status logging verified.

## Documentation

- [ ] PHASE3_SECURITY_AUDIT_REPORT.md current.
- [ ] PHASE3_REMEDIATION_PLAN.md current.
- [ ] PHASE3_IMPLEMENTATION_REPORT.md current.
- [ ] PHASE3_TEST_RESULTS.md current with staging run appended.
- [ ] PHASE3_REMAINING_RISKS.md current.
- [ ] This checklist signed off by engineering and operations.

## Sign-off

- Engineering: ______________________  Date: __________
- Operations: ______________________  Date: __________
- Security: ________________________  Date: __________