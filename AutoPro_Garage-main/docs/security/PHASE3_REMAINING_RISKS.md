# PHASE 3 — REMAINING RISKS

Date: 2026-11-29

## Risks introduced or left open by Phase 3

1. **`GMS_APP_URL` is now mandatory outside loopback.** If unset in staging/production, password-reset and account-linking links degrade to `http://localhost/...`. This is fail-safe (no attacker-domain token delivery) but means the feature is unusable until configured. Deployment must set `GMS_APP_URL` to the public HTTPS base URL.
2. **Active sessions survive password changes.** Remember-me tokens are revoked, but an already-open authenticated session is not terminated. Session regeneration occurs on the acting browser only; other live sessions expire on their own timeout.
3. **Host header protection depends on the web server.** The app ignores non-loopback Host values, but reverse proxies must still be configured to pass a trusted Host and not forward arbitrary client Host headers.

## Pre-existing risks and defects observed (not introduced by Phase 3)

4. **Test harness has no universal env guard.** `customer_booking_suite.php` and `manager_approval_removal_suite.php` default to `app/config/local.php` (production-config DB) when run without env vars. `manual_payment_system_suite.php` and `priority10_dashboard_ui_ux_suite.php` hard-code the staging DB. Recommend: add a shared fail-closed guard requiring `GMS_DB_NAME` to end with `_test`.
5. **Test rows were written to the production-config DB** by the unguarded `customer_booking_suite.php` during this verification (markers in `PHASE3_TEST_RESULTS.md`). Cleanup requires explicit production authorization and was not performed.
6. **Stale test expectations.** `security_remediation_1_9d_suite.php` REM-APP-04 (missing `scripts/legacy_setup.php`) and `priority10_dashboard_ui_ux_suite.php` Check 3 (literal `#64748B` vs contrast token `#5F7267`) fail for reasons unrelated to Phase 3.
7. **`run_tests.php` and `bilingual_i18n_suite.php`** depend on an external server or on a `proc_open` environment that is unreliable on this Windows host; results must be interpreted with the manual cross-checks recorded in `PHASE3_TEST_RESULTS.md`.
8. **Database version drift.** Local MySQL is 5.7.24 while the target architecture assumes MySQL 8; verify collation/JSON/trigger behaviour on staging.
9. **SMS delivered-status migration** (`20261128_sms_delivered_status.sql`) has not been applied to the local development database. Apply through the approved migration gate on staging.

## Production prerequisites (must complete before any production claim)

- Configure `GMS_APP_URL` (HTTPS) and verify reset/link e-mails point at the public host.
- TLS certificate, redirect HTTP→HTTPS, HSTS after verification.
- Rotate all credentials used during development (DB, SMTP, admin accounts).
- Clean the test rows listed in `PHASE3_TEST_RESULTS.md` from the production-config DB under change control.
- Apply pending migrations through the staging gate; take a verified backup first.
- Re-run `tests/phase3_security_suite.php`, the identity suites and the role dashboards against the staging database.
- Confirm `barok` remains intact and no credential was disclosed.
- Review `run_all.ps1`, `run_tunnel.ps1` and `storage_test/` before packaging a release.

## Out of scope (unchanged)

- No changes to hosting, DNS, external services, production configuration, audit triggers or schema in this phase.