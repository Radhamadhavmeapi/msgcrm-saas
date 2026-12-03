---
title: Welcome and away messages
summary: Greet new customers and tell people when you are closed or on holiday.
section: automation
order: 5
minutes: 5
level: beginner
app: /automation/welcome
next: [business-hours, missed-call-reply, test-rules]
keywords: welcome message, greeting, away message, closed, out of office, holiday mode, vacation, auto reply, after hours
---

## What this does

Each WhatsApp number can have a **welcome message** for first-time contacts, an **away message** for closed hours and a **holiday message** for days off.
Example: Patel Sweets greets new customers with "Namaste! Welcome to Patel Sweets", and after 8 PM replies "We open at 9 AM".

## Before you start

- A connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- You must be the workspace owner or an admin.
- Your opening hours. See [Set your business hours](/docs/business-hours).

## Steps

1. Open **Automation** and click the **Welcome & away** tab.
2. If you have more than one number, pick it in the **Number** list. Each number has its own settings.

### Welcome message

3. Turn on the **Welcome message** switch.

   ![The Welcome & away tab with the Welcome message switch turned on](/docs/img/automation/welcome-message.webp)

4. Keep **Write a message** and type your greeting, or pick a **Template: …** from the list.
   Example: `{{greeting}} {{first_name|there}}! Welcome to {{business_name}}.` ("{{greeting}}" becomes Good morning, Good afternoon or Good evening.)

### Away message

5. Turn on the **Away message (outside business hours)** switch.
6. Check your days and hours in the same card. See [Set your business hours](/docs/business-hours).
7. Type the away text, for example "Thanks {{first_name|there}}! We open at 9 AM and will reply then."
8. In **Send at most once per person every (minutes)**, keep a limit. The default is 120 minutes.

### Holiday mode

9. Turn on **Holiday mode** before a festival or vacation.
10. Write the holiday message.
11. Pick the last holiday day in **Until (inclusive)**. Leave it empty to keep holiday mode on until you switch it off.

### Save

12. Click **Save automatic replies** at the bottom.

## Check it worked

- You see a "saved" notice.
- In the **Keyword replies** tab, use **Test it** with **A new contact's first message** to see the welcome text. See [Test your rules](/docs/test-rules).

## Tips & common mistakes

- The welcome message goes only once, on the very first message someone sends to this number.
- The holiday message replaces the away message until the date you choose. Each person gets it at most once every 12 hours.
- Keyword rules and chatbot flows run first. If a rule has **Don't run other rules after this one** on, the welcome or away message is skipped for that message.
- If **AI auto-reply** is on for the number, it replaces the welcome and away messages. See [Let AI reply to customers](/docs/ai-replies).
- People who opted out never get these messages. See [Opt-out and consent](/docs/opt-out).
- The **Save automatic replies** button stays grey until you change something.

> [!WARNING]
> Keep these messages short and friendly, and keep the "once per person" limit. A number that sends the same automatic text to everyone again and again looks like spam to WhatsApp. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Set your business hours](/docs/business-hours)
- [Reply to missed calls](/docs/missed-call-reply)
- [Test your rules](/docs/test-rules)
