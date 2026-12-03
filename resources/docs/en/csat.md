---
title: Ask customers to rate your help
summary: Send a 1–5 rating question after a chat is resolved and see your team's scores.
section: live-chat
order: 9
minutes: 5
level: intermediate
app: /live-chat/stats
next: [chat-status-snooze, assign-transfer, reports]
keywords: csat, rating, feedback, customer satisfaction, survey, stars, 1 to 5, score, review, sla, response time
---

## What this does

CSAT means "customer satisfaction". When you resolve a chat, :app asks the customer to reply with a number from 1 to 5.
Their answer is saved as a rating. You see the average for the team and for each person.

Example: Iyer Clinic resolves a chat. The patient gets "How would you rate our help? Reply with a number from 1 (poor) to 5 (excellent)." and replies "5".

## Before you start

- You need the Owner or Admin role to change these settings.
- Know how to resolve a chat: [Set chat status, snooze and labels](/docs/chat-status-snooze).

## Steps

### Turn on ratings

1. Open **Live Chat**.
2. Click **Team performance** (the chart icon at the top of the chat list). The **Team & settings** page opens.
3. Find the box **Service levels, CSAT and assignment**.
4. Switch on **Ask for a 1–5 rating after a chat is resolved (CSAT)**.

   ![The Service levels, CSAT and assignment box with the CSAT switch on and the rating question](/docs/img/live-chat/csat-settings.webp)

5. Change the rating question if you like. Keep "reply with a number from 1 to 5" in it.
6. Click **Save**.

### Set reply time targets (optional)

1. In the same box, set **First response within (minutes)**. The default is 15.
2. Set **Resolve within (hours)**. The default is 24.
3. Click **Save**. Chats that miss a target show "SLA overdue" and appear in the **Overdue** tab.

### See the ratings

1. Stay on **Team & settings**.
2. At the top, **CSAT** shows the average rating of the last 30 days.
3. **Customer ratings (30 days)** shows how many 5★, 4★, 3★, 2★ and 1★ ratings you got.
4. The agents table shows each person's **CSAT** (with the number of ratings in brackets).

   ![The Team and settings page with the CSAT average at the top and the agents table](/docs/img/live-chat/team-settings.webp)

## Check it worked

- Resolve a test chat. The customer gets the rating question on WhatsApp.
- When they reply with a number, the chat header shows "Rated 4/5" (their number).
- The customer then gets "Thank you for your feedback!".

## Tips & common mistakes

- The question goes only if the customer wrote at least once in the chat. It is sent once per chat, not every time you resolve.
- A reply counts as a rating only if it is just a number 1 to 5 (like "4" or "4 stars"), within 2 days.
- The rating does not reopen the chat. Any other reply does reopen it.
- Opted-out customers never get the question. If the number is disconnected, no question is sent.
- The rating goes to the teammate who resolved the chat.

> [!WARNING]
> The rating question is a real WhatsApp message. Keep it short and polite. Don't resolve and reopen the same chat again and again just to send it.

## Next

- [Set chat status, snooze and labels](/docs/chat-status-snooze)
- [Assign and transfer chats](/docs/assign-transfer)
- [Reports](/docs/reports)
