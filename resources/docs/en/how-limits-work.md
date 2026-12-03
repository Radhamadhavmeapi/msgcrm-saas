---
title: How limits work
summary: Your plan's limits, the per-number caps and the gaps between messages, explained simply.
section: faq
order: 7
minutes: 6
level: beginner
app: /billing
next: [billing-plans, campaign-speed, ban-safety]
keywords: limit, limits, plan limit, messages per month, monthly limit, number limit, contacts limit, cap, hourly cap, daily cap, gap, delay, quota, unlimited, add-on
---

## What this does

:app has three kinds of limits:

1. **Plan limits**: how much your plan includes each month, like messages and numbers.
2. **Number caps**: how many messages one number may send per hour and per day.
3. **Gaps**: the short wait between two messages, to keep your number safe.

Example: Patel Sweets' plan has 1 number and 5,000 messages a month. Its number has a cap of 300 a day, and campaigns wait 8–20 seconds between messages.

## Before you start

- Nothing. Your plan is shown in **Billing** and at the top of the left menu.

## Steps

### See your plan and usage

1. Click **Billing** in the left menu.
2. Look at the three bars: **Messages this month**, **WhatsApp numbers** and **Contacts**.

   ![The Billing page with the usage bars for messages, numbers and contacts](/docs/img/faq/billing-usage.webp)

3. Scroll to **Plans** to compare what each plan includes.

The same **Messages this month** and **Numbers** bars are at the bottom of the left menu. They turn orange near the limit and red when almost full.

### See a number's caps

1. Click **Numbers**, then open a number.
2. Look at the **Capacity** box: **This hour**, **Today** and **Next send slot**.

   ![A number's page with the Capacity box showing This hour and Today bars](/docs/img/faq/number-capacity.webp)

3. To change the caps, scroll to **Settings**, fill **Per hour** and **Per day**, and click **Save**.

## Check it worked

- The bars show "used / limit", for example "1,240 / 5,000". "Unlimited" means there is no limit.

## Tips & common mistakes

### Plan limits

| Limit | What counts | When you reach it |
|---|---|---|
| Messages per month | every message you send: campaigns, Quick Send, Live Chat, auto-replies, API. Received messages are free. | Campaigns pause with "monthly message limit reached". Other sends are refused. |
| WhatsApp numbers | every number you added, connected or not | **Connect number** is greyed out. Remove a number to free a slot. |
| Contacts | all saved contacts | "Your plan allows … contacts. Upgrade to add more." Imports stop at the limit. |
| Team members | members plus open invitations | "Your plan allows … team members." |
| Campaigns per month | campaigns and drip sequences created this month (not Quick Send) | "Your plan allows … campaigns a month." |
| Chatbot flows | flows you have | "Your plan allows … flows." |
| Media storage | total size of files in **Media** | Uploads stop. |
| API calls and AI use | per month | API calls or AI tools stop until next month. |

- Monthly counts start again on the 1st of each month (at 5:30 am India time).
- Some features are only in some plans, like the sales pipeline, API, chatbot flows or AI. If yours doesn't include one, you see "… is not in your plan" with a **See plans** button.
- Need more without changing plan? In **Billing → Add-ons** you may buy extra numbers or messages, if your provider offers them.
- Plan expired? Sending goes on for a few grace days (usually 3). Then sending pauses, but your data is safe. Renew in **Billing**.

### Number caps

- **Per hour** counts the last 60 minutes. **Per day** starts again at 5:30 am India time.
- Empty means no cap, unless your provider set a default.
- When a number hits its cap, campaigns wait or use your other numbers. Nothing fails.
- A campaign can set its own **Max per number per hour** and **Max per number per day**. The lower cap wins.

### Gaps between messages

- **Quick Send**: a random 5–15 second gap, and a 3-minute pause after every 50 messages. Up to 500 people per send.
- **Campaigns**: 8–20 seconds by default, and a 5-minute pause after every 50 messages. You can change this in the **Speed** step. See [Campaign speed](/docs/campaign-speed).

> [!WARNING]
> Caps and gaps are there to protect your number. A high plan limit does not mean WhatsApp will accept that many messages from one number. New numbers should stay under about 200 messages a day. See [Keep your number safe from bans](/docs/ban-safety).

## Next

- [Plans and billing](/docs/billing-plans)
- [Campaign speed](/docs/campaign-speed)
- [Keep your number safe from bans](/docs/ban-safety)
