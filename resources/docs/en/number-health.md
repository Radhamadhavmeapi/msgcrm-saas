---
title: Check your number's health
summary: Read your number's health score, uptime and warning signs, set sending caps, and pause sending when needed.
section: numbers
order: 6
minutes: 6
level: intermediate
app: /numbers
next: [number-warmup, ban-safety, number-disconnected]
keywords: number health, health score, uptime, risk, warning, pause sending, resume, caps, daily cap, hourly cap, disconnects, failed, number page
---

## What this does

Each number has its own page. It shows how healthy the number is, how stable the connection is, and any warning signs.
You can also set sending limits and pause sending in one click.

Example: Iyer Clinic sees a red **Opt-outs** warning on its number. They pause sending, fix the message, and resume the next day.

## Before you start

- A number added to :app: [Connect with a QR code](/docs/connect-qr).
- Pausing and changing caps needs the Owner or Admin role.

## Steps

### Open the number page

1. In the left menu, click **Numbers**.
2. Click the number's card.

   ![The number page with health, uptime, sent and received today at the top, and the action buttons](/docs-img/numbers/number-detail.webp)

3. At the top you see **Health**, **Uptime 7d**, **Sent today** and **Received today**.

### Read the warning signs

1. Coloured boxes under the header are warning signs. Each shows **High**, **Medium** or **Low**:
   - **Volume spike**: you sent far more today than a normal day last week.
   - **Opt-outs**: several people opted out this week.
   - **Blocks**: you blocked contacts from this number this week.
   - **Cap reached**: the hourly or daily cap was hit.
   - **Failed sends**: many messages failed this week.
   - **Unstable connection**: the number lost connection several times this week.
2. No boxes means no warning signs right now.

### Understand the health score

1. Find the **Health score** box. The score starts at 100 and covers the last 7 days.

   ![The Connection and Health score boxes with uptime, drops and the points for each factor](/docs-img/numbers/health-score.webp)

2. Each line adds or removes points:
   - **Disconnects (7 days)**: minus 10 for each, up to minus 40.
   - **Failed sends**: minus points for the share of failed messages, up to minus 50.
   - **Reply rate**: plus up to 10 when people reply.
   - **Connection now**: minus 30 if the number is not connected.
3. Read the tips under the score. They tell you what to fix.
4. In the **Connection** box, see **Uptime 24h**, **Uptime 7d**, **Drops this week**, **Session age** and **Last disconnect**.

### Set sending caps

1. Scroll to **Settings**.
2. Type a limit in **Per hour** and **Per day**. Leave empty for no cap.
3. Click **Save**. The **Capacity** box shows how much of each cap is used.

### Pause sending

1. Click **Pause sending** at the top.
2. Read the message and click **Pause sending** to confirm.

   ![The Pause sending from this number confirmation window](/docs-img/numbers/pause-confirm.webp)

3. To start again, click **Resume sending**.

## Check it worked

- After pausing, the page shows "Sending paused" and the button changes to **Resume sending**.
- The number card on the Numbers page shows **Sending paused**.

## Tips & common mistakes

- Pausing does not disconnect the number. Campaigns move to your other numbers or wait. Quick Send, API, automations, group, channel and Status posts stop from this number.
- Replies you type in Live Chat still go out while paused.
- **Last 7 days** shows sent, delivered %, read %, replies and failed per day. Click **Table** to see the numbers.
- Warm-up messages are not counted in the health score or stats.
- Low score because of disconnects? Keep the phone online with battery saver off. See [Number disconnected](/docs/number-disconnected).
- **Send test message** sends a real WhatsApp message to the number you type. Use your own number.

> [!WARNING]
> A falling health score or a **High** warning is an early sign of a ban risk. Pause sending, slow down your campaigns and clean your contact list before you continue. See [Stay safe from bans](/docs/ban-safety).

## Next

- [Warm up a new number](/docs/number-warmup)
- [Stay safe from bans](/docs/ban-safety)
- [Number disconnected](/docs/number-disconnected)
