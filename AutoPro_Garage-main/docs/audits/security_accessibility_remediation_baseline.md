# ALPHA GARAGE — Security, Accessibility & CSP Remediation Baseline

- **Date:** 2026-11-28
- **Scope:** Controlled remediation of four verified audit findings (CSP, appointment RBAC, notification IDOR, WCAG contrast) plus form-error accessibility.
- **Mode:** Discovery only in this document. No application source files were modified to produce this baseline.

## 1. Repository and environment

| Item | Value |
|---|---|
| Git repository root | `C:/MAMP/htdocs/ALPHA-GARAGE` |
| Application directory | `AutoPro_Garage-main/` |
| Current branch | `priority-17-production-packaging-and-staging-readiness` |
| HEAD commit | `fd5db3fd1671cee4c7eccb72f4c77a107e4ecc7a` — 2026-11-25 15:30:27 +0300 — "updated" |
| Checkpoint branch | `checkpoint/pre-remediation-20261128` (same tip `fd5db3f`) |
| Working tree | Clean except untracked `run_all.ps1`, `run_tunnel.ps1` (pre-existing, not touched) and `AutoPro_Garage-main/storage_test/` (disposable test storage created during baseline; will be removed before any commit) |
| PHP CLI | 8.3.1 (`/c/MAMP/bin/php/php8.3.1/php.exe`, config `/c/MAMP/conf/php8.3.1/php.ini`) |
| Web stack | MAMP (Apache/MySQL) on Windows 10.0.26200; application also served for tests at `http://127.0.0.1:8080/` |
| Database (production) | `garage_management_system` — read-only verified, untouched |
| Database (tests) | `garage_management_system_test` — disposable, provisioned from `database.sql` + `DemoSeeder` |

No production credentials, configuration, accounts, business records or payment records were changed. The production database was only read for the sanity check below.

### Production database read-only snapshot (after baseline tests)

```json
{
  "db": "garage_management_system",
  "tables": 36,
  "users": 8,
  "job_cards": 1,
  "audit_logs": 143,
  "audit_chain_ok": true,
  "audit_checked": 143
}
```

## 2. Static baseline

| Metric | Result |
|---|---|
| PHP files (excluding disposable `storage_test/`) | 214 |
| `php -l` syntax check | **0 failures / 214 files** |
| Executable inline `<script>` blocks | 3 |
| Non-executable JSON data islands (`<script type="application/json">`) | 2 |
| Inline event handlers (`onclick`/`onsubmit`/…) | 3 |
| Inline `style="…"` occurrences | **388 across 25 PHP files** |
| CSP header | Present, strict (see §5) |

### 2.1 Inline style inventory (`style="`)

| File | Count |
|---|---|
| `public/payments/pay.php` | 55 |
| `public/payments/verification.php` | 49 |
| `public/payments/methods.php` | 44 |
| `public/job-cards/view.php` | 36 |
| `public/payments/reports.php` | 29 |
| `public/notifications/sms-logs.php` | 28 |
| `public/videos/index.php` | 28 |
| `app/views/dashboards/customer.php` | 23 |
| `app/views/dashboards/admin.php` | 22 |
| `public/videos/form.php` | 21 |
| `public/verify-customer.php` | 10 |
| `app/views/dashboards/inventory.php` | 9 |
| `public/appointments/index.php` | 4 |
| `public/users/settings.php` | 4 |
| `public/job-cards/claim-ticket.php` | 4 |
| `public/videos.php` | 3 |
| `public/invoices/view.php` | 3 |
| `public/payments/index.php` | 3 |
| `public/payments/record.php` | 3 |
| `app/views/layout.php` | 2 |
| `app/views/dashboards/accountant.php` | 2 |
| `public/book.php` | 2 |
| `app/services/MailService.php` | 2 (HTML e-mail template — not subject to browser CSP; no change planned) |
| `app/views/dashboards/receptionist.php` | 1 |
| `app/views/dashboards/mechanic.php` | 1 |

### 2.2 Executable inline scripts

| File | Line | Purpose |
|---|---|---|
| `public/payments/pay.php` | 347 | Payment method detail switching, proof preview, drag-and-drop upload, pay-full/pay-half |
| `public/payments/methods.php` | 423 | Bank/mobile field switching and masked identifier toggle |
| `public/payments/verification.php` | 559 | Custom rejection-reason toggle |

`public/job-cards/form.php:134` and `public/inventory/issue.php:179` use `<script type="application/json">` data islands only; they are not executed and do not violate `script-src`.

### 2.3 Inline event handlers

| File | Line | Handler | Behavior |
|---|---|---|---|
| `public/book.php` | 334 | `onsubmit` | Confirm appointment cancellation |
| `app/views/dashboards/customer.php` | 432 | `onsubmit` | Confirm appointment cancellation |
| `public/job-cards/claim-ticket.php` | 284 | `onclick` | `window.print()` |

### 2.4 Claim-ticket standalone styling

`public/job-cards/claim-ticket.php` contains a page-local `<style>` block starting at line 27 (own palette, print rules). It must move to a dedicated stylesheet under `public/assets/css/` while preserving the print layout.

## 3. Baseline automated test results

Existing suite: `tests/run_tests.php` (destructive integration checks).

Execution requirements discovered during baseline:

- `GMS_ALLOW_DESTRUCTIVE_TESTS=1`
- database name ending in `_test`
- loopback DB host
- isolated `GMS_STORAGE_PATH` (otherwise the runner aborts: *"Test mode is enabled but storage points to production storage"* — `app/helpers/functions.php:235-239`)
- `BASE`, `ADMIN_PASS`, `DEMO_PASS`

Command pattern used (credentials passed inside a disposable wrapper, never logged):

```
GMS_DB_NAME=garage_management_system_test
GMS_ALLOW_DESTRUCTIVE_TESTS=1
GMS_STORAGE_PATH=.../AutoPro_Garage-main/storage_test
BASE=http://127.0.0.1:8080/
php -c /c/MAMP/conf/php8.3.1/php.ini tests/run_tests.php
```

**Result: 117 passed, 1 failed** (exit code 1).

| Section | Result |
|---|---|
| 1. Authentication | all pass |
| 2. Login rate limiting | all pass |
| 3. CSRF protection | all pass |
| 4. Role-based access control | all pass |
| 5. IDOR (object level) | all pass |
| 6. SQL injection & XSS | all pass |
| 7. Inventory / job / invoice / payment workflow | all pass |
| 8. Audit log append-only + tamper evidence | all pass |
| 9. Setup lock & page loads | all pass |
| 10. Enterprise security & modules | all pass |
| 11. Password recovery | 7 pass, **1 fail**: "Login with NEW password succeeds" |

### Pre-existing failure (unrelated to the four findings)

- `tests/run_tests.php:403` expects the post-reset login redirect to contain `index.php`.
- `public/login.php:26` and `public/login.php:52` always redirect to `dashboard.php` (customers are then routed by the dashboard layer).
- Root cause: stale test expectation. This is recorded as a pre-existing test defect, not an application regression.

### Pre-existing warnings (non-fatal)

- `tests/run_tests.php:274` — `$argon2` interpolated inside a double-quoted SQL string; test still passes.
- `app/services/MailService.php:89` — `mail()` cannot reach `localhost:25` in this environment during password-recovery tests; recovery logic itself passes.

## 4. Existing CSP and security controls (must be preserved)

`app/bootstrap.php:44`:

```
default-src 'self';
img-src 'self' data: https://images.unsplash.com https://img.youtube.com https://i.ytimg.com;
media-src 'self' data: blob:;
frame-src 'self' https://www.youtube.com https://www.youtube-nocookie.com;
style-src 'self';
script-src 'self';
form-action 'self';
frame-ancestors 'none';
base-uri 'self'
```

Also active and not to be weakened:

- `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, `Permissions-Policy` lockdown.
- Global POST CSRF verification (`app/bootstrap.php:85-87`), 2-hour token TTL, `hash_equals`.
- Hardened session (`GMSSESSID`, strict mode, HttpOnly, SameSite=Lax, regeneration on login).
- Login rate limiting, login auditing.
- RBAC helpers `can()`, `can_any()`, `require_permission()`, `deny()` (403 + `authorization_denied` audit).
- Hash-chained `audit_logs` with append-only triggers.
- Parameterized SQL via `Database` helpers; output escaping via `e()`.

## 5. Findings to remediate (confirmed in source)

1. **P0 — CSP blocks own inline scripts/styles.** The strict policy is correct, but 3 executable inline scripts, 3 inline handlers and 388 inline style attributes violate it. Payment review/method screens and the claim ticket are affected.
2. **P1 — Appointment manager approval RBAC.** `public/appointments/action.php` requires only `appointments.manage`; the dedicated `appointments.manager_approve` permission exists (added by the workflow migration, currently assigned to administrator) but is not enforced server-side.
3. **P1 — Notification IDOR.** `NotificationService::markRead(int $id)` runs `UPDATE notifications SET is_read = 1 WHERE id = ?` with no ownership predicate. `markAllRead()` is scoped correctly.
4. **P2 — WCAG contrast.** `public/assets/css/variables.css` uses `--text-muted: #8FA69B` (~2.4:1 on white) and `--ok/--warn/--danger` foreground tokens that fail AA against their tinted backgrounds; `.btn-success` and `.btn-warning` are white-on-`#16A34A`/`#D97706` (~3.3:1). Dark-theme badge overrides repeat the issue.
5. **P2 — Form error accessibility.** `app/views/layout.php` `form_input()` renders `.field-error` without `aria-invalid`/`aria-describedby`; `public/assets/js/validation.js` toggles `.has-error` but sets no ARIA attributes. Modal in `app/views/layout.php` / `public/assets/js/app.js` lacks a focus trap and focus restoration.

## 6. Files expected to change

### CSP (Phase 1)

- `public/payments/pay.php`, `public/payments/methods.php`, `public/payments/verification.php`
- New: `public/assets/js/payments.js` (or per-page external scripts)
- New: `public/assets/css/payments.css`
- `public/job-cards/claim-ticket.php` + new `public/assets/css/claim-ticket.css`
- `public/book.php`, `app/views/dashboards/customer.php`
- All 24 remaining PHP view files listed in §2.1 (excluding the MailService e-mail template)
- Existing stylesheets under `public/assets/css/` for the new utility/status classes (`components.css`, `forms.css`, `layout.css`, `dashboard.css`, `tables.css` as needed)

### RBAC (Phase 2)

- `public/appointments/action.php`
- Targeted tests (new suite or extension of existing tests)

### IDOR (Phase 3)

- `app/services/NotificationService.php`
- `public/notifications/mark_read.php` (only if the service contract changes)
- Targeted tests

### Contrast (Phase 4)

- `public/assets/css/variables.css`
- `public/assets/css/components.css`
- `public/assets/css/theme.css`
- `public/assets/css/forms.css` / `tables.css` if placeholder/caption tokens require it

### Form accessibility (Phase 5)

- `app/views/layout.php` (`form_input()` and modal markup)
- `public/assets/js/validation.js`
- `public/assets/js/app.js` (modal focus trap/restore)
- `public/assets/css/forms.css` (focus-visible styling)

### Documentation / tests (Phases 6–7)

- `tests/` targeted suites
- `docs/audits/security_accessibility_remediation_report.md`

## 7. Known risks and constraints

- **Destructive test suite:** only ever run against `garage_management_system_test` with isolated storage. Production DB is read-only for this engagement.
- **Pre-existing test defect:** the password-recovery redirect assertion will remain red until the stale expectation is corrected; this will be fixed in Phase 6 with an explicit note (not by changing app behavior).
- **Browser availability:** browser-level CSP verification requires a working local server and browser automation. If unavailable, this will be stated explicitly rather than claimed.
- **Dynamic inline styles:** progress bars/workflow widths must be migrated to classes or external JS reading validated `data-*` values; CSSOM writes from external scripts are CSP-safe.
- **Dark theme:** contrast fixes must be mirrored in `html[data-theme="dark"]` overrides.
- **No deployment:** InfinityFree/remote hosting will not be touched.

## 8. Baseline sign-off

- Checkpoint created: `checkpoint/pre-remediation-20261128` at `fd5db3f`.
- No application files modified during Phase 0.
- Test database provisioned and isolated; production database verified untouched.
- Baseline suite: 117 passed / 1 pre-existing failure.
- Lint: 0 failures across 214 PHP files.

Proceeding to Phase 1 (CSP) with small, reversible changes.
