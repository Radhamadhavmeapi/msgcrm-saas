# Partner programme

Built on the existing reseller system: a **partner** is a reseller with a partner plan. Existing resellers are
`legacy` (old behaviour, incl. commission on the total with GST) until an admin assigns a plan.

## Plans (`partner_plans`, Admin → Partner plans)

| slug | type | fee (before GST) | term | included | wholesale / customer / year (Starter · Premium) | monthly |
|---|---|---|---|---|---|---|
| referral | referral | 0 | — | 0 | — (earns commission) | — |
| reseller | reseller | 0 | 12 m | 0 | 2,999 · 3,999 | 349 · 449 |
| free-whitelabel | whitelabel | 0 | 12 m | 0 | 3,499 · 4,499 | — |
| paid-whitelabel | whitelabel | 24,999 | 12 m | 10 Starter | 2,499 · 3,499 | — |
| whitelabel-2yr | whitelabel | 44,999 | 24 m | 25 Starter | 2,499 · 3,499 | — |

All numbers and conditions are editable (Admin → Partner plans). Programme settings (`partners.*`): volume tiers
(`50:10, 100:20`), referral rate/months (20% / 12), payout minimum (₹1,000), unpaid grace (7 days), trials
(10 at a time, 14 days), agreement version (`2026-12-v1`) + URL, add-on prices, the platform plans behind the
Starter / Premium tiers (default: first active platform plan whose name starts with "Starter" / "Premium").

## Partner record (columns on `resellers`)

`partner_plan_id`, `partner_status` (applied | active | warning | domain_sleeping | suspended | legacy),
`pending_partner_plan_id` (downgrade at term end), `partner_started_at` (billing date anchor), `partner_term_ends_at`,
`activated_at` (free white-label goes live with its first paid customer), included accounts total/used,
`wholesale_interval`, `referral_code`, `commission_balance` (mirror of the ledger balance), agreement version +
accepted at, `conditions_waived`, warning/sleep timestamps.

## Money flows (`App\Support\Partners\Partners`)

- **Customer accounts** (`partner_charges`, before GST): creating / renewing / Starter→Premium charges the partner.
  Included accounts first (valid for the term; Premium on an included account = the Premium − Starter difference).
  Yearly charges are prorated to the partner's billing date (anniversary of `partner_started_at`); the Reseller
  plan may bill monthly. Volume discount from the live paid customer count at charge time. Renewal charges are
  created 7 days before a customer's paid-up date (auto-renew on by default).
- **Paying**: the partner pays from its own account through the normal checkout (`payments.purpose = partner`,
  always the platform's Razorpay / UPI / bank / manual, platform GST invoice). Approval marks the charges paid.
- **Unpaid**: a wholesale charge still pending 7 days after it fell due makes that customer **read-only**
  (`workspaces.read_only_at`; web: changes refused with a toast, API: 423, sending paused). Nothing is deleted;
  paying restores it at once.
- **Trials**: up to 10 concurrent free customer trials per partner (14 days, tier plan).
- **Live paid customer**: `workspaces.partner_paid_until` in the future.

## Conditions (daily job `partners:daily`, 01:00 UTC)

- Free white-label: ≥ 3 paid customers within 90 days of activation, then ≥ 1 live paid customer → else `warning` + e-mail.
  Customers are never paused.
- Free white-label and 2-year: 60 days in a row with no live paid customer → the custom domain **sleeps**
  (neutral "temporarily unavailable" page with a customer sign-in link). Customers sign in at the fallback
  **https://login.msgcrm.in/p/<partner-slug>** (sets a `partner_brand` cookie, partner brand on our domain).
  The next paid customer wakes the domain.
- Admin can waive conditions per partner. Term end: scheduled downgrade, or the next term's fee (paid plans).

## Referrals (`App\Support\Partners\Referrals`)

`https://msgcrm.in/?ref=CODE` → the site passes it on as `https://login.msgcrm.in/register?ref=CODE` (kept in a
60-day `ref` cookie). Attributed at sign-up, locked. 20% of each payment (before GST) in the 12 months after the
customer's first payment; Admin → Payments → "Mark refunded" reverses it. No commission on customers the partner
bills itself. Payouts from ₹1,000, paid manually by the admin with a reference (`partner_payouts`, ledger entry).

## Add-ons

Extra number / extra agent (per customer, ₹600/yr prorated), branded Android app (₹9,999 setup incl. first year,
then ₹3,999/yr; included in whitelabel-2yr), landing page ₹2,500, user guide ₹1,500, both ₹3,500. One-time add-ons
create an admin fulfilment task (`partner_addon_tasks`); they never block anything.

## Capacity guard (`App\Support\Partners\Capacity`)

`whatsapp.max_live_sessions` (default 20): connected + connecting numbers across all workspaces. New connections
stop at the limit with a friendly message; existing sessions are never dropped. Admin bell + e-mail at 80% and 100%
(`capacity:check`, every 5 minutes). Admin → Partners → Capacity.

## White-label

Partner name, logo, colours, support e-mail / phone / WhatsApp, terms + privacy links and the e-mail sender name come
from `reseller_brandings`. The phone's "Linked devices" entry shows "<brand> (Mac OS)" for white-label customers
(engine `browser_name`); direct and Reseller-plan customers keep "Chrome (Mac OS)". The API base shown to a
white-label customer is the partner's own domain.

## Admin

Admin → Partner plans (CRUD + programme settings), Admin → Partners (partners with filters, assign plan, waive,
ledger / charges / invoices; Applications from the website; Payouts; Add-on tasks; Capacity).

## Website contract

`POST /api/public/leads` with `source: "partners"` (or `form: "partner"`) + `agency_name`, `website`, `city`,
`clients_range` (1-10 | 11-50 | 51-200 | 200+), `services[]`, `partner_plan` (a plan slug or `not-sure`) →
always `qualified` (after Turnstile + honeypot), lands in Admin → Partners → Applications, CAPI `Lead` with the
site's `event_id`. `GET /api/public/partner-plans` (cached 10 min, CORS msgcrm.in). See docs/MARKETING_LEADS.md.
