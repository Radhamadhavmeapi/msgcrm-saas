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

## WhatsApp rules (protect the sender number)

- Only to numbers on the recipient list, never to the sender itself (checked in `AlertWhatsApp::sendTo`).
- 1 message every 5 s, 30 per hour (a combined message counts once); more than 3 alerts for a recipient within
  2 minutes are sent as one combined message.
- Quiet hours (IST): WhatsApp waits (`send_after`), e-mail still goes. Critical events ignore quiet hours.
- No sender chosen = WhatsApp alerts off. Sender not connected, or a message failing twice: the alert is e-mailed
  (to recipients who did not already get it) and "Alert sender number disconnected" is raised (at most once an hour).
- Messages mask any e-mail address and carry one admin link.

## Settings

`admin_alerts.*` (sender, From name/address, Reply-To, quiet hours, matrix and template overrides as JSON) and
`alerts.enabled` (master switch). Thresholds stay in Admin → Settings → Alerts (`alerts.failed_jobs_spike` 11 =
"more than 10 in 15 min", `alerts.disk_pct` / `alerts.memory_pct` 90, `alerts.ssl_days` 7).
Delivery log: `admin_alert_deliveries`, pruned after 90 days (`model:prune`).


## Follow-up events (Dec 2026)
- `followup_reply`: a lead/customer replied on WhatsApp to an admin follow-up (all channels on).
- `followups_digest`: daily 9:30 IST e-mail of people who need a follow-up today. See docs/FOLLOWUPS.md.
