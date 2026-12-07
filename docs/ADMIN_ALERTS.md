# Admin alerts (Admin → System → Admin alerts)

One module tells the platform admins about leads, sign-ups, payments, partners, tickets, abuse and outages.
Super admins only; every change is in the audit log.

## Code

- `app/Support/AdminAlerts/AlertEvents.php` — every event: group, channels, defaults, critical, templates, sample values.
- `app/Support/AdminAlerts/AdminAlerts.php` — `AdminAlerts::fire($event, $vars, $fields, $url, $opt)`: matrix → channels,
  renders templates, logs one `admin_alert_deliveries` row per recipient and channel. E-mail and push go through the
  `DeliverAdminAlert` job; the bell (`AdminAlertNotification`) goes to every active super admin.
- `app/Support/AdminAlerts/AlertWhatsApp.php` — the protected WhatsApp queue (`ProcessAdminAlertWhatsApp`, also every minute).
- `app/Support/AdminAlerts/PlatformEvents.php` — builders for payments, sign-ups, tickets, abuse scan, not-fit digest.
- `app/Support/Alerts/AlertDispatcher.php` — the watchdog (site, engine, queue, failed jobs, disk, RAM, numbers, backups, SSL)
  keeps its first/reminder/resolved logic and hands each message to the module (`eventFor()` maps the problem to an event).

## Where events come from

| Event | Raised by |
|---|---|
| lead_qualified / partner_application | `LeadIntake` → `LeadCrm::alert` (qualified leads; partner applications are always qualified) |
| lead_not_fit_digest | scheduler 03:30 UTC (9:00 IST), `PlatformEvents::notFitDigest` |
| signup / signup_milestone | `Registered` / `Verified` listeners; first number in `EngineEventController::connected` |
| payment_received | `Billing::approve` (platform-collected: first payment, or a plan payment) |
| payment_attention | UPI/bank proof submitted (`BillingController::submitProof`), Razorpay `payment.failed` / amount mismatch |
| subscription_ended | `billing:renewals` when a platform customer's plan expires |
| refund_marked | `Admin\PaymentController::refund` |
| partner_charge_paid / partner_payout / partner_warning | `Partners::applyPayment`, `Referrals::requestPayout`, `Partners::runDaily` + `sleep` |
| ticket_new | `Tickets::open` for tickets the platform handles (WhatsApp only when urgent) |
| abuse | scheduler every 15 min, `PlatformEvents::abuseScan` (each workspace once a day) |
| capacity | `Capacity::check` (80% / 100% of `whatsapp.max_live_sessions`) |
| backup_failed, ssl, queue_failures, resources, platform_down, numbers_down, sender_disconnected | watchdog |

## Platform WhatsApp number (one sender for the whole platform)

`app/Support/Platform/PlatformWhatsApp.php`. Senders card: **Platform WhatsApp number** (`admin_alerts.sender_number_id`)
+ optional **Fallback number** (`admin_alerts.fallback_number_id`). Every platform-originated WhatsApp message goes
through `PlatformWhatsApp::active()`: admin alerts, follow-ups (manual, bulk, automation), billing renewal / expiry
notices (`billing:renewals`), WhatsApp copies of notifications (`WhatsAppChannel`, Settings → Notifications).
The old per-feature numbers `followups.sender_number_id` and `billing.reminder_number_id` are gone.
- Choices: numbers in workspaces **owned by superadmin@msgcrm.in** (name, number, status); disconnected ones
  can't be picked. Customer workspaces' own campaigns / chats never use it.
- Main not connected → fallback (if connected) → none: alerts go by e-mail, renewal/notification WhatsApp is
  skipped (e-mail/in-app still go), follow-ups wait in the queue.
- Neither sender can be an alert recipient or a follow-up target. Deliveries record `sender_number_id` and
  `wa_message_id`; the test result shows both. Follow-ups page shows "Sending from …" (flags the fallback).
- Live (2026-12-05): main = +91 75671 25202 (#5, MsgCRM Official), fallback = +91 91523 46237 (#3).

## WhatsApp rules (protect the sender number)

- Only to numbers on the recipient list, never to the sender itself (checked in `AlertWhatsApp::sendTo`).
- 1 message every 5 s, 30 per hour (a combined message counts once); more than 3 alerts for a recipient within
  2 minutes are sent as one combined message.
- Quiet hours (IST): WhatsApp waits (`send_after`), e-mail still goes. Critical events ignore quiet hours.
- No sender chosen = WhatsApp alerts off. Sender not connected, or a message failing twice: the alert is e-mailed
  (to recipients who did not already get it) and "Alert sender number disconnected" is raised (at most once an hour).
- Messages mask any e-mail address and carry one admin link, except the "full details" events (sign-up, lead,
  partner application, payment received / attention, trials ended), which show the e-mail by the owner's request (Dec 2026).

## Settings

`admin_alerts.*` (sender, From name/address, Reply-To, quiet hours, matrix and template overrides as JSON) and
`alerts.enabled` (master switch). Thresholds stay in Admin → Settings → Alerts (`alerts.failed_jobs_spike` 11 =
"more than 10 in 15 min", `alerts.disk_pct` / `alerts.memory_pct` 90, `alerts.ssl_days` 7).
Delivery log: `admin_alert_deliveries`, pruned after 90 days (`model:prune`).


## Follow-up events (Dec 2026)
- `followup_reply`: a lead/customer replied on WhatsApp to an admin follow-up (all channels on).
- `followups_digest`: daily 9:30 IST e-mail of people who need a follow-up today. See docs/FOLLOWUPS.md.

## Rich alerts (Dec 2026)
- WhatsApp: multi-line, bold labels, empty lines dropped (`AdminAlerts::render` skips a bare `*Label:*`). E-mail: the
  card with every field and "Open in admin".
- `signup`: name, phone + wa.me, e-mail + verified, workspace, plan, trial end, source (partner ref code + name,
  Meta ad / UTM, or direct), country from the phone code (`PlatformEvents::phoneCountry`) and IP, sign-up time (IST),
  WhatsApp-updates tick.
- `lead_qualified` / `partner_application`: every form field, qualification + reason, ad / UTM.
- `payment_received` / `payment_attention`: customer, phone, e-mail, workspace, plan, amount incl. GST (+ breakdown),
  method, invoice number.
- `trial_ended_digest` (new): daily 9:30 IST (04:00 UTC), direct trials that ended in the last 24 h without a plan
  payment: name, phone, plan. Default e-mail + WhatsApp + bell.

## Times, numbers and incidents (Dec 2026)
- **Times:** the DB stores UTC; everything people see goes through `App\Support\Time`: admin alerts / admin panel
  always IST, customer screens / e-mails / exports in the workspace's zone (IST when unset). Format
  "7 Dec 2026, 11:16 PM IST"; relative time only after it ("… IST (14 min ago)"). Browser: `resources/js/lib/time.ts`
  defaults every `Intl.DateTimeFormat` / `toLocale*String` to the shared `tz` prop; `formatDateTime()` gives the format.
- **Never-linked numbers** (no `first_linked_at`): an expired QR / pairing code (engine 408 → `qr_timeout`) sets status
  `waiting_qr` ("Waiting for QR scan"), no retries, no drop events, no "disconnected" alerts or e-mails. Instead
  `numbers:unscanned-alert` (every 5 min) sends `qr_not_scanned` once per number after 30 min (name, phone, e-mail, workspace).
- **numbers_down** is one incident per number: "down" only after 5 min (`alerts.number_down_minutes`, default 5), a
  reminder at most every 60 min, "✅ Back online" once the number has stayed up 5 min (a drop in between keeps the incident open).
  Title: "SJX_MEDIA (+91 75671 25202) disconnected".
