---
title: Save time with quick replies
summary: Save answers you type often and insert them in any chat with a slash.
section: live-chat
order: 5
minutes: 5
level: beginner
app: /live-chat/stats
next: [variables-spintax, inbox-layout, templates]
keywords: quick reply, canned reply, saved reply, shortcut, slash, /, ready answer, price list
---

## What this does

A quick reply is a saved answer. Type **/** in the chat box and pick it. The text fills in for you.
It can include the customer's name, which fills in by itself when you send.

Example: Patel Sweets saves "/timings" with "Hi {{first_name|there}}, we are open 9 am to 10 pm, all 7 days."

## Before you start

- Only an Owner or Admin can add or delete quick replies. Everyone can use them.
- Optional: learn variables (blanks that fill themselves): [Variables and spintax](/docs/variables-spintax).

## Steps

### Create a quick reply

1. Open **Live Chat**.
2. Click **Team performance** (the chart icon at the top of the chat list). The **Team & settings** page opens.
3. Scroll to **Quick replies**.
4. In **Shortcut**, type a short word, like **price**. Use small letters, numbers, - or _ only.
5. In **Title**, type a name, like **Price list**.
6. Type the answer in the message box. Add a variable like **{{first_name|there}}** if you want.
7. Click **Add quick reply**.

   ![The Quick replies box on the Team and settings page with Shortcut, Title and message filled in](/docs-img/live-chat/quick-replies-settings.webp)

### Use a quick reply in a chat

1. Open a chat.
2. In the message box, type **/** and the first letters of the shortcut or title, like **/pri**.
3. A list of matching quick replies appears (up to 6).

   ![The chat box with /pri typed and the matching quick replies listed above it](/docs-img/live-chat/quick-reply-slash.webp)

4. Click the one you want, or press **Tab** or **Enter** to take the first one.
5. Change the text if needed, then press **Enter** to send.

## Check it worked

- Your quick reply shows in the **Quick replies** list as **/price** with its title.
- In a chat, the answer appears in the box after you pick it.
- The customer gets the message with their name filled in, not "{{first_name|there}}".

## Tips & common mistakes

- Each shortcut must be different. You get an error if you reuse one.
- To change a quick reply, delete it (bin icon) and add it again.
- A quick reply can be up to 4,096 characters.
- "{{first_name|there}}" means: use the first name, or "there" if we don't know it.
- Keep a few short, friendly answers for your most common questions: price, timings, address, delivery.

## Next

- [Variables and spintax](/docs/variables-spintax)
- [Find your way around Live Chat](/docs/inbox-layout)
- [Templates](/docs/templates)
