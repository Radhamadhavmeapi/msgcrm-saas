---
title: Scheduled messages and birthday wishes
summary: Send a message later or on repeat, and wish contacts every year on their birthday.
section: automation
order: 9
minutes: 6
level: beginner
app: /automation/schedules
next: [segments, custom-fields, campaign-speed]
keywords: schedule, scheduled message, recurring, repeat, daily, weekly, monthly, birthday, anniversary, date greeting, reminder
---

## What this does

A **schedule** sends a message at a set time, once or again and again (every day, week or month). A **date greeting** sends a wish every year on a date saved for each contact, like a birthday.
Example: Patel Sweets sends "This week's offers" to its "Regulars" segment every Monday at 10:00, and a birthday wish to each customer on their birthday.

## Before you start

- A connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- You must be the workspace owner or an admin.
- For schedules to a group of people: a segment. See [Segments](/docs/segments).
- For birthday wishes: a **Date** custom field (like "Birthday") filled in for your contacts. See [Custom fields](/docs/custom-fields).

## Steps

### Create a scheduled message

1. Open **Automation** and click the **Schedules** tab.
2. Click **New schedule**.

   ![The New scheduled message form with name, audience, message and repeat settings](/docs/img/automation/schedule-dialog.webp)

3. Type a **Name**, for example "Monday offers".
4. In **From number**, keep **First connected number** or pick a number.
5. In **To**, choose **A segment**, **Specific numbers** or **All contacts**.
   - For **A segment**, pick it in **Segment**.
   - For **Specific numbers**, paste the phone numbers in **Numbers**.
6. In **Message**, keep **Write a message** and type it, or pick a **Template: …**.
7. In **Repeat**, choose **Once**, **Every day**, **Every week** or **Every month**.
   - **Every week**: pick the day in **On**.
   - **Every month**: type the **Day of month** (1–31).
8. Set the time in **At**.
9. Set the **Date** (for once) or **Starting** date. For repeats, you can add an **Ending (optional)** date.
10. Check **Time zone**, then click **Save schedule**.

### Pause or delete a schedule

11. In the list, use the pause or play button to stop or restart it, or the bin to delete it.

### Set up birthday or anniversary wishes

12. On the same tab, scroll down to **Birthdays & anniversaries**.

   ![The Birthdays & anniversaries section with the New date greeting form](/docs/img/automation/birthday-greeting.webp)

13. In **New date greeting**, type a **Name**, for example "Birthday wishes".
14. In **Date field**, pick your date field, for example "Birthday".
15. In **Send at**, choose the time of day.
16. Write the message or pick a template. Example: "Happy birthday {{first_name|}}! 🎂 Enjoy 10% off any sweet box today."
17. Click **Save greeting**.

## Check it worked

- The schedule shows in the list with **Active**, how it repeats, the time and **Next: …**.
- After each run, the count of runs goes up. Each run also appears on the **Campaigns** page, named after the schedule with the date and time, so you can check delivery. See [Campaign reports](/docs/campaign-reports).
- The greeting shows "Field … at …" and how many wishes were sent so far. Use its switch to turn it off.

## Tips & common mistakes

- Opted-out contacts are always skipped. See [Opt-out, opt-in and consent](/docs/opt-out).
- Each run is sent like a small campaign: about 8–20 seconds between messages, and a 3-minute pause after every 50.
- "This schedule has no future run" means the date and time are already past. Pick a later time.
- Day 31 in a short month sends on the last day of that month.
- Birthday wishes use the day and month only; the year is ignored. Contacts with an empty date field are skipped.
- Date greetings go out from your first connected number.
- If you have no date field yet, the page shows **Add a date field first** with a **Custom fields** button.

> [!WARNING]
> Repeating messages to large lists are like regular campaigns. Send only to people who agreed, keep a real reason for every message, and don't send daily promotions. Too many unwanted messages lead to blocks and bans. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Segments](/docs/segments)
- [Custom fields](/docs/custom-fields)
- [Campaign speed and safe sending](/docs/campaign-speed)
