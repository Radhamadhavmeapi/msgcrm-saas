---
title: Welcome, moderate and auto-reply in groups
summary: Greet new members, remove spam and links, and answer common questions in your groups automatically.
section: numbers
order: 2
minutes: 6
level: intermediate
app: /groups
next: [keyword-replies, groups, ban-safety]
keywords: group welcome, moderation, spam, delete links, remove member, warning, group auto reply, group bot, admin
---

## What this does

Group automation does three jobs in a WhatsApp group: it welcomes new members, answers questions with your keyword rules, and removes spam.
Moderation works only where your number is a group admin.

Example: Patel Sweets runs a "Sweet Lovers" group. New members get "Welcome @Priya 👋", and links to other shops are deleted automatically.

## Before you start

- Your groups loaded: [Manage your WhatsApp groups](/docs/groups).
- For moderation, make your connected number an admin of the group (in WhatsApp on the phone).
- For auto-replies, create keyword rules first: [Keyword replies](/docs/keyword-replies).

## Steps

1. Go to **Groups** and click the group card.
2. Click the **Automation** tab.

   ![The group Automation tab with Welcome new members, Keyword auto-replies and Moderation](/docs-img/numbers/group-automation.webp)

### Welcome new members

1. Switch on **Welcome new members**.
2. Write the welcome message. Use these blanks:
   - **{{members}}**: @mentions the people who joined.
   - **{{group}}**: the group's name.
   - **{{count}}**: how many joined.
3. Example: "Welcome {{members}} 👋 Please read the group description and keep it friendly."

### Keyword auto-replies

1. Switch on **Keyword auto-replies in this group**.
2. Your keyword rules from Automation now answer in this group too.

### Moderation

1. Switch on **Moderation**.
2. Switch on **Delete messages with links** to remove links. In **Allowed domains**, list sites that are fine, like "patelsweets.in, youtube.com".
3. Switch on **Spam words: warn, then remove**. Type the words to block, separated by commas, like "earn money, crypto, loan offer".
4. Set **Warnings before removal** (1 to 5).
5. Edit the warning message if you like.

### Save

1. Click **Save**.

## Check it worked

- A test join gets the welcome message in the group.
- The **Analytics** tab shows **Joins and leaves** and the **Moderation log** (deleted messages, warnings, removals).
- Group cards show small icons when welcome, moderation or auto-replies are on.

## Tips & common mistakes

- People who join within 20 seconds of each other share one welcome message.
- Each keyword rule answers at most once every 5 minutes in a group, so the bot doesn't flood the chat.
- Group admins are never moderated.
- Moderation is greyed out? Your number is not an admin of that group.
- Links to allowed domains also allow their subdomains (like shop.patelsweets.in).
- In the warning message, {{member}} is the person, {{reason}} is why, {{count}} and {{max}} are the warning numbers.

> [!WARNING]
> Welcome messages and auto-replies are sent from your number. In very busy groups, keep them short so your number doesn't send too many messages.

## Next

- [Keyword replies](/docs/keyword-replies)
- [Manage your WhatsApp groups](/docs/groups)
- [Stay safe from bans](/docs/ban-safety)
