# MsgCrm SaaS: Overnight Work Order (M2.5 → M10)

Owner is asleep and will test in the morning. Work unattended, in the priority order below.
docs/PLAN.md stays the source of truth; this file adds scope. Copy this file to docs/WORK_ORDER.md
and commit it first.

## 0. Ground rules (apply to everything)

1. **Dev/live separation.** All development in `/home/msgsaas/dev` (own .env, DB `msgsaas_dev`,
   Redis DB 6, engine dev port 8091 with its own PM2 name). Live `/home/msgsaas/app` changes ONLY via
   `scripts/deploy.sh` from origin/main. Never run tests/migrations against the live DB.
2. **Deploy after each module** only if all tests + type-checks pass. Migrations must be additive and
   safe for running code. If a deploy fails, roll back immediately and continue on dev.
3. **Protect the live WhatsApp session** (owner's test number +91 91523 46237 is connected). Engine
   restarts only via deploy.sh (auth backup first). After each engine deploy, confirm it reconnects.
   Never log out, delete or re-link it. Never send messages to anyone except that test number.
4. **Don't touch** SMMstarz, msg.msgcrm.in, api.msgcrm.in, shared php-fpm, shared nginx (except the
   two msgcrm vhosts via nginx -t + reload).
5. **Disk:** ~7 GB free. Check before builds; if free space < 2 GB, stop and report.
6. **Progress file:** keep `docs/PROGRESS.md` updated after every module (done / partial / next).
   Commit + push after every feature. If your context runs low, finish the current feature, commit,
   update PROGRESS.md, then continue from it.
7. **No placeholders for shipped features.** If a feature can't be finished, leave it behind a
   "Coming soon" page and list it in the report, rather than shipping broken UI.
8. **Quality bar per feature:** workspace isolation (policy tests), role permissions (owner/admin/agent),
   plan limits enforced, audit log for sensitive actions, Pest feature tests, empty/loading/error states,
   mobile responsive, English + Hindi strings.
9. Messaging safety built in everywhere: opt-out respected on every send path, per-number caps,
   random delays, no sending to blacklisted contacts.

## 1. Design system v2 (do first; everything else uses it)

The live UI (Numbers page screenshot) still reads plain: flat white, empty space, small cards.
Raise it to a premium AI SaaS look:
- **Dark mode by default** for new users; light mode equally rich (tinted backgrounds, not plain white).
- Richer surfaces: gradient-bordered hero cards, glassy panels (backdrop blur), subtle dot-grid + glow
  orbs in page headers, coloured icon tiles per module, illustrated empty states with a clear CTA.
- Page header component: title, description, stats strip, primary + secondary actions.
- Use the full width well: responsive grids, side panels, no lonely single card in a huge canvas.
- Number cards: avatar/profile photo from WhatsApp, health score ring, today's sent/received,
  quick actions menu.
- Consistent components: DataTable (sort, filter chips, column picker, saved views, bulk bar, CSV
  export), Drawer, Sheet, Command palette, Stepper/wizard, Charts, Stat cards, Timeline, Kanban,
  Rich empty states, Toasts. Framer Motion everywhere tasteful.
- Commit Playwright screenshots (dark + light) of every page to docs/screenshots/.

## 2. Master Admin panel (M2.5, complete)

Own sidebar: Overview, Users, Workspaces, Resellers, Numbers, Plans, Payments, Coupons, Invoices,
Settings, Email templates, Announcements, Audit logs, System.
- **Overview:** platform KPIs (MRR, active workspaces, connected numbers, messages today/month,
  sign-ups, pending payments), charts, alerts (disconnected numbers, failed jobs, low disk).
- **Users:** list + filters (verified, suspended, reseller, plan, date) + search; detail page; actions:
  mark email verified (single + bulk), activate/suspend, set password (type or generate, shown once),
  send reset email, reset 2FA, change plan/expiry, add wallet credit, impersonate, soft delete.
  Create user manually (verified by default, optional welcome email).
- **Workspaces / Resellers / Numbers (platform-wide health, force disconnect)**.
- **Plans:** CRUD with limits (numbers, messages/month, contacts, agents, campaigns, flows, API calls)
  and feature toggles per plan (API, webhooks, chatbot, flow builder, AI, group tools, white-label).
- **Settings (tabs, DB-stored, secrets encrypted, audit-logged):** General/branding; Email SMTP
  (host, port, encryption, user, password, from, reply-to, Send test email with clear errors; mail
  config loaded at runtime incl. queued mails); Registration (public sign-up on/off, require email
  verification on/off, default plan, trial days); WhatsApp defaults (caps, QR expiry, reconnect
  attempts, opt-out keywords); Payments (Razorpay, UPI, Bank, Manual); AI provider (OpenAI /
  Anthropic API key + model, optional); Security (force admin 2FA, session lifetime, rate limits,
  optional admin IP allowlist); Maintenance mode; Storage (local or S3/R2 creds).
- **Email templates:** editable verification, welcome, reset, invite, number disconnected, payment
  received/approved/rejected, plan expiring/expired, with variables + preview.
- **Announcements:** banner/notification to all or selected plans.
- **System:** Horizon, engine health per worker, queue sizes, failed jobs (retry), disk, versions.
- Afterwards: mark skbmeme009@gmail.com verified (owner's own test account).

## 3. Contacts: modern CRM

- Contacts table (DataTable features above) + contact profile drawer/page: avatar, name, phone,
  email, company, tags, custom fields, lifecycle stage (lead / prospect / customer / inactive, editable
  per workspace), owner (agent), notes, tasks with due dates, full message timeline across numbers,
  campaigns received, opt-in/opt-out status with source + date.
- Import CSV/XLSX: wizard with column mapping, preview, E.164 normalisation, dedupe/merge rules,
  background job with progress, error report download. Export (filtered).
- Custom fields manager (text, number, date, dropdown, checkbox). Tags manager with colours.
- Segments/audiences: static lists + dynamic filters (tags, fields, stage, last message date,
  replied/not replied, campaign engagement).
- WhatsApp number checker: verify which contacts are on WhatsApp (queued, rate-limited).
- Kanban pipeline view by lifecycle stage (drag & drop).
- Merge duplicates, bulk actions (tag, stage, owner, delete, opt-out).

## 4. Templates & media library

Template builder: text, image, video, audio, document, location, contact card, polls (if supported
by Baileys stable), with variables ({{name}}, {{custom.x}}), spintax, emoji picker, live WhatsApp-
style preview. Media library with folders, upload limits per plan.

## 5. Quick Send

Pick number, recipient(s) or paste list, template or free text, attachments, preview, send now or
schedule.

## 6. Campaigns (bulk messaging)

Wizard: audience → template (+ A/B variants) → numbers (multi-number rotation) → speed (min/max
random delay, per-number caps, batch pauses e.g. pause 5 min after every N) → schedule (time zone,
send window e.g. 9am–8pm) → review. Live progress page (Reverb), pause/resume/cancel, failover of a
disconnected number's queue to healthy numbers, retry failed, reports (sent/delivered/read/replied/
failed, per number, per variant), CSV export, duplicate campaign. Drip/sequence campaigns: multi-step
follow-ups with delays and stop-on-reply.

## 7. Live Chat (shared inbox)

Three-pane inbox: conversation list (filters: mine, unassigned, unread, number, label), chat view
with WhatsApp-style bubbles, delivery ticks, media, reply/quote, emoji, attachments, templates and
quick replies (/shortcut), internal notes, assign agent, labels, resolve/reopen; right pane = contact
CRM profile. Real-time via Reverb, unread badges, desktop notifications, typing/presence where
available, agent performance stats.

## 8. Automation

- Welcome message (first contact), away message with business hours per number, holiday mode.
- Keyword replies (exact / contains / starts-with / regex) with priority and cooldown.
- Opt-out / opt-in keywords. Auto-tagging rules (keyword → tag/stage/assign agent).
- Missed-call auto reply: on incoming WhatsApp call, optionally reject + send message.
- Scheduled messages and recurring messages (to contact/segment/group).
- Birthday/anniversary messages from a date custom field.

## 9. Chatbot & Flow Builder

Visual builder (React Flow), drag-and-drop, zoom, minimap, autosave, versioning, test mode
(simulate chat in the builder). Triggers: keyword, first message, any message, campaign reply,
webhook, button reply. Nodes: send message (any type), buttons/list menu (with numeric-reply
fallback), ask question + save to field (with validation: text, number, email, phone, date), condition
(field/tag/time/business hours), set tag/field/stage, delay, assign to agent / handoff to live chat,
HTTP request (call external API, map response to fields), webhook out, AI reply node, jump to flow,
end. Per-contact flow state, timeouts, "talk to human" escape keyword. Flow analytics (entries,
drop-off per node). Template flows: lead capture, FAQ bot, appointment booking, order status.

## 10. AI features (when AI provider key set in admin; plan-gated)

Knowledge base (upload PDF/DOCX/TXT/URL, chunk + embed, store per workspace); AI auto-reply per
number with persona, tone, language, confidence threshold → handoff to human; AI writing assistant
in template builder and live chat (rewrite, translate, shorten, Hinglish); AI conversation summary
in contact profile. Token usage tracked per workspace and limited by plan.

## 11. Group tools

List groups for each number (name, members, admin status), extract group members to contacts (with
tag), send/schedule messages to groups, scheduled group posting with spintax, create group, update
group name/description/photo, add participants from own contacts (rate-limited, caps, only where
the number is admin), get/reset invite link, export members CSV.

## 12. Number & profile tools

Profile manager (name, about, photo), Status/Story posting scheduler (text/image/video), number
health score (disconnects, failure rate, reply rate), number warm-up between the workspace's OWN
connected numbers with gradual volume, block list, chat export.

## 13. Links, QR & widgets

Click-to-chat links (wa.me with prefilled text) on a short domain path (`/c/{slug}`), click
analytics (count, device, country, referrer), QR code generator (colours, logo, PNG/SVG download),
website chat widget (floating WhatsApp button, customizable, embed snippet), simple chat forms
(form → WhatsApp message + save contact).

## 14. Developer API & webhooks (loginapi.msgcrm.in/api/v1)

API keys (scoped, revocable, last used), endpoints: send text/media/template/buttons/location,
bulk send, message status, numbers list/status/QR, contacts CRUD + tags, groups list/send, campaigns
create/status, flows trigger. Idempotency keys, per-key rate limits, consistent JSON errors.
Interactive docs page (OpenAPI + code samples: cURL, PHP, Node, Python) inside the app.
Webhooks: endpoints per workspace with event selection (message.incoming, message.status,
number.status, contact.created, campaign.completed, flow events), HMAC signature, retries with
backoff, delivery log with replay.

## 15. Integrations

Google Sheets (append contacts/messages, trigger from new row), WooCommerce + Shopify (order
created/shipped/abandoned cart → WhatsApp message via webhook + templates), generic incoming
webhook trigger (Zapier/Make/Pabbly), outgoing webhooks.

## 16. Billing & payments (M7)

Plans page with monthly/yearly toggle, checkout via Razorpay (auto-approve on verified webhook),
UPI (UPI ID + dynamic QR, submit UTR + screenshot → review), Bank transfer (proof upload → review),
Manual (admin/reseller records). Payment review queue, wallet top-ups, add-ons (extra numbers /
messages), coupons, GST tax invoices (PDF, CGST/SGST/IGST), renewal reminders (email + WhatsApp from
a platform number setting), grace period → sending paused, data kept. Usage enforcement everywhere.

## 17. Reseller (full)

Reseller dashboard (customers, revenue, usage), customer CRUD, own plans within admin limits, own
payment settings (UPI/bank/Razorpay keys encrypted), payment review for own customers, branding,
custom domain with DNS verification + automatic SSL (certbot webroot, generated nginx server block,
nginx -t before reload), fallback subdomain, reseller-branded emails.

## 18. Reports & analytics

Workspace analytics: messages by day/number/source, delivery/read/reply rates, campaign comparison,
agent performance, flow performance, top keywords, contact growth. Date-range picker, CSV/PDF export.

## 19. Notifications & onboarding

In-app notification centre + email (and optional WhatsApp) for: number disconnected, campaign done,
payment status, plan expiry, import finished. Onboarding checklist + short product tour on first login.
Help centre page (searchable docs for each feature).

## 20. Morning report (final step)

Write `docs/MORNING_REPORT.md` and print a summary:
- What shipped (by section), what's partial, what's left, and anything you decided on your own.
- Test totals; deploy status; live test number still connected (yes/no).
- A **testing checklist for the owner**: for each module, 3–6 concrete click-paths to try, with which
  demo login to use.
- Incidents, if any, and how they were handled.
