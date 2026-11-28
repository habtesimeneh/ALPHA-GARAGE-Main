# ALPHA GARAGE — Phase 2 Staging Acceptance Checklist

- Date: 2026-11-28
- Branch: `phase2-security-remediation`
- Purpose: gate the move from local validation to a real staging host, then to production.
- Rule: do not deploy to production until every P0 item is signed off and the go/no-go review is complete.

## 1. Code and test gates (local evidence complete)

| # | Gate | Pass criterion | Evidence | Status |
|---|------|----------------|----------|--------|
| C-1 | Full baseline | 141/141, exit 0 | `phase2_test_results.md` §2 | PASS |
| C-2 | PHP syntax | 0 failures across 172 files | §1 | PASS |
| C-3 | Video/media suite | 65/65 | §2 | PASS |
| C-4 | Security remediation suite | 16/17, only known REM-APP-04 | §6.3 | PASS (accepted) |
| C-5 | Payments | 100/100 (staging DB), idempotency 14/14 and 12/12 | §2 | PASS |
| C-6 | Bilingual | 170/170 | §2 | PASS |
| C-7 | RBAC/dashboards | 23/23 role dashboards; baseline RBAC green | §2 | PASS |
| C-8 | Customer identity 1.10E | 17/17 after fixture isolation | §6.2 | PASS |
| C-9 | Customer identity 1.10C | Expected pass; currently 7/15 due to R-01 | §6.1 | **FAIL — R-01** |

## 2. Security configuration gates (P0 before production)

| # | Gate | Pass criterion | Status |
|---|------|----------------|--------|
| S-1 | Walk-in auto-link defect | R-01 fixed and 1.10C CID-01–07 green | OPEN |
| S-2 | HTTPS certificate | Valid cert, HTTP redirects to HTTPS, external-client verification | OPEN |
| S-3 | HSTS | Only after S-2; start `max-age=300`, raise gradually; no `includeSubDomains` until verified | OPEN (currently OFF by design) |
| S-4 | CSP | Unchanged strict policy; zero console violations on every role dashboard and public page | Partially verified (headers); runtime sweep OPEN (R-06) |
| S-5 | CSRF/auth/audit | No bypass introduced; baseline green | PASS |
| S-6 | Upload headers | JPG inline + sandbox CSP, PDF attachment, draft media requires auth | PASS |
| S-7 | Release package | `database-demo.sql` absent; no test artifacts; built on Linux | Assertions PASS; archive build OPEN (R-07) |

## 3. Database gates (staging host)

| # | Gate | Command / check | Status |
|---|------|-----------------|--------|
| D-1 | Accounts created | `garage_app`, `garage_migrator`, `garage_backup`, all `@'127.0.0.1'`, unique secrets, no `GRANT OPTION` | OPEN |
| D-2 | Runtime grants | `SHOW GRANTS FOR 'garage_app'@'127.0.0.1';` shows per-table grants incl. `sms_logs` SELECT/INSERT/UPDATE | OPEN |
| D-3 | Migrator scope | Schema-scoped DDL only; CLI-only usage; not present in web runtime config | OPEN |
| D-4 | Backup account | SELECT, LOCK TABLES, SHOW VIEW, TRIGGER, EVENT only | OPEN |
| D-5 | SMS migration | `20261128_sms_delivered_status.sql` applied and recorded | PASS on test DB; OPEN on staging |
| D-6 | Host matching | App connects to `127.0.0.1` TCP and matches account host, or intentionally uses `@'localhost'` socket accounts consistently | Documented; verify on staging |
| D-7 | Payment immutability | `trg_payments_immutable` exists; audit chain `verifyChain()` returns ok | PASS locally; re-verify on staging |

## 4. Linux staging gates (cannot be validated on Windows)

| # | Gate | Check | Status |
|---|------|-------|--------|
| L-1 | Log/spool modes | `stat -c '%a %U:%G' storage/logs storage/mail_spool storage/sms_spool storage/logs/php-error.log` → `700`/`600`, web-user owned | OPEN |
| L-2 | Config exposure | `shared/local.php` is `640 root:www-data`; not reachable over HTTP | OPEN |
| L-3 | FPM env injection | `env[SMTP_*]`, `env[GMS_*]` visible to PHP-FPM (`clear_env` accounted for) | OPEN |
| L-4 | Admin creation | `sudo -u www-data env GMS_ADMIN_PASSWORD='...' php scripts/create_admin.php ...`; `--password` rejected | OPEN (code verified) |
| L-5 | Scratch restore drill | Run the documented restore against `garage_restore_*`, verify row counts and audit chain, drop scratch DB | Procedure exercised locally (PASS); repeat on staging |
| L-6 | Backup schedule | Daily 02:00 job runs as `garage_backup`; encrypted output; checksum verified | OPEN |

## 5. Operational gates

| # | Gate | Pass criterion | Status |
|---|------|----------------|--------|
| O-1 | Off-site backup | Provider approved by business; restore tested from off-site copy | OPEN (R-05) |
| O-2 | RPO decision | Business accepts 24h RPO or a tighter schedule is implemented | OPEN |
| O-3 | Monitoring | PHP error log, failed logins, SMS failures, backup job monitored | OPEN |
| O-4 | Rollback | Previous release archive and DB snapshot available; rollback rehearsed | OPEN |

## 6. Explicit non-actions (must remain true)

- HSTS must not be enabled before an externally verified certificate.
- No DNS, hosting, or production database change without written approval.
- No commit/push/deploy performed in this phase; changes are uncommitted on `phase2-security-remediation`.
- No credentials, local config, test artifacts, `storage_test/`, `run_all.ps1`, `run_tunnel.ps1`, or QA tooling committed.
- Do not weaken CSP, CSRF, RBAC, audit logging, or rate limiting to make a check pass.

## 7. Go / No-Go

No-Go while any of the following is true:

- R-01 (auto-link defect) is unresolved.
- S-2/S-3 (HTTPS/HSTS) are incomplete.
- D-1/D-2/D-5 (accounts, grants, SMS migration) are not applied on staging.
- L-1/L-2 (file modes, config exposure) fail on Linux staging.
- Baseline or any P0 suite regresses.

Go for staging deployment when C-1 through C-8, S-4 through S-6, and D-1 through D-7 pass on the staging host, with R-01 tracked as a blocking production item.

## 8. Sign-off

| Role | Name | Decision | Date |
|------|------|----------|------|
| Security review | | | |
| Database owner | | | |
| Operations | | | |
| Business owner | | | |

Approval is required before any production change. Stop after staging remediation and verification.