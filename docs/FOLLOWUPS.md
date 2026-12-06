# Follow-ups (Admin → Sales & growth → Follow-ups)

Makes sure no direct MsgCRM lead or sign-up goes unattended. Code: `app/Support/Followups/*`,
`app/Http/Controllers/Admin/FollowupController.php`, page `resources/js/pages/admin/followups.tsx`.

## Who is listed (`Followups::sync()`, every 10 min and when the page is opened)
- **Website leads**: qualified marketing leads, not test (`is_test` or a name starting with "TEST"), not an approved
  partner (`reseller_id`), that do not match an account (lead `user_id`, e-mail or phone). Not-fit leads never appear.
- **Direct sign-ups**: users who own a workspace without a reseller, are not super admins, have no `reseller_id`
  and no `referred_by_reseller_id`. Partners' customers, legacy-reseller customers and invited team members never appear.
  A lead that signs up is merged into the sign-up row (history kept).
- Partner-referred sign-ups are only counted (Tracker).

## Stage chips (several at once; recomputed on every sync)
lead_new · email_unverified · never_logged_in (no login more than 30 min after sign-up, account older than a day) ·
wa_not_connected (no number ever linked) · connected_not_used (a number linked 24 h+ ago, but no message sent (number
warm-up does not count), no campaign, no chatbot flow and no imported contacts; disappears as soon as they use it) · connected_no_plan · trial_active (with days left: plan end date set, no
approved plan payment) · trial_ended · payment_pending (pending/review, or failed/rejected in 14 days with no later
approval) · renewal_due (paid, ends within 7 days) · expired (paid before, plan ended) · had_demo (by hand, or a
demo-form lead that signed up). Platform-collected payments only.

## Templates (Follow-ups → Templates)
Built in (`Stages::defaults()`), editable and resettable ("Built-in" badge, "Reset to default"); edits are stored per template
key in `followups.templates`, so a deploy never overwrites them. Each templated stage has its main template (key = stage);
extra templates name their stages and may add a condition:
- `connected_not_used` → "Connected, not used yet" (campaign guide + flow-builder guide).
- `trial_last_day` → stage Trial active, only when `trial_days_left = 1` ("Trial ends tomorrow"). Suggested ahead of the funnel order.
- `limited_offer` → stages Trial ended, Connected no plan, Expired / cancelled. Uses the Current offer; `{{business}}` falls back to the first name.

Variables: name, business, trial_days_left, renewal_date, signup_link, login_link, pricing_link, payment_link, renew_link,
guide_link, coupon_line, connect_link (/docs/connect-qr), campaign_guide (/docs/campaigns), flow_guide (/docs/flow-builder),
coupon_code, offer_text, offer_ends. `{{payment_link}}` = `/billing?ws=<their workspace>&plan=<their plan, or the coupon's
first plan>`, plus `&coupon=CODE` in offer templates: the billing page switches to that workspace (only one they belong to)
and opens checkout with the code filled in; the quote and checkout validate the coupon again.

A picked template (manual, bulk, or a rule's "template") only goes to people it fits: one of its stages and its condition.

## Current offer (Follow-ups → Settings)
Offer text, coupon (platform coupons), end date (23:59 IST that day) and on/off (`followups.offer_*`). Fills
`{{offer_text}}`, `{{coupon_code}}`, `{{offer_ends}}` ("31 Dec"). Any template using them is **disabled automatically** while
the offer is off, incomplete, past its end date, or its coupon is off / expired / used up (`Offer::problem()`): it cannot be
previewed for a person, sent, bulk-sent or picked by automation, and a queued one is cancelled before it goes. Set up on
2026-12-04 with coupon MSGCRM20 (20% off the first payment of Starter or Premium, once per workspace, never-paid customers
only, until 31 Dec 2026 23:59 IST) by migration `2026_12_18_000100_followup_offer` (only if not already there).

Coupons (Admin → Coupons) now also have "One use per workspace" (an approved payment, or one under review, with the code)
and "New customers only" (no approved paid plan / add-on payment yet). A date-only "valid until" means 23:59 IST that day.

## WhatsApp opt-in (`optin`: in / email / out)
Admin override → opted out on the follow-up number's contact → opted in on that contact, or they have messaged that
number → the lead form's `whatsapp_consent` tick box → (setting `followups.lead_optin = form`) any demo-form lead →
otherwise e-mail only. **Finding (Dec 2026):** the msgcrm.in forms send no consent field. The demo form shows "By
submitting, you agree to be contacted about MsgCRM" (no tick box); the partner form's required "agree" box is the
Partner Agreement and is stripped from the payload. The intake now accepts an optional boolean `whatsapp_consent`.

## Sending (`FollowupSender`, every minute + right after a manual send)
- WhatsApp through `DirectSender` from the Platform WhatsApp number (Admin alerts → Senders; its fallback while it is down), so opt-outs, plan
  limits and number caps apply and the chat shows in Live Chat (source `followup`).
- One WhatsApp per run, random 60–90 s apart, daily cap 30 (manual + automatic + bulk), automatic and bulk only
  10:00–19:00 IST. E-mail: 20 per run, From = one of the Admin alerts addresses, name "MsgCRM".
- Manual WhatsApp to someone not opted in needs the admin to tick "they agreed" (sets the override). Automatic and
  bulk WhatsApp go to opted-in people only; everyone else gets e-mail.
- Every queued message is re-checked before it goes (done, snoozed, opted out, automation stopped, stage left).
- Delivery ticks are copied from the chat message every 5 minutes.

**Duplicate guard:** the same template to the same person within 24 h (queued or sent, any channel) is refused unless
"Send again anyway" is ticked; bulk skips them; automation never repeats a template within 20 h. Sent WhatsApp
follow-ups show in the sender number's Live Chat (open, unassigned, no SLA until they reply).

## Automation (OFF by default, `followups.automation`)
Rules `{stage, wait_hours, channel, repeats, every_days, enabled}` in `followups.rules`. Stops on reply
(`Followups::inbound`, hooked in `Inbox::incoming` – also raises the `followup_reply` admin alert), on Mark done, and
on payment (pre-sale stages disappear, queued messages are cancelled).

## Bulk "Send to all N"
Uses the current filters; the request must carry the count shown (`confirm`), else it is refused. Each person gets
their own first templated stage (or one chosen template).

## Alerts
`followup_reply` (all channels) and `followups_digest` (e-mail, daily 9:30 IST: who needs a follow-up today).
The admin dashboard shows a "Needs attention" card (`Followups::attention()`).

## Customer journey (Follow-ups → Journey, Dec 2026)
Code: `app/Support/Followups/Journey.php` (steps, copy, conditions, triggers, scheduler, funnel), sent by
`FollowupSender` (same Platform WhatsApp number + fallback, throttle and daily cap), e-mail `App\Mail\JourneyMail`
(`mail/journey.blade.php`). Every step **on by default**; each has a switch, timing and editable WhatsApp / e-mail /
button copy in English + Hinglish (Hinglish when the person's language is Hindi; empty = English), with preview.
Overrides live in `followups.journey` (JSON). Kept apart from manual follow-ups: messages carry `journey_step`
(`journey_key` = step or step:lead/payment id), never set "last contacted", the tracker or stage automation.

| Step | Trigger | Timing (default) | Condition (re-checked when queued and right before sending) |
|---|---|---|---|
| J1 Welcome | sign-up (`Registered` → `StartJourney` job) | instant | direct sign-up |
| J2 Demo thanks | qualified demo lead (`LeadIntake`) | instant | not signed up |
| J3 Partner received | partner application | instant | – |
| J4 One step left | sign-up | +120 min | number not connected, not paid |
| J5 You're live | sign-up | +120 min | number connected |
| J6 Tip of the day | sign-up | day +1, 10:00 IST | on trial, not paid |
| J7 Trial ends today | trial end | that day, 11:00 IST | not paid, trial ends today |
| J8 Limited offer | trial end | day +1, 11:00 IST | not paid, Current offer on (English copy = "Limited-time offer" template) |
| J9 Thank you | approved platform plan payment (`Billing::approve`) | instant | – |
| J10 Payment help | plan payment pending / failed (scheduler) | +30 min | still not paid, nothing in review; once per 3 days |

- **No backfill:** `followups.journey_since` (set by migration `2026_12_27_000100` at deploy). Earlier sign-ups,
  leads and payments never enter. Only direct people (Follow-ups' own rules): partner / reseller customers never do.
- **WhatsApp:** only with consent (sign-up tick box "Send me setup help and updates on WhatsApp", pre-ticked; or the
  usual opt-in). J9 / J10 also go to people who signed up before the tick box (consent unknown), unless they opted
  out or unticked it. `09:00–20:00 IST` (`followups.journey_window_*`); at most one journey WhatsApp per person per
  IST day, J1/J2/J3/J9 exempt but never more than two a day; waiting longer than 36 h cancels the WhatsApp.
- **STOP / UNSUBSCRIBE** (the opt-out keywords) on the platform number → `journey_wa_off_at`, queued journey
  WhatsApp cancelled; e-mail continues. **E-mail** always goes, branded (logo, one button, footer with
  `billing.company_name` + `billing.address`, unsubscribe link `u/journey/{person}` signed; GET asks, POST unsubscribes),
  From "MsgCRM Team" (`followups.journey_from_name`) on the current SMTP, Reply-To `followups.journey_reply_to`
  (support@msgcrm.in).
- **Logging:** each step's outcome in `followup_people.journey` (queued / skipped + why); messages in the person's
  history (by "Journey Jn"), WhatsApp in Live Chat on the platform number (source followup). A reply to a journey
  WhatsApp raises the `followup_reply` alert.
- **Funnel** on the tab: sign-ups → welcomed → connected → paid (since the deploy), counts per step.
- **Live check:** `php artisan msgsaas:journey-test you+journey@example.com --phone=91…` creates one test sign-up
  (real sign-up alert + J1), then runs every step one minute apart (dates ignored; J3 and J5 by e-mail only, so at
  most 8 WhatsApp); `--status` shows it, `--cleanup` deletes the user, workspace and log. Test mode is a flag on
  that one person only.
