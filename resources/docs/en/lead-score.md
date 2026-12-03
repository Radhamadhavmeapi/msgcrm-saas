---
title: Find hot leads with the lead score
summary: Every contact gets a 0–100 score and a Hot, Warm or Cold badge, so you know who to follow up first.
section: contacts
order: 7
minutes: 5
level: intermediate
app: /contacts
next: [segments, tasks, pipelines-stages]
keywords: lead score, scoring, hot leads, warm, cold, heat, priority, best leads, score rules
---

## What this does

:app gives each contact a **lead score** from 0 to 100. More interest means more points. The score shows as a badge: **Hot**, **Warm** or **Cold**.

Example: Patel Sweets clicks **🔥 Hot leads** every morning and calls those people first.

## Before you start

- Nothing. Scores work on their own with the default rules.
- To change the rules, you need the **Pipeline** feature on your plan, and you must be the **owner** or an **admin**.

### How the score is counted

These are the default points. You can change every number.

| What happened | Points |
|---|---|
| The contact has ever replied to you | +20 |
| They replied in the last 7 days | +15 more |
| They came in through a click-to-chat link, QR code or website widget | +10 |
| They filled a chat form | +15 |
| Open deals: +1 point for every ₹10,000 of open deal value | up to +30 |
| No message from them for more than 30 days | −20 |

The total always stays between 0 and 100.

- **Hot**: 60 points or more.
- **Warm**: 30 to 59 points.
- **Cold**: under 30 points.

Example: Asha replied yesterday (+20 +15) and has an open order worth ₹50,000 (+5). Her score is 40, so she is **Warm**.

## Steps

### See scores and find hot leads

1. Open **Contacts** in the left menu.
2. Look at the **Score** column. Each contact has a badge like "Hot · 72".
3. Click **🔥 Hot leads** above the list to see only hot contacts. Click **Warm leads** for warm ones.
4. Click the **Score** column heading to sort from highest to lowest.

   ![The contact list with the Hot leads quick filter and the Score column](/docs/img/contacts/lead-score-list.webp)

### Change the rules

5. Open **Pipeline** in the left menu.
6. Click **Pipeline settings**.
7. Scroll to the **Lead score** box.
8. Change the points. For example, set **Replied in the last 7 days** to 25.
9. Change **Hot from** and **Warm from** to move the badge limits.
10. Click **Save settings**.

    ![The Lead score box in Pipeline settings with the point fields](/docs/img/contacts/lead-score-settings.webp)

## Check it worked

- Badges use the new **Hot from** and **Warm from** limits right away.
- New point values apply as scores update (see below). By the next morning, every contact uses them.

## Tips & common mistakes

- Scores update when a new message comes in, when a deal is added or changed, and once every night.
- The nightly update matters. The "last 7 days" bonus ends and the "quiet" penalty starts with time, even if nothing else happens.
- A contact who never replied and came from an import usually scores 0. That is normal.
- Save a dynamic segment of hot leads to send them a campaign. See [Segments](/docs/segments).
- You also see the badge on the contact page and in Live Chat. See [The contact page](/docs/contact-profile).
- To export scores, tick **Lead score** and **Hot / warm / cold** in the Export window. See [Export contacts](/docs/export-contacts).

## Next

- [Save hot leads as a segment](/docs/segments)
- [Add follow-up tasks](/docs/tasks)
- [Set up pipelines and stages](/docs/pipelines-stages)
