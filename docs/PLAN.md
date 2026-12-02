# login.msgcrm.in: WhatsApp SaaS, Build Plan (v1)

Owner: Ankit Panchal · Date: 2026-12-01 · Server: 104.251.219.97 (shared with SMMstarz)

## 0. Decisions (locked)

| Topic | Decision |
|---|---|
| Codebase | Clean-room rebuild. Do NOT copy, decompile or reuse any code from msg.msgcrm.in / Delyntro / Stackposts (licensed + obfuscated). Old system is reference for behaviour only. |
| Users | Start fresh. Old msg.msgcrm.in keeps running; no data migration in v1. |
| Engines | WhatsApp QR code and pairing-code connection only (Baileys). The Official Cloud API will **never** be added to this product; it lives in a separate product and server. |
| Reseller / white-label | **Phase 1.** |
| Hosting | Same server, fully isolated from SMMstarz. Move engine to its own VPS at ~100 connected numbers. |
| Domains | `login.msgcrm.in` = web app (customers, resellers, admin). `loginapi.msgcrm.in` = public API (developer REST API, webhooks, Reverb WebSocket). Both served by the same Laravel codebase. Engine stays private on 127.0.0.1. |
| Repo | `github.com/Radhamadhavmeapi/msgcrm-saas` (deploy key on server). |
| Payments | UPI, Bank transfer, Razorpay, Manual — see §6a. |
| Product level | Complete, modern, launch-ready SaaS in phase 1 (not an MVP). |

## 1. Stack

- **App:** Laravel 13, PHP 8.3, Inertia + React + TypeScript, Tailwind + shadcn/ui
- **Queues:** Redis + Laravel Horizon (app jobs); BullMQ (engine send queues)
- **Realtime:** Laravel Reverb (QR codes, number status, campaign progress)
- **WhatsApp engine:** Node LTS + TypeScript + Baileys (latest *stable* release, exact version pinned; no forks)
- **DB:** MariaDB (existing service, new DB + user)
- **Process manager:** PM2 (engine), Supervisor or PM2 (Horizon, Reverb)
- **Payments:** Razorpay
- **Source control:** private GitHub repo, `main` deploys; every change via commit

## 2. Server layout & isolation

- Linux user `msgsaas` (non-root). Code at `/home/msgsaas/app` and `/home/msgsaas/engine`.
- Dedicated PHP-FPM pool `msgsaas` running as `msgsaas` (NOT the shared `www` pool).
- MariaDB: DB `msgsaas`, user `msgsaas@localhost`, strong random password, no remote access.
- Redis: dedicated DB index (e.g. 5) + key prefix `msgsaas:`; set `requirepass` if not already.
- nginx vhosts (already created in aaPanel, re-point to the msgsaas pool): `login.msgcrm.in` → Laravel web (+ reseller custom domains, see §6); `loginapi.msgcrm.in` → Laravel `/api/v1` routes + Reverb WebSocket proxy. API domain has its own rate limits and CORS rules.
- Engine listens on **127.0.0.1 only**. No public engine domain.
- PM2 for engine runs under `msgsaas` with memory limit + pm2-logrotate.
- Never touch SMMstarz files, DBs, pools or vhosts. Never restart shared php-fpm; reload only.
- **Portability:** the app will move to its own server soon. Keep everything reproducible: all config in `.env`, a `docs/SERVER_SETUP.md` with every setup step, media via Laravel filesystem disk (local now, switchable to R2/S3 by config), no hardcoded paths or IPs.
- Nightly backup: DB dump + engine session store → `/home/msgsaas/backups` (700), keep 14 days.

## 3. Architecture

```
Browser ──HTTPS──> nginx ──> Laravel (FPM)  ──Horizon jobs──> Redis
                     │            │  ▲
                     │            │  │ HMAC-signed HTTP callbacks (events)
                     └─WS─> Reverb│  │
                                  ▼  │
                        Engine (Node, 127.0.0.1:8090)
                          ├─ SessionManager (1 Baileys socket per number)
                          ├─ BullMQ: one send queue per number (rate-limited)
                          └─ Auth state store (DB/Redis, encrypted)
```

- **Laravel → Engine:** internal REST, HMAC-SHA256 signed with shared secret + timestamp (reject >60s skew).
  `POST /numbers` (create session, start QR) · `DELETE /numbers/:id` (logout) · `POST /numbers/:id/messages` (enqueue batch) · `POST /campaigns/:id/pause|resume` · `GET /health`.
- **Engine → Laravel:** signed callbacks to `/internal/engine/events`: `qr`, `connected`, `disconnected`, `logged_out`, `message.sent|delivered|read|failed`, `message.incoming`.
- Laravel updates DB and broadcasts to the workspace channel via Reverb.
- Single `WhatsAppEngine` client class in Laravel wrapping the internal engine API.

## 4. Engine rules (lessons from the audit)

1. **Never hard-delete on logout.** Mark number `logged_out`, archive auth state for 30 days.
2. Auth state stored in DB/Redis (encrypted with app key), not loose files. Survives restarts and server moves.
3. Rolling restart: on SIGTERM, close sockets gracefully; on boot, restore sessions in staggered batches (not all at once).
4. Reconnect with exponential backoff + jitter; after N failures mark `disconnected` and notify the user, don't loop forever.
5. One BullMQ queue per number with limiter: random delay between campaign `min_delay`–`max_delay` (truly random), plus per-number hourly and daily caps.
6. Multi-number campaigns: if a number drops, its pending messages move to the remaining healthy numbers; if none are left, the campaign pauses and the user is alerted. Never silently mark contacts failed.
7. Fair scheduling across tenants: campaigns run in parallel; one tenant's big campaign can't starve others.
8. Logs: structured JSON, phone numbers masked (`91XXXXXX4321`), message bodies never logged. pm2-logrotate on.
9. Opt-out keywords (STOP, UNSUBSCRIBE, configurable) → auto-blacklist contact for that workspace.
10. Backup session store before any deploy/restart (deploy script does it automatically).

## 5. Data model (phase 1)

Tenancy: `resellers` → `workspaces` → `users` (via `workspace_user` with role).

- `users`: id, name, email, phone, password, is_super_admin, reseller_id (null = direct), 2fa fields
- `resellers`: id, owner_user_id, name, slug, status, credit/limit fields
- `reseller_brandings`: reseller_id, app_name, logo, favicon, primary_color, support_email/phone, footer_text
- `reseller_domains`: reseller_id, domain, verified_at, ssl_status
- `workspaces`: id, reseller_id (nullable), owner_id, name, plan_id, plan_expires_at, status, timezone
- `workspace_user`: workspace_id, user_id, role (owner/admin/agent)
- `plans`: id, reseller_id (null = platform plan), name, price, interval, max_numbers, max_messages_month, max_contacts, max_agents, features (json), is_public
- `subscriptions`, `payments` (method, amount, status, utr/reference, proof_media_id, reviewed_by, gateway_payload), `invoices`, `wallets`, `wallet_transactions`, `coupons`, `payment_settings` (per platform/reseller, encrypted)
- `api_keys`, `webhook_endpoints`, `webhook_deliveries`, `conversations`, `conversation_notes`, `labels`, `quick_replies`, `chat_links`
- `usage_counters`: workspace_id, period, messages_sent, contacts_count
- `wa_numbers`: id, workspace_id, connect_method (`qr`/`pairing_code`), phone, name, status, last_seen_at, daily_cap, hourly_cap, health_score
- `wa_sessions`: wa_number_id, auth_state (encrypted), archived_at
- `contacts`: id, workspace_id, phone (E.164), name, custom_fields (json), opted_out_at; unique(workspace_id, phone)
- `tags`, `contact_tag`, `audiences` (static lists + saved tag filters), `audience_contact`
- `templates`: workspace_id, name, type (text/media/buttons/list), body, media_id, variables (json)
- `media`: workspace_id, path, mime, size
- `campaigns`: workspace_id, name, template_id, audience_id, number_ids (json), min_delay, max_delay, scheduled_at, status, counts
- `campaign_messages`: campaign_id, contact_id, wa_number_id, status, wa_message_id, error, sent_at, delivered_at, read_at
- `messages`: workspace_id, wa_number_id, contact_id, direction, type, body, media_id, wa_message_id, status, source (quick_send/campaign/auto_reply/keyword/api), timestamps
- `auto_replies`: workspace_id, wa_number_id (nullable = all), type (greeting/away), message, schedule (json), cooldown
- `keyword_replies`: workspace_id, keywords (json), match_type (exact/contains/starts), reply_template_id, active
- `blacklist` (or use contacts.opted_out_at + manual entries)
- `audit_logs`: who did what, when, IP
- `settings` (platform), `notifications`

## 6. Reseller / white-label (phase 1)

- **Hierarchy:** Super admin → Reseller → Customer workspaces.
- **Branding:** resolved by request domain. `login.msgcrm.in` = platform brand; `app.resellerdomain.com` = reseller brand (name, logo, colours, support contact, no MsgCrm mention).
- **Custom domain flow:** reseller adds domain → shown CNAME target (`login.msgcrm.in`) → background job verifies DNS → SSL issued with certbot (webroot) → nginx server block generated from a template and reloaded (`nginx -t` first). Fallback: `reseller-slug.msgcrm.in` subdomain via wildcard cert.
- **Commercials (v1):** super admin gives each reseller limits (max workspaces, max numbers, monthly message pool) or credits. Reseller creates own plans within those limits, creates or approves customers, assigns plans.
- **Payments (v1):** platform customers pay via platform Razorpay. Reseller customers pay via the reseller's own Razorpay keys (stored encrypted), or reseller marks paid manually.
- **Reseller panel:** customers list, create/suspend customer, assign plan, usage per customer, branding & domain settings, own plans.
- **Super admin panel:** resellers, all workspaces, plans, usage, number health across platform, impersonate (logged in audit_logs), suspend.

## 6a. Payments (phase 1)

One `PaymentGateway` interface; every method creates a `payments` row and only activates a plan/wallet top-up when the payment is `approved`.

| Method | Flow |
|---|---|
| **Razorpay** | Checkout (cards, UPI, netbanking, wallets). Webhook signature verified → auto-approve. Subscriptions or one-time. |
| **UPI (direct)** | Show UPI ID + dynamic UPI QR (`upi://pay?pa=…&am=…&tn=<payment ref>`). Customer submits UTR + optional screenshot → status `pending_review` → admin/reseller approves. Duplicate UTR blocked. |
| **Bank transfer** | Show bank details (from settings). Customer submits reference no. + proof upload → `pending_review` → approve/reject with note. |
| **Manual** | Admin/reseller records a payment for a customer (cash, other) and activates the plan directly. Audit-logged. |

- Each method can be switched on/off and configured by super admin (platform) and by each reseller (their own UPI ID, bank details, Razorpay keys — stored encrypted).
- **Wallet:** optional prepaid balance per workspace (top-up via any method), used for renewals and add-ons (extra numbers, extra messages).
- **Coupons:** percent/flat, expiry, usage limit, plan-restricted.
- **GST invoices:** auto-numbered tax invoices (PDF) with GSTIN, HSN/SAC, CGST/SGST or IGST by state; reseller invoices use reseller's business details.
- Renewal reminders (7/3/1 days, by email + WhatsApp from a platform number), grace period, then auto-suspend sending (data kept).
- Payment review queue for admin/reseller with approve/reject and notifications.

## 7. Phase 1 features (customer side)

- Sign up / login / forgot password / email verify / optional 2FA; invite team members (owner/admin/agent)
- **Numbers:** connect via QR or pairing code (live via Reverb), status, rename, set caps, logout, reconnect
- **Contacts:** add, CSV/XLSX import with column mapping + dedupe + E.164 normalisation, tags, custom fields, export, opt-out list
- **Audiences:** static lists and tag-based segments
- **Templates:** text, image/video/document + caption, variables `{{name}}`, `{{custom.x}}`, spintax `{a|b|c}`, preview
- **Quick Send:** one number → one or few recipients
- **Campaigns:** pick template, audience, numbers, delay range, schedule; live progress; pause/resume/cancel; report (sent/delivered/read/failed) with CSV export; retry failed
- **Auto replies:** greeting (first message) & away (outside business hours) with cooldown
- **Keyword replies:** exact/contains/starts-with
- **Live chat / shared inbox:** conversations per number, reply with text/media/templates, assign to agent, labels, notes, quick replies, unread counts, real-time via Reverb
- **Developer API (loginapi.msgcrm.in/api/v1):** API keys per workspace (scoped, revocable), send text/media/template, check number status, contacts CRUD, campaign create/status; idempotency keys; per-key rate limits; OpenAPI docs page
- **Webhooks:** incoming message, message status, number status; HMAC-signed, retries with backoff, delivery log
- **Click-to-chat links & QR codes** with click tracking
- **Dashboard:** messages this month vs plan limit ("Unlimited" shown properly), sent/delivered/read, active numbers, recent campaigns, number health, charts
- **Billing:** current plan, usage, upgrade, wallet, invoices, pay via any enabled method (§6a)
- **Modern SaaS UX:** onboarding checklist (connect number → import contacts → first campaign), global search (⌘K), dark mode, mobile-responsive/PWA, in-app + email notifications, activity log, English + Hindi UI

## 8. Out of scope for phase 1 (planned)

Phase 2: chat forms · missed-call reply · import tool from old msg.msgcrm.in.
Never: Official WhatsApp Cloud API / Meta templates (separate product).
Phase 3: flow builder / chatbot · AI replies with knowledge base · WooCommerce / Shopify / Google Sheets · number warm-up schedules · A/B tests.
Dropped: WaVoip, nurture content, duplicate bot/agent modules, all non-WhatsApp services.

## 9. Milestones

Each milestone ends with: tests passing, deployed to login.msgcrm.in, short demo note.

| # | Milestone | Done when |
|---|---|---|
| M0 | Server prep | `msgsaas` user, FPM pool, DB, Redis index, nginx vhost + SSL for login.msgcrm.in, GitHub repo, deploy script (with session backup), nightly backups. SMMstarz still 200. |
| M1 | App skeleton & tenancy | Auth, workspaces, roles, super admin panel, reseller model, domain-based branding, audit log. |
| M2 | Engine core | Connect number via QR/pairing (live), encrypted auth store, restart restores sessions, soft logout, reconnect/backoff, health endpoint, signed callbacks. |
| M3 | Contacts & audiences | Import 50k-row CSV in background job, dedupe, tags, segments, opt-out. |
| M4 | Templates & Quick Send | All message types, variables, spintax, media upload, delivery status updates live. |
| M5 | Campaigns | Per-number BullMQ queues, random delays, caps, multi-number failover, pause/resume, reports. Load test: 10k messages across 3 test numbers. |
| M6 | Automation & live chat | Auto replies, keyword replies, opt-out keywords, shared inbox with agents, click-to-chat links. |
| M7 | Plans, billing & reseller | Plan limits enforced, Razorpay + UPI + Bank + Manual, payment review queue, wallet, coupons, GST invoices, renewals; reseller panel, custom domain + SSL flow. |
| M7b | Developer API & webhooks | loginapi.msgcrm.in `/api/v1`, API keys, OpenAPI docs, signed webhooks with retries. |
| M8 | Hardening & launch | Security pass (authz on every route, rate limits, CSRF, upload validation), error tracking, docs/help pages, landing redirect, go-live. |

## 10. Working rules for Claude Code on the server

- Work in `/home/msgsaas`, as user `msgsaas` where possible. Commit after each logical step.
- Read-only on msg.msgcrm.in and anything SMMstarz. Never restart shared services; reload only after `-t` config tests.
- Back up before any destructive step. Ask before deleting data.
- Secrets live only in `.env` files (chmod 600), never in git, never in logs.
- **Dev vs live (permanent rule):** all development happens in `/home/msgsaas/dev` (own `.env`,
  database `msgsaas_dev`, Redis DB 6, prefix `msgsaas_dev:`). The live checkout `/home/msgsaas/app`
  only changes through `scripts/deploy.sh` from `origin/main`. Never run tests or migrations
  against the live database (tests also refuse to run unless the DB is in-memory SQLite).
- **No test sending (permanent rule, 2026-12-02):** never send real WhatsApp messages for testing,
  of any size and from any number, without the owner's explicit approval for that specific test
  (risk of the number being blocked). Load tests run only in dry-run mode (`ENGINE_DRY_RUN=1`,
  simulated sockets) and **never on this shared server**: it hosts SMMstarz and msg.msgcrm.in and
  has no swap (MariaDB was OOM-killed once during a load test). Use a separate disposable machine.
- **Memory:** MsgCRM services are capped by cgroups (see `docs/SERVER_SETUP.md`, "Memory limits").
  Don't run heavy jobs (type checks, builds, browsers) in parallel; deploy builds and the
  pre-deploy gate run with `oom_score_adj=900`.
