---
title: Understand API errors
summary: What each API error code means and what to do about it.
section: developers
order: 5
minutes: 8
level: intermediate
app: /developer/logs
next: [send-api, api-keys, api-playground]
keywords: api error, error code, 401, 403, 404, 409, 422, 429, 500, rate limit, validation failed, opted_out, retry-after, troubleshooting
---

## What this does

When the API can't do what you asked, it answers with an **error**: a number (the HTTP status) and a short code that says why.
This page lists every code :app returns and what to do.

Example: Sharma Traders' website gets `422 number_not_connected`. They reconnect their phone and the next message goes through.

## Before you start

- An API key: [Create and manage API keys](/docs/api-keys).
- Helpful: the [playground](/docs/api-playground), to repeat a failing request and see the answer.

## Steps

1. Read the HTTP status (a number like `422`) and the `code` in the answer.
2. Find the code in the tables below.
3. Do what the "What to do" column says.
4. To see recent errors, go to **Developer** → **Request log**. The **Status** column shows the number and the error code next to it.

   ![The Request log with status numbers and error codes like insufficient_scope](/docs-img/developers/request-log.webp)

### What an error looks like

Every error has the same shape:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The request is invalid.",
    "details": {
      "to": ["The to field is required."]
    }
  }
}
```

- `code`: a fixed word your software can check.
- `message`: a short explanation for people.
- `details`: only for `validation_failed`; it lists each wrong field.

### Key and access errors

| Status | Code | Meaning | What to do |
|---|---|---|---|
| 401 | `unauthenticated` | The key is missing, mistyped or revoked | Send `Authorization: Bearer msk_…` with the full key. Make a new key if it was revoked |
| 403 | `insufficient_scope` | The key doesn't have the scope this request needs | Create a key with that scope ([API keys](/docs/api-keys)) |
| 403 | `plan_feature_missing` | Your plan doesn't include API access | Upgrade your plan ([Plans and billing](/docs/billing-plans)) |
| 403 | `workspace_suspended` | The workspace is suspended | Contact support |
| 403 | `forbidden` | This action is not allowed | Check the request; contact support if it should work |

### Limit errors

| Status | Code | Meaning | What to do |
|---|---|---|---|
| 429 | `rate_limited` | The key made more calls this minute than its **Requests per minute** | Wait the seconds in the `Retry-After` header, then retry. Or raise the limit on a new key |
| 429 | `too_many_requests` | More than 30 failed logins (bad keys) from your server in one minute | Fix the key, wait a minute |
| 429 | `monthly_limit_reached` | Your plan's API calls for this month are used up | Wait for next month or upgrade |

Every successful answer has `X-RateLimit-Limit` and `X-RateLimit-Remaining` headers, so your software can slow down before it hits the limit.

### Request errors

| Status | Code | Meaning | What to do |
|---|---|---|---|
| 422 | `validation_failed` | A field is missing or wrong (e.g. bad phone number) | Read `details` and fix those fields |
| 404 | `not_found` | The ID (number, contact, template, flow…) or the address doesn't exist in this workspace | Check the ID and the path |
| 405 | `method_not_allowed` | Wrong method, e.g. `GET` where `POST` is needed | Check the [API documentation](/docs/api) |
| 409 | `duplicate` | A contact with this phone already exists | Find it with `GET /contacts?search=…` and update it instead |
| 422 | `contact_limit_reached` | Your plan's contact limit is full | Delete old contacts or upgrade |
| 422 | `empty_audience` | A bulk send or campaign has no one valid to message | Check the phone numbers; all may be invalid or opted out |

### Sending errors (all 422)

| Code | Meaning | What to do |
|---|---|---|
| `opted_out` | The customer opted out of your messages | Don't send. See [Opted-out contacts](/docs/opted-out-contacts) |
| `number_not_connected` | Your WhatsApp number is not connected | Reconnect it ([Number disconnected](/docs/number-disconnected)) |
| `number_paused` | Sending is paused on this number | Open the number on the **Numbers** page and click **Resume sending** |
| `number_cap_reached` | The number hit its hourly or daily message cap | Wait, or send from another number |
| `monthly_message_limit` | Your plan's messages for this month are used up | Upgrade or wait for next month ([How limits work](/docs/how-limits-work)) |
| `plan_expired` | Your plan expired, so sending is paused | Renew your plan |
| `sending_suspended` | The platform suspended sending for this workspace | Contact support |
| `throttled` | Sending is limited for a short while | Try again later |
| `whatsapp_rejected` | WhatsApp refused the message | Check the number and content; see [Message failed](/docs/message-failed) |

### Idempotency errors

| Status | Code | Meaning | What to do |
|---|---|---|---|
| 409 | `idempotency_key_reused` | You used the same `Idempotency-Key` with a different body | Use a new key for each new message |
| 409 | `idempotency_in_progress` | The first request with this key is still running | Wait a few seconds, then retry |
| 422 | `invalid_idempotency_key` | The key is longer than 100 characters | Use a shorter key |

### Server errors

| Status | Code | Meaning | What to do |
|---|---|---|---|
| 500 | `server_error` | Something broke on our side | Retry after a short wait with the same `Idempotency-Key`. If it continues, contact support |
| other | `http_error` | Another HTTP problem | Read `message` |

## Check it worked

- After the fix, the same request returns `200`, `201` or `202`.
- The **Request log** shows the new call with a green status and no error code.

## Tips & common mistakes

- Retry only `429` and `500` errors, and wait between tries. Retrying a `4xx` error without changing anything gives the same error.
- Always send an `Idempotency-Key` on `POST` requests, so retries never send a message twice.
- Phone numbers need the country code: `+919876543210` or `919876543210`.

> [!WARNING]
> Never retry `opted_out` with another number or a trick. The customer asked you to stop. Messaging them anyway leads to reports and bans.

## Next

- [Send a WhatsApp message with the API](/docs/send-api)
- [Create and manage API keys](/docs/api-keys)
- Full reference: [API documentation](/docs/api)
