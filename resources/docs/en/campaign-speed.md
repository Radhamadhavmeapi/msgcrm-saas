---
title: Set a safe campaign speed
summary: Choose gaps, limits, pauses and send hours that keep your WhatsApp number safe.
section: messaging
order: 8
minutes: 8
level: intermediate
app: /campaigns/create
next: [number-warmup, ban-safety, number-health]
keywords: speed, delay, gap, interval, throttle, hourly limit, daily limit, cap, batch pause, send window, ban, block, safe sending, new number
---

## What this does

The **Speed** step decides how fast a campaign sends. Slower sending looks like a real person and keeps your number from being banned.
Example: Patel Sweets got a new SIM last week. It sends with a 20–45 second gap, at most 60 messages a day, only from 10 am to 7 pm.

## Before you start

- Start a campaign and reach Step 4. See [Send a campaign](/docs/campaigns).
- Know how old your number is on WhatsApp and how much it already chats. A new number needs much slower settings.

## Steps

1. On **Step 4: Speed** of the campaign wizard, look at the six boxes.

   ![The Speed step with gap, hourly, daily and pause settings and the speed estimate](/docs-img/messaging/campaign-step-speed.webp)

2. **Minimum gap (seconds)** and **Maximum gap (seconds)**: each number waits a random time between these two before its next message. Default: 8 and 20. The minimum allowed is 3.
3. **Max per number per hour**: the most messages one number may send in any hour. Empty means **No limit**.
4. **Max per number per day**: the most messages one number may send in a day. Empty means **No limit**.
5. **Pause after every** … **messages (0 = never)**: after this many messages, the whole campaign rests. Default: 50.
6. **Pause length (minutes)**: how long that rest lasts. Default: 5.
7. Read the estimate under the boxes: "About … messages an hour across … numbers" and the estimated time.
8. Click **Next**. On **Step 5: Schedule**, turn on **Only send during these hours** and set the hours, for example 10:00 to 19:00.

   ![The Schedule step with Only send during these hours switched on](/docs-img/messaging/campaign-step-window.webp)

### Set a limit on the number itself

9. In the left menu, click **Numbers** and open your number.
10. In the **Settings** box, fill **Per hour** and **Per day**, then click **Save**.

    ![A number's Settings box with the Per hour and Per day limits](/docs-img/messaging/number-caps.webp)

11. These limits count every message the number sends (campaigns, Quick Send and more). If both the number and the campaign have a limit, the lower one wins.

## Check it worked

- The **Review** step shows your speed, for example "20–45 s gap, pause 15 min after every 25".
- On the campaign's report page, the status may show "batch pause" or "outside the send window". That is normal: the campaign is resting and will go on by itself.

## Tips & common mistakes

**Recommended settings.** These are our suggestions, not rules in the app. When in doubt, go slower.

| Setting | Brand-new number (first 2–4 weeks) | Number in normal use for 1–3 months | Old, busy number (6+ months of real chats) |
|---|---|---|---|
| Gap (min–max seconds) | 20–45 | 12–30 | 8–20 (the default) |
| Max per number per hour | 20 | 40 | 80 |
| Max per number per day | 50 in week 1, 100 in week 2, then up to 200 | 300 | 500 |
| Pause after every | 20 messages | 30 messages | 50 messages |
| Pause length | 15 minutes | 10 minutes | 5 minutes |
| Send window | 10:00–19:00 | 09:00–20:00 | 09:00–20:00 |

- **Gaps.** A random gap looks human. Never set both boxes to the same number, and keep at least 10 seconds between them.
- **The app's own hint**: "Slower is safer: new numbers should stay under ~200 messages a day and use 15–45 second gaps."
- **New numbers.** Before any campaign, use the number normally for a week, and turn on [Number warm-up](/docs/number-warmup).
- **Several numbers.** Ticking 3 numbers sends about 3 times faster, because each number keeps its own gap. Use this to share the load, not to send more. With 3 numbers, each one sends only a third of the messages.
- **Same number, two campaigns.** The gap is shared, so two campaigns on one number don't send twice as fast. Hourly and daily limits also count all messages from that number.
- **Send window.** Messages at night annoy people and get reported. Keep daytime hours. Windows across midnight (like 20:00–02:00) also work, but we don't recommend them.
- **Quick Send** always uses a 5–15 second gap and a 3-minute pause after every 50. For slower sending, use a campaign.

> [!WARNING]
> Speed is only half of ban safety. These also matter:
> - Send only to people who know you. Bought or scraped lists get numbers banned fast, at any speed.
> - Watch the first 50–100 messages. If many fail, or few are delivered, pause the campaign.
> - If people block or report you, WhatsApp may ban the number even at a slow speed.
> - Use the customer's name, spintax and `{{opt_out_text}}` in every bulk message.
> - Check your [number health](/docs/number-health) before and after big campaigns.
>
> Read [Stay safe from WhatsApp bans](/docs/ban-safety).

## Next

- [Warm up a new number](/docs/number-warmup)
- [Stay safe from WhatsApp bans](/docs/ban-safety)
- [Check number health](/docs/number-health)
