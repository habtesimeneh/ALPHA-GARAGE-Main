# Production Readiness Checklist

**Date:** 2026-11-29
**Verdict:** **NOT READY FOR PRODUCTION**
**Deployment status:** no deployment, production SQL, production migration, production account change or credential rotation was performed or authorized.

Production release is prohibited while any critical/high issue, unresolved data-integrity incident, or required external configuration remains open.

---

## 1. Hard blockers — all must be closed

- [ ] Exposed staging credential rotated, verified and old principal revoked. (Owner: operator/hosting admin)
- [ ] Production incident disposition approved and executed by the owner, or explicitly accepted as a documented residual risk. Audit logs 384/385 remain preserved; user 7 is not disabled. (`PRODUCTION_INCIDENT_CLEANUP_PROPOSAL.md`)
- [ ] Production logical backup taken and restore rehearsed successfully.
- [ ] `users.session_version` migration applied with pre-check and rollback plan.
- [ ] `job_updates.update_type` enum migration applied and verified.
- [ ] All remaining production migrations reviewed, backed up and executed in a maintenance window.
- [ ] Production HTTPS certificate, redirect, HSTS and Secure-cookie behaviour verified at the edge.
- [ ] Production SMTP delivery verified (SPF/DKIM/DMARC).
- [ ] SMS gateway delivery verified, or product owner explicitly accepts spool-only mode.
- [ ] Production secrets stored outside Git; non-root DB users and least privileges verified.
- [ ] Monitoring, alerting, log retention, backup schedule and restore evidence operational.
- [ ] Staging acceptance checklist signed off and attached.
- [ ] Independent security review of release package completed.
- [ ] Explicit written user approval to deploy to production recorded.

## 2. Release package integrity

- [ ] Release commit/tag/hash recorded (commit/push require separate approval).
- [ ] `git status` clean or every intended change explicitly reviewed; no unrelated files.
- [ ] Release package generated from tracked source only.
- [ ] Verify package contains no `.env`, `app/config/local.php`, keys, backups, logs, sessions, mail spool, screenshots, test output or database dumps.
- [ ] Verify `storage_test/` and `storage/testing/` are excluded.
- [ ] Verify `.env.example` contains placeholders only.
- [ ] Verify `public/setup.php` and `public/setup-admin.php` are absent.
- [ ] Verify DocumentRoot is `public/` and storage directories are not web-accessible.
- [ ] PHP 8.3 syntax and required extensions verified on production.

## 3. Database and migration controls

- [ ] Confirm production DB identity from a safe, non-secret source immediately before connection.
- [ ] Use separate `garage_migrator`-style principal with DDL only for migrations; web runtime uses restricted app principal.
- [ ] Disable/avoid test mode in production runtime (`GMS_TEST_MODE` and `GMS_ALLOW_DESTRUCTIVE_TESTS` must not be set).
- [ ] Record row counts, schema checksum and audit-chain verification before migration.
- [ ] Apply `add_session_version_to_users.sql` only if `users.session_version` is absent.
- [ ] Apply `extend_job_updates_types.sql`; verify all intended enum values.
- [ ] Confirm foreign keys, indexes, triggers and audit append-only rules remain intact.
- [ ] Record before/after schema and row counts; investigate any unexpected delta.
- [ ] Do not run `tests/` against production, even accidentally; the guard refuses production/staging names.

## 4. Credentials and account safety

- [ ] Rotate any credentials exposed in history or documentation, not only the one found in tracked files.
- [ ] Do not disclose, copy or request administrator passwords in chat or reports.
- [ ] Preserve administrator `barok`; do not reset, disable or modify it without explicit owner approval.
- [ ] Create operator-owned administrators through `scripts/create_admin.php` using an environment secret or hidden prompt; never accept `--password`.
- [ ] Revoke unused accounts and sessions according to owner policy; do not disable user 7 without the explicit approval required by the incident instruction.
- [ ] Verify remember-me tokens, reset tokens and session versions are revoked/invalidated as intended after rollout.

## 5. Security acceptance in production-like environment

- [ ] Re-run the six-role matrix on staging after migration: administrator, receptionist, mechanic, inventory manager, accountant, customer.
- [ ] Verify dashboards, navigation, direct URLs, AJAX/API, ownership and permission denials.
- [ ] Verify payment success-view design unchanged: own customer OK, other customer blocked, admin OK, other staff use payments desk.
- [ ] Verify CSRF rejects missing/forged tokens (419) and state-changing GET is refused.
- [ ] Verify CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy and cache controls.
- [ ] Verify SQL injection/XSS and upload/media access tests remain green.
- [ ] Verify audit chain after smoke events and trigger protection against direct UPDATE/DELETE.
- [ ] Verify cross-device session invalidation for self change, staff reset and recovery reset.
- [ ] Verify no raw token, password, secret or sensitive PII appears in logs/audit payloads.

## 6. External configuration and operations

- [ ] DNS A/AAAA/CNAME and certificate coverage verified.
- [ ] HTTP→HTTPS redirect and HSTS rollout plan approved.
- [ ] SMTP credentials/sender domain configured and reset mail tested.
- [ ] SMS provider configured and delivery/status tested.
- [ ] Remote public images available or replaced; CSP image allowlist reviewed.
- [ ] Backup schedule, retention, encryption, offsite copy and restore test evidenced.
- [ ] Log aggregation/alerts for failed logins, authorization denials, mail failures, payment failures, disk space and DB errors.
- [ ] Cron jobs/queue workers (if any) use least privilege and do not expose secrets in process arguments.
- [ ] Disk space and PHP upload/memory limits reviewed against expected workload.

## 7. Rollback plan

- [ ] Previous release artifact and checksum available.
- [ ] Database backup and restore runbook rehearsed.
- [ ] Define rollback point before/after each migration; do not destructively roll back audit rows.
- [ ] Confirm code rollback is compatible with the additive `session_version` column.
- [ ] Confirm rotated credentials remain valid for the previous release; do not restore the compromised credential.
- [ ] Assign decision owner and maximum rollback decision time.
- [ ] Prepare user communications for maintenance/rollback.

## 8. Known non-blocking test-harness items to track

- [ ] REM-APP-04 stale expectation (`scripts/legacy_setup.php` absent by design) reviewed by maintainer.
- [ ] Priority 10 CSS literal assertion reviewed by maintainer.
- [ ] Any acceptance of these items is documented without rewriting the security history.

## 9. Production sign-off

| Gate | Owner | Evidence / change ticket | Approved |
|---|---|---|---|
| Data owner: incident disposition |  |  | [ ] |
| Security owner |  |  | [ ] |
| DBA / migration owner |  |  | [ ] |
| Hosting / DNS / TLS owner |  |  | [ ] |
| Backup / restore owner |  |  | [ ] |
| Product owner |  |  | [ ] |
| User final deployment approval |  |  | [ ] |

**Final rule:** do not release to production until every hard blocker is closed and every required sign-off is attached. Local test success alone is not production approval.