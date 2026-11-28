# SEC-01 — HTTPS / HSTS HOSTING-SPECIFIC IMPLEMENTATION PLAN

**Status:** implementation plan only — no DNS, hosting, certificate or HSTS change was made.
**Date:** 2026-11-28
**Related finding:** SEC-01 in `docs/security_remediation_report.md` and
`docs/production_hardening_assessment.md`.

---

## 1. Why this plan is conditional

The repository does not contain a verified production host, hosting account, certificate,
DNS record or control-panel export. The only target documented in the deployment runbooks is
a self-managed **Ubuntu 24.04 LTS VPS**; no provider has been selected or provisioned. The
application itself does **not** terminate TLS and does **not** set HSTS.

Therefore:
- No statement about "the target supports Apache VirtualHost" can be made.
- HSTS must remain **disabled** until HTTPS is verified from an external client and every
  subdomain that must work is HTTPS-only.
- No DNS or hosting configuration was changed during Phase 2.

Before approving this plan, capture the evidence in Section 2 from the real target.

---

## 2. Target capability inspection (read-only, run on/against the staging host)

| Evidence | Command / action | What it decides |
| :--- | :--- | :--- |
| Web server and PHP SAPI | `php -i \| grep -E 'Server API\|Loaded Configuration'` | FPM vs mod_php vs CGI; whether a pool exists |
| Apache modules | `apache2ctl -M \| grep -E 'ssl\|headers\|rewrite\|proxy_fcgi'` (or panel equivalent) | Whether TLS/headers can be configured without a custom vhost |
| VirtualHost / panel access | `ls /etc/apache2/sites-available`, panel "SSL/TLS" screen | Whether the operator can edit a vhost or only use panel toggles |
| Certificate issuance | `certbot certificates` or panel AutoSSL status | Whether a trusted cert can be issued/renewed |
| External TLS check | `curl -vI https://staging.example.com/login.php` and `openssl s_client -connect staging.example.com:443 -servername staging.example.com` | Certificate chain, protocol, redirect behaviour |
| Redirect behaviour | `curl -sI http://staging.example.com/login.php` | Must be `301/302` to the HTTPS host |
| Proxy headers | `curl -sI https://staging.example.com/login.php \| grep -i strict-transport` | Whether the app/edge already emits HSTS |
| App HTTPS detection | Request a page and inspect `Set-Cookie` for `Secure` | `bootstrap.php` only trusts `$_SERVER['HTTPS']`; a TLS-terminating proxy must set it or be adapted |
| DB/CLI availability | SSH/shell access, `mysql --version`, `php -v` | Whether the runbook's CLI steps are possible |

Store the outputs with the staging acceptance evidence. Do not run intrusive scans or
change anything while collecting it.

---

## 3. Implementation by hosting type

### Case A — Self-managed Ubuntu 24.04 VPS with root/sudo and Apache (matches the runbook)

This is the only case the repository can currently document end to end.

1. Point a staging DNS name (e.g. `staging.alphagarage.et`) at the VPS **only after change
   approval**. Do not move the production apex record for the rehearsal.
2. Install the certificate with Certbot:
   ```bash
   sudo apt-get update
   sudo apt-get install -y certbot python3-certbot-apache
   sudo certbot --apache -d staging.example.com
   sudo systemctl list-timers | grep certbot
   ```
3. Use the vhost in `UBUNTU_24_04_DEPLOYMENT_RUNBOOK.md` §6, with `DocumentRoot` pointing
   only at `public/` and the HTTP vhost redirecting to HTTPS.
4. Keep HSTS **commented out** for the first acceptance run. First verify:
   - `curl -sI https://staging.example.com/login.php` returns `200`;
   - `http://` returns a redirect to the same host;
   - certificate chain is valid without `-k`;
   - login sets `Secure; HttpOnly; SameSite=Lax` cookies;
   - no mixed-content errors in the browser console.
5. Enable HSTS in stages:
   ```apache
   # Stage 1 (one day)
   Header always set Strict-Transport-Security "max-age=300"
   # Stage 2 (one week, after stage 1 is clean)
   Header always set Strict-Transport-Security "max-age=604800"
   # Stage 3 (long term)
   Header always set Strict-Transport-Security "max-age=31536000"
   ```
   Add `includeSubDomains` only when every subdomain is confirmed HTTPS-capable.
   Do **not** add `preload` until the owner explicitly accepts the long-term commitment.
6. Reload and re-test:
   ```bash
   sudo apache2ctl configtest
   sudo systemctl reload apache2
   curl -sI https://staging.example.com/login.php | grep -i strict-transport
   ```

### Case B — Shared hosting with cPanel/Plesk and no vhost editing

1. Confirm the panel exposes SSL/TLS (AutoSSL or Let's Encrypt) for the domain.
2. Enable the panel's "Force HTTPS Redirect" option. If it is absent, use the `public/.htaccess`
   redirect after confirming the certificate is active:
   ```apache
   RewriteEngine On
   RewriteCond %{HTTPS} off
   RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
   ```
3. Check whether the panel can add response headers. Only if it can, add HSTS there with the
   staged `max-age` values from Case A. If it cannot, leave HSTS off and record that as a
   residual risk; never fake HSTS in application code.
4. Confirm `mod_rewrite`, `mod_headers`, PHP 8.1+ (8.3 preferred), `fileinfo`, `openssl`,
   `pdo_mysql` and MySQL 8 are available.
5. Confirm the host allows the CLI steps (`migrate.php`, `create_admin.php`, backups). Many
   shared hosts do not; if not, the host is not suitable for this deployment model.

### Case C — Free/shared host without custom TLS or shell (e.g. InfinityFree-class)

- No HSTS and no custom vhost are possible; CLI migrations, least-privilege setup and
  reliable backups are usually unavailable.
- This environment is **not approved** for production. Do not deploy there and do not attempt
  to emulate HTTPS/HSTS from application code.

### Case D — PaaS or reverse-proxy TLS termination

- TLS terminates at the edge; Apache/PHP receives HTTP.
- The edge must set `X-Forwarded-Proto: https` **and** the origin must pass `HTTPS=on` to PHP,
  or the application must be changed to trust a known proxy. Until that is implemented and
  tested, session cookies may lack `Secure`, so HSTS must stay off.
- Verify with `Set-Cookie` inspection; then apply the staged HSTS policy at the edge.

---

## 4. Mandatory verification before enabling any HSTS

- [ ] Certificate is trusted by a public client (no `-k`, no warning).
- [ ] Certificate renewal is automated and monitored.
- [ ] HTTP redirects to the exact HTTPS host with no open redirect.
- [ ] Login and all authenticated pages load over HTTPS without mixed-content errors.
- [ ] `Set-Cookie` includes `Secure`, `HttpOnly`, `SameSite=Lax`.
- [ ] CSP, CSRF, frame protection and upload endpoints still behave (`phase2_test_results.md`).
- [ ] Amharic and English pages load over HTTPS.
- [ ] Rollback is known: remove the HSTS header and reload; browsers that already saw a long
  `max-age` cannot be forced back, which is why the rollout is staged.

## 5. Current decision

**HSTS: OFF.** HTTPS enforcement is not implemented in this phase because no verified target
host exists and DNS/hosting changes are out of scope. SEC-01 remains an infrastructure gate,
not a code defect. Once the target is selected, run Section 2, choose the matching case, and
attach the evidence to the staging acceptance record.