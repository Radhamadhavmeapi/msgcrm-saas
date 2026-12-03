# Marketing-site lead intake (msgcrm.in → MsgCRM)

The demo and partner forms on **msgcrm.in** post to one public endpoint. MsgCRM checks the submission
for spam, decides **qualified** or **not a fit**, and stores it. Qualified leads become a contact and
deal in the platform workspace and alert the admins (Admin → System → Admin alerts). Valid leads are
also sent to Meta's Conversions API (server side): `Lead` for qualified ones, `LeadNotFit` for the rest. Admin screens: **Admin → Marketing leads** and **Admin → Settings → Marketing leads**.

## Endpoint

```
POST https://loginapi.msgcrm.in/api/public/leads
Content-Type: application/json
Accept: application/json
```

- CORS: only `https://msgcrm.in` and `https://www.msgcrm.in` (editable in settings). The preflight
  (`OPTIONS`) is answered with `204` for those origins, and `403` for any other origin.
- No cookies or auth headers. Don't send credentials (`fetch(..., { credentials: 'omit' })`).

## Request body

| Field | Type | Required | Notes |
|---|---|---|---|
| `form` | `"demo"` \| `"partner"` | yes | |
| `name` | string 2–100 | yes | |
| `business_name` | string ≤150 | yes | Agency name for partners |
| `email` | string ≤190 | yes | Valid address, no throwaway domains |
| `phone` | string ≤30 | yes | Any format; numbers without a country code are taken as India (+91). Stored as E.164 |
| `business_type` | string ≤50 | yes | Send a fixed value from your select, e.g. `retail`, `restaurant`, `clinic`, `education`, `real_estate`, `agency`, `student`, `job_seeker`, `personal_use`, `other`. Spaces and dashes become `_` |
| `team_size` | string ≤30 | no | e.g. `"1"`, `"2-5"`, `"6-20"`, `"20+"` |
| `monthly_customers` | string ≤30 | no | e.g. `"<100"`, `"100-500"`, `"500-2000"`, `"2000+"` |
| `city` | string ≤80 | no | |
| `interests` | string[] (≤20, each ≤60) | no | e.g. `["campaigns","live_chat","chatbot"]` |
| `message` | string ≤1000 | no | Free text |
| `website` | string ≤200 | partner only | Domain or URL; refused on the demo form |
| `clients_count` | string ≤30 | partner only | |
| `services` | string[] (≤20) | partner only | |
| `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term` | string ≤200 | no | Copy from the landing URL. Put the Meta ad name in `utm_content` (`{{ad.name}}`); reports group by it, falling back to `utm_campaign` |
| `fbclid` | string ≤500 | no | From the URL |
| `fbc` | string | no | `_fbc` cookie (`fb.1.<ms>.<fbclid>`). If it's missing, the server builds it from `fbclid` |
| `fbp` | string | no | `_fbp` cookie (`fb.1.<ms>.<random>`) |
| `event_id` | string ≤100, `[A-Za-z0-9._:-]` | recommended | The same id you pass to the browser pixel's `Lead` event (fired only when the answer is `qualified`), so Meta de-duplicates browser and server events |
| `page_url` | URL ≤500 | no | Used as `event_source_url` |
| `user_agent` | string ≤500 | no | Only used if the request has no User-Agent header |
| `turnstile_token` | string | when Turnstile is on | The Turnstile widget's token (the widget's own field name `cf-turnstile-response` is accepted too) |
| `hp` | string | must be empty | Honeypot. Render a hidden text input named `hp`; bots fill it |

Unknown fields are ignored.

### Partner applications (msgcrm.in/partners)

Send `source: "partners"` (the live form may also send `form: "partner"`; both work). Extra optional fields:

| Field | Type | Notes |
|---|---|---|
| `agency_name` | string ≤150 | Used as `business_name` when that is missing |
| `website` | domain or URL ≤200 | |
| `city` | string ≤80 | |
| `clients_range` | `1-10` \| `11-50` \| `51-200` \| `200+` | Anything else → 422 |
| `services` | string[] (≤20) | |
| `partner_plan` | `referral` \| `reseller` \| `free-whitelabel` \| `paid-whitelabel` \| `whitelabel-2yr` \| `not-sure` | Unknown slug → 422 |

`business_type` is optional for partners (defaults to `agency`). Partner applications that pass Turnstile and the
honeypot are always `qualified`; they appear in Admin → Partners → Applications. CAPI `Lead` uses your `event_id`.

### Partner plans

`GET https://loginapi.msgcrm.in/api/public/partner-plans` (cached 10 minutes, CORS for msgcrm.in):

```json
{ "ok": true, "gst_note": "All prices in INR, before 18% GST.",
  "plans": [ { "slug": "paid-whitelabel", "name": "Paid White-label", "type": "whitelabel", "fee": 24999, "currency": "INR", "gst_rate": 18,
               "term_months": 12, "included_accounts": 10,
               "wholesale": { "starter_year": 2499, "premium_year": 3499, "starter_month": null, "premium_month": null },
               "priority_support": false, "android_app_included": false, "conditions_summary": "No conditions. …" } ] }
```

### Referral sign-up

Send people to `https://login.msgcrm.in/register?ref=CODE`. The code is kept for 60 days and attributed at sign-up.

## Responses

**200: accepted**

```json
{ "ok": true, "status": "qualified", "duplicate": false, "event_id": "ev-123", "qualified_event_id": "ev-123-q" }
```

- `status`: `"qualified"` or `"not_fit"`. Show the matching thank-you page. `qualified_event_id` is `null` when the status is `not_fit`.
- `duplicate: true`: the same phone already sent the form within 24 h. You get the earlier answer and nothing new is stored.
- `event_id` is your `event_id`, or `lead-<id>` if you didn't send one.
- **Browser pixel:** fire `fbq('track', 'Lead', {}, { eventID: event_id })` **only when `status` is `qualified`** (the server sends
  `Lead` only for qualified leads, with the same id, so Meta de-duplicates). Optionally also
  `fbq('trackCustom', 'QualifiedLead', {}, { eventID: qualified_event_id })`. For `not_fit` you may fire
  `fbq('trackCustom', 'LeadNotFit', {}, { eventID: event_id })`; never `Lead`.
- A filled honeypot also gets a plain `200` `not_fit` answer, but nothing is stored.

**422: fix the form**

```json
{ "ok": false, "error": "validation_failed", "message": "Enter a valid mobile number, e.g. +91 98765 43210.",
  "errors": { "phone": ["Enter a valid mobile number, e.g. +91 98765 43210."] } }
```

```json
{ "ok": false, "error": "captcha_failed", "message": "Please complete the \"I am human\" check and try again." }
```

**429: too many** (per IP per hour, or per phone / e-mail per day)

```json
{ "ok": false, "error": "rate_limited", "message": "Too many requests. Please try again later.", "retry_after": 1800 }
```

**403:** `{"ok": false, "error": "origin_not_allowed"}` (the form was posted from another website).
**503:** `{"ok": false, "error": "disabled"}` (intake switched off in settings).

## Example (browser)

```js
const eventId = crypto.randomUUID();
const cookie = (n) => document.cookie.match('(^|;)\\s*' + n + '=([^;]+)')?.pop();
const q = new URLSearchParams(location.search);
const res = await fetch('https://loginapi.msgcrm.in/api/public/leads', {
  method: 'POST', credentials: 'omit',
  headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
  body: JSON.stringify({
    form: 'demo', name, business_name, email, phone, business_type, team_size, monthly_customers, city, interests,
    utm_source: q.get('utm_source'), utm_medium: q.get('utm_medium'), utm_campaign: q.get('utm_campaign'),
    utm_content: q.get('utm_content'), utm_term: q.get('utm_term'), fbclid: q.get('fbclid'),
    fbc: cookie('_fbc'), fbp: cookie('_fbp'), event_id: eventId, page_url: location.href,
    turnstile_token: turnstile.getResponse(), hp: form.hp.value,
  }),
});
const data = await res.json();
if (data.ok && data.status === 'qualified') fbq('track', 'Lead', {}, { eventID: data.event_id }); // same id as the server event
if (data.ok) location.href = data.status === 'qualified' ? '/thank-you' : '/thanks';
else showErrors(data.errors ?? { _: [data.message] });
```

## What happens on the server

1. **Checks, in this order:** honeypot → per-IP limit (10/hour) → validation (incl. disposable e-mail) → Turnstile (if a secret is set; if Cloudflare can't be reached the lead is accepted and flagged) → 24-hour duplicate check by phone → per phone / per e-mail limit (3/day).
2. **Qualification:** not a fit if `business_type` is in the blocked list (default `student, job_seeker, personal_use`), or a blocked word appears as a whole word in the business name, message, city, interests or services (default: job, jobs, salary, loan, astrology, horoscope, part time, work from home, earn money, betting, crypto). Both lists are editable.
3. **Qualified:** a contact is created (or reused, by phone) in the platform workspace, with tags `Demo request` / `Partner lead`, the business type, and `Ad: <ad name>`. A note holds every answer. A deal goes into the "Demo requests" / "Partner leads" pipeline at stage "New" (both created on the first lead). An admin alert goes out (Admin → System → Admin alerts: e-mail with every field, a short WhatsApp to the admin's own phone, bell, push). Not-fit leads are only in the 9:00 IST daily summary e-mail. The lead itself is never messaged on WhatsApp.
4. **Meta CAPI** (when on), queued with retries:
   - `Lead`: qualified leads only, with `event_id` (matches the browser pixel).
   - `QualifiedLead`: qualified leads, with `event_id-q`.
   - `LeadNotFit` (custom, no value): not-fit leads, with `event_id`.
   - `CompleteRegistration`: when the lead signs up on login.msgcrm.in, matched by e-mail or phone within 180 days.
   - `Purchase`: on that workspace's first approved payment, with value in INR.
   - Email, phone, first name, city and country are sent SHA-256 hashed. `fbc`, `fbp`, IP and user agent are sent as is.
   - The access token is stored encrypted and never logged.


## WhatsApp consent (Follow-ups)
The intake accepts an optional boolean `whatsapp_consent` (an "OK to message me on WhatsApp" tick box) and stores it
in `checks.whatsapp_consent`; Admin → Follow-ups counts such leads as opted in. The current site forms do not send it.

**Backfill.** `php artisan marketing:backfill-crm [--dry-run]` creates the contact + deal (same as `LeadCrm::push`) for
qualified leads that arrived before `marketing.workspace_id` was set; skips leads with a deal, test leads and "TEST…" names;
no messages, no alerts. **Open contact** on a lead whose contact lives in another workspace switches the admin to that
workspace first (members only, audited `workspace.switched`).
