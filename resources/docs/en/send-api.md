---
title: Send a WhatsApp message with the API
summary: Send a text message from your own website or software with one API call.
section: developers
order: 3
minutes: 10
level: intermediate
app: /developer/keys
next: [webhooks, api-errors, api-playground]
keywords: send message api, post messages, curl, php, node, python, idempotency, number_id, text message, rest api
---

## What this does

Your website or software can send a WhatsApp message through :app with one **API call** (a request your server sends over the internet).
The message goes out from your connected number, just like a message you send by hand.

Example: When a customer orders on the Patel Sweets website, the website calls the API and the customer gets "Hi Asha, your order A123 is confirmed!" on WhatsApp.

## Before you start

- An API key with the `messages.send` scope: [Create and manage API keys](/docs/api-keys).
- A connected WhatsApp number: [Connect your number](/docs/connect-qr).
- A developer (or you) who can add a few lines of code to your website or server.

## Steps

1. Open **Developer**. On the **API keys** tab, copy the **Base URL**. This is your API base URL, e.g. `https://loginapi.msgcrm.in/api/v1`. It may be different on your account, so always use the one shown there.
2. Find your number's ID. Open the **Playground** tab: the **Number** box shows it as `#1`, `#2`…
3. Send a `POST` request to your base URL + `/messages` with these parts:
   - Header `Authorization: Bearer <your key>` (your full key, starting with `msk_`).
   - Header `Content-Type: application/json`.
   - Header `Idempotency-Key` with a unique value for this message (see below).
   - A JSON body with `number_id`, `to`, `type` and `text`.
4. Check the answer. `201` means the message was sent.

   ![The Playground with POST /messages selected and its example JSON body](/docs-img/developers/playground-send.webp)

### The body fields

| Field | Required | What to put |
|---|---|---|
| `number_id` | Yes | The ID of the number to send from, e.g. `1` |
| `to` | Yes | The customer's phone with country code, e.g. `+919876543210` |
| `type` | Yes | `text` for a normal message |
| `text` | Yes for `text` | The message, up to 4096 characters |
| `variables` | No | Extra values for the text, e.g. `{"order_id": "A123"}` fills `{{order_id}}` |

The text can also use contact details like `{{first_name}}`, a fallback like `{{first_name|there}}`, and spintax like `{Hi|Hello}`. See [Variables and spintax](/docs/variables-spintax).

### cURL

```bash
curl -X POST 'https://loginapi.msgcrm.in/api/v1/messages' \
  -H 'Authorization: Bearer msk_your_key_here' \
  -H 'Content-Type: application/json' \
  -H 'Idempotency-Key: order-A123-confirmation' \
  -d '{"number_id": 1, "to": "+919876543210", "type": "text", "text": "Hi {{first_name|there}}, your order {{order_id}} is confirmed!", "variables": {"order_id": "A123"}}'
```

### PHP

```php
<?php
$ch = curl_init('https://loginapi.msgcrm.in/api/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . getenv('WA_API_KEY'),
        'Content-Type: application/json',
        'Idempotency-Key: order-A123-confirmation',
    ],
    CURLOPT_POSTFIELDS => json_encode([
        'number_id' => 1,
        'to' => '+919876543210',
        'type' => 'text',
        'text' => 'Hi {{first_name|there}}, your order {{order_id}} is confirmed!',
        'variables' => ['order_id' => 'A123'],
    ]),
]);
$response = json_decode(curl_exec($ch), true);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
```

### Node.js

```js
const res = await fetch('https://loginapi.msgcrm.in/api/v1/messages', {
  method: 'POST',
  headers: {
    Authorization: `Bearer ${process.env.WA_API_KEY}`,
    'Content-Type': 'application/json',
    'Idempotency-Key': 'order-A123-confirmation',
  },
  body: JSON.stringify({
    number_id: 1,
    to: '+919876543210',
    type: 'text',
    text: 'Hi {{first_name|there}}, your order {{order_id}} is confirmed!',
    variables: { order_id: 'A123' },
  }),
});
const data = await res.json();
```

### Python

```python
import os, requests

res = requests.post(
    "https://loginapi.msgcrm.in/api/v1/messages",
    headers={
        "Authorization": f"Bearer {os.environ['WA_API_KEY']}",
        "Idempotency-Key": "order-A123-confirmation",
    },
    json={
        "number_id": 1,
        "to": "+919876543210",
        "type": "text",
        "text": "Hi {{first_name|there}}, your order {{order_id}} is confirmed!",
        "variables": {"order_id": "A123"},
    },
)
print(res.status_code, res.json())
```

### What is the Idempotency-Key?

An **Idempotency-Key** is a label you choose for one message, like `order-A123-confirmation`. If your server sends the same request twice (for example after a network error), :app sends the message only once and returns the first answer again.

- Use a new key for every new message. Reuse the same key only when you retry the same message.
- Keys are remembered for 24 hours and can be up to 100 characters.
- Reusing a key with a different body gives a `409` error.

## Check it worked

A successful call returns `201` and the message details:

```json
{
  "data": {
    "id": 1001,
    "number_id": 1,
    "to": "919876543210",
    "direction": "out",
    "type": "text",
    "status": "sent",
    "wa_message_id": "3EB0C4F2A1B2",
    "created_at": "2026-12-03T10:15:00+05:30",
    "delivered_at": null,
    "read_at": null
  }
}
```

- The message also appears in **Live Chat** for that customer.
- To follow it later, call `GET /messages/1001` (scope `messages.read`), or get `message.status` [webhooks](/docs/webhooks) when it is delivered and read.

## Tips & common mistakes

- Keep the key in a server setting (like `WA_API_KEY` above), never in the page code visitors can see.
- Other types work the same way: `image`, `video`, `audio` and `document` (with `media_url` or `media_id` and an optional `caption`), `template` (with `template_id`), `location`, `contact`, `poll` and `buttons`. See the [API documentation](/docs/api).
- A template's ID is the number in the address bar when you edit it, e.g. `/templates/12/edit` means `12`.
- To message many people, use `POST /messages/bulk`. It sends slowly, with gaps, like a campaign. Don't loop over `POST /messages`.
- Opted-out contacts are refused with `422 opted_out`. See [API errors](/docs/api-errors).

> [!WARNING]
> Send only to people who asked to hear from you, like customers who just ordered. Sending lots of unwanted messages through the API can get your number banned by WhatsApp. Read [Stay safe from bans](/docs/ban-safety).

## Next

- [Get events with webhooks](/docs/webhooks)
- [Understand API errors](/docs/api-errors)
- Full reference: [API documentation](/docs/api)
