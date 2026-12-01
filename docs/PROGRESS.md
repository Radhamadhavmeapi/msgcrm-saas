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
| 13 | Links, QR & widgets | ⬜ | |
| 14 | Developer API & webhooks | ⬜ | |
| 15 | Integrations | ⬜ | |
| 16 | Billing & payments | ⬜ | Settings + plans + wallet ledger exist |
| 17 | Reseller (full) | 🟡 | M1 panel exists |
| 18 | Reports & analytics | ⬜ | |
| 19 | Notifications & onboarding | 🟡 | Notification centre + checklist exist |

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
*Coupons / Invoices: "Coming soon" (checkout & invoicing are §16).
