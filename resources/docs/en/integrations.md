---
title: Connect your store and tools
summary: Send WhatsApp messages automatically from WooCommerce, Shopify, Zapier, Make, Pabbly or Google Sheets.
section: developers
order: 6
minutes: 15
level: intermediate
app: /integrations
next: [webhooks, templates, send-api]
keywords: integrations, woocommerce, shopify, zapier, make, pabbly, google sheets, order confirmation, abandoned cart, webhook url, store
---

## What this does

An **integration** connects another tool to :app. When something happens there (a new order, a new sheet row), :app saves the customer as a contact and can send them a WhatsApp message.
You don't write code. You copy a **webhook URL** (a private web address) from :app and paste it into the other tool.

Example: Patel Sweets connects their WooCommerce shop. Every new order sends "Hi Priya, order #1042 (₹1,250) is confirmed!" on WhatsApp.

## Before you start

- You must be the workspace **Owner** or an **Admin**: [Team and roles](/docs/team-roles).
- A connected number: [Connect your number](/docs/connect-qr).
- Your plan must include integrations (**webhooks** feature). Otherwise incoming events are ignored.
- Optional: a ready message template: [Create a template](/docs/templates).

## Steps

### Create the integration in :app

1. In the left menu, under **Workspace**, click **Integrations**.
2. Click the card for your tool: **WooCommerce**, **Shopify**, **Zapier / Make / Pabbly** or **Google Sheets**.

   ![The Integrations page with the four tool cards, WooCommerce highlighted](/docs/img/developers/integrations-page.webp)

3. Read the short instructions at the top of the window. They say where to paste the URL in that tool.
4. Keep or change the **Name**.
5. For WooCommerce, Shopify and Zapier, you can type a **Signing secret** (a shared password that proves requests are real). See the tips for each tool below.
6. In the **Send from** box, choose a number, or keep **First connected number**.
7. Optional: choose a tag in the tag box, so every customer from this tool gets that tag. Keep **No tag** if you don't need one.
8. Keep **Save customers as contacts** ticked to add new customers to **Contacts**.
9. Under **WhatsApp messages**, switch on each event you want to message about, e.g. **Order placed**.
10. For each event, choose **Write a message** and type your text, or choose one of your templates. You can use store variables like `{{customer_name}}`, `{{order_id}}` and `{{order_total}}`.

    ![The Connect WooCommerce window with the secret, Send from, tag box and WhatsApp messages switches](/docs/img/developers/integration-woo-dialog.webp)

11. Click **Create and show the webhook URL**.
12. The integration now appears under **Connected**. Click **Settings** on it.

    ![A connected integration with its event count, Settings button and recent event log](/docs/img/developers/integration-connected.webp)

13. At the top of the window, click the copy button next to **Webhook URL**.

### Paste the URL in your tool

**WooCommerce**

1. In WordPress, go to **WooCommerce → Settings → Advanced → Webhooks** and add a webhook.
2. Topic **Order created**, Delivery URL = your webhook URL, Secret = the same signing secret you typed in :app, API version **WP REST API v3**. Save.
3. Add a second webhook the same way with topic **Order updated**.
   - "Order shipped / completed" is sent when the order status becomes **Completed**.
   - "Order cancelled" is sent when it becomes **Cancelled**, **Refunded** or **Failed**.

**Shopify**

1. In Shopify admin, go to **Settings → Notifications → Webhooks**.
2. Create webhooks for **Order creation**, **Order fulfillment**, **Order cancellation** and **Checkout creation**. Format **JSON**, URL = your webhook URL.
3. Shopify shows a signing key on that page. Back in :app, click **Settings**, paste it as the secret and click **Save**.
4. "Abandoned checkout" waits the minutes you set in **Send after** (at least 15, default 60). If the customer orders in that time, no reminder is sent.

**Zapier / Make / Pabbly**

1. In your Zap or scenario, add a **Webhook / HTTP POST** step.
2. URL = your webhook URL. Body type JSON, for example:

```json
{
  "phone": "+919876543210",
  "name": "Asha Rao",
  "email": "asha@example.com",
  "tags": ["website-lead"],
  "template_id": 12,
  "vars": { "order_id": "A123" }
}
```

3. `phone` is required. You can send `text` instead of `template_id`. Values in `vars` fill `{{order_id}}`-style variables.
4. If you switched on **Every incoming request** in :app, that message is used for every request.

**Google Sheets**

1. In :app, open **Settings** on the Google Sheets integration and click **Copy script**.
2. In your Google Sheet, open **Extensions → Apps Script**, paste the script and save.
3. In Apps Script, open **Triggers → Add trigger**. Choose the function `sendNewRows` and the event **On change**.
4. Name your sheet's columns `phone`, `name` and `email` in the first row. Each new row becomes a contact (and a message, if **New sheet row** is on).

> [!WARNING]
> The first time the script runs, it sends **every row** already in the sheet. If **New sheet row** messages are on, all those people get a message. Turn the message off for the first run, or start with an empty sheet. Only message people who agreed to hear from you: [Stay safe from bans](/docs/ban-safety).

## Check it worked

- Place a test order (or add a test row) with your own phone number.
- In :app, the integration shows `1 events` and **last** with a time.
- Below it, the log shows the event with **processed** and e.g. "Message queued for +91…".
- Your phone gets the WhatsApp message, and the customer appears in **Contacts**.

## Tips & common mistakes

- **ignored** with "No valid phone number": the order has no phone. Make the phone field required at checkout.
- **failed** with "Signature check failed": the secret in :app and in your store don't match. Retype it in both places.
- For Zapier, Make and Pabbly, leave the secret empty. Most of these tools can't sign requests, and the long URL itself is private.
- There is no on/off switch. To stop an integration, delete it with the bin button. Its URL stops working at once, and creating it again gives a new URL.
- Opted-out customers are never messaged.
- To log incoming chats into a Google Sheet too, deploy the script as a web app (**Deploy → New deployment → Web app**) and add its URL as a [webhook](/docs/webhooks).

## Next

- [Get events with webhooks](/docs/webhooks)
- [Create a message template](/docs/templates)
- [Send a WhatsApp message with the API](/docs/send-api)
