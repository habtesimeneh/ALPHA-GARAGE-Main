# ALPHA GARAGE — Security Remediation Report (Phase 1)

**Date:** 2026-11-28  
**Status:** Assessment complete. **No remediation has been applied.**  
**Basis:** Read-only review documented in `docs/production_hardening_assessment.md`; planning procedures in `docs/production_deployment_checklist.md` and `docs/backup_restore_procedure.md`.

---

## 1. Decision

| Decision | Result |
|---|---|
| Deploy to production now? | **NO-GO** |
| Continue staging validation? | **GO** — staging verdict remains READY FOR STAGING |
| Implement the approved hardening changes? | **GO**, only after explicit authorization and a change ticket |
| Begin Supabase integration? | **NO** — out of scope for this phase |
| Modify production config/database/accounts/DNS now? | **NO** |

The blockers are operational and deployment-contract issues, not a currently exploited application compromise. The existing CSRF, CSP, authorization, preparedness, upload validation and audit-chain controls must not be weakened while fixing them.

---

## 2. Prioritized remediation register

Severity: **High** = production blocker; **Medium** = required planned fix; **Low** = hardening/documentation.

| ID | Finding | Severity | Area | Status | Effort |
|---|---|---|---|---|---|
| SEC-01 | No HTTPS enforcement or HSTS; no current 443 listener | High | Host/TLS | Open | S–M |
| SEC-02 | `.env` is not loaded; runbook uses unread variable names | High | Config/secrets | Open | S |
| DB-01 | `sms_logs` missing from least-privilege grants | High | Database | Open | S |
| DB-02 | SMS status writes `delivered`, enum allows only sent/queued/failed | Medium | Database | Open | S |
| DB-03 | Grants use `@localhost` while DSN uses 127.0.0.1; migrator/backup over-privileged | Medium | Database | Open | S–M |
| OPS-01 | Restore runbook drops production in place; invalid `Database::getInstance()` check | High | Backup/DR | Open | S |
| OPS-02 | RPO claim <1h vs daily 02:00 job; no off-site automation/key custody | Medium | Backup/DR | Open | M |
| UPL-01 | No antivirus/content inspection for uploads | Medium | Uploads | Open | M |
| UPL-02 | Payment proofs inline with relaxed CSP | Low | Uploads | Open | S |
| UPL-03 | Media stream has no auth/publication check | Medium | Uploads | Open | S |
| LOG-01 | PII/reset links in plaintext spools; broad perms; no retention | Medium | Logging | Open | S–M |
| LOG-02 | No log rotation/alerting; rate limiter fails open | Low | Monitoring | Open | M |
| ACC-01 | Demo SQL packaged; setup.php comment drift | Low | Accounts | Open | S |
| ACC-02 | Admin password accepted via argv | Low | Accounts | Open | S |
| INFO-01 | HTTPS guide describes absent local TLS state | Low | Documentation | Open | S |

---

## 3. Remediation detail and acceptance criteria

### P0 — Must close before production

#### SEC-01 — HTTPS and HSTS

**Change**

- Add a 443 vhost with a valid certificate chain on the target host.
- Redirect port 80 to HTTPS at the vhost/LB, before PHP.
- After verifying every production hostname, add `Strict-Transport-Security: max-age=300` at the HTTPS vhost; progress to `86400`, then `31536000`.
- Do not add `includeSubDomains`/`preload` until every subdomain is HTTPS and the owner accepts the commitment.
- Verify PHP’s HTTPS detection behind the proxy; never trust a client-supplied forwarded header.

**Acceptance criteria**

- `curl -sI http://host/` returns `301/308` to HTTPS.
- `curl -sI https://host/` returns `200` and the approved HSTS header.
- Certificate chain validates with `openssl s_client`; no mixed content in the browser.
- Session cookie is `Secure`, `HttpOnly`, `SameSite=Lax`.
- HSTS is not enabled on localhost/staging without verified TLS.

**Rollback:** remove the HSTS header first (reduced max-age), then the redirect; keep the TLS vhost. Never roll back to plain HTTP for production traffic.

---

#### SEC-02 — Environment injection contract

**Change**

- Use PHP-FPM `env[GMS_DB_*]`, `env[GMS_APP_URL]`, `env[GMS_DEBUG]=false`, `env[SMTP_*]`, **or** a server-side `app/config/local.php` with database/mail arrays.
- Do not create or symlink `.env` for the current code; it is not loaded.
- Correct the runbook’s `APP_ENV`/`APP_DEBUG`/`APP_KEY`/`DB_*` names to the keys the application actually reads.
- Set `local.php` to `0600`/`0640` with the correct owner; never commit it.
- Keep `GMS_DEBUG` absent or false; verify generic error responses.

**Acceptance criteria**

- Staging boots from the approved injection path; `curl -I /login.php` returns `200`.
- No database exception in logs; no stack trace or secret in the browser.
- SMTP is configured; no new `storage/mail_spool` file on password-reset delivery.
- `git ls-files`/history show no `.env` or `local.php`.
- Documented variable names match source (`GMS_DB_*`, `SMTP_*`, `GMS_APP_URL`, `GMS_DEBUG`).

**Rollback:** restore the previous approved env/local file from the secret store; restart FPM; verify login. Do not commit either file.

---

#### DB-01 — Add `sms_logs` grant

**Change**

```sql
GRANT SELECT, INSERT, UPDATE ON garage_management_system.sms_logs
  TO 'garage_app'@'127.0.0.1';
```

Use the actual host from `CURRENT_USER()`; add a socket account only if the application uses one. Do not grant `DELETE` unless a reviewed retention job needs it.

**Acceptance criteria**

- `SHOW GRANTS FOR 'garage_app'@'127.0.0.1'` includes `sms_logs`.
- Staging SMS test writes a row; SMS log page loads for an authorized administrator.
- Runtime still lacks DDL/GRANT privileges.

**Rollback:** revoke the new grant; the application returns to the previous (broken SMS audit) state. No data is altered by the grant change.

---

#### OPS-01 — Replace destructive restore instructions

**Change**

- Use `docs/backup_restore_procedure.md`: verify SHA-256, decrypt to an isolated directory, restore to `garage_restore_test_*`, verify table/row counts, triggers and audit chain, then clean up.
- Replace `Database::getInstance()` with `Database::pdo()`/`Database::value()` and `AuditLogger::verifyChain()`.
- Production cutover requires a separate approval; restore to a new database and keep the old one until observation completes.

**Acceptance criteria**

- Scratch restore passes end-to-end on a disposable MySQL instance.
- Audit chain returns `ok=true`.
- No command in the test procedure targets `garage_management_system`.
- Rollback/cutover plan is recorded and approved before any production action.

**Rollback:** abort the test and destroy only the scratch database; the production database is untouched.

---

#### OPS-02 — Backup objective, off-site copy and key custody

**Change**

- Correct the documented RPO to match the actual schedule, or schedule dumps/binlog archiving frequently enough to meet `< 1 hour`.
- Replicate encrypted backups and sidecars off-site with immutable retention where available.
- Put the passphrase/GPG private key in an approved secret store/offline escrow with two custodians and a documented recovery drill.
- Use the dedicated backup account from DB-03; ensure restore credentials are separate.
- Include `.hmac` sidecars in retention cleanup and test restores on a schedule.

**Acceptance criteria**

- Latest off-site artifact exists and its SHA-256 matches the local sidecar.
- A clean-host scratch restore succeeds using escrowed material; RTO is recorded.
- Backup success and age are monitored; failed or stale backups alert.
- Documented RPO matches the scheduler.

**Rollback:** keep the previous encryption method/key available until at least one successful restore with the new method; never dispose of the old key before the retention window ends.

---

### P1 — Required planned fixes before or immediately after launch

#### DB-02 — SMS status enum

**Change:** align `SmsService` with the schema (`sent`/`queued`/`failed`) or add `delivered` via a reviewed migration. Do not swallow strict-mode failures.

**Acceptance:** latest staging row has an allowed status; no strict-mode error; SMS page reflects delivery state.

---

#### DB-03 — Host matching and account scope

**Change:** match grants to the actual DSN host; narrow `garage_migrator` to migrations; create a dump-only backup account and a separate restore account; keep credentials in `0600` files outside the web root.

**Acceptance:** `CURRENT_USER()` matches a granted host; backup succeeds without DDL; forbidden DDL is denied; runtime/backup credentials are distinct.

---

#### UPL-01 — Antivirus/content inspection

**Change:** deploy ClamAV or an approved scanning service for payment proofs and media; quarantine/reject infected files; keep MIME/size/random-name validation. If scanning is unavailable, restrict proof access and document residual risk.

**Acceptance:** EICAR test is rejected/quarantined on staging; valid JPEG/PNG/WebP/PDF workflows still pass; scanner health/signature age is monitored.

---

#### UPL-03 — Media access policy

**Change:** resolve the requested file to a `videos` row and enforce `is_published` for public access; require login/permission/ownership for unpublished/private media. Keep range requests and MIME whitelist.

**Acceptance:** published-public behavior matches the product decision; unpublished media returns `403/404` to unauthorized users; authorized playback and seeking work.

---

#### LOG-01 — PII spools and log redaction

**Change:** configure production SMTP so the mail spool is unused; set spool dirs `0700`/files `0600`; mask emails/phones in application logs; never log reset links/message bodies; define short retention; rotate logs.

**Acceptance:** staging password-reset uses SMTP with no spool; SMS spool is `0600` in a `0700` dir; raw PII search returns zero outside the DB; audit redaction still works.

---

#### UPL-02 — Payment proof delivery headers

**Change:** use `Content-Disposition: attachment` for PDFs; add `frame-ancestors 'none'` to the endpoint CSP; remove `style-src 'unsafe-inline'` if the viewer permits; keep authorization, MIME re-detection, `nosniff`, private cache.

**Acceptance:** authorized PDF downloads (or renders under the approved policy); unauthorized access denied; headers verified with `curl -I`; existing payment workflow intact.

---

### P2 — Hardening and documentation debt

#### LOG-02 — Monitoring and rate limiting

**Change:** log rotation/retention for app, PHP, SMS, mail and backup logs; alerts for 5xx, login failures/lockouts, CSRF/authorization denials, rate-limit storage failures, backup age, disk, pool health and audit-chain failure; schedule `verifyChain()`. Decide fail-closed vs monitored fail-open for auth rate limiting.

**Acceptance:** forced staging failures alert; log rotation works; audit-chain check is scheduled and green; the accepted fail-open risk (if any) is documented.

---

#### ACC-01 — Demo SQL and setup documentation

**Change:** exclude `database-demo.sql` from the production package; update the `database.sql` comment from absent `public/setup.php` to `scripts/create_admin.php`; keep the release package blacklist for `DemoSeeder.php`.

**Acceptance:** package contains no demo SQL; staging import creates zero users until `create_admin.php`; no demo/QA users in production; no automatic deletion of existing accounts.

---

#### ACC-02 — Admin password handling

**Change:** remove/prefer not to use `--password` argv; prompt interactively or read from a protected fd/stdin; keep NIST-style validation and bcrypt; preserve `recover_admin.php`’s “refuse if an administrator exists” guard.

**Acceptance:** password absent from shell history/process args; admin login and audit record verified; recovery guard tested only on staging.

---

#### INFO-01 — HTTPS documentation state

**Change:** mark the local HTTPS guide as a template; add a pre-use verification step for vhost/certificate/listener/redirect; update the current environment description after rebuild.

**Acceptance:** an operator following the guide verifies actual TLS state before relying on it; no HSTS on localhost.

---

## 4. Implementation sequence

1. **Preparation:** approve the change ticket, freeze scope, confirm backups and restore-test capability.
2. **Staging first:** apply SEC-02, DB-01/02/03, OPS-01, LOG-01, UPL-02/03 in the staging environment.
3. **Verify staging:** full suite + browser matrix + restore drill + header/grant/PII checks.
4. **Host TLS:** configure SEC-01 on staging with a test certificate; verify redirect and staged HSTS; do not enable HSTS on the unverified public domain.
5. **Production change window:** apply the approved configuration/grants/release; perform smoke tests; monitor.
6. **Post-launch:** OPS-02/LOG-02/UPL-01 if not already in place; schedule restore and audit-chain drills.

Do not combine the production cutover with a database drop, a mass account cleanup, or an HSTS preload change.

---

## 5. Verification gates

| Gate | Evidence required |
|---|---|
| G1 — HTTPS | `curl`/`openssl` transcript for HTTP redirect, HTTPS 200, HSTS and certificate chain |
| G2 — Secrets | staging boot from approved injection; `git` secret-file absence; no spool on SMTP reset |
| G3 — DB privilege | `CURRENT_USER()`/`SHOW GRANTS`; SMS row + page; forbidden DDL denied |
| G4 — Restore | scratch restore report: checksums, table/row counts, trigger, `AuditLogger::verifyChain()` `ok=true` |
| G5 — Uploads | EICAR rejection (if scanning), valid file workflows, proof headers, media access matrix |
| G6 — Logging | raw PII search zero, permissions, rotation, alert test |
| G7 — Regression | 141/141 tests, browser matrix, zero CSP/console/overflow |
| G8 — Approval | signed change ticket with rollback target and maintenance window |

A gate without evidence is not passed. Do not substitute “the code looks right” for a staging test.

---

## 6. Residual risk accepted only with sign-off

- Administrator MFA is not implemented in this phase; recommend it as the next security milestone.
- Full dependency/supply-chain, OS and network hardening are outside this repository audit.
- TLS/load-balancer configuration must be verified on the actual host; source inspection cannot prove it.
- The rate limiter’s fail-open behavior is documented in `docs/phase-1.5/PHASE_1_5_REMAINING_RISKS.md`; if it remains, monitor it and record the accepted availability trade-off.
- No production restore was performed, and no production data was created, changed or deleted in this phase.

---

## 7. Final recommendation

**NO-GO for production deployment** until SEC-01, SEC-02, DB-01, OPS-01 and the P0 acceptance criteria are closed and evidenced in staging.

**GO for implementing the approved hardening changes** after explicit authorization. The implementation must preserve the verified CSP, CSRF, RBAC, audit logging, upload validation and backup-encryption controls; no security control may be weakened to make a deployment step easier.

**Stop point:** this report is the end of the read-only Phase 1 assessment. No file outside these four documents was modified, no database statement was executed, and no deployment or DNS/hosting change was made.