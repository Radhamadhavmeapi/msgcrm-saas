# Pre-launch security review (2026-12-02)

Scope:

- the app (Laravel + React) and the WhatsApp engine (Node, Baileys);
- nginx for `login.msgcrm.in` and `loginapi.msgcrm.in`;
- the server: firewall, SSH, database user, file permissions, secrets, dependencies.

The code review was read-only first; fixes followed. Every fix has a test, and is deployed through
`scripts/deploy.sh` (tests + Chromium smoke test gate) unless marked *server*.

## High

| # | Finding | Fix | Status |
|---|---|---|---|
| H1 | `bootstrap/cache/config.php` was world-readable. It holds `APP_KEY`, the DB/Redis passwords and the engine HMAC secret. The `www` user (SMMstarz and the shared PHP pool) could read it, so one bug in any other site on the server would expose MsgCRM. `storage/app/private` (payment proofs, imports, media) and `storage/logs` were readable too. | `deploy.sh` builds the caches under `umask 027`. It then locks down `bootstrap/cache` (750/640), `storage` and `storage/app` (751), every `storage/app/*` folder except `public`, `storage/framework` and `storage/logs` (no access for others), and keeps `.env` at 600. Applied on live by hand; checked that `www` can no longer read any of them, while `/build` assets and public uploads still load. | ✅ fixed (server + deploy) |

## Medium

| # | Finding | Fix | Status |
|---|---|---|---|
| M1 | **SSRF guard bypass.** The flow HTTP node, webhooks, the webhook tester, knowledge URLs, API `media_url` and stage automations checked IPv4 only, and resolved the host a second time when connecting. A rebinding DNS name, or a host with a private AAAA record, could reach `127.0.0.1` (dev app, engine, Reverb, other local services). | `SafeHttp` resolves A and AAAA once and blocks private, reserved, loopback, link-local, CGNAT (100.64/10) and IPv6 local/mapped ranges. It then pins the connection to the vetted IP (`CURLOPT_RESOLVE`) and allows only http(s) with no redirects. Every caller uses the pinned options. | ✅ `tests/Feature/Security/SafeHttpTest.php` |
| M2 | **Public chat forms could tamper with contacts.** For any number, a POST to `/f/{slug}` restored deleted contacts, overwrote custom fields and set an opt-in. | A form now only adds to a contact: it never restores a deleted contact, fills only empty fields, and sets consent only on contacts it creates. Caps: 20 submissions per visitor per form per day, and 1,000 per form per day (on top of 10/min per IP). Also fixed: custom fields (`custom.city`) on public forms were silently dropped, because the dot in the key was read as nesting. | ✅ `tests/Feature/Security/PublicFormTest.php` |
| M3 | **No CSP on app pages, and nginx dropped security headers under `/build/`.** | A nonce-based CSP covers every HTML page: scripts only from self, the nonce'd inline theme script, and Razorpay Checkout; `object-src 'none'`; `frame-ancestors 'self'`; `connect-src` limited to the Reverb host and Razorpay. Also added Permissions-Policy and COOP headers. In nginx, `/build/` repeats HSTS, nosniff, XFO and Referrer-Policy. `/storage/` gets `default-src 'none'; sandbox` plus nosniff, so an uploaded SVG can never run script. Both live vhosts were changed via `nginx -t` + reload; repo copies and the reseller template were updated too. | ✅ (smoke test fails on any CSP violation) |
| M4 | **Email change without re-authentication**, even while impersonating. A stolen session could change the email and then reset the password. | Changing the email requires the current password. It is blocked while impersonating, and the old address is told about the change. | ✅ `tests/Feature/Settings/ProfileUpdateTest.php` |

## Low

| # | Finding | Fix | Status |
|---|---|---|---|
| L1 | The engine had no replay cache. A captured signed "send" request could be replayed within 60 s, by someone already on the server. | A signed POST/PUT/DELETE is accepted once. Repeated GETs (status polling) are unaffected. | ✅ engine `test/http.test.ts`, `test/hmac.test.ts` |
| L2 | API `media_url` and knowledge-URL downloads buffered the whole body before the size check. | `SafeHttp::fetch` streams the body and stops at the cap: the largest media kind for the API, 5 MB for knowledge pages. | ✅ |
| L3 | A sub-admin with `users.manage` could **bulk**-suspend other sub-admins. Single actions already refused this. | The bulk action uses the same rule as single actions. | ✅ `tests/Feature/Security/AdminBulkTest.php` |
| L4 | Failed API authentication had no per-IP limit; each bad key cost a DB lookup. | 30 failed authentications per IP per minute, then 429 with Retry-After. | ✅ `tests/Feature/Security/ApiAuthThrottleTest.php` |
| L5 | Every workspace member, including a *viewer*, receives the workspace broadcast channel. That covers QR codes while a number is linked, and inbox events. | Not changed. A viewer can already see the inbox. Linking a QR would attach the viewer's own phone, not take over the owner's. Worth splitting the channel per module later. | ⏳ accepted for launch |
| L6 | A stray one-off data script (`storage/fixdev.php`) was on live. | Moved to `~/backups/removed-20261202/`. Live `vendor/` has no dev packages, and `tests/` is outside the web root. | ✅ |
| L7 | Admin 2FA is optional (`security.force_admin_2fa` off). | Turn it on in Admin → Settings → Security once your own 2FA is set up. | ⏳ go-live checklist |
| L8 | Password confirmation (`/user/confirm-password`) and `GET /f/{slug}` had no rate limit. | Added 10/min per IP and 120/min respectively. | ✅ |

## Server

| Item | Result |
|---|---|
| Firewall (ufw) | Active, default deny. It allows 22, 80 and 443, but also FTP 20/21 + 39000-40000, the aaPanel UI 17881, phpMyAdmin 887/888, and mail 25/110/143/465/587/993/995 (tcp+udp). The mail ports serve **SMMstarz's** mailboxes (`smmstarz.com`), so closing them breaks that site's email. **Decision needed: see the go-live checklist.** MariaDB 3306 listens on all interfaces but is not allowed through ufw. |
| SSH brute force | fail2ban installed. The `sshd` jail reads the systemd journal (`ssh.service`): 5 failures in 10 min → 1 h ban via ufw, escalating up to 1 week for repeat offenders. Your IP at the time (45.119.30.7) is whitelisted. The journal already held about 11,000 failed-login lines. |
| SSH config | Root login with a password is allowed. Recommended: key-only login (`PasswordAuthentication no`) once you've confirmed your key works. |
| DB user | `msgsaas@localhost` has ALL on `msgsaas` and `msgsaas_dev` only (no global privileges). The **same user serves dev and live**, so a dev mistake could touch live. A dedicated dev user needs the MySQL root password (go-live checklist). |
| Secrets | Not in git history: only `.env.example` files are tracked, and their values are null. Not found in logs (live, dev, `~/logs`). `.env` files are 600 and backups are 700. The config cache is fixed (H1). The SMTP password is no longer written into the config cache (fixed earlier). |
| Dependencies | `composer audit`, `npm audit` (app) and `npm audit` (engine) found no known vulnerabilities in dev or live. |
| Cookies | Secure, HttpOnly, SameSite=lax, encrypted sessions. HSTS is 1 year. `includeSubDomains` is not set, because other `msgcrm.in` subdomains are separate apps. |
| Uploads | Media: extension allow-list, size caps, MIME sniffing for images, private disk with UUID names, served with nosniff and a strict CSP. Brand images: type detected from the bytes, and SVGs pass an allow-list sanitizer (no scripts, no external refs, no XXE). |

Also found and fixed during the review: number profile photos were 404 on live. PHP-FPM's
`UMask=0007` created the `avatars/` folders as 0750, so nginx couldn't enter them. The folders are
fixed, the writer now sets 0755, and `deploy.sh` normalises `storage/app/public`.

## Authorization tests (`tests/Feature/Security/RouteAuthorizationTest.php`)

These tests walk the real route table, so a new route can't quietly skip a check:

1. **Public routes.** Only a reviewed list of routes is reachable without login. A new public route
   fails the test until it's added on purpose.
2. **Guests.** A guest gets a redirect or 401/403 on every authenticated route and method, never a page or a 5xx.
3. **API keys.** Every `/api/v1` endpoint returns 401 without an API key.
4. **Permission modules.** Every workspace route maps to a permission module, apart from a reviewed
   membership-only list (dashboard, own saved views, own support tickets).
5. **Reseller panel.** Every `reseller.*` route refuses a customer who is not a reseller.
6. **Cross-tenant (IDOR).**
   - Workspace B gets one record of every kind: 36 record types plus three post types.
   - Workspace A's owner then calls every workspace route that takes an ID (135 requests across all methods) using B's IDs.
   - No GET may succeed, and no row of B may change or disappear.
   - A new route parameter fails the test until it's mapped.

The existing admin non-admin sweep and the sub-admin module tests still apply.
