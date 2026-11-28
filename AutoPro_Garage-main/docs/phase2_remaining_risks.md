# ALPHA GARAGE — Phase 2 Remaining Risks

- Date: 2026-11-28
- Current verdict: staging-ready code, **not production ready**.
- Scope note: Phase 2 changes are local only. Nothing has been applied to production.

## R-01 (CRITICAL, pre-existing) — Walk-in records auto-link by email without verification

- Evidence: `app/services/CustomerIdentityService.php:88-100` (`resolveCustomer()` step 3) selects a customer by email and stamps `user_id` on first portal visit. `tests/customer_identity_1_10c_suite.php` CID-01/02/03 fail (unverified claimant sees walk-in history; direct access returns 200/302 instead of 403). CID-04–07 and 09 fail because the record is already linked, so no token is issued. Database observation after the run: the synthetic walk-in customer had `user_id` set to the unverified account.
- Impact: any self-registered account whose email matches an in-person customer record can claim that customer's vehicles and service history by visiting `customer.php`. This is an IDOR/data-exposure class issue and contradicts the verification-token design verified by 1.10E.
- Status: not introduced by Phase 2 (`git status` shows `CustomerIdentityService.php` unmodified). Fixing it changes customer-facing behavior and data ownership, so it requires explicit approval.
- Recommended fix: remove or strictly gate step 3 (e.g., only when `created_by = user.id` and the record was self-created), keep the token flow for all legacy records, add regression tests for CID-01–07.
- Release gate: **must be closed before production**.

## R-02 (HIGH) — HTTPS/HSTS not implemented; HSTS deliberately off

- Evidence: `docs/deployment/UBUNTU_24_04_DEPLOYMENT_RUNBOOK.md` HSTS header is commented out; `docs/deployment/SEC_01_HTTPS_HOSTING_IMPLEMENTATION_PLAN.md` documents staged rollout.
- Impact: no transport enforcement until the real host is known; enabling HSTS prematurely can lock users out.
- Action: confirm hosting capability (VPS/cPanel/shared/proxy), obtain a valid certificate, verify from an external client, then enable HSTS with a short `max-age` and raise it progressively. Do not enable `includeSubDomains` until every subdomain is HTTPS-capable.

## R-03 (HIGH) — Least-privilege grants and SMS migration not applied outside the test DB

- Evidence: `database/least_privilege.sql` is authored but was intentionally not executed against any server. `garage_management_system_test` has migration `20261128_sms_delivered_status.sql`; production has not been migrated and was not inspected.
- Impact: until applied, production may still run with over-privileged accounts, and the SMS gateway's `delivered` status update can fail under strict SQL mode.
- Action: review and apply `least_privilege.sql` with DBA approval (create the three accounts with unique secrets, re-point the runtime config to `garage_app`), then run `database/migrate.php` with the migration account. Verify grants with `SHOW GRANTS` and test SMS status transitions.

## R-04 (MEDIUM) — Unix file modes cannot be verified on this Windows host

- Evidence: `LOG-01` code sets `0700`/`0600`, but NTFS reports `755/644`. Tests confirm masking (`TO=********3344`) and code-path order.
- Impact: log/spool confidentiality depends on the target filesystem honoring the modes.
- Action: on Linux staging, verify `stat -c '%a %U:%G'` for `storage/logs`, `storage/mail_spool`, `storage/sms_spool`, `php-error.log`; confirm the web user owns them and no group/other access exists.

## R-05 (MEDIUM) — Backup RPO is 24 hours; no off-site provider configured

- Evidence: `docs/deployment/BACKUP_AND_DISASTER_RECOVERY.md` states 24h RPO for the daily 02:00 job. No off-site credentials or provider were invented.
- Impact: up to 24h of data loss; a site-wide loss without off-site copies would be unrecoverable.
- Action: decide business RPO, add off-site replication with a provider the business approves, and schedule quarterly scratch restore drills (procedure already documented and exercised).

## R-06 (MEDIUM) — Browser-level CSP runtime audit incomplete

- Evidence: CSP validated via response headers (`script-src 'self'`, no `unsafe-inline`). The browser automation session presented an expired/Amharic session, so no full interactive CSP violation sweep was claimed.
- Impact: a runtime violation could exist in a rarely used page.
- Action: on staging, load each role dashboard and public page with DevTools console open; confirm zero CSP violations, then record evidence.

## R-07 (LOW) — Windows packaging limitation

- Evidence: `scripts/build_release_package.php` assertions pass (including the `database-demo.sql` hard failure), but the final `tar` step fails on this host (`tar: Cannot connect to C: resolve failed`).
- Impact: release archives must be produced on Linux/CI.
- Action: build the package in the Ubuntu runbook environment and verify the manifest.

## R-08 (LOW) — Test-suite isolation defects

- Evidence: `customer_identity_1_10c_suite.php` cleanup deletes `vehicles` before dependent `appointments` (exit 255); 1.10C and 1.10E share fixture emails, so 1.10E fails unless fixtures are cleaned.
- Impact: CI flakiness; no application impact.
- Action: fix cleanup order and add per-suite fixture namespacing.

## R-09 (LOW) — `security_remediation_1_9d_suite.php` REM-APP-04

- Evidence: the suite expects `scripts/legacy_installer/`, absent in this tree.
- Impact: one known failing assertion (16/17) unrelated to Phase 2.
- Action: confirm whether the legacy installer is intentionally removed; update or retire the assertion.

## R-10 (LOW) — Administrator password prompt on Windows

- Evidence: `scripts/create_admin.php` disables echo via `stty` on Unix; on Windows it warns and falls back. `--password` is rejected by design.
- Impact: interactive entry on Windows may echo characters.
- Action: always use `GMS_ADMIN_PASSWORD` in non-interactive provisioning; perform final admin creation on Linux staging with the hidden prompt.

## R-11 (INFO) — Changes are uncommitted

- Evidence: branch `phase2-security-remediation`; no commit, push, or deploy was performed.
- Impact: work is not yet durable in history.
- Action: review the working tree, then commit on this branch when approved. Do not force-push.