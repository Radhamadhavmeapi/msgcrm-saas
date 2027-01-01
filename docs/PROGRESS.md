# Progress (overnight work order)

Source of truth: `docs/PLAN.md` + `docs/WORK_ORDER.md`. Updated after every module.
Legend: ✅ done & deployed · 🟡 partial · ⏳ next · ⬜ not started

| § | Module | Status | Notes |
|---|---|---|---|
| 0 | Ground rules | ✅ | Dev in `/home/msgsaas/dev` (msgsaas_dev, Redis 6); live only via deploy.sh |
| 1 | Design system v2 | ✅ | Tinted light mode, header hero + stats strip + icon tiles, DataTable (sort, column picker, saved views, CSV), Drawer, Stepper, Timeline, Kanban, number cards with WhatsApp photo + health ring + today counts + quick actions; screenshots dark+light |
| 2 | Master admin panel (M2.5) | ✅ | Deployed bd9d11f; test number reconnected in 2 s; skbmeme009 verified |
| 3 | Contacts CRM | ✅ | List (filters, server sort, bulk tag/stage/owner/list/opt-out/delete, "all matching"), profile (messages across numbers, notes, tasks, activity, consent), pipeline Kanban, CSV/XLSX import wizard (mapping, preview, E.164, dedupe modes, background job, error report), filtered export, custom fields, tags, stages, static + dynamic segments, merge duplicates, WhatsApp checker (queued, batched, engine /check), STOP keyword opt-out on incoming. "Campaigns received" counts campaign-sourced messages until §6 lands. |
| 4 | Templates & media | ✅ | Builder for text, image, video, audio, document, location, contact card, poll; {{variables}} with fallbacks + custom fields, spintax, emoji picker, formatting, live WhatsApp preview; media library with folders, per-kind WhatsApp limits, plan storage (plans.max_storage_mb), thumbnails, private files + signed engine URLs; engine sends all types (media fetched only from the app origin, size-capped). |
| 5 | Quick Send | ✅ | One number, contacts search + pasted numbers + segment (≤500), template or free text + attachment, live preview, send now or schedule (workspace time zone); runs through the campaign pipeline (5–15 s gaps, opt-out checks). |
| 6 | Campaigns | ✅ | 6-step wizard (audience estimate, template + A/B split or drip follow-ups with stop-on-reply, multi-number rotation, min/max random gap, per-number hourly/daily caps, batch pauses, schedule + time zone + send window, review). Tick-based runner (token-guarded, watchdog), failover to connected numbers, plan message/campaign limits, live progress (Reverb + polling), pause/resume/cancel/retry failed, per-number and per-variant reports, recipients table, CSV export, duplicate. |
| 7 | Live Chat | ✅ | Three-pane inbox (filters: all/mine/unassigned/unread, open/resolved, number, label, search), WhatsApp bubbles with ticks, received media (engine downloads ≤16 MB), quoted replies, emoji, attachments, templates, /quick replies, internal notes, assign (reply auto-claims), labels, resolve/reopen (new message reopens), contact pane with stage editing, Reverb live updates, unread badges, desktop notifications, typing indicator + blue ticks, team performance (replies, avg first response, resolved). Backfill of existing chats. |
| 8 | Automation | ✅ | Keyword replies (exact/contains/starts-with/safe regex, priority, cooldown, stop-processing, per-number) with actions (tags, stage, assign, opt in/out); welcome (first message), away with weekly business hours + time zone + cooldown, holiday mode; opt-out/opt-in keywords (admin settings); missed-call auto reply (+ optional reject); scheduled once/daily/weekly/monthly messages to segment/numbers/all; birthday/anniversary greetings from date fields. Replies paced 2–5 s and re-checked for opt-out and caps. Group targets come with §11. |
| 9 | Chatbot & Flow Builder | ✅ | React Flow builder (drag/drop, zoom, minimap, autosave, publish with validation, version history + restore, test mode chat simulator, per-node analytics with drop-offs). Triggers: keyword, first message, any message, campaign reply, button/list reply, webhook (token URL). Steps: message (text/template/media), menu (numbered-reply fallback), question + save to field/variable with validation, condition (variable/field/tag/business hours/time), update contact, wait, hand over (assign), HTTP request (public hosts only, response mapping), webhook out, AI reply (fallback until §10), jump to flow, end. Per-contact sessions, timeouts, escape keyword. Templates: lead capture, FAQ, appointment booking, order status. Plan gating (flow_builder/chatbot feature, max_flows). Real WhatsApp buttons are not used (unreliable on linked devices) — numbered menus instead. |
| 10 | AI features | ✅ (needs provider key) | Provider-neutral (Anthropic Messages API `claude-opus-5-5`, anthropic-version 2026-10-21, effort low; or OpenAI), plan-gated (`ai` feature) with monthly token limits (plans.max_ai_tokens_month / settings default) and per-call metering. Knowledge base: PDF/DOCX/TXT upload, public URL, pasted text → chunks (+ OpenAI embeddings when available; keyword retrieval otherwise — Anthropic has no embeddings API). AI auto-reply per number (persona, tone, language, instructions, confidence threshold → handoff to Live Chat; quiet for 30 min after a human reply). Writing assistant in Templates / Quick Send / Live Chat (improve, shorten, friendlier, formal, fix, Hinglish, translate). Contact chat summary. Flow AI node. Playground on /ai. Not exercised against a real provider (no key set). |
| 11 | Group tools | ✅ | Groups per number (name, members, admin flag) via engine; members drawer with names from contacts; save members to contacts with a tag (plan limit respected); CSV export; posts to groups now/scheduled/daily/weekly with per-group spintax and 15–45 s gaps (daily cap respected); create group from own contacts; edit name/description/photo (admins); add participants from own contacts (≤20 per request, 100/day per number, opted-out excluded, admin-only); invite link get/reset. |
| 12 | Number & profile tools | ✅ | Per-number Profile & tools page: WhatsApp profile (name, about, photo), Status posting now/scheduled (text/image/video, to all subscribed or a tag; opted-out excluded), health breakdown (disconnects, failure and reply rate), block list (block opts the contact out), chat export CSV; warm-up between the workspace's own connected numbers (gradual +25%/day, 9–21 IST, never anyone else; own-number chats stay out of contacts/inbox/automation). |
| 13 | Links, QR & widgets | ✅ | Click-to-chat links on `/c/{slug}` (wa.me + prefilled text) with click analytics (device, country via CDN header when present, referrer host, source link/qr/widget; bots excluded); QR designer (colours, logo, PNG/SVG, scans tracked via `?src=qr`); embeddable website widget `/w/{key}.js` (colour, side, greeting, agent name, mobile toggle, delay; settings JSON-escaped); public chat forms `/f/{slug}` (fields incl. custom fields, consent + honeypot, contact saved with opt-in + tag, then opens WhatsApp with a rendered message). Country is empty unless a CDN adds a country header (no GeoIP database on the server). |
| 14 | Developer API & webhooks | ✅ | `/api/v1` on loginapi.msgcrm.in: scoped revocable keys (SHA-256 stored, shown once, last used/IP), per-key per-minute limits, plan `api` feature + monthly call cap, Idempotency-Key (24 h replay, 409 on reuse), one JSON error shape. Endpoints: me, numbers (list/status/QR), messages (text/media by id or https URL/template/location/contact/poll/buttons-as-numbered-list; opt-out/caps/plan enforced), bulk (paced campaign), message status, contacts CRUD + tags, groups list/post, campaigns create/status, flow trigger. OpenAPI 3.1 at `/api/v1/openapi.json` + in-app docs with cURL/PHP/Node/Python samples. Webhooks: endpoints with event selection (message.incoming/status, number.status, contact.created, campaign.completed, flow.completed/handoff, form.submitted), HMAC signature, 5 retries with backoff, delivery log with replay, test ping. Real WhatsApp buttons/lists are not sent (unreliable on linked devices). |
| 15 | Integrations | ✅ | Integrations page: WooCommerce (order created / completed / cancelled, X-WC signature), Shopify (orders create / fulfilled / cancelled, abandoned checkout with delayed reminder cancelled by a later order, HMAC), generic webhook for Zapier/Make/Pabbly (phone/name/tags/template/text/vars), Google Sheets (Apps Script for new rows → contacts/messages and a doPost logger for MsgCRM webhooks). Per-event message rules (template or text with order variables), number choice, tag, create-contacts switch, event log. Plan `webhooks` feature required; opt-out honoured by the send job. Not exercised against real stores (no store credentials). |
| 16 | Billing & payments | ✅ | Billing page: usage meters, plans with monthly/yearly toggle, checkout by Razorpay (Orders API + checkout signature + webhook `/hooks/razorpay`, amount-checked, idempotent), UPI (dynamic `upi://` QR, UTR + screenshot → review), bank transfer (receipt → review), wallet (top-ups untaxed; pays plans/add-ons in one click). Coupons (percent/fixed, plan-limited, max uses, expiry). Add-ons: extra numbers / messages until renewal. GST tax invoices as PDF (CGST+SGST in-state, IGST otherwise; numbered per year). Admin: review queue with proof viewer, approve/reject with reason, manual payments, coupons, invoices. Renewal reminders 7/3/1 days (email + optional WhatsApp from a platform number), grace period then sending paused everywhere (engine, API, campaigns) with data kept; banner in app. Seat limit (max team members) enforced. Razorpay not exercised with real keys. |
| 17 | Reseller (full) | ✅ | Overview with revenue (6-month bars), usage vs pool, expiring/paused customers. Customers: create, suspend, plan + expiry per customer. Own plans (capped by the reseller's numbers/message pool, monthly/yearly) shown to its customers instead of platform plans. Own payment methods (UPI, bank, Razorpay keys encrypted, empty secret keeps old), own invoice profile/prefix; payments it collects are reviewed in its panel (approve/reject/proof/manual), invoices carry the reseller as seller; per-reseller Razorpay webhook `/hooks/razorpay/<slug>`. Branding (existing). Custom domains: TXT + CNAME/A verification (button + every 10 min), SSL hand-off via `scripts/provision-domains.sh` (root: certbot webroot, generated `reseller-<domain>.conf`, `nginx -t` before reload, rollback, reports back) + systemd timer — **not enabled on the live server** (certbot is not installed; aaPanel box) — see MORNING_REPORT. Fallback subdomain (existing). Reseller-branded billing emails with links on the reseller domain. |
| 18 | Reports & analytics | ✅ | Reports page (owners/admins): date range with presets (7/30/90 days, max 1 year), days bucketed in the workspace time zone. KPIs (sent, received, delivery/read/reply rate, new contacts, avg first response), messages per day (line), by number, sent by source (bar), campaign comparison, team performance (replies, chats, avg response, resolved), chatbot flow funnel, top words in incoming messages, keyword-rule hits, contact growth with opt-outs. CSV per section (formula-safe) and PDF summary. Warm-up traffic excluded. Report colours validated for light/dark (labels + tables back the light-mode contrast warning). |
| 19 | Notifications & onboarding | ✅ | Bell menu notices (in-app always) plus email and optional WhatsApp per user and kind (Settings → Notifications): number disconnected, campaign finished, payment received/approved/rejected, plan renewal/paused, contact import finished. WhatsApp copies go from the platform notification number (Admin → Settings → Payments, unset = off) to the user's own phone. Notices are written in each recipient's language and the workspace brand. Dashboard checklist from real data (number, contacts, template, campaign, auto-reply, team; hideable). First-login product tour (6 steps, skippable, shown once). Help centre: 105 beginner guides (English + Hindi, 203 screenshots) at /docs and in-app /help — see "Docs batch" below. |

## §2 Master admin panel
Done: sidebar (Overview, Users, Workspaces, Resellers, Numbers, Plans, Payments, Coupons*, Invoices*,
Settings, Email templates, Announcements, Audit logs, System); overview KPIs (MRR, workspaces,
connected numbers, messages today/month, sign-ups, pending payments) + charts + alerts; users
(filters, detail, verify single/bulk, suspend, set/generate password shown once, reset email, reset
2FA, plan/expiry, wallet credit, impersonate, soft delete, create user); numbers platform-wide + force
disconnect; plans CRUD with limits + feature toggles; settings tabs (general, SMTP + test email,
templates + preview, registration, WhatsApp, payments, AI provider, storage S3/R2, security incl.
force 2FA + IP allowlist, maintenance) stored in DB, secrets encrypted, runtime mail config incl.
queued mail; announcements (banner + notification by plan); system (Horizon, queues, failed jobs
retry, engine health, disk, DB, Redis, versions).
Coupons and Invoices were completed in §16.

## Batch A (2026-12-02): urgent checks, bug fixes, quick wins

| Item | Status | Notes |
|---|---|---|
| 1a Disk alert | ✅ | Not full (30 GB, 11 GB free). Alert read `disk_free_space('/')`, which PHP-FPM's `open_basedir` blocks (false → "0 GB"). Now measured on the app path; unknown = no alert. Nothing deleted. |
| 1b Test number | ✅ | Both screens were right at different times: a transient Baileys `stream:error` (500) at 21:51 UTC made the engine archive the session and stop retrying (re-linked at 03:49). Engine now retries 500s and archives only after 3 in a row without opening. |
| 2.1 Blank /media, /billing | ✅ | /billing: page prop `workspace` shadowed the shared prop (sidebar crash) → `subscription`. /media: React Compiler evaluated `renaming!.id` during render → `renaming?.id`. **Playwright smoke test** `tests/e2e/smoke.mjs` (every route + crawled detail/tab pages as customer, reseller, admin; fails on console errors, exceptions, 5xx, blank render). `scripts/deploy.sh` now runs `scripts/predeploy-check.sh` (PHP + engine tests, build, smoke in `~/dev` at the exact commit) before touching live; `SKIP_CHECKS=1` for emergencies. |
| 2.2 Campaign receipts | ✅ | Data was right; the page was stale (live events updated counters only, tables stopped polling on completion). Detail props reload on every live event; receipts update recipient rows (status incl. failed, number, sent/delivered/read); `Campaign::recount()` derives header, per-number and A/B stats from the same message/recipient rows; backfill migration. |
| 2.3 Card overflow | ✅ | `DetailList` (container-query label/value stacking, truncation + tooltip only when clipped, optional wrap) on campaign Setup, admin user details, contact fields, Live Chat contact pane; header stat cells truncate; grid cards `min-w-0`. |
| 2.4 Breadcrumbs | ✅ | Detail pages derive crumbs from props (`Page.layout = (props) => ({ breadcrumbs })`): Quick Send results under Quick Send (+ sidebar highlight via `navActive`), contact/template/flow/number/user/reseller names; back links = parent crumb. |
| 2.5 Milestone wording | ✅ | Removed "M7"/"coming soon" text (admin overview, plans, dashboard AI card → real AI features, unused coming-soon page, translations, comments). Pending payments KPI is real (proofs awaiting review). |
| 3.6 Nav highlight | ✅ | `.nav-item` style: tinted pill + 3px bar + bold + coloured icon (sidebar, admin/reseller sidebars, settings nav, page tabs incl. Links & QR, Developer, Automation, Contacts, filters). |
| 3.7 Live Chat notifications | ✅ | Web Push (service worker `/sw.js`, VAPID keys in Admin → Settings → Push notifications with Generate), installable PWA (`/manifest.webmanifest`, icons via `scripts/make-pwa-icons.mjs`), synthesised sounds (chime/pop/ding/bell), unread count in tab title + favicon badge, per-user scope all / assigned / mentions (+ @mentions in notes), friendly opt-in card in Live Chat (no prompt on load), Settings → Notifications → Live Chat alerts (test push, install app). Push skipped when a focused window is visible. |
| 3.8 API Playground | ✅ | Developer → Playground (endpoint list from OpenAPI, key + number pickers, real request run internally as the key, status/JSON/timing/headers, cURL/PHP/Node/Python), Request log (last 100 per key, API + playground), Webhook tester (signed sample per event to a saved endpoint or any public URL; SSRF-guarded). |
| 3.9 Roles & permissions | ✅ | Platform: super admin, sub-admins with custom roles (per-module view/manage checkboxes), promote/revoke, make/revoke reseller, last super admin protected, all audited; admin sidebar shows granted modules only. Workspace: owner/admin/agent/**viewer**, per-module matrix (owner-editable, audited), enforced per route (GET = view, changes = manage), sidebar hides modules without view. |
| 3.10 Interactive templates (beta) | ✅ | Reply buttons, link/call buttons, lists; engine sends native-flow interactive + ALWAYS a text fallback (numbered options, links, phone numbers); groups/status get the fallback; tapped replies arrive as text. Builder warns, recommends Polls (one-click switch), previews both versions. |

Tests: PHP 374 (was 318), engine 51 (was 48), smoke 99 pages × 3 roles. Screenshots (light + dark): `docs/screenshots/batch-a/`.

## Batch B (2026-12-02): CRM core

| Item | Status | Notes |
|---|---|---|
| 1 Pipeline | ✅ | Sidebar "Pipeline" (after Contacts). Multiple pipelines, stages with colour, probability %, open/won/lost type; default "Sales" seeded on first use. Deals separate from contacts (title, ₹ value / workspace currency, expected close, probability override, owner, source, tags, company, line items qty × price − discount + GST, notes, tasks, files, configurable won/lost reasons). Kanban: drag & drop (keyboard 1–9), column count + ₹ total + weighted ₹, cards with avatar, value, close date (red when past), owner, last WhatsApp message, overdue-task badge; actions: WhatsApp chat drawer (live), call, add task, move stage, won/lost with reason. List view: filters (owner, stage, status, value range, close dates, tag, source, overdue tasks), sort, saved views, bulk owner/stage/tag/delete, CSV export. Deal page: stage path, timeline (activity, notes, tasks, WhatsApp messages, payments, automations), line-item editor from the product catalogue, files, payments, contact CRM card. Products (name, SKU, price, GST %, image). Quotation PDF (logo from media library, billing-profile GSTIN, items, totals, terms) + "Send on WhatsApp" (PDF saved under deal files). Stage automations on entering a stage: send template, assign owner (member or round robin), create task, add tag, sequence (delayed templates, cancelled when the deal leaves the stage), webhook out (public hosts only). Reports: value by stage, 12-month forecast (weighted + won), win rate, average deal, cycle length, by owner, by source, lost reasons. Webhook events deal.stage_changed / deal.won / deal.lost. Plan feature `crm_pipeline` (granted to all existing plans by migration; workspaces without a plan keep it). Permission module "Pipeline & deals" (agents manage, viewers view). |
| 2 Contacts | ✅ | 360° contact page: header (avatar, phone, stage, score badge, owner, company, source) + quick actions (chat drawer, new deal, add task, add note, call); tabs Timeline (messages, notes, tasks, deal events), Deals, Notes, Tasks, Campaigns, Files, Fields, Messages, Audit. Lead score 0–100 from configurable rules (replied, replied in 7 days, link/QR/widget, form, open deal value, quiet-period penalty) with hot/warm/cold; updated on incoming messages and deal changes, nightly `crm:recalculate-scores`. Lead source set automatically (form, import, API, campaign, group, manual; incoming first message matching a click-to-chat link's prefilled text → link / QR / widget from the latest click). Companies list (link contacts from their company text, GSTIN). "My tasks" (overdue / today / upcoming / done; team view for managers) with reminders (`crm:tick` every minute → bell + push; email off by default for tasks). Smart filters (hot/warm leads, no reply in 7/30 days, no deal, open deal, overdue tasks, opted out, source, company, sort by score). Saved views private or shared (sharing: owners/admins). Bulk edit company / linked company / source / any custom field. Export with column picker as CSV or XLSX. Duplicates + merge (existing). |
| 3 Live Chat CRM | ✅ | Right panel = editable CRM card (stage, owner, company, tags, custom fields, score, open deals with create + move stage, tasks, contact notes). Statuses open / pending / snoozed (presets or date/time; `crm:tick` and new messages wake them) / resolved; star; transfer with note (push to the new agent); round-robin auto-assignment of new chats to available members inside their working hours (availability toggle in Live Chat, hours per member in Team & settings). Internal notes with @mentions (push), quick replies with {{variables}}, templates, media, AI "suggest reply" (knowledge base aware) and per-message translate when an AI key is set. SLA: first-response and resolution targets, countdown/overdue badges, "Overdue" view. CSAT: optional 1–5 question after resolve, rating stored (chat stays resolved), thank-you reply, distribution in Team & settings. Filters (status, view incl. starred/overdue, assignee, number, label) + saved views; bulk assign / resolve / label / star. Agent report: chats handled, replies, first response, % within SLA, resolution time, resolved, CSAT, open. |

Tests: PHP 397 (Batch A ended at 374), engine 51, smoke 109 pages (now also opens a chat; plan-locked pages count as failures). Screenshots (light + dark): `docs/screenshots/batch-b/`. Demo CRM data for dev: `App\Support\Crm\DemoCrm` (called by `msgsaas:dev-seed`).

## Branding (2026-12-02): MsgCRM brand kit

✅ Brand kit in `public/brand` (from msgcrm-brand-kit.zip). Platform defaults (Admin → Settings → General shows them; uploads override; resellers keep their own branding and never see MsgCRM assets): horizontal logo light/dark in sidebars and headers (icon when the sidebar is collapsed), stacked logo on login/sign-up, `favicon.svg` + `favicon.ico`, apple/PWA icons from the kit (maskable + badge regenerated from the icon), og:image + Twitter card, PNG logo in emails (published mail views, branded button colour) and on platform invoice PDFs; quotations keep the customer's own logo plus a small "Created with MsgCRM" footer. Name "MsgCRM" everywhere (APP_NAME, manifest, titles; stored settings migrated). Theme: primary #16BF8B (hover #058515), lime #8EE500 / #C6F135 replaces the violet AI accent (dark ink text on lime fills), ink #0A1F1A dark base, text #202123, Plus Jakarta Sans (self-hosted via @fontsource). WCAG AA: `scripts/contrast-check.py` checks every text/background token pair in both themes (fixes: brand text #046b12 and focus rings #058515 in light mode). Screenshots: `docs/screenshots/branding/`.

## Batch C (2026-12-02)

- ✅ **0. SMTP with cached config:** `SettingsSchema` read `.env` MAIL_* through `env()`, which is null once config is cached; the fallbacks now live in `config/msgsaas.php` (`env_defaults`). Found and fixed a worse side effect: `config:cache` booted `RuntimeConfig` and wrote the decrypted SMTP password (and every DB setting) into `bootstrap/cache/config.php`. `RuntimeConfig::apply()` is now skipped while building the cache (`runningConsoleCommand('config:cache','optimize')`); runtime + queue workers still load mail settings from the DB (verified on dev with `config:cache` and a real queue worker).
- ✅ **1. Panel switcher:** `panels` shared prop (workspace / reseller / admin) → top-bar pill with dropdown (admin violet, reseller blue, workspace green; hidden with one panel), the same list at the top of the profile menu and in ⌘K, "Back to app" at the top of admin/reseller sidebars, `users.last_panel` remembered (`RememberPanel` middleware, not while impersonating) and used by the login response (intended URL first).
- ✅ **2. Failed job:** `SendChatPush` failed with a TypeError: web-push v11 takes a PSR-18 client as its 3rd argument (it used to be the timeout). Fixed (Guzzle client with timeouts) + regression test that builds the real client. The stale job is cleared after deploy (re-sending an old chat push would only confuse). The overview alert now shows the job and its error and links to System → Failed jobs (anchor) with Retry all / Clear all; the 2FA alert opens the Enable 2FA flow directly (`?setup=2fa`).
- ✅ **3. Gallery:** `gallery_items` (synced from `GalleryCatalog`, never overwriting admin edits): 71 templates (15 industries × use cases, 10 festivals, polls and numbered menus) each in English, Hindi and Hinglish with `{{variables}}` and image/video/document placeholders; 8 flows (lead capture, appointment, order status, FAQ, feedback/CSAT, catalog menu, support ticket, event registration) in EN + HI. `/templates/gallery` (search, industry / use-case / format filters, language switch, WhatsApp preview, "Use template" → My templates; media templates open the editor prefilled). Flow gallery tab ("Use flow" → draft, plan-gated). Admin → Template gallery: add / edit / hide, sync built-ins (`msgsaas:gallery-sync`).
- ✅ **4. Groups:** engine forwards participant changes for every group and messages only for watched groups (moderation or keyword replies on; watch list re-sent on connect and every 10 min). Join/leave tracking + daily stats + growth chart; debounced welcome with @mentions; moderation when our number is admin (link allow-list deletes, spam words warn then remove, admins exempt, moderation log); keyword auto-replies per group (5-min cooldown per rule); promote / demote / remove; announce + locked settings; name/description/photo; posts with chosen random pause and a per-number group daily cap (pauses until tomorrow); export one group or all groups deduplicated (CSV/XLSX, groups column, background job); save members as contacts (tag + source "group").
- ✅ **5. Channels:** what Baileys 7 supports: create, add existing by link (role read from WhatsApp), edit name/description/photo, post text/image/video/link now, scheduled or daily/weekly, follower count (+ history), reactions and views of recent posts. The UI says clearly that follower lists are not available from WhatsApp, so they cannot be exported.
- ✅ **6. Exports:** one framework (`App\Support\Exports`): deals, group members, campaign recipients + summary sheet, chat transcripts (PDF/TXT), audit logs. ≤5,000 rows download immediately; larger ones (and all-groups exports) run as `RunExport` jobs → bell notification → `/exports/{id}/download` valid 24 h (hourly prune). My exports page.
- ✅ **7. Public docs:** `/docs` (searchable help centre, EN/HI via `?lang=hi`, one page per article) and `/docs/api` (endpoints with cURL/PHP/Node/Python, authentication, webhooks with signature + retry schedule, rate limits). The in-app Help page uses the same `HelpArticles` source. `/sitemap.xml` (hreflang EN/HI) and robots.txt allow /docs.
- Tests: PHP 440+, engine 56, smoke 139 pages. Screenshots: `docs/screenshots/batch-c/`.

## Batch D: Admin UI v3 + platform operations (2026-12-02)

Admin uses the MeAPI-family green/ink theme everywhere, with violet only on the "Admin" badge/pill. Chart colours come from validated light/dark tokens (`--series-1..5`, `--series-other`); every chart has a table view.

- ✅ **1. Command centre** (`/admin`):
  - Date-range picker drives the whole page.
  - 11 KPI tiles with sparklines and % change vs the previous period: MRR, ARR, revenue, paying, trials, churned 30d, connected numbers, messages today/period, sign-ups, proofs to review, plus trial→paid.
  - Definitions: revenue = approved non-wallet payments; MRR spreads each plan payment over the month or year it covers.
  - Charts: 12-month MRR, revenue by method, messages/day by source, plan-mix donut, and the sign-up → connected → first campaign → paid funnel.
  - Deferred live panels (skeletons while loading): engine status per number, server CPU/memory/disk (sampled every minute by the scheduler, since FPM can't read /proc), queue + failed jobs, version/commit/deploy time (deploy.sh writes `storage/app/deploy.json`) and the latest backup.
  - Lists: top workspaces by messages and by revenue, trials ending in 3 days, payments to review, latest sign-ups, recent activity.
  - Alerts: abuse flags, tickets past SLA, memory, failed jobs, admin 2FA.
- ✅ **2. 360° pages:**
  - User page tabs: profile, roles, workspaces with usage bars, reseller, plan/expiry, payments + invoices, numbers with health, login history (IP, device and location from proxy headers only; nothing is sent to outside services), active sessions with revoke one / revoke all (Redis session destroyed and remember-token rotated), audit trail, internal notes (pinnable), and tags.
  - Quick-actions bar: reset email, set password, impersonate, sign out everywhere, suspend, delete.
  - Workspace page: members, numbers + health, usage vs limits, campaigns, billing, wallet ledger with credit/debit + reason, add-ons, and per-workspace feature/limit overrides (enforced by every feature gate).
  - Workspace suspension: "suspend sending only" (campaigns pause, Quick Send/API/automations refused; Live Chat keeps working) or "suspend fully", plus an hourly throttle.
  - ⌘K in admin searches users, workspaces, numbers, payments and invoices, filtered by the sub-admin's modules.
- ✅ **3. Billing ops:**
  - Payments review mode: queue + proof preview side by side, duplicate-UTR warning, payer history, keys J/K/A/R/O.
  - Subscriptions (active/trial/past due/expired/suspended) with bulk extend and change plan, both with a reason in the audit log.
  - Revenue page: by month, plan, reseller and method; GST summary (CGST/SGST/IGST by month, CSV/XLSX); invoice register export; coupon analytics.
  - Wallet adjustments require a reason.
- ✅ **4. Resellers:**
  - List with revenue, customers, numbers and usage vs limits.
  - Detail page: customers, their plans, payments, domains (DNS/SSL status), branding preview, notes.
  - Commission rate is credited automatically on approved payments the platform collected. Commission/credit ledger with payouts (super admin only).
  - Suspend with a choice: customers keep working, or customer workspaces pause and the domain shows "unavailable". Reactivating restores only what the suspension paused.
- ✅ **5. Support:**
  - Customers open tickets from Help / user menu → Contact support (category, priority, attachments) and follow them at `/support`.
  - Admin inbox: views open/mine/unassigned/past SLA/pending/resolved/with resellers, assign, status, priority, internal notes, canned replies, SLA (urgent 2 h / high 8 h / normal 24 h / low 72 h).
  - Notifications go both ways by email + bell (new `support` notification kind).
  - Reseller customers' tickets go to the reseller panel first, with "Escalate to platform".
  - Impersonation now requires a reason; the banner shows who, since when and the reason, and has Exit (back to the user's page).
  - Announcements: targeting by plan / reseller / role, scheduling, banner or one-time modal or none, and a "What's new" changelog with an unread dot.
- ✅ **6. Health & safety:**
  - Numbers monitor: at-risk filter (health < 60, or connected but silent for 15 min), disconnect-reason chips, bulk "notify owners" (one notice per workspace).
  - Abuse & safety: flags for failures ≥ 20%, opt-outs ≥ 10 or ≥ 3%, or 5× the 7-day volume, each with actions warn / throttle / pause sending / mark reviewed. Every action writes a note and an audit entry.
  - Backups page (super admin only): last backup time/size, "Run backup now" (queued job running `scripts/backup.sh manual`), and DB download (password re-check → staged file → single-use link valid 1 h for the same admin, audit-logged).
  - `robots.txt` and `sitemap.xml` are generated per domain. Reseller domains list their own sitemap; the API host disallows everything. Settings add an indexing switch and extra rules.
  - Removed the static `public/robots.txt`; nginx `location = /robots.txt` now falls through to Laravel (login + loginapi vhosts, repo copies updated, live backups in `~/backups/vhosts/`).
- ✅ **7. Admin UX:**
  - Grouped admin nav.
  - Dense DataTables (column picker, saved views, CSV, J/K/Enter/X keyboard nav), sticky filters, quick-look drawer on Users.
  - Every destructive admin/reseller action uses a confirm dialog stating the consequence (16 `window.confirm` calls replaced), and each writes an audit entry.
  - Empty states and skeletons; dark mode checked on every new screen.
  - New permission modules `revenue`, `support`, `safety`. Backups are super-admin only. Every new route is covered by the non-admin sweep and sub-admin view/manage tests.
- Dev only: `msgsaas:dev-seed` adds 12 months of payments/invoices, proofs to review, tickets, a changelog and login history.
- Tests: PHP 468 (parallel), engine 56, smoke 152 pages. Hindi added for every new string.
- Screenshots: `docs/screenshots/batch-d/` (light + dark; `full/` = full-page).

## Fix: settings forms (2026-12-02)

- ✅ **Admin → Settings:**
  - Every card on General (Brand, Support & legal, Search engines, Regional) and Payments (Razorpay, UPI, Bank, Invoices, Manual) is its own form.
  - Each Save posts `section` and only that card's fields; the server validates only those (`SettingsController::SECTIONS`).
  - Root cause of the "must be an image" error: logo/favicon fields started with their saved URL, which was posted back on every save. File fields now start empty and are validated only when a file is uploaded (`exclude` otherwise).
  - The robots settings from Batch D had no validation rules, so they were silently not saved; fixed.
- ✅ **Uploads** (`App\Support\Uploads\BrandImage`, shared by admin + reseller branding):
  - Logos accept PNG/JPG/WebP/SVG; favicons accept PNG/ICO/SVG.
  - The type is read from the file's bytes. ICO uploads previously failed because Laravel's `image` rule excludes them.
  - `SvgSanitizer` uses an allow-list of elements, strips scripts, event handlers, `javascript:`, external href/url()/@import, xml-stylesheet and foreignObject, and rejects DOCTYPE/entities (XXE) and broken XML.
  - The page shows the accepted types under each field.
  - Reseller emails skip SVG logos, since Gmail and Outlook don't display them.
  - The platform favicon tag now declares the real file type; it used to always say SVG.
- ✅ **Support WhatsApp** must be a phone number with country code (10–15 digits, no leading 0). It is stored as `+<digits>`.
- Other settings forms checked: workspace settings have no file fields; support/media/AI/billing/import uploads start empty and only send a chosen file.
- Tests: `tests/Feature/Admin/BrandingUploadsTest.php` (sections without files, phone, PNG/SVG/ICO, malicious SVG, XXE, reseller, favicon type). PHP 481.

## Email & PDF logos as PNG (2026-12-02)

- ✅ **Platform emails and PDFs** use the brand-kit PNGs (`/brand/png/msgcrm-logo-1600w.png`, or `msgcrm-logo-dark-1600w.png` via `emailLogoUrl(dark: true)` for a dark header; today's emails are light-only).
  - The URL is absolute, built from `APP_URL`, so queued mail works without a request.
  - Invoice and transcript PDFs embed the same PNG as a data URI.
  - If an admin uploads a custom logo, its PNG/JPG is used, or the PNG copy of an SVG/WebP upload.
- ✅ **Reseller SVG/WebP logo → PNG copy** on upload (`GenerateEmailLogos` job on Horizon, since PHP-FPM can't start processes):
  - SVG goes through `scripts/svg-to-png.mjs` (`@resvg/resvg-js`, 160 px high); WebP goes through GD.
  - The copy is stored as `reseller_brandings.logo_png_path` (platform: `general.logo_light_png` / `general.logo_dark_png`).
  - Old copies are deleted when the logo changes or is removed.
  - If conversion fails, the upload still works and emails show the name as text (logged).
- Tests: `tests/Feature/EmailLogoTest.php` (kit URLs, rendered mail header, PDF data URI, platform + reseller SVG/WebP copies, cleanup, failure fallback). PHP 485.

## Reseller email logos from their own domain (2026-12-02)

- ✅ Reseller email logos load from the reseller's domain only when `ResellerDomain::servesHttps()` is true:
  - DNS verified;
  - certificate provisioned (`ssl_status = active`);
  - a real TLS check (`SslChecker`: SNI, chain and host-name verification) found a valid certificate with at least 7 days left, so failing renewals fall back before expiry.
- Otherwise the logo loads from `login.msgcrm.in`, and with no logo the email shows the reseller's name as text.
- `domains:check-ssl` runs hourly for verified domains (also `domains:check-ssl <domain>`) and right after `domains:mark … active`. It stores `ssl_valid_until`, `ssl_checked_at` and `ssl_check_error` without touching the provisioning status.
- Tests: `tests/Feature/Reseller/EmailLogoDomainTest.php`, one per case (valid domain; none; unverified; pending/issuing/failed; never checked; expired / under 7 days; failed check; several domains; no logo → name; command and mark; real probe failure). PHP 500.

## Launch readiness (2026-12-02)

| # | Item | Status | Notes |
|---|---|---|---|
| 1 | Number detail v2 | ✅ deployed 6c58d2b | See below. |
| 2 | What's new | ✅ live | "MsgCRM 1.0 is here" published through the Announcements model + audit, like the admin form (live entry #1). Changelog only, no banner. Direct customers only (`reseller_ids [0]`), so reseller customers never see MsgCRM branding. |
| 3 | Off-server backups | ✅ deployed 3d66379 · ⏳ bucket | See below. Needs your bucket and the key saved offline (go-live checklist). |
| 4 | Alerts | ✅ deployed 28233c7 | See below. |
| 5 | Load test | ✅ dry run (stopped at 2,843 / 10,000 by the owner) · ❌ live 20 and realistic-gap runs cancelled by the owner | Results in `docs/LOAD_TEST.md`. New permanent rule (PLAN §10): no real test sends without approval; load tests only in dry-run mode and never on this shared server. |
| 6 | Security review | ✅ | `docs/SECURITY_REVIEW.md`: H1 + M1–M4 + L1–L4, L6, L8 fixed, with tests. Firewall/SSH/DB-user decisions are on the go-live checklist. |

### 1. Number detail v2

- **Data**:
  - `wa_number_events`: connected / reconnecting / disconnected / logged_out / paused / resumed, recorded from engine callbacks. Earlier audit entries were backfilled.
  - `wa_numbers.first_linked_at`, `sending_paused_at` and `wa_profile` (name, About, business/personal + category, read from the engine on connect and at most every 6 h).
  - The engine `/profile` now reports `business` from the phone's platform (`smba`/`smbi`) or a business profile.
- **Page**:
  - Identity.
  - Connection: uptime 24 h / 7 d from events only (shows "tracked since" when history is partial), drops this week, last disconnect reason, session age, timeline.
  - Health score with each factor's points and tips.
  - Capacity: hourly/daily bars, queued in campaigns, next send slot (gap, cap or paused), warm-up progress.
  - 7-day small multiples (sent, delivered %, read %, replies, failed; table view) and best reply hours (30 d).
  - Activity: campaigns, open chats, groups, channels, flows.
  - Risk signals: volume spike, opt-outs, blocks, cap reached, failures, unstable connection.
  - Actions: pause/resume sending, reconnect, caps, Live Chat filtered to the number, logs drawer, click-to-chat QR (wa.me).
- **Cards** show uptime 7 d, drops this week, the daily-cap bar, a paused badge, and Chats / Pause in the menu.
- **Pause sending** is enforced in the engine client: campaigns fail over to other numbers or wait, and Quick Send, API, automations, group/status/channel posts and warm-up all stop. Replies typed in Live Chat still go out.
- **Fixes found later and deployed with item 6**:
  - the Chats link went to `/inbox` (404); it now goes to `/live-chat?number=`;
  - number photos were 404 on live, because of the public-disk folder permissions.

### 3. Off-server backups

- **What**:
  - full DB dump (with `wa_sessions`/`wa_session_keys`);
  - a separate auth-state dump;
  - `.env` + `engine/.env`;
  - incremental uploads from `storage/app`.
- **Encryption**: every file is AES-256-CBC (`openssl enc`, PBKDF2-SHA256, 200k iterations) with `BACKUP_ENCRYPTION_KEY` from `.env`. An encrypted manifest holds the SHA-256 of every file and row counts.
- **Storage client**: own SigV4 S3 client, checked against the AWS documentation test vector. Works with R2, B2 and S3.
- **Retention**: 7 daily, 4 weekly, 3 monthly. Media deleted locally is removed remotely after 30 days.
- **Admin → Backups → Remote storage**: settings (secret encrypted, kept when left empty), Test connection (write / read back / list / delete), Run now (queued), runs table, and the key shown once after a password check (audited; fingerprint after that).
- **Monitoring**: last success on the command centre, a danger alert after 26 h without success, a warning while it isn't set up. Scheduled daily at 21:40 UTC (03:10 IST) with `--if-configured`.
- **Restore**: `scripts/remote-restore.sh` (curl `--aws-sigv4` + openssl + php; works without the app) and `docs/RESTORE.md`.
- **Restore drill**: live backup → `msgsaas_dev`. All checksums matched, the 10 manifest row counts matched exactly, and the restored WhatsApp creds decrypted with the restored engine key. The dev DB was put back afterwards.
- **Live**: `BACKUP_ENCRYPTION_KEY` was created (fingerprint `8afa90acbdbc`) and has not been shown yet.

### 4. Alerts

- **Checks**: `platform:watchdog` runs every minute and covers:
  - site/API (through local nginx), engine and queue stuck (each must fail twice in a row);
  - failed-job spike, disk %, numbers down for more than N min (deliberate logouts and QR timeouts excluded);
  - local + remote backups;
  - SSL for the app, API and extra domains (default `msgcrm.in`).
- **De-duplication**: by key, with reminders every 6 h, a "✅ Resolved" message, and blips never sent.
- **Channels**: email (Alerts tab list, else all super admins), WhatsApp from the platform alerts number to your phones, and Web Push to super admins.
- **Settings**: Admin → Settings → Alerts (thresholds + Send test alert). Active alerts also show on the command centre.
- **Monitoring**: `/health` (DB, Redis, engine; 200/503, cached 15 s) and `docs/MONITORING.md` (UptimeRobot / Better Stack steps for `/health` and `https://msgcrm.in`).
- **Fix**: on live, `/health` wrongly reported Redis down. Redis returns `"1"` as a string, so the probe value is now the string `'ok'`. Deployed with item 6.

### Incident during the load test (12:24 UTC)

- **What happened**: the kernel OOM killer killed **MariaDB**. This 6 GB server has no swap.
  - Memory in use: other Claude sessions (about 2 GB) + the load-test stack + a `tsc` type check (820 MB) that I ran at the same time.
  - mysqld_safe restarted it in about 5 s.
- **Effect on MsgCRM**: none lasting.
  - PM2 restarted Horizon and the engine, and the test number reconnected at 12:24:12.
  - 0 failed jobs.
  - No false alerts went out: the watchdog's twice-in-a-row rule held.
- **SMMstarz**: two tables (`newdb1.sp_options`, `sp_accounts`) were auto-checked on restart. Please verify them (I have no access to that DB, by design).
- **Mitigation**:
  - The server is an unprivileged LXC container, so MariaDB's OOM score can't be lowered and swap can't be added.
  - Instead, the deploy gate and the deploy's npm builds now run with `oom_score_adj=900`, so the kernel kills a build, not the database.
  - The load-test stack ran with 900 from then on.
  - Recommendation: more RAM, or swap from the host provider.

### Memory limits (after the incident)

- Per process: four Claude CLI sessions use about 1.8 GB. MsgCRM uses about 820 MB in total, MariaDB 390–900 MB, `www` PHP pools 1.4 GB, rspamd 480 MB, the msg.msgcrm.in node app 190 MB.
- Applied to MsgCRM only:
  - cgroup caps: `msgsaas-php-fpm` MemoryHigh 600M / MemoryMax 900M; `pm2-msgsaas` 1G / 1300M;
  - FPM `pm.max_children` 20 → 10;
  - Horizon production workers 10 → 4;
  - Reverb restarts at 256M.
- Documented in `docs/SERVER_SETUP.md` ("Memory limits").
- SMMstarz and msg.msgcrm.in: errors only between 12:24:05 and 12:24:07 (12 and 8 entries); none since; no 5xx since.

## UX batch: variables helper + simpler automation (2026-12-02)

- ✅ **One message box everywhere** (`components/messaging/message-editor.tsx`): Quick Send, campaign composer (+ drip steps), templates, keyword/auto replies, welcome / away / holiday / missed call, chatbot flow nodes, group posts + group welcome, channel posts, pipeline stage automations (new "Send WhatsApp message" action), scheduled / recurring and birthday messages, Live Chat quick replies, CSAT messages, store-integration messages.
  - Toolbar: bold, italic, strike, monospace, emoji, **All variables**, **Spin**, **Preview**.
  - Chips row under the box (most-used first, learned per browser); click inserts at the cursor, copy icon copies.
  - "All variables" panel: searchable, grouped Contact (incl. every custom field) / Business / Date & time / Deals & billing / Campaign / Links, each with description + example; explains `{{first_name|there}}` fallbacks and spintax.
  - Typing `{{` opens autocomplete (arrows / Enter / Tab / Esc; prefix matches first).
  - Spin helper inserts `{a|b|c}` and previews variants (server-rendered, with "up to N different messages").
  - Live preview with a real contact picked from a dropdown; placeholders moved to a hint line under the box.
  - Unknown-variable warning in the box; on save the server refuses unknown variables for Quick Send, campaigns (text + drip steps), rules, welcome/away/holiday/missed-call and schedules. Templates only warn (API / store integrations can fill their own variables).
- ✅ **One renderer server-side**: `Variables` (catalog + lazy values: a value is only queried if the text uses it) behind `TemplateRenderer`. New: last/full name, city, stage, tags, owner, business name/WhatsApp/website/support email/address, today/tomorrow/day/time/greeting (workspace time zone), deal title/value/due date, invoice amount, payment link, coupon code + offer end date (campaign fields), click-to-chat link, form link, opt-out text. Phone mocks in Quick Send / campaigns now use the server preview too. Endpoints: `GET /messaging/variables`, `POST /messaging/preview`, `GET /messaging/sample-contacts` (Contacts permission; never send).
- ✅ **Settings → Business details** (`workspaces.business`), audit-logged, owners/admins only.
- ✅ **Automation redesign**: tabs Keyword replies · Welcome & away · Schedules · Flows · Recipes (old URLs redirect).
  - Rule builder WHEN (keywords / any message / new contact's first message / chat resolved, numbers) → IF (has tag / doesn't have tag / stage is / during or outside business hours) → THEN (several actions: reply text, reply template, start flow, add tag, move stage, assign agent, notify me, webhook, opt out / in), with a live plain-English summary and help tooltips on every field.
  - "Reply only once every [always / 1 h / 6 h / 1 day / custom]", "Don't run other rules after this one", drag-to-reorder (priority stored behind the scenes; Move up/down in the menu too).
  - Rule cards: on/off, fired count (7 days, `keyword_rules.daily_hits`), last triggered, edit / duplicate / delete.
  - **Test it**: sample message + contact (+ event) → which flow/rule fires, rendered replies, skipped actions (cooldown/opt-out) and the welcome/away fallback. Nothing is sent or counted.
  - Recipes: price questions, welcome new contacts, away after hours, catalog on "menu", tag hot leads, human hand-off, opt-out words, review request after resolve, birthday wish.
  - Migration converts existing rules to steps (legacy columns kept and mirrored, so an older build still replies).
- Fixes found on the way: campaign drip steps could be saved out of order when templates and text were mixed (`validated()` rebuilds arrays in rule order).
- Hindi: 339 new strings. Tests: PHP 564 (new `VariablesTest`, `RuleBuilderTest`, campaign/quick-send/stage cases).
- Screenshots: `docs/screenshots/batch-e/` (light + dark).
- Deployed 76d0838 (2026-12-02 15:33 UTC): migration ran, both live rules converted to steps, /health ok, test number reconnected.

## Docs batch: beginner help centre (2026-12-03)

- ✅ **Content**: 105 guides × English + Hindi in `resources/docs/{en,hi}/<slug>.md` (front matter + Markdown), 12 sections (`resources/docs/sections.json`): Getting started (6-step path + pairing code), Contacts & CRM, Pipeline & sales, Messaging & campaigns (full variables table), Live Chat, Automation & chatbots (every flow node), Numbers/groups/channels, Links/QR/website, Developers & API (cURL/PHP/Node/Python, webhook signature checks, error codes), Account & billing (UPI step by step), Reseller guide, FAQ & troubleshooting.
  - Every guide: What this does · Before you start · Steps · Check it worked · Tips & common mistakes (ban-safety warnings where sending is involved) · Next; estimated minutes + level badge. Format rules: `resources/docs/README.md`.
  - Written by checking the code; gaps found are listed under "Found while documenting".
- ✅ **Engine** (`App\Support\Docs\HelpCentre`): Markdown → safe HTML (CommonMark + GFM, raw HTML escaped), heading ids + table of contents, callouts (`> [!TIP|NOTE|WARNING]`), lazy sized zoomable images, `:app` → brand name, `/docs/x` links rewritten for in-app Help and `?lang=hi`, search (title/keywords/summary/body, Hindi + Hinglish keywords), content checks (`HelpCentre::problems()`).
- ✅ **UI** (`components/docs/help-centre.tsx`): one view for public `/docs` and in-app `/help/{slug}`: search with live results, sidebar by section, "On this page", Getting started "Step N of 6" with mark-as-done (browser), click-to-zoom screenshots, copy buttons on code, was-this-helpful (+ optional comment), Contact support (ticket / WhatsApp / email), EN | हिन्दी toggle (`?lang=` on /docs and /help), noscript HTML for crawlers, sitemap lists every guide in both languages.
- ✅ **Admin → Help centre** (new admin module `help`): every guide with votes and comments (least helpful first), edit per language with preview, hide, reset to the file (`help_article_overrides`); feedback in `help_feedback` (one vote per visitor per guide).
- ✅ **Screenshots**: 203 WebP (desktop 1280 light, a few mobile 390) in `public/docs-img/<section>/`, alt text in both languages. Regenerate with `node scripts/docs-screenshots.mjs [section,…]` (DEV app only; specs in `scripts/docs-shots/*.json`). It runs `php artisan msgsaas:docs-demo` first (DEV-only demo data for Patel Sweets, all inert: sent/paused/cancelled), masks phone numbers (`+91 98XXX XX210`) and dev e-mails, draws the highlight, and blocks any request that could send/pay/approve/delete. Run one section at a time on this server (memory). The emoji font for the bot lives in `~/.local/share/fonts` (msgsaas only).
- Tests: PHP 569 passing (docs tests rewritten: every guide complete in both languages, safe rendering, search, feedback, admin edit/hide/reset, in-app links). Smoke crawl: 517 pages, no page errors (a second run was cut short by the browser being killed for memory).

### Found while documenting (not fixed in this batch)

- Live Chat at 1280 px: the list header (filters, Select, Views) is wider than its pane and the chat pane covers the **Select** button.
- Quotation PDF reads `billing_profile['name']`, Billing saves `legal_name` → legal name never used.
- Contact export: phones become `'+91…` (formula guard adds an apostrophe to the leading `+`).
- Contact merge leaves deals and campaign recipients on the deleted contact.
- Billing: a pending payment can't get its UTR later; a rejected one can't be resubmitted from the page (backend allows it).
- Users can't add their own phone number (Notifications page tells them to do it in Profile; no field there).
- START only re-subscribes keyword opt-outs; the rule builder hint says "until they send START" for rule opt-outs too.
- White-label leaks: `X-MsgCRM-Signature` header, `MsgCRM-Webhooks/1.0` UA, "Hello from MsgCRM" ping, `_msgcrm-verify` TXT name, MsgCRM in the Sheets script.
- Webhook tester sample uses `data.body`; real incoming events send `data.text`.
- Smaller gaps: no UI to remove contacts from a static segment or edit a segment; contact-tab quick tasks never remind; quick replies can't be edited; CSAT thank-you text not editable; flows can't be deleted/duplicated in the UI; integrations have no on/off switch; product tour can't be restarted; hidden checklist can't be brought back.
- Not screenshotted: the UPI QR + UTR form (opening it creates a pending payment) — described in text.
- Hindi guides reuse the English-UI screenshots; screenshots show the MsgCRM brand also on reseller domains.
- Dev data: plan "Growth" now has `flow_builder`, `ai`, `group_tools` (dev DB only; also affects 3 other dev workspaces on that plan).


## Lead intake for the marketing site (2026-12-03)

- ✅ **Endpoint** `POST https://loginapi.msgcrm.in/api/public/leads` (contract: `docs/MARKETING_LEADS.md`). Own CORS allowlist (`PublicApiCors`, default https://msgcrm.in + https://www.msgcrm.in; preflight 204 / other origins 403). Laravel's global CORS now covers only `api/v1/*` (still any origin there).
- ✅ **Checks** (`App\Support\Marketing\LeadIntake`): honeypot `hp` (silent), per-IP limit (10/h), validation (phone → E.164 with +91 default, partner-only fields refused on the demo form, tracking ids format-checked), Cloudflare Turnstile (secret in settings; Cloudflare unreachable = accepted and flagged), ~70 built-in disposable e-mail domains + admin list, 24 h duplicate by phone (earlier answer, nothing stored), per phone / per e-mail limit (3/day).
- ✅ **Qualification** (`LeadQualifier`): blocked business types + whole-word keyword list, both editable; answer `qualified` / `not_fit`.
- ✅ **Qualified** (`LeadCrm`): contact (reused by phone) + tags (Demo request / Partner lead, business type, `Ad: <utm_content|utm_campaign>`) + note with every answer + deal in "Demo requests" / "Partner leads" at "New" in the platform workspace chosen in settings (pipelines created on first use). Alert to super admins: bell + e-mail (`MarketingLeadNotification`, never WhatsApp) + Web Push. Not-fit leads: stored only.
- ✅ **Meta CAPI** (`MetaCapi`, job `SendMetaEvent`, log `meta_capi_events`): Lead (every stored lead, site `event_id`), QualifiedLead (`event_id-q`), CompleteRegistration (lead signs up, matched by e-mail/phone within 180 days, `Registered` listener), Purchase (first approved payment, INR, hooked in `Billing::approve`). SHA-256 hashed em/ph/fn/ct/country/external_id, fbc (built from fbclid if missing), fbp, IP, UA, event_source_url; test_event_code; token encrypted in settings, sent in the POST body only, never stored or logged (scrubbed from errors). Retries on network/429/5xx (6 tries, 30 s → 1 h); 4xx = failed. "Send test event" button (needs a test event code).
- ✅ **Admin → Marketing leads** (new admin module `marketing`): KPIs (leads, qualified %, not a fit, signed up, paying, revenue), filters (status, form, ad, business type, dates, search), leads table + detail drawer (all fields, spam checks, CRM ids, funnel, its Meta events), per-ad table, Meta event log with retry, CSV/XLSX export (`marketing_leads`).
- ✅ **Admin → Settings → Marketing leads**: lead form (on/off, allowed origins, workspace, pipelines, stage, alerts), spam protection, qualification rules, Meta CAPI (pixel, token, test code, Graph version — default v26.0 since 2026-12-13).
- Tests: `tests/Feature/Marketing/LeadIntakeTest.php` (10 tests: CRM + alert, not-fit, qualification rules, validation, spam/limits/duplicates/Turnstile, CORS, CAPI payload + hashing + token never stored, CAPI skip/4xx/5xx, signup + purchase funnel, admin page + export + encrypted settings). Full suite 579 passing. No real Meta or Cloudflare calls in tests (`Http::preventStrayRequests`).
- Live setup needed: choose the platform workspace, add the Turnstile secret, pixel ID + access token (+ test code while testing) in Admin → Settings → Marketing leads.

## Fixes batch (2026-12-13)

1. ✅ **Live Chat 1280–1440 px**: the list header could grow wider than its 320 px pane and spill under the chat pane (covering **Select**). Header grid is `minmax(0,1fr)`, view tabs wrap, filters are a 2×2 grid of truncating drop-downs. New browser check `tests/e2e/layout.mjs` (1280/1440 × menu open/collapsed: header fits, nothing sticks out, Select receives the click), now part of `scripts/predeploy-check.sh`.
2. ✅ **Quotation PDF** seller = Billing details legal name (`legal_name`, then old `name`, then workspace name) — `QuotationPdf::seller()`.
3. ✅ **Exports**: one formula guard `App\Support\SpreadsheetSafe` everywhere (contacts, exports framework, reports, imports error file, number tools); phone numbers and plain numbers are no longer prefixed with `'`, formulas still are.
4. ✅ **Contact merge** now moves deals (with a "Contact merged" deal activity), tasks, notes, messages, conversations, campaign recipients, flow sessions and marketing leads; lead score recalculated.
5. ✅ **Payments**: **Add UTR** / **Add receipt** on pending UPI/bank payments and **Resubmit** on rejected ones (Billing → Payments & invoices; dialog warns not to pay twice; backend unchanged).
6. ✅ **Profile → Your WhatsApp number** (normalised, +91 default) for WhatsApp notices.
7. ✅ **White-label**: webhooks signed with `X-Webhook-Signature` (endpoints created before this deploy also keep `X-MsgCRM-Signature`, flag `webhook_endpoints.legacy_signature_header`); neutral User-Agents (webhooks, flows HTTP, media and knowledge fetchers); ping/tester text uses the visitor's brand; domain TXT record `_domain-verify.<domain>` (old `_msgcrm-verify.` still verifies); Google Sheets script uses the brand name (tab + comments, `WEBHOOK_URL`); API reference title = brand; number page texts. Not changed: the API host name `loginapi.msgcrm.in` in the OpenAPI servers list and code samples.
8. ✅ **Meta CAPI** default Graph API v26.0 (a saved v24.0 is moved to v26.0 by the migration).
- Help guides updated (EN + HI): duplicates-merge, pay-upi (+ new Resubmit screenshot), pay-bank-transfer, quotations, notification-settings, webhooks, reseller-domain. Screenshots retaken: Live Chat (30), Developers + Reseller (25), Account (25).
- Tests: `tests/Feature/Fixes/DecemberFixesTest.php` (7), updated reseller domain / API / developer-tools / contacts export tests; PHP 586 passing; layout check passing.

## Partner programme (2026-12-03)

Built on the existing reseller system (docs/PARTNERS.md); nothing parallel.

- **Tables / migration `2026_12_14_000100_partner_programme`**: `partner_plans` (5 seeded plans, all values editable), partner columns on `resellers` (plan, status, term, included accounts, referral code, commission balance, agreement, waiver, warning / sleep timestamps; existing resellers = `legacy`), `reseller_brandings` (support WhatsApp, terms, privacy, e-mail sender name), `workspaces` (partner tier / interval / paid-until / trial / auto-renew, `read_only_at`, `first_paid_at`), `users.referred_by_reseller_id`, `partner_charges`, `partner_payouts`, `partner_addon_tasks`, partner application fields on `marketing_leads`.
- **Wholesale** (`App\Support\Partners\Partners`): included accounts first, Premium-difference rule, proration to the partner's billing date, monthly for the Reseller plan, 10% / 20% volume discount at 50 / 100 live paid customers, renewal charges 7 days ahead, Starter→Premium difference. Partners pay through the normal checkout (`payments.purpose = partner`, platform methods, GST invoice).
- **Read-only** workspaces (wholesale unpaid 7 days after due): web changes refused with a toast, API 423, sending paused, banner; restored on payment. Nothing deleted.
- **Conditions** (`partners:daily`): free white-label 3 paid in 90 days then ≥ 1 live paid → `warning` + e-mail; 60 days without a live paid customer → custom domain sleeps (neutral page), wakes on the next paid customer; admin waiver; term renewals and scheduled downgrades.
- **Fallback login** for sleeping domains: `https://login.msgcrm.in/p/<slug>` (partner brand on our domain via the `partner_brand` cookie).
- **Referrals** (`Referrals`): `/register?ref=CODE` (60-day cookie), locked attribution, 20% before GST for 12 months, reversed by Admin → Payments → "Mark refunded", none on partner-billed customers; payouts from ₹1,000 paid by the admin with a reference.
- **Add-ons**: extra number / agent (prorated), Android app (included in 2-year), landing page, user guide (+ fulfilment tasks).
- **Capacity guard**: `whatsapp.max_live_sessions` = 20; friendly message at the limit; admin bell + e-mail at 80% / 100% (`capacity:check`).
- **White-label**: linked-device name "<brand> (Mac OS)" for white-label customers (engine `browser_name`), branded e-mail sender, terms / privacy / support WhatsApp, API base on the partner domain, branded ticket-reply and export notices.
- **UI**: `/reseller/programme` (partner dashboard), `/reseller/agreement` (version 2026-12-v1), partner options when creating customers; Admin → Partner plans, Admin → Partners (partners, applications, payouts, add-on tasks, capacity).
- **Website contract**: `source: "partners"` lead fields (agency_name, website, city, clients_range, services[], partner_plan) → always qualified → Applications; `GET /api/public/partner-plans`.
- Tests: `tests/Feature/Partners/PartnerProgrammeTest.php` (17), engine test for the device name; PHP 603, engine 63, smoke 520 pages.

## Admin alerts + lead-event fixes (2026-12-03)

One module for every admin notification (docs/ADMIN_ALERTS.md): Admin → System → Admin alerts (super admins only, audited).

- **Moved in**: lead alerts (was bell + e-mail + push, `LeadCrm::alert`), capacity 80/100% (`AdminNotice`), the watchdog
  dispatcher (backup, SSL, failed jobs, disk, site/engine/queue, numbers; its own e-mail list / WhatsApp number / push settings
  are replaced by the module), new platform tickets (super admins; other support staff keep the bell). New: not-fit daily
  summary (9:00 IST), sign-ups (+ e-mail verified / first number), payments (first / subscription, failed, awaiting approval),
  plan expired, refunds, partner charges / payouts / warnings / domain sleep, abuse scan (15 min), RAM check, sender disconnected.
- **Senders / recipients / matrix / templates / quiet hours / test sends / delivery log** (`admin_alert_recipients`,
  `admin_alert_deliveries`, `admin_alerts.*` settings; log kept 90 days, retry button).
- **WhatsApp protection**: allow-list enforced in `AlertWhatsApp::sendTo`, 1 msg / 5 s, 30 / hour, > 3 in 2 min combined,
  quiet hours (critical ignore them), e-mail fallback + "sender disconnected" (once an hour), e-mail addresses masked.
- **Meta**: `Lead` only for qualified leads (same event_id as the browser pixel), `LeadNotFit` (custom, no value) for the rest;
  settings show "Live" / "TEST MODE" with a one-click "Clear test code"; Turnstile note.
- **Live**: sender = number #3 (+91 91523 46237), recipients webstore028@gmail.com and +91 91676 96213, From "MsgCRM Alerts"
  <noreply@msgcrm.in>; thresholds: failed jobs > 10 / 15 min, disk and RAM 90%, SSL 7 days. One test e-mail and one test
  WhatsApp sent and logged.
- Tests: `tests/Feature/Admin/AdminAlertsTest.php` (13); PHP 617, engine 63, smoke 522 pages (incl. Admin alerts save).
- Workspace 1 (sender number #3) moved under the platform with `platform:adopt-workspace 1 --owner=1` (backup in
  storage/app/private/workspace-adoptions/); Demo Reseller left as legacy with 0 customers.

## Follow-ups (admin) + contact/deal drawer (2026-12-03)

- **Admin → Sales & growth → Follow-ups** (docs/FOLLOWUPS.md, permission module `marketing`): direct MsgCRM leads and
  sign-ups only (no partner / legacy-reseller customers, not-fit or TEST leads), synced every 10 min into `followup_people`.
  Tabs People / Templates (per stage, WhatsApp + e-mail, reset) / Automation (OFF by default; opt-in only, 30/day, 60–90 s
  gaps, 10:00–19:00 IST, stops on pay / reply / done; bulk send needs the typed count) / Tracker / Settings. Reply → admin
  alert `followup_reply`; daily 9:30 IST digest `followups_digest` (e-mail). Dashboard "Needs attention" card.
- **Opt-in**: website demo form sends no WhatsApp consent (only the printed "agree to be contacted" line), so website
  leads are e-mail-only until they message us or an admin marks them opted in; intake now accepts `whatsapp_consent`.
- **Drawer**: contact/deal side drawer on Contact stages, Deals pipeline, contacts list, Follow-ups, Marketing leads
  (`?contact=` / `?deal=`, Back/Esc/×/outside close, arrow keys, "Open full page" with return). Renamed "Contact stages" /
  "Deals pipeline"; guides pipelines-stages, kanban-board, contact-profile + screenshots updated. Call (tel:) buttons and
  call wording removed from CRM copy and demo data.
- Live (1c7c33f): 4 people, automation off, 0 follow-ups sent. Tests: PHP 628, engine 63, drawer e2e 12 checks, smoke.

## Overnight run (2026-12-03)

- Deployed `9023255` (PHP 632, drawer e2e 13, smoke): customer Call buttons / call-back examples / tasks guide / sample
  data restored (no-calls rule only for admin follow-up templates, alerts, marketing copy); drawer ↑/↓ work on a focused
  closed drop-down; Marketing leads "Open contact" switches to the lead's workspace (members only, audited);
  `marketing:backfill-crm`; partner Android app yearly renewal charge (₹3,999, 7 days before anniversary; skipped when the
  plan includes the app); one e-mail to the partner listing customers that turned read-only.
- Live data: leads #5 and #6 (Vertechno) backfilled into workspace 1 (deals 1, 2; no messages/alerts); Follow-ups people
  193, 194 and lead #5 marked Done; registration trial days already 2.
- Capacity: pm2-msgsaas cgroup MemoryHigh 2G / MemoryMax 2.2G, engine max_memory_restart 1500M (repo default too),
  whatsapp.max_live_sessions 30; number 3 reconnected in ~4 s.
- Landing WhatsApp-consent tick box: no push access to msgcrm-landing; patch in ~/reports/landing-whatsapp-consent.patch.

## Contacts ↔ deals + drawer layout (2026-12-04) ✅ deployed 543875f
- **Drawer layout:** never scrolls sideways (min-w-0 grid columns, overflow-x hidden, overflow-wrap anywhere,
  wrapping service chips, Select values truncate); tab row scrolls in its own strip with fade edges and keeps the
  active tab in view. Lead details card (Form, Business, Business type, City, Clients, services as chips, short
  Ad / Campaign / Page labels, "Show tracking details" with copy buttons) on the contact Fields tab, the deal
  Details tab and Admin → Marketing leads.
- **Add to pipeline:** popover (pipeline = last used, stage = first, title "<Business or Name> – <pipeline>",
  value = plan price on the marketing workspace, owner = me, expected close) on the contact card/drawer and as
  "Create deal" in Live Chat; bulk on Contact stages, Contacts table and Follow-ups (marketing workspace only);
  duplicate guard "Already in X at Y. Open it?" / "Create anyway".
- **Both ways:** deal badges on contact cards/header/table (+N); deal cards show avatar, name, phone, unread dot +
  preview, next task (red overdue), days idle, amber edge after 3 days; contact ↔ deal links switch the drawer in
  place.
- **Deal drawer** (`?deal=`, shared `components/crm/deal-profile.tsx` with the deal page): header with
  pipeline/stage (any pipeline), owner, expected close, Won/Lost (reason); Chat first (Live Chat reply box,
  assign/snooze/close; opening it does not mark read); Details; Notes/Tasks/Files/Timeline/Audit shared with the
  contact (deal notes tagged on the contact timeline). Esc/Back keep the board; ↑/↓ move in a column.
- **Stage sync** (Settings → Pipelines, each switchable, on by default): deal → Prospect (from none/Lead); won →
  Customer; all lost & none open → Lead (Prospects only, Customers never demoted), optional Inactive after N
  days (03:10 sweep). "auto" icon on rule-set stages; manual changes clear it. Lead intake starts as Lead.
- **Boards:** count + ₹ total per column, weighted forecast; filters (owner incl. Mine, tag, source incl. ad
  name/organic/partner, pipeline, date range, unread, overdue, no activity 7 d) + search, saved per user
  (`users.crm_prefs`); Won/Lost behind a toggle; hover quick actions; swipeable columns + full-screen sheets on
  phones. Default stages NOT added: live "Demo requests" and "Partner leads" already had more than "New".
- **Help centre:** new guide contacts-vs-deals; pipelines-stages, kanban-board, create-deal, contact-profile
  updated (en + hi) with 7 new screenshots.
- **Tests:** tests/Feature/Crm/ContactsDealsTest.php (19), drawer.mjs now 33 checks incl. no horizontal scroll at
  1440/1280/1024/768/390 (dev fixture `artisan msgsaas:e2e-fixtures`, refuses on live).
- **Fix:** chat thread effect returned `scrollIntoView()`'s Promise (current Chromium) → crash when the chat
  drawer closed (also on the old Live-Chat-from-board drawer).
- **Ops note:** run deploy as `su - msgsaas` (login shell); with Claude Code's env Pest prints JSON and the gate
  aborts silently after green tests.

## Follow-ups: offer + new templates, coupon rules (2026-12-04)
- **Stage chip** "Connected, not used yet" (number linked 24 h+, no message sent / campaign / chatbot flow / contact import;
  warm-up does not count). Filterable; disappears by itself.
- **Templates** (built in, editable, resettable; existing ones unchanged): `connected_not_used`, `trial_last_day` (Trial active,
  only at 1 day left, suggested first), `limited_offer` (Trial ended, Connected no plan, Expired). New variables connect_link,
  campaign_guide, flow_guide, coupon_code, offer_text, offer_ends; `{{payment_link}}` now opens checkout in the person's own
  workspace with their plan (and the coupon in offer templates).
- **Current offer** card (Settings): text, coupon, end date, on/off. Offer templates are disabled automatically when it is off
  or expired (no preview, send, bulk or automation; queued ones cancelled). Set to MSGCRM20 / "20% off your first month" / 31 Dec.
- **Coupons:** "One use per workspace" and "New customers only (never paid)"; date-only expiry = 23:59 IST. MSGCRM20 created by
  migration: 20% off the first Starter / Premium payment, until 31 Dec 2026 23:59 IST.
- **Billing:** `/billing?ws=&plan=&coupon=` switches workspace (own only), opens checkout, pre-fills the code (validated again).
- **Automation stays OFF.** Rules can now pick one of the stage's extra templates.
- Tests: 7 new in tests/Feature/Admin/FollowupsTest.php.

## 2026-12-04 · Every outgoing message in Live Chat, duplicate guard, menu messages

- **Cause:** `Inbox::outgoing()` only updated an existing chat. A first message to someone who had never written
  (follow-ups, quick send, API, campaigns, CRM automations, CSAT) was stored without a conversation (and often without
  a contact), so it never showed in Live Chat.
- **Fix:** `Inbox::outgoing()` now always finds/creates the contact (by number, in the sending number's workspace,
  within the plan's contact limit; a deleted contact is not brought back) and the conversation: status open,
  unassigned, no SLA clock (`opened_at` empty) until the customer replies; `Inbox::incoming()` starts the open period
  then. An existing chat keeps its status/assignee. Number test messages, billing renewal notices and WhatsApp
  notifications are now recorded too (`Inbox::record`). Not chats: warm-up, groups, the platform's own numbers and
  admin alerts (internal, to the team's own numbers; they stay in Admin → Alerts only).
- **Backfill:** migration `2026_12_19_000100` (`Inbox::backfillOutgoing()`, idempotent) gives earlier outgoing messages
  their contact and chat.
- **Duplicate guard:** the same follow-up template to the same person within 24 h is refused unless "Send again
  anyway" is ticked; bulk skips them, automation uses 20 h. The Follow up button shows "Queued" and is off while a
  follow-up waits; the dialog can't submit twice.
- **Menus:** the engine reads list/button/interactive/template messages (text + rows/buttons) and replies as
  "Title (id)", unwraps view-once/disappearing/edited messages and skips protocol messages. Older empty ones show a
  readable label ("List menu (content not saved)") in Live Chat, Numbers and the contact timeline.
- **Late messages:** the engine now also forwards Baileys `append` messages (delivered after a reconnect); before,
  they were dropped. Laravel de-duplicates them and auto-replies/bots skip ones older than 15 min.
- Tests: tests/Feature/Messaging/OutgoingChatsTest.php (6), 1 in FollowupsTest, 2 engine tests.

## 2026-12-04 · Live Chat build (overnight): typing, interactive messages, chat-app UI, stickers ✅ deployed eb37d5e
Five deploys, each through the gate plus post-deploy checks (health, number 3, leads API, Razorpay 401, Live Chat); no rollback.
- **Typing / presence** (5002e6b): automatic replies type first (40 ms/char, 0.8–3.5 s, ±20 %; recording for voice), never campaigns; agent typing throttled (4 s / 6 s idle); typing / online / last seen in the chat header; Settings → WhatsApp switches (typing auto, typing agents, blue ticks).
- **Interactive messages** (2bc591b, default changed in eb37d5e): buttons / list / CTA (URL + copy code) from the composer, Quick Send, templates and flow menus; modes Text (**default**), Auto (experimental), Native; every send logged (native / fallback / text / failed), stats in Admin → System; 3 non-native in a row → text menus 24 h + admin alert; native reply, number or title = same choice; chat-style cards in Live Chat, contact timeline and Numbers page. **Live test on number 3: WhatsApp accepted list, buttons and CTA but the phone sent no read receipts for them (it did for the text and sticker around them) — most likely not shown on QR-linked numbers, hence text menus by default.**
- **Live Chat UI** (b641a9f): chat list with ticks, pinned / muted, unread badges, chips (All, Unread, Mine, Unassigned, Starred, Overdue) + status / assignee, Chats / Views tabs; chat pane with own doodle wallpaper, bubble tails, team-only Bot / agent label, date separators, unread divider, search in chat, scroll-down button, infinite history; hover actions (reply, react, forward, copy, star, delete for me, info); picture grid + viewer, documents, voice notes (waveform, speed, recording), location / contact / link cards; composer attach menu, quick replies, internal-note toggle; Ctrl/Cmd+K, Esc; phone layout. All CRM features kept. Gate: `tests/e2e/livechat.mjs` (light/dark, 1440/390 px) on `artisan msgsaas:e2e-livechat` (dev-only fixture).
- **Stickers** (d6f3fa0): received stickers at 160 px, library de-duplicated by hash; tray (Recent / Favourites / Library, tags); Make sticker (engine sharp: 512×512 WebP, transparency, ≤100 KB / ≤500 KB animated, pack = workspace name); library stickers go as stickers from quick replies, flows and templates.
- Report: `~/reports/livechat-report.md` (screenshots in `~/reports/livechat-shots/`).

## 2026-12-05 · Platform WhatsApp number (one sender + fallback)
- Admin alerts → Senders: "WhatsApp sender" renamed **Platform WhatsApp number**, plus optional **Fallback number**
  (used only while the main one is disconnected; else e-mail as before). One resolver, `PlatformWhatsApp`, now picks
  the number for admin alerts, follow-ups (manual / bulk / automation), billing renewal + expiry notices and WhatsApp
  notification copies. Removed: Follow-ups' own sender picker (`followups.sender_number_id`) and Admin → Settings →
  Payments "WhatsApp number ID for renewal reminders" (`billing.reminder_number_id`). No OTP-by-WhatsApp exists.
- Dropdown lists the numbers of workspaces owned by superadmin@msgcrm.in with status; disconnected can't be chosen.
- Follow-ups page: "Sending from …" badge (warning colour when on the fallback).
- Deliveries store sender + WhatsApp message id. Migration `2026_12_23_000100` sets main #5 (+91 75671 25202),
  fallback #3 (+91 91523 46237).
- Tests: tests/Feature/Admin/PlatformWhatsAppTest.php (6) + updated AdminAlerts / Followups / Notifications tests.


## 2026-12-05 · Live Chat multi-number clarity
- Numbers: `nickname` + `color` (8 presets, `WaNumber::COLORS`), editable on the number page. Backfill: nickname = name
  (+91 75671 25202 = "Platform"), colours in id order per workspace; new numbers take an unused colour.
- Live Chat: badge "<nickname> ·<last4>" on every row; header "via <nickname> (+91 …)"; composer "Sending from …";
  number filter (multi-select, unread per number, saved per user in `users.crm_prefs.<ws>.inbox_numbers`, `?numbers=all`
  clears); contact panel "Also chatting on" (same phone / contact on other numbers). Replies were already bound to the
  chat's own number (`send` takes no number), now covered by a test.
- Push / browser notification / new sound toast: "New message on Sales ·5202 from Rajesh". The bell has no per-message entries.
- Tests: tests/Feature/Messaging/NumberClarityTest.php (5).

## 2026-12-06 · Rich admin alerts + customer onboarding journey
- **Journey** (Follow-ups → Journey, docs/FOLLOWUPS.md): J1–J10 on the Follow-ups engine, all on by default, per-step
  switch / timing / English + Hinglish copy with preview, funnel. WhatsApp from the Platform number only with consent,
  09:00–20:00 IST, one a day (instant steps exempt, max two); STOP turns it off; branded e-mail always, with
  unsubscribe. No backfill (`followups.journey_since`).
- **Sign-up form:** optional WhatsApp number + pre-ticked "Send me setup help and updates on WhatsApp"
  (`users.phone`, `users.whatsapp_optin`). Before, the form asked for no phone at all.
- **Admin alerts:** sign-up / lead / partner / payment alerts carry full details (docs/ADMIN_ALERTS.md); new
  `trial_ended_digest` (9:30 IST).
- Tests: tests/Feature/Admin/JourneyTest.php (9) + updated AdminAlertsTest. Live check: `msgsaas:journey-test`.

## 2026-12-08 · Team roles phase 2/3: Manager, number access, masking, export lock, per-number routing, branches, reports
- **Roles:** Owner, Admin, **Manager** (new: everything except billing and team members/roles), Agent, Viewer. New agent
  defaults: Live Chat + contacts only (no live workspace had agents; owners/admins unchanged). `WorkspaceRole::fullAccess()`
  (owner/admin/manager) may change workspace settings (`WorkspacePolicy::update`).
- **Number access:** `workspace_user.number_ids` (null = all) + `branch_id`; agents/viewers see only those numbers' chats,
  messages and numbers (`NumberAccessScope` on Conversation/Message/WaNumber, set per request by `Support\Team\MemberAccess`
  in EnsureWorkspace + API-key auth), contacts (`Contact::visible()`, a chat on an allowed number) and campaigns
  (`Campaign::visible()`). Not a global scope on contacts: opt-out and duplicate checks must see every contact.
- **Masking** (Settings → Members → "Hide customer numbers from agents", default ON, `crm_settings.team.mask_numbers`):
  responses to agents/viewers mask phone keys (`PhoneMask`, "+91 98XXX XX215"; own numbers stay visible), web pages,
  JSON and API. Realtime: the workspace channel is for full-access members only; limited members get
  `workspace.{id}.member.{userId}` with only their numbers' chats, masked (`LiveChannels`).
- **Export lock:** contacts/chats/reports/campaign/group/number exports: owner + admin (manager when "Managers can export").
  Every export logged in `export_logs` (who, route, params, when), shown in Settings → Members.
- **Per-number routing** (number page → Team & routing): Off / Round-robin / Least busy / Sticky (`Support\Team\Routing`),
  only available members on that number inside their hours; agents preferred. "Mine" chip renamed "Assigned to me".
  Same section edits branch, team on the number, business hours + outside-hours reply (existing `number_automations`).
- **Branches:** `branches` table, numbers and members can belong to one; members limited to a branch see its numbers.
- **Reports:** by number (sent, received, replied, first response, chats open/closed, campaign sent/read) and by agent
  (replies, received, first response, open/closed, resolved); CSV export under the export lock.
- Tests: tests/Feature/Team/TeamAccessTest.php (4). Older "working agent" tests use `legacyAgentPermissions()`.

## 2026-12-08 · Anti-fraud hints (Settings → Safety, all on by default)
All checks use only the workspace's own data (`Support\Safety\Safety`, toggles in `crm_settings.safety`).
- **Name mismatch:** saved name vs WhatsApp name clearly differ (no shared word, not a spelling variant) → "⚠ WhatsApp name: X"
  in the chat header, contact panel and contact page.
- **Change history:** WhatsApp name changes (engine push name) and profile photo changes (64-bit dHash, `contacts.wa_photo_hash`)
  go to `contact_identity_changes`; identity card shows "Name changed 2 days ago" / "Photo changed" + the list.
- **Risky message:** incoming text asking for payment / UPI / bank / OTP / urgent transfer from a contact whose first chat is
  < 7 days old or who changed name/photo in the last 7 days → `conversations.risk_reason/risk_at` → red banner (7 days).
- **Suspicious number:** a new chat from a country code the workspace never chatted with (and not the number's own), or a
  number blocked before (`opt_out_source = blocked`) → flag in the chat list (`conversations.suspicious`).
- **Known customer ✓:** won deal or 10+ messages over 30+ days (`contacts.known_customer_at`, set on incoming / opening the chat).
- **Duplicate photo:** same photo hash (Hamming ≤ 4) as another contact with a different number → "Same photo as …".
- **Agent prompt:** Live Chat send of a bank account / IFSC, UPI ID, OTP-like code or card number (Luhn) returns 422
  `errors.sensitive` until confirmed (`confirm_sensitive`); the composer asks "You are sending payment/OTP details – confirm
  this is the right customer."
- Tests: tests/Feature/Safety/AntiFraudTest.php (4).

## 2026-12-08 · Mobile UI (Android phase 1, 390 px)
- **Bottom tab bar** on phones (< md): Chats, Contacts, Campaigns, Numbers, More (opens the full menu); tabs follow the
  member's role; hidden while a chat is open (`components/mobile-tab-bar.tsx`).
- **Live Chat:** list → full-screen chat (app header, banners and footer hidden while `?c=` is open) → back.
- **Tables → cards** on phones for every table in `<main>` (labels from the header, `hooks/use-mobile-table-cards.ts` +
  `.tbl-cards` CSS; opt out with `data-keep-table`). **Dialogs** full-screen and right-hand **drawers** full-width on phones.
- **Connect number** defaults to the pairing code on phones (QR still one tap away).
- **Platform version** "v2026.12.08 · <commit>" (`Support\PlatformVersion`, from .git, cached per commit) in the footer and
  Settings → About (also shows the Android app version from `X-App-Version`).
- Screenshots + checks: `node tests/e2e/mobile.mjs ~/reports/mobile` (390×844: no sideways scrolling, console errors).

## 2026-12-08 · Android app shell + in-app updates
- **android-app/**: Capacitor 9 project. App id `in.msgcrm.app` (Java namespace `com.msgcrm.app`, because `in` is a Java
  keyword), name "MsgCRM", loads https://login.msgcrm.in. Brand icon/splash (#16BF8B / #0A1F1A, from public/brand), offline
  page (`www/offline.html` via `server.errorPath`), other hosts (wa.me, browser links) open outside the app, file/camera
  inputs, WebView downloads to Downloads, `ApkUpdaterPlugin` (download → SHA-256 check → Android installer;
  REQUEST_INSTALL_PACKAGES). User-Agent ends in `MsgCRMApp/<name>+<code>`.
- **Web side** (`components/native-app.tsx`, only inside the app): X-App-Version on fetch/XHR, back button (close popup →
  back → minimise), pull-to-refresh, update check on launch + resume (optional [Update]/[Later], below minimum = blocking).
- **Backend:** `app_releases` + users.app_version_* (tracked in TrackSession), Admin → Android App (upload, notes,
  optional/required, minimum, publish/unpublish, users per version, users on old versions), `GET /api/app/latest`,
  public download page `/app` (+ `/app/download/<code>.apk`), CI upload `POST /api/app/releases` (bearer
  APP_RELEASE_TOKEN, drafts only, never overwrites a published release).
- **Build:** `.github/workflows/android.yml` on tag `android-v1.2.3` (code 10203) → signed APK artifact + draft upload.
  Release keystore: /home/msgsaas/secure/msgcrm-release.p12 (PKCS12, alias msgcrm), passwords in
  /home/msgsaas/secure/android-signing.env (root only). Not built on this server (no JDK/SDK, RAM).

## 2026-12-16 · Episodes (Admin → Website → Episodes)
Rebuilt natively from MeAPI's Episodes reference (no Node code, no MeAPI domains / branding / Instagram links / domain check).
- **Admin** (super admins): list with cover, title, type (Episode / Tutorial / Short; only Episodes are numbered), industry, feature,
  links (Instagram, YouTube, Facebook, docs guide), status, views, type filter, storage used. Add/Edit (next free number, IST
  scheduling, cover or video frame, transcript, show on homepage), Delete, Renumber (old addresses → redirects), editable
  industry/feature lists, Quick edit grid, Bulk upload with preview (EP01.mp4 / EP 1 / ep-01), Import from YouTube playlist
  (feed, or the public playlist + video pages when the feed answers 503; drafts numbered by date, duplicates skipped by video id).
- **Video**: chunked upload ≤ 100 MB, content-sniffed, `episodes:work` → ffmpeg 720×1280 H.264 + AAC + faststart, bitrate aimed at
  ~4 MB (400 kb/s – 2.5 Mb/s, so long videos may pass 5 MB), original kept until success.
- **Public API** `/api/public/episodes` (+ `/{slug}`, `/{id}/view`): published only, filters, pagination, social links, redirects;
  5-minute cache invalidated on change; CORS = marketing origins.
- **Website rebuild**: GitHub repository_dispatch `episodes-updated` on msgcrm-landing (debounced ≤ 1 min, "Rebuild website"),
  last rebuilt time (IST) + the landing repo's latest dispatch run in the admin bar.
- **Social links**: Admin → Settings → General → Social links (YouTube playlist, Instagram, Facebook), in the API.
- Code: `App\Support\Episodes\*`, `Admin\EpisodeController`, `Api\PublicApi\EpisodeController`, `pages/admin/episodes.tsx`.
  Tests: `tests/Feature/Admin/EpisodesTest.php` (8).

## 2027-01-01 · Sign-in protection + Security alerts
After a reset-code flood on the old msg.msgcrm.in app (138.16.184.58, no breach), the same protection for login.msgcrm.in:
- **Turnstile** on login, register and forgot password, platform host only (Admin → Settings → Security; secret =
  Marketing's Turnstile secret). Partner / white-label domains skip it and rely on the limits. CSP allows challenges.cloudflare.com.
- **Reset links**: 3 per email and 10 per IP an hour; over the limit, unknown email or throttled → the same answer ("If an
  account exists…"). **Lockout**: 5 wrong passwords → that account + IP locked 15 minutes (right password too).
- **Security admin alerts** (new group): attack detected (lockout / reset limit, once per IP an hour), IP blocked by fail2ban
  (`security:ip-blocked`, once per IP a day, ≤ 10 an hour), admin sign-in from a new device or country (vs. the last 180 days).
- Country: offline DB-IP Lite database (`security:geo-update`, monthly; IPs never leave the server), stored on login_events.
- Code: `App\Support\Security\{AuthShield,GeoIp}`, `ProtectAuthForms`, `components/turnstile.tsx`. Tests: `tests/Feature/Auth/AuthShieldTest.php`.

## 2027-01-02 – Sign-up abuse hardening ("Artex Probe" incident)
- Turnstile now runs on every host of ours (login, loginapi, api, the /p/<slug> fallback); only verified partner domains skip it (loginapi.msgcrm.in was skipped before — that is how the probe signed up).
- Sign-ups: 3 per IP a day (Settings → Security). A passed challenge is stored in users.turnstile_passed_at.
- Email verification: the emailed link (GET/HEAD) only shows a "Confirm my email" page; its POST verifies (and records the human check).
- Until the workspace owner is verified + checked (+ not suspended): no number connect, no API keys, API 403 account_not_verified, sending blocked ('unverified'). /security-check lets older or fail-open accounts pass the check. Existing accounts were backfilled as checked.

## 2027-01-02 – Security monitoring
- Admin → System → Security (super admins): hourly attempts (sign-ins ok/failed, resets, sign-ups, Turnstile failures, API 401/403, blocklisted-IP hits), current bans with country/network (DB-IP country + ASN lite, offline), suspended/suspicious accounts, admin sign-ins, notices to review, status Quiet / Under attack (blocked) / Needs attention.
- Alerts on patterns only: one "Attack in progress" (> 50 blocked in 10 min, Settings → Security), ≤ 1 update / 6 h, "attack stopped" after 2 quiet hours. Per-IP alerts removed.
- Instant alerts + notices: admin sign-in from new device/country, right password on a suspended account, new admin, API key on an account < 7 days old, admin email changed.
- 9:00 AM IST daily summary (email + WhatsApp by default).
