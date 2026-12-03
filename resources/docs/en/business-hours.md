---
title: Set your business hours
summary: Tell :app when you are open, so away messages, rules and flows know the time.
section: automation
order: 6
minutes: 4
level: beginner
app: /automation/welcome
next: [welcome-away, rule-builder, flow-nodes]
keywords: business hours, opening hours, working hours, office time, time zone, closed, open, timings, dukaan ka time
---

## What this does

**Business hours** are your opening times for each day of the week. :app uses them to know if you are open or closed right now.
Example: Patel Sweets is open 9 AM to 8 PM, Monday to Saturday, and closed on Sunday.

## Before you start

- A connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- You must be the workspace owner or an admin.

## Steps

1. Open **Automation** and click the **Welcome & away** tab.
2. If you have more than one number, pick it in the **Number** list. Hours are set per number.
3. Find the card **Away message (outside business hours)**. The days of the week are listed there.

   ![The business hours list with a switch, opening and closing time for each day](/docs-img/automation/business-hours.webp)

4. For each day, use the switch: on means open, off means **Closed**.
5. For an open day, set the opening time (first box) and the closing time (second box).
6. Check **Time zone**. For India it is `Asia/Kolkata`.
7. Click **Save automatic replies** at the bottom.

You do not need to turn on the away message to use business hours. The hours work on their own.

### Which features use business hours

- **Away message**: goes out only when you are closed. See [Welcome and away messages](/docs/welcome-away).
- **Rule conditions**: **During business hours** and **Outside business hours** in the IF part of a rule. See [Build a rule with When, If and Then](/docs/rule-builder).
- **Chatbot flows**: the **Condition** step can check **Business hours** (**we are open** / **we are closed**). See [Every flow step explained](/docs/flow-nodes).

Campaigns do not use these hours. A campaign has its own setting, **Only send during these hours**. See [Campaign speed and safe sending](/docs/campaign-speed).

## Check it worked

- After saving, you see a "saved" notice.
- Outside your hours, use **Test it** on the **Keyword replies** tab. If the away message is on, the result shows **Away message**. See [Test your rules](/docs/test-rules).

## Tips & common mistakes

- New numbers start with Monday to Friday 9:00–19:00, Saturday 10:00–17:00 and Sunday closed. Change them to your real hours.
- Click **Save automatic replies** at least once, even if the hours shown are right. Until then, chatbot flows treat the number as always open.
- When you switch a closed day on, it starts at 09:00–18:00. Change it if needed.
- Open past midnight? Set the closing time earlier than the opening time, for example 18:00 to 02:00.
- Only one time slot per day. For a lunch break, use a keyword rule with a message instead.
- A wrong time zone shifts everything. If away messages go out during the day, check **Time zone** first.
- For festivals and vacations, use **Holiday mode** instead of changing your hours. See [Welcome and away messages](/docs/welcome-away).

## Next

- [Welcome and away messages](/docs/welcome-away)
- [Build a rule with When, If and Then](/docs/rule-builder)
- [Every flow step explained](/docs/flow-nodes)
