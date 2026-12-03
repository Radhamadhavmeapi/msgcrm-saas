---
title: Try the API in the playground
summary: Send real API requests from inside :app, see the answer, and copy ready-made code.
section: developers
order: 2
minutes: 5
level: intermediate
app: /developer/playground
next: [send-api, api-errors, webhooks]
keywords: playground, test api, try api, request log, curl, sample code, endpoint, response, debug
---

## What this does

The **playground** lets you try the API without writing any code. You pick a request, press a button and see what the API answers.
It also writes the same request as code (cURL, PHP, Node.js, Python) for your developer to copy.

Example: Before building their website link, Sharma Traders opens the playground and runs `GET /me` to check that their new key works.

## Before you start

- At least one active API key: [Create and manage API keys](/docs/api-keys).
- For sending tests, a connected number: [Connect your number](/docs/connect-qr).

## Steps

1. Go to **Developer** and click the **Playground** tab.
2. On the left, click a request. Each one has a method (like `GET` = read, `POST` = create or send) and a path (like `/messages`). Start with `GET /me`.

   ![The Playground tab with the list of requests on the left, the API key and Number boxes, and the Send request button highlighted](/docs-img/developers/playground.webp)

3. In **API key**, choose the key to test with. The playground uses that key's scopes and limits.
4. In **Number**, choose the WhatsApp number. Its ID (shown as `#1`, `#2`…) fills in automatically.
5. If the request needs an ID, like `{contact}`, type it in the box with that name.
6. For `GET` requests you can add filters in **Query string (optional)**, e.g. `search=asha&per_page=10`.
7. For `POST` and `PATCH` requests, check the example in **JSON body**. Change the phone number and text to your own test values.
8. Click **Send request**.
9. Read the answer below: a green `HTTP 200` or `HTTP 201` means success. Red means an error; the body explains why.
10. Below the answer, pick **cURL**, **PHP**, **Node.js** or **Python** to see the same request as code. Copy it for your developer.

    ![The code sample tabs cURL, PHP, Node.js and Python below the playground](/docs-img/developers/playground-code.webp)

> [!WARNING]
> Playground requests are real. A `POST /messages` really sends a WhatsApp message, and contact changes really happen. Test only with your own number. Never use the playground to message many people.

### See every call in the request log

1. Click the **Request log** tab.
2. Each row shows **When**, **Key**, **Request**, **Status**, **Time** and **Source** (`Playground` or `API`).
3. Click a key name at the top to see only that key's calls. Click **All keys** to see all.

   ![The Request log tab with calls, their status codes, error codes and timing](/docs-img/developers/request-log.webp)

## Check it worked

- `GET /me` returns `HTTP 200` with your workspace name, your plan, usage and the key's scopes.
- The call appears in the **Request log** with source **Playground**.

## Tips & common mistakes

- If you see **This key lacks the "…" scope: the API will answer 403.**, pick another key or create one with that scope.
- The code samples show your key as `msk_…_…`. Replace it with the full key you copied when you created it. :app can't show the full key again.
- **Send request** stays grey while a `{…}` ID is empty or the JSON body has a mistake (**Body is not valid JSON.**).
- Playground calls count toward the key's per-minute limit and your monthly API calls.
- The request log keeps the newest 100 calls per key.

## Next

- [Send a WhatsApp message with the API](/docs/send-api)
- [Understand API errors](/docs/api-errors)
- Full reference: [API documentation](/docs/api)
