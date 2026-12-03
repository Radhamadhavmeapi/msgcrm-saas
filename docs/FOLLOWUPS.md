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
wa_not_connected (no number ever linked) · connected_no_plan · trial_active (with days left: plan end date set, no
approved plan payment) · trial_ended · payment_pending (pending/review, or failed/rejected in 14 days with no later
approval) · renewal_due (paid, ends within 7 days) · expired (paid before, plan ended) · had_demo (by hand, or a
demo-form lead that signed up). Platform-collected payments only.

## WhatsApp opt-in (`optin`: in / email / out)
Admin override → opted out on the follow-up number's contact → opted in on that contact, or they have messaged that
number → the lead form's `whatsapp_consent` tick box → (setting `followups.lead_optin = form`) any demo-form lead →
otherwise e-mail only. **Finding (Dec 2026):** the msgcrm.in forms send no consent field. The demo form shows "By
submitting, you agree to be contacted about MsgCRM" (no tick box); the partner form's required "agree" box is the
Partner Agreement and is stripped from the payload. The intake now accepts an optional boolean `whatsapp_consent`.

## Sending (`FollowupSender`, every minute + right after a manual send)
- WhatsApp through `DirectSender` on the follow-up number (setting, default = Admin alerts sender), so opt-outs, plan
  limits and number caps apply and the chat shows in Live Chat (source `followup`).
- One WhatsApp per run, random 60–90 s apart, daily cap 30 (manual + automatic + bulk), automatic and bulk only
  10:00–19:00 IST. E-mail: 20 per run, From = one of the Admin alerts addresses, name "MsgCRM".
- Manual WhatsApp to someone not opted in needs the admin to tick "they agreed" (sets the override). Automatic and
  bulk WhatsApp go to opted-in people only; everyone else gets e-mail.
- Every queued message is re-checked before it goes (done, snoozed, opted out, automation stopped, stage left).
- Delivery ticks are copied from the chat message every 5 minutes.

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
