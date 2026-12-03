---
title: Get events with webhooks
summary: Let :app tell your server the moment a message arrives, is delivered, or a deal is won.
section: developers
order: 4
minutes: 15
level: advanced
app: /developer/webhooks
next: [api-errors, integrations, send-api]
keywords: webhook, events, callback, signature, hmac, sha256, verify, retries, message.incoming, message.status, payload, replay
---

## What this does

A **webhook** is a message from :app to your server. When something happens (a new WhatsApp message, a delivery receipt, a won deal), :app sends the details to a web address you choose.
Your server can then save it, reply, or update another system, without asking :app again and again.

Example: Iyer Clinic gets a `message.incoming` webhook for every patient message, and their booking software adds it to the patient's file.

## Before you start

- You must be the workspace **Owner** or an **Admin**: [Team and roles](/docs/team-roles).
- A web address on your server that can receive a `POST` request. It must start with `https://` and be reachable from the internet.
- A developer who can add code to that address.

## Steps

### Add a webhook

1. Go to **Developer** and click the **Webhooks** tab.
2. Click **New webhook**.
3. In **URL (https)**, paste your server's address, e.g. `https://patelsweets.in/hooks/whatsapp`.
4. Under **Events**, tick the events you want. `message.incoming` and `message.status` are ticked for you.

   ![The New webhook window with the URL box and the list of events](/docs-img/developers/webhook-new-dialog.webp)

5. Click **Create webhook**.
6. A box **Signing secret** appears. It starts with `whsec_`. Copy it and store it on your server. It is shown only once.

### Test it

1. On the webhook's row, click **Send test**. :app sends a `ping` event.

   ![A saved webhook with its events, the Send test button and the delivery log below](/docs-img/developers/webhooks-list.webp)

2. Look at the delivery log under the webhooks. Each row shows **Event**, **Status**, **Response** and **When**.
3. For a fuller test, open the **Webhook tester** tab. Choose your URL in **Send to** and an event in **Event**, then click **Send test event**. You see exactly what was sent and what your server answered.

   ![The Webhook tester tab with Send to, Event and the Send test event button](/docs-img/developers/webhook-tester.webp)

### The events

| Event | When it is sent |
|---|---|
| `message.incoming` | A customer sends you a WhatsApp message |
| `message.status` | A sent message becomes `sent`, `delivered`, `read` or `failed` |
| `number.status` | A number becomes `connected`, `disconnected` or `logged_out` |
| `contact.created` | A new contact is added (by hand, import, API, form…) |
| `campaign.completed` | A campaign finishes |
| `flow.completed` | A chatbot flow reaches its end |
| `flow.handoff` | A chatbot flow hands the chat to a person |
| `form.submitted` | Someone fills in one of your chat forms |
| `deal.stage_changed` | A deal moves to another stage |
| `deal.won` / `deal.lost` | A deal is marked won or lost |

### What your server receives

Every webhook is a `POST` with a JSON body like this (here a `message.incoming`):

```json
{
  "id": "evt_01jexample7k2m9q4r5s6t7v8w9",
  "event": "message.incoming",
  "created_at": "2026-12-03T10:15:00+05:30",
  "workspace_id": 12,
  "data": {
    "message_id": 5531,
    "wa_message_id": "3EB0C4F2A1B2",
    "number_id": 1,
    "from": "919876543210",
    "name": "Asha Rao",
    "contact_id": 42,
    "type": "text",
    "text": "Is the Diwali hamper still available?",
    "received_at": "2026-12-03T10:15:00+05:30"
  }
}
```

The `id` is unique for each event. If you receive the same `id` twice, ignore the second one.

### Check the signature

Anyone could send a fake request to your address. To be sure it came from :app, check the **signature**: a code made from your signing secret and the body.

Each webhook has this header:

```
X-Webhook-Signature: t=1764736500,v1=5f2c…e91a
```

- `t` is the time it was sent (Unix seconds).
- `v1` is HMAC-SHA256 (a standard way to sign data) of the text `t` + `.` + the raw body, using your signing secret, written in hex.
- Webhooks added before 13 December 2026 also get the same value in an older header name, so code written for it keeps working. New code should read `X-Webhook-Signature`.

Your server rebuilds `v1` and compares. Use the **raw** body exactly as received, before any JSON parsing.

#### PHP

```php
<?php
$secret = getenv('WA_WEBHOOK_SECRET'); // whsec_...
$body = file_get_contents('php://input');
$header = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '';

parse_str(str_replace(',', '&', $header), $sig); // ['t' => ..., 'v1' => ...]
$expected = hash_hmac('sha256', ($sig['t'] ?? '') . '.' . $body, $secret);

if (empty($sig['v1']) || !hash_equals($expected, $sig['v1']) || abs(time() - (int) $sig['t']) > 300) {
    http_response_code(401);
    exit;
}

$event = json_decode($body, true);
// ... save $event['data'] ...
http_response_code(200);
```

#### Node.js (Express)

```js
const express = require('express');
const crypto = require('crypto');
const app = express();

app.post('/hooks/whatsapp', express.raw({ type: 'application/json' }), (req, res) => {
  const header = req.get('X-Webhook-Signature') || '';
  const sig = Object.fromEntries(header.split(',').map((p) => p.split('=')));
  const expected = crypto
    .createHmac('sha256', process.env.WA_WEBHOOK_SECRET)
    .update(`${sig.t}.${req.body}`)
    .digest('hex');

  const ok = sig.v1 && sig.v1.length === expected.length &&
    crypto.timingSafeEqual(Buffer.from(sig.v1), Buffer.from(expected)) &&
    Math.abs(Date.now() / 1000 - Number(sig.t)) < 300;
  if (!ok) return res.sendStatus(401);

  const event = JSON.parse(req.body);
  // ... save event.data ...
  res.sendStatus(200);
});
```

#### Python (Flask)

```python
import hmac, hashlib, os, time
from flask import Flask, request, abort

app = Flask(__name__)

@app.post("/hooks/whatsapp")
def hook():
    body = request.get_data()
    sig = dict(p.split("=", 1) for p in request.headers.get("X-Webhook-Signature", "").split(",") if "=" in p)
    expected = hmac.new(os.environ["WA_WEBHOOK_SECRET"].encode(), f"{sig.get('t', '')}.".encode() + body, hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, sig.get("v1", "")) or abs(time.time() - int(sig.get("t", 0))) > 300:
        abort(401)
    event = request.get_json()
    # ... save event["data"] ...
    return "", 200
```

The 5-minute (300 seconds) time check stops someone from re-sending an old, copied webhook.

## Check it worked

- After **Send test**, the delivery log shows a `ping` row with status **success** and your server's answer, e.g. `200`.
- The webhook row says **last success** and a time.

## Tips & common mistakes

- **Answer fast.** Reply with any `2xx` code (like `200`) within 10 seconds. Do slow work after replying.
- **Retries.** Any other answer, or no answer, counts as a failure. :app tries again after 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours (about 14 hours in total). After that the delivery is marked **failed**.
- **Replay.** Fixed your server? Click **Replay** on a delivery row to send it again.
- The webhook row shows how many **failures in a row** there were. It resets after the next success.
- The delivery log shows the newest 50 deliveries.
- Your address must be public `https`. Local or private addresses (like `localhost` or `192.168.…`) are refused.
- Lost the signing secret? Delete the webhook and create it again to get a new one.
- Test events from the **Webhook tester** carry `"test": true` and are not saved in the delivery log. Their sample `data` can differ slightly from real events, so build on the table and example above.

## Next

- [Understand API errors](/docs/api-errors)
- [Connect your store and tools](/docs/integrations)
- Full reference: [API documentation](/docs/api)
