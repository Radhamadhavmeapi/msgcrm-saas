---
title: Create and manage API keys
summary: Make a secret key so your website or software can use :app, with only the permissions it needs.
section: developers
order: 1
minutes: 5
level: intermediate
app: /developer/keys
next: [api-playground, send-api, api-errors]
keywords: api key, token, secret key, bearer, scopes, permissions, revoke, developer, rate limit, msk
---

## What this does

An **API key** is a long secret password for software, not for people. Your website or app sends it with every request so :app knows who is asking.
Each key has **scopes** (permissions), so a key can be allowed to send messages but not delete contacts.

Example: Patel Sweets makes a key named "Website orders" with only the `messages.send` scope. Their online shop uses it to send order confirmations on WhatsApp.

## Before you start

- You must be the workspace **Owner** or an **Admin**. Agents and viewers can't open the Developer page. See [Team and roles](/docs/team-roles).
- Your plan must include API access. If it doesn't, the page shows a yellow note. See [Plans and billing](/docs/billing-plans).
- To send messages through the API you need a connected number: [Connect your number](/docs/connect-qr).

## Steps

1. In the left menu, under **Workspace**, click **Developer**. The **API keys** tab opens.

   ![The Developer page on the API keys tab, with the New key button highlighted](/docs-img/developers/api-keys-page.webp)

2. Note the **Base URL** shown above the list. This is your API base URL. Your developer needs it.
3. Click **New key**.
4. In **Name**, type what the key is for, e.g. `Website orders`.
5. Under **Scopes**, tick only what this software needs (see the table below). Three are ticked for you: `messages.send`, `messages.read` and `numbers.read`.

   ![The New API key window with a name, the scope checkboxes and Requests per minute](/docs-img/developers/api-key-new-dialog.webp)

6. In **Requests per minute**, keep `60` or set a number from 1 to 600. This is the most calls the key may make in one minute.
7. Click **Create key**.
8. A box **Your new API key** appears. Click the copy button next to the key.
9. Paste the key somewhere safe, like a password manager, or give it to your developer straight away.

> [!WARNING]
> The key is shown **only once**. :app stores it in a scrambled form and can't show it again. If you lose it, create a new key and revoke the old one.

### What each scope allows

| Scope | Allows |
|---|---|
| `messages.send` | Send messages, one by one or in bulk |
| `messages.read` | Check the status of a sent message |
| `numbers.read` | List your WhatsApp numbers and their status |
| `contacts.read` | List and read contacts |
| `contacts.write` | Create, edit and delete contacts, add and remove tags |
| `groups` | List WhatsApp groups and post to a group |
| `campaigns` | Create and start campaigns, check their progress |
| `flows` | Start a chatbot flow for a phone number |

### Revoke a key

**Revoke** means switching a key off forever.

1. On the **API keys** tab, find the key in the list.
2. Click **Revoke** on its row.

   ![A key in the list with its scopes, usage line and the Revoke button highlighted](/docs-img/developers/api-key-revoke.webp)

3. Confirm. Any app using this key stops working immediately.

## Check it worked

- The key appears in the list with its name, the start of the key (`msk_…`), its scopes and `60 requests/min`.
- After your software uses it, the line under it says **last used … from** and an IP address (the internet address of the computer that called).
- The **Active keys** count at the top goes up by one.
- A revoked key shows a red **Revoked** badge and fades out.

## Tips & common mistakes

- Make one key per website or tool. Then you can revoke one without breaking the others.
- Give each key the fewest scopes possible. A key without a scope gets a `403 insufficient_scope` error. See [API errors](/docs/api-errors).
- A workspace can have at most **20 active keys**.
- Never put a key in website code that visitors can see (like JavaScript in the browser). Keep it on your server.
- Keys start with `msk_`. If a key leaks (for example, posted in a chat), revoke it at once and make a new one.

> [!NOTE]
> Your plan may limit API calls per month. The **API calls this month** box at the top of the Developer page shows how many you have used.

## Next

- [Try the API in the playground](/docs/api-playground)
- [Send a WhatsApp message with the API](/docs/send-api)
- Full reference: [API documentation](/docs/api)
