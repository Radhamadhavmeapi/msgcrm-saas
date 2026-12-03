---
title: Why did my message fail?
summary: Find failed messages, understand the common reasons, and send them again.
section: faq
order: 3
minutes: 4
level: beginner
app: /campaigns
next: [number-checker, campaign-reports, number-disconnected]
keywords: failed, message failed, not delivered, not sent, skipped, retry, red triangle, single tick, stuck, pending, waiting
---

## What this does

This page explains the message statuses in :app, why a message can fail, and how to retry it.

Example: Sharma Traders' campaign shows "Failed 6". Four numbers were landlines with no WhatsApp. They fix the list and click **Retry 6 failed** for the rest.

## Before you start

- A campaign or Quick Send you already sent. See [Send your first message](/docs/send-first-message).

## Steps

### Find failed messages in a campaign or Quick Send

1. Click **Campaigns** in the left menu and open the campaign. (A Quick Send opens from **Recent quick sends** on the **Quick Send** page.)
2. Look at the counts under the progress bar: **Failed** and **Skipped**.
3. In **Recipients**, click the **Failed** filter. Each row shows a short reason next to the status.

   ![A campaign page with the Recipients list filtered to Failed and the More actions button highlighted](/docs-img/faq/campaign-failed.webp)

### Send the failed ones again

1. Fix the cause first (see the list below).
2. Click the **⋯** button (**More actions**) at the top of the campaign.
3. Click **Retry … failed**.

### In Live Chat

A message that failed shows a small red warning triangle instead of ticks. Fix the cause and send it again.

## Check it worked

- The failed count goes down, and those people move to **Sent**, then **Delivered**.

## Tips & common mistakes

What the statuses mean:

- **Pending** / **Waiting**: in the queue. Messages go one by one with a gap, so this is normal.
- **Sent**: one grey tick. WhatsApp has it.
- **Delivered**: two grey ticks. It reached the phone.
- **Read**: two blue ticks. (Not shown if the person turned off read receipts.)
- **Skipped**: not sent on purpose, usually because the person **Opted out**.
- **Failed**: WhatsApp did not accept it.

Common reasons and fixes:

- **The number is not on WhatsApp, or is wrong.** Check numbers first with the [Number checker](/docs/number-checker). Use the full number with country code.
- **Your number was disconnected.** The campaign waits and shows "waiting for a connected number". See [My number got disconnected](/docs/number-disconnected).
- **Monthly limit reached.** The campaign pauses with "monthly message limit reached". See [How limits work](/docs/how-limits-work).
- **Plan expired.** It shows "plan expired — renew to continue". Renew in **Billing**.
- **The person opted out.** They are skipped, never failed. See [Why are some contacts opted out?](/docs/opted-out-contacts).
- **Nothing moves?** Someone may have clicked **Pause sending** on the number. Messages wait until you click **Resume sending** on the number page.
- **Only one tick for days?** The person's phone is off or has no internet, or they blocked you.

> [!WARNING]
> Many failed or blocked messages hurt your number's health and can lead to a ban. Clean your list before you send, and send only to people who expect you. See [Keep your number safe from bans](/docs/ban-safety).

## Next

- [Check numbers before sending](/docs/number-checker)
- [Campaign reports](/docs/campaign-reports)
- [My number got disconnected](/docs/number-disconnected)
