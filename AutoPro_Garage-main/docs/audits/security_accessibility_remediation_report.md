# ALPHA GARAGE — Production Security, CSP, RBAC & Accessibility Remediation Report

- **Date:** 2026-11-28
- **Repository:** `C:/MAMP/htdocs/ALPHA-GARAGE` (application in `AutoPro_Garage-main/`)
- **Branch:** `priority-17-production-packaging-and-staging-readiness`
- **Base commit:** `fd5db3fd1671cee4c7eccb72f4c77a107e4ecc7a` ("updated", 2026-11-25)
- **Checkpoint:** `checkpoint/pre-remediation-20261128` (same tip as base)
- **Companion baseline:** `docs/audits/security_accessibility_remediation_baseline.md`
- **Verdict:** **READY FOR STAGING** — see §I

---

## A. Scope and outcome

Five confirmed findings were remediated in place, without framework changes, route/schema changes, feature removal, or reduced security controls:

| # | Finding | Severity | Status |
|---|---|---|---|
| F1 | Strict CSP blocked the application's own inline scripts, handlers and 388 inline style attributes | P0 | **Fixed** — zero executable inline script/handler/style remains; CSP unchanged in strictness and now also sets `object-src 'none'` |
| F2 | `appointments.manager_approve` was not enforced server-side | P1 | **Fixed** — permission enforced in `appointments/action.php`; negative and positive HTTP tests added |
| F3 | `NotificationService::markRead()` allowed cross-user read-state changes (IDOR) | P1 | **Fixed** — ownership predicate at the service layer; no existence disclosure; audited |
| F4 | WCAG 2.2 AA contrast failures in shared tokens and component colors | P2 | **Fixed** — token overhaul plus component/theme corrections; verified numerically in both themes |
| F5 | Form errors lacked `aria-invalid`/`aria-describedby`; modals lacked focus management | P2 | **Fixed** — server-rendered stable error IDs, ARIA helpers, modal focus trap/restore, required-field instructions |

No production credentials, database passwords, environment configuration, accounts, business records or payment records were modified. No SQL destructive operations were run outside the disposable test database. No remote hosting was touched, and no commit/push was performed.

---

## B. Original findings and root causes

### B.1 F1 — CSP versus inline presentation
- **Root cause:** The global policy (`default-src 'self'; script-src 'self'; style-src 'self'`) was strict and correct, but views still embedded executable `<script>` blocks, inline `on*` handlers, and `style="…"` attributes. Browsers therefore blocked the application's own behavior/appearance. The temptation to weaken CSP was explicitly rejected.
- **Evidence (baseline):** 3 executable inline scripts (`payments/pay.php`, `payments/methods.php`, `payments/verification.php`), 3 inline handlers (`book.php`, customer dashboard, claim ticket), 388 inline `style=""` occurrences across 25 PHP files.

### B.2 F2 — Appointment approval authorization gap
- **Root cause:** `manager_approve` is a distinct workflow capability, but the action only required `appointments.manage` (held by receptionists). Authorization was therefore broader than the workflow design.
- **Security impact:** A receptionist could approve bookings, bypassing manager control, via a direct POST.

### B.3 F3 — Notification IDOR
- **Root cause:** `markRead()` executed `UPDATE notifications SET is_read = 1 WHERE id = ?` with no ownership predicate. Any authenticated user could alter read state of any notification id.
- **Secondary concern:** Error behavior must not reveal whether a foreign id exists.

### B.4 F4 — WCAG AA contrast failures
- **Root causes:**
  - `--text-muted: #8FA69B` ≈ 2.4:1 on white.
  - Status foreground tokens (`--ok`, `--warn`, `--danger`) failed on their tinted backgrounds; white text on `#16A34A` / `#D97706` was ≈3.3:1.
  - Gold `#D4AF37` used as text/outline color ≈1.9:1 on white.
  - Several payment/SMS/settings panels used dark-slate fallbacks (`var(--card-bg,#1E293B)`, `var(--text…,#fff)`) that rendered white-on-white in light mode and broke the dark theme where tokens were missing.
  - Undefined tokens (`--deep-green`, `--secondary-green`, `--primary-green`, `--gold-soft`) silently fell back to invalid values; `#fff` hardcoded surfaces broke dark mode.

### B.5 F5 — Form and modal accessibility
- **Root causes:** `form_input()`/`form_textarea()`/`form_select()` emitted `.field-error` with no programmatic association; `validation.js` toggled classes only; the confirmation modal had no dialog semantics, focus trap, Escape handling, or focus restoration; required markers were visual-only.

---

## C. Files changed and exact implementation

### C.1 Phase 1 — CSP remediation
- `app/bootstrap.php` — policy preserved; added `object-src 'none'` (no `<object>`/`<embed>` exists in the codebase).
- `public/payments/pay.php`, `payments/methods.php`, `payments/verification.php` — inline behavior moved to `public/assets/js/payments.js` and inline styling to `public/assets/css/payments.css`, driven by validated `data-*` attributes.
- `public/job-cards/claim-ticket.php` — page-local `<style>` and `onclick="window.print()"` removed; print layout preserved in new `public/assets/css/claim-ticket.css`; print action bound from external script.
- `public/book.php`, `app/views/dashboards/customer.php` — inline `onsubmit` confirmations replaced with external listeners using `data-confirm`.
- `public/videos.php`, `videos/index.php`, `videos/form.php` + new `public/assets/css/videos-admin.css` — inline styles externalized.
- `public/notifications/sms-logs.php` + new `public/assets/css/sms-logs.css`; `public/job-cards/view.php` + new `public/assets/css/job-cards.css` — inline styles externalized.
- Dashboards (`admin`, `customer`, `mechanic`, `receptionist`, `inventory`, `accountant`), `appointments/index.php`, `users/settings.php`, `invoices/view.php`, `verify-customer.php`, `payments/index.php`, `payments/record.php`, `payments/reports.php` — inline style attributes replaced by shared/new utility classes.
- **Result:** `grep` for executable inline `<script>`, `on*=` handlers, and `style="` in `public/` + `app/` returns zero occurrences. The only remaining `style="` matches are inside `app/services/MailService.php` HTML e-mail templates, which are not subject to browser CSP and were deliberately left unchanged.

### C.2 Phase 2 — `appointments.manager_approve`
- `public/appointments/action.php:21` — added `require_permission('appointments.manager_approve');` immediately inside the `manager_approve` case, before any service call.
- `database/database.sql` — fresh-install seeding now includes the workflow permissions `appointments.manager_approve`, `jobs.finance_clear`, `jobs.release_vehicle`, `jobs.manager_deliver`, `sms.view_logs`, assigned exactly as in the intended workflow (approval remains administrator-only; reception/accountant got only their released/clear permissions).
- Existing roles were not broadened in the running database by this change.

### C.3 Phase 3 — notification ownership
`app/services/NotificationService.php::markRead()`:
```php
$u = current_user();
if (!$u || $id <= 0) { return; }
$updated = Database::run(
    'UPDATE notifications SET is_read = 1
     WHERE id = ?
       AND (user_id = ? OR role_name = ? OR (user_id IS NULL AND role_name IS NULL))',
    [$id, (int) $u['id'], (string) ($u['role_name'] ?? '')]
);
if ($updated > 0) {
    AuditLogger::logSafe('notification_marked_read', 'notifications', $id, null, ['user_id' => (int) $u['id']]);
}
```
- User identity is derived from the session, never from request input.
- Single parameterized, atomic `UPDATE` (no read-then-write race).
- Foreign/absent ids produce a no-op; HTTP callers keep the generic redirect (no 403/404, no existence disclosure).
- `markAllRead()` scoping was preserved.
- Successful reads remain audited as `notification_marked_read`.

### C.4 Phase 4 — colour system
- `public/assets/css/variables.css` — new AA-passing text tokens (`--gold-text:#7A5C00`, `--ok-text:#15803D`, `--warn-text:#B45309`, `--danger-text:#B91C1C`, `--info-text:#0D281E`, `--blue-text:#1D4ED8`, `--purple-text:#86198F`, `--text-muted:#5F7267`), `--input-border:#64748B`, and a two-ring focus indicator built on `--gold-text`.
- `public/assets/css/theme.css` — dark equivalents (`--gold-text:#E8CD83`, `--ok-text:#4ADE80`, `--warn-text:#FBBF24`, `--danger-text:#FCA5A5`, `--info-text:#A7F3D0`, `--blue-text:#93C5FD`, `--purple-text:#D8B4FE`, `--input-border:#94A3B8`).
- `typography.css`, `components.css`, `forms.css`, `layout.css`, `tables.css`, `dashboard.css`, `job-cards.css`, `videos-admin.css`, `contact.css`, `videos.css` — replaced failing foregrounds/outlines with tokens; text, muted text, alerts, toasts, modals, document previews, dropdowns, pagination, badges, KPI values, input borders, placeholders, hover/focus states, and unread indicators now meet AA (text 4.5:1, large/UI 3:1) in both themes while retaining forest-green/gold identity.

### C.5 Phase 5 — form errors and modal focus
- `app/views/layout.php`
  - New `field_aria()` and `field_required_marker()` helpers.
  - `form_input()`, `form_textarea()`, `form_select()` now emit: unique id, `<div class="field has-error">`, label with visual `*` (`aria-hidden`) plus sr-only "(required)", `aria-invalid="true"`, `aria-describedby="<id>-error [<id>-help]"`, optional help text with stable id, and a stable `<div class="field-error" id="<id>-error">`.
  - Modal: `role="dialog" aria-modal="true" aria-labelledby="modal-title" aria-describedby="modal-text"`.
- `public/assets/js/validation.js` — client-side validation only synchronizes aria state; it never invents messages. It ensures the error element id is stable and adds/removes `aria-invalid`/`aria-describedby` without discarding help ids.
- `public/assets/js/app.js` — confirm modal stores the invoking element, focuses the confirm button, traps Tab/Shift+Tab, closes on Escape, restores focus on close, and falls back to native submit if the modal is absent.
- `public/assets/js/videos.js`, `video-admin.js` — gallery/preview modals gained Escape close, Tab trapping and focus restoration.
- Public forms (`book.php`, `appointments/form.php`, `job-cards/form.php`, `login.php`, `register.php`, `forgot-password.php`, `reset-password.php`, `inventory/issue.php`, `videos/form.php`, customer dashboard) updated with `aria-invalid`/`aria-describedby` and stable error IDs.
- Required-field instruction is provided programmatically for every required control.
- Focus visibility uses a ≥3:1 two-ring indicator; reduced motion continues to be enforced globally in `reset.css`, `scroll-animations.css` and `theme.css`; small inline links received ≥24 px minimum target height.

---

## D. Security improvements

1. **No CSP weakening.** Policy contains no `'unsafe-inline'`, no `'unsafe-eval'`, no wildcard source; `script-src 'self'` and `style-src 'self'` are intact. `object-src 'none'` was added. External hosts remain limited to the pre-existing, business-required image/YouTube sources.
2. **Least-privilege workflow.** Manager approval is now gated by a dedicated permission before service execution, independent of UI visibility.
3. **IDOR closed.** Notification read-state can only be changed by the direct recipient, the addressed role, or for global broadcasts; identity comes from the session; responses do not disclose record existence.
4. **Auditability preserved and extended.** Denied approvals continue to write `authorization_denied`; successful approvals write `appointment_manager_approved`; successful notification reads write `notification_marked_read`; the hash-chained audit log and append-only triggers are unchanged.
5. **CSRF, authentication, rate limiting, security headers untouched.** Global POST CSRF verification (419 on missing/forged token), hardened session (`HttpOnly`, `SameSite=Lax`, `Secure` automatically under HTTPS, strict mode), `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, and `Cache-Control: no-store` were verified live.
6. **Output/SQL hygiene unchanged.** Parameterized queries and `e()` escaping remain the standard; live rejection tests for SQL injection and XSS still pass.

---

## E. Accessibility and contrast evidence

Method: WCAG 2.2 relative-luminance formula, computed against the actual token values and blended tint backgrounds (`gold-subtle` 12% light / 16% dark, `blue-subtle` 10% light).

| Pair | Ratio | Requirement | Result |
|---|---|---|---|
| Light muted text `#5F7267` on `#FFFFFF` | **5.14:1** | 4.5:1 | Pass |
| Light muted text on `#F8FAFC` | **4.91:1** | 4.5:1 | Pass |
| Light gold text `#7A5C00` on white | **6.25:1** | 4.5:1 | Pass |
| Light gold text on gold-subtle (`#FAF5E7`) | **5.74:1** | 4.5:1 | Pass |
| Success text on success tint | **4.57:1** | 4.5:1 | Pass |
| Warning text on warning tint | **4.51:1** | 4.5:1 | Pass |
| Danger text on danger tint | **5.30:1** | 4.5:1 | Pass |
| Info text on info tint | **13.36:1** | 4.5:1 | Pass |
| Blue text on blue-subtle | **5.72:1** | 4.5:1 | Pass |
| Purple text on white | **8.24:1** | 4.5:1 | Pass |
| Input border on white (UI component) | **4.76:1** | 3:1 | Pass |
| Focus ring gold on white | **6.25:1** | 3:1 | Pass |
| Dark muted on `#0D281E` | **6.04:1** | 4.5:1 | Pass |
| Dark muted on `#153A2D` | **4.83:1** | 4.5:1 | Pass |
| Dark gold text on surface | **10.07:1** | 4.5:1 | Pass |
| Dark gold text on gold-subtle | **7.40:1** | 4.5:1 | Pass |
| Dark success text on surface-alt | **7.19:1** | 4.5:1 | Pass |
| Dark warning text on surface-alt | **7.51:1** | 4.5:1 | Pass |
| Dark danger text on surface-alt | **6.61:1** | 4.5:1 | Pass |
| Dark info text on surface-alt | **9.78:1** | 4.5:1 | Pass |
| Dark blue text on surface-alt | **6.95:1** | 4.5:1 | Pass |
| Dark purple text on surface-alt | **7.09:1** | 4.5:1 | Pass |
| Dark input border on surface | **6.11:1** | 3:1 | Pass |
| Dark focus ring on surface | **10.07:1** | 3:1 | Pass |

The broader matrix (~80 token/component pairs across both themes) reported **0 failures**. Programmatic accessibility evidence collected from the running application:

| Check | Observed |
|---|---|
| Register page labels for all six controls | 6/6 present |
| Required markers with `aria-hidden` + sr-only "(required)" | 6 |
| Empty registration POST | 6 fields render `aria-invalid="true"` with matching `aria-describedby` (`err_full_name`, `err_email`, `err_phone`, `err_username`, `err_password`, `err_terms`) and server-rendered messages |
| Invalid login POST | Alert `role="alert" id="login-error"`; username and password inputs both `aria-invalid="true" aria-describedby="login-error"` |
| Login page structure | Form landmarks, labeled controls, toggle button accessible name, focusable links/buttons |

---

## F. Automated test and lint evidence

- **Lint:** all **214** PHP files outside disposable `storage_test/` pass `php -l` (**0 failures**), including the edited bootstrap.
- **Integration suite:** `tests/run_tests.php` (destructive mode, isolated `garage_management_system_test`, isolated storage):

| Metric | Baseline | Final |
|---|---|---|
| Passed | 117 | **141** |
| Failed | 1 | **0** |

- **New coverage (23 checks):**
  - Section 4b — appointment approval RBAC (12 checks): receptionist/mechanic direct POST → 403 with unchanged workflow; unauthenticated POST without CSRF → 419; unauthenticated POST with a valid session token → 302 to login; denied attempts audited; admin missing/forged CSRF → 419 with unchanged workflow; administrator approval → 302, persisted `manager_approved`/`confirmed`/approver, audited.
  - Section 10b — notification ownership (11 checks): foreign notification unchanged at service layer; own notification marked; successful read audited; receptionist cross-user attempt gets generic redirect, leaves admin notification unread, no existence disclosure; role-addressed and global broadcasts markable; mark-all leaves foreign notifications unread.
- **Stale test expectation resolved (test-only change):** `tests/run_tests.php` asserted the post-password-reset login redirect contained `index.php`; `public/login.php:52` intentionally redirects to `dashboard.php`. The assertion was corrected to `dashboard.php`. No application behavior, route, credential or security control was changed. The suite now reports **141 passed, 0 failed**.
- **Regression coverage retained:** authentication, rate limiting, CSRF, RBAC, IDOR, SQL injection/XSS, inventory/job/invoice/payment workflows, audit-chain integrity, setup lock, module page loads, and password-recovery token lifecycle all pass.

---

## G. Browser and HTTP verification

### G.1 Live HTTP checks (local server `http://127.0.0.1:8080/`)

| Check | Result |
|---|---|
| `GET /login.php` | 200; CSP strict with `object-src 'none'`; no `unsafe-inline`/wildcards; `X-Frame-Options: DENY`; `nosniff`; `Referrer-Policy: same-origin`; `Permissions-Policy` lockdown |
| Session cookie | `GMSSESSID`; `HttpOnly`; `SameSite=Lax`; `Secure` only when HTTPS is active (automatic) |
| `POST /login.php` without CSRF token | **419** |
| `GET /dashboard.php` unauthenticated | **302 → /login.php** |
| `GET /notifications/` unauthenticated | **302 → /login.php** |
| `GET /book.php` unauthenticated | **302 → /login.php** |
| JS console on `/login.php`, `/register.php`, `/index.php`, `/videos.php` | **No console errors or CSP violations** |

### G.2 Visual and responsive verification (executed)

The in-app browser could not provide a visible surface (`NATIVE_BROWSER_VIEWPORT_UNAVAILABLE`, `visibilityState=hidden`, viewport stuck at 632×570). To close the gap honestly, verification was performed with the installed **Google Chrome 158.0.8127.38** driven by `playwright-core` in headless mode with **real viewports and real screenshot capture**, against a disposable test-mode server (`http://127.0.0.1:8081`, `GMS_DB_NAME=garage_management_system_test`, `GMS_TEST_MODE=1`, isolated `storage_test/`). No production database or hosting was touched.

**Coverage:** 296 page loads and 144 full-page screenshots.

| Matrix | Visits | Viewports | Themes | Sessions |
|---|---|---|---|---|
| Core pages | 240 | 375 / 768 / 1024 / 1440 | light + dark | guest + administrator, receptionist, mechanic, inventory_manager, accountant, customer |
| Detail/legal pages | 56 | 375 / 1440 | light + dark | guest + administrator |

Core pages: `index.php`, `services.php`, `about.php`, `contact.php`, `videos.php`, `login.php`, `register.php`, `forgot-password.php`; dashboards and module pages for every role (`dashboard.php`, `appointments`, `job-cards`, `payments`, `invoices`, `users`, `reports`, `inventory/index`, `inventory/stock`, `customer.php`, `book.php`, `profile.php`). Detail pages: `privacy.php`, `terms.php`, `videos.php?play=1`, `job-cards/view.php?id=1`, `job-cards/claim-ticket.php?id=1`, `invoices/view.php?id=1`, `payments/pay.php?invoice_id=1`, `payments/verification.php`, `payments/methods.php`, `videos/form.php`, `users/settings.php`, `appointments/form.php?id=1`, `inventory/form.php?id=1`, `notifications/sms-logs.php`.

**Results (final run):**

| Check | Result |
|---|---|
| HTTP/navigation failures | **0 / 296** |
| Scrollable horizontal overflow | **0** |
| Raw clipped overflow (`scrollWidth > clientWidth`) | **0** |
| CSP violations | **0** |
| Console or page errors | **0** |
| Screenshots captured | **144** |

**Interactive checks at 375 px:** user menu opens fully on-screen (138–368 px), notification dropdown fits (25–365 px), theme toggle switches light→dark and persists via `localStorage["gms.theme"]`, and all reveal animations reach their completed state (0 pending on admin and customer pages).

**Defects found by this verification and fixed (CSS/JS only; no CSP or control weakened):**

1. Closed `<details>` dropdown menus were absolutely positioned with `right:0` and still contributed to layout width (389–411 px on mobile). Closed menus are now `display:none` (`layout.css`).
2. The topbar's right cluster could shrink below its content width, collapsing the low-stock icon to 2 px and producing 4 px page overflow on `payments/methods.php` at 375 px. The cluster no longer shrinks; the page title truncates with ellipsis instead (`responsive.css`). Verified at 320/360/375/414 px.
3. The public mobile navigation and back-home label could force horizontal scroll; the nav now wraps to two rows with a horizontally scrollable link strip, and the label collapses to its icon (`responsive.css`, `layout.php`).
4. Mobile reveal animations used horizontal translation, widening public pages by 16 px; they now translate vertically (`scroll-animations.css`).
5. The video view-counter `POST videos/view.php` returned **419** after global CSRF enforcement because the fetch sent no token. The page now renders the session token into `data-csrf` and the script sends `X-CSRF-Token`; the counter returns **200** (`videos.php`, `videos.js`).
6. `job-cards/claim-ticket.php` produced a `/favicon.ico` **404**; it now declares the shared SVG icon (`claim-ticket.php`).

No inline script, inline style, `unsafe-inline` directive or CSP wildcard was introduced. The only JavaScript change adds a request header sourced from a server-rendered token.

---

## H. Remaining issues and risks

1. **`register.php` terms checkbox has no `id`**, so its `aria-describedby="err_terms"` is valid but not tied to a labeled control id. Functional and announced; adding `id="terms"` is a trivial future polish.
2. **CSP allow-list is deliberately business-scoped** (Unsplash images, YouTube images/frames). Do not add hosts or wildcards; future embeds must be added explicitly.
3. **E-mail templates use inline styles** (`MailService.php`); this is outside browser CSP and intentionally unchanged.
4. **Dynamic visual states** use classes/`data-*`; any new feature must avoid reintroducing inline scripts, handlers or styles.
5. **Mobile topbar:** below 375 px the page title truncates with an ellipsis to keep every control full-size. The page `<h2>` remains visible in content.
6. **Test-only artifacts** (six disposable `qa_visual_*` users in `garage_management_system_test`, `storage_test/`, and external QA scripts under the OS temp directory) are not part of the application and must not be committed or deployed.
7. **No deployment was performed**; InfinityFree/remote hosting is untouched. Production/staging cut-over still requires the operational checklist: backup, HTTPS, mail/SMTP configuration, `debug=false`, and rotated real credentials.

---

## I. Deployment recommendation and verdict

**Conditions completed:** strict CSP without weakening; zero inline executable code/styles in served pages; enforced appointment-approval permission; notification ownership enforced with auditability; AA contrast verified numerically; form/modal accessibility implemented; 214/214 lint clean; **141 integration checks pass, 0 failed**; **296 real-browser page loads at 375/768/1024/1440 in light and dark across guest and all six roles, with 0 HTTP/navigation failures, 0 horizontal overflow, 0 CSP violations, 0 console errors, and 144 screenshots**; interactive mobile checks (menus, theme persistence, reveal completion) pass.

**Conditions outstanding:** none for staging. The operational cut-over checklist in §H remains a deployment responsibility, not a code blocker.

### Verdict: **READY FOR STAGING**

Staging may proceed for functional/security validation. Production delivery still requires the operational cut-over checklist (backup, HTTPS, mail/SMTP configuration, `debug=false`, rotated credentials) and acceptance during staging; it is **not** approved by this report alone. No security control was weakened, and no production data or remote environment was modified.
