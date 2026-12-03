---
title: Read a campaign report
summary: See how many messages were sent, delivered, read and replied, per number and per person.
section: messaging
order: 11
minutes: 5
level: beginner
app: /campaigns
next: [reports, ab-tests, message-failed]
keywords: campaign report, delivery report, read rate, reply rate, failed messages, retry, export, csv, excel, pause campaign, cancel campaign
---

## What this does

Every campaign and Quick Send has a live report. It shows progress, delivery and replies, and lets you pause, retry or export.
Example: Patel Sweets opens "Diwali hampers 2026" and sees 40% of people read it and 12% replied.

## Before you start

- Send a [campaign](/docs/campaigns) or a [Quick Send](/docs/quick-send).

## Steps

1. In the left menu, click **Campaigns**.
2. Click a campaign in the list. Quick Sends are under **Recent quick sends** on the Quick Send page.
3. Read the top of the page:
   - The status (**Sending**, **Paused**, **Scheduled**, **Completed** or **Cancelled**) and the reason if it is waiting.
   - **Sent**: messages sent out of the total.
   - **Delivered**, **Read** and **Replied**: percent of sent messages.

   ![A campaign report with status, sent, delivered, read and replied numbers and the progress bar](/docs/img/messaging/campaign-report.webp)

4. Look at the progress bar. The colours show read, sent, failed and skipped messages, and how many are still waiting.
5. Check **Setup** for the template, numbers, gap, batch pause and send window used.
6. Check **By number** to compare your numbers.
7. Scroll to **Recipients** to see each person's status. Click a status chip, like **Failed**, to filter.

   ![The Recipients table filtered by status, with recipient, status, from number and sent time](/docs/img/messaging/campaign-recipients.webp)

8. Click **More actions** (⋯) for more options:
   - **Retry … failed**: send the failed messages again.
   - **Duplicate**: start a new campaign with the same settings.
   - **Export report (CSV)** or **Export report (Excel, with summary)**.
   - **Cancel campaign** (while it runs) or **Delete** (after it ends).

   ![The More actions menu with retry, duplicate, export and cancel options](/docs/img/messaging/campaign-actions.webp)

## Check it worked

- The numbers update by themselves while the campaign sends. You don't need to refresh.
- When it ends, the status says **Completed**. For one-message campaigns and Quick Sends, managers also get a notification.

## Tips & common mistakes

What the statuses mean:

| Status | Meaning |
|---|---|
| Pending | Not sent yet |
| Waiting | A drip follow-up is due later |
| Sent | WhatsApp accepted the message |
| Delivered | It reached the customer's phone |
| Read | The customer opened it (only if they have read receipts on) |
| Replied | The customer wrote back |
| Failed | It could not be sent. See [Why a message failed](/docs/message-failed) |
| Skipped | Not sent, usually because the contact opted out |

- Read rate looks low? Many people turn off blue ticks. Replies are a better sign.
- Use **Pause** to stop for a while and **Resume** to go on. **Cancel campaign** stops it for good. Messages already sent are not affected.
- A waiting reason like "outside the send window", "batch pause" or "waiting for a connected number" is not an error. The campaign goes on by itself.
- "monthly message limit reached" means your plan's limit is used up. See [How limits work](/docs/how-limits-work).
- Big exports are prepared in the background. Find them in [My exports](/docs/my-exports).

> [!WARNING]
> Watch the first minutes of every campaign. If many messages fail, pause it at once.
> Many failures in a row can mean the number has a problem, and sending more makes it worse.
> See [Check number health](/docs/number-health).

## Next

- [See all your messaging in Reports](/docs/reports)
- [Compare two messages with an A/B test](/docs/ab-tests)
- [Why a message failed](/docs/message-failed)
