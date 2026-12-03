---
title: Set up keyword replies
summary: Reply automatically when a customer's message has words like "price" or "menu".
section: automation
order: 2
minutes: 5
level: beginner
app: /automation/keywords
next: [rule-builder, test-rules, automation-recipes]
keywords: keyword, auto reply, automatic reply, keyword reply, price, menu, rule, chatbot, reply order
---

## What this does

A **keyword reply** is a rule: when a message has certain words, :app replies for you. It works day and night, on every number you choose.
Example: Patel Sweets replies to "menu" with its sweets menu, and to "price" or "kitna" with the price list.

## Before you start

- A connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- You must be the workspace owner or an admin.
- Optional: a template with your menu or price list. See [Write a template](/docs/templates).

## Steps

1. In the left menu, click **Automation**. The **Keyword replies** tab opens.

   ![The Keyword replies tab with the list of rules and the New rule button](/docs-img/automation/keyword-list.webp)

2. Click **New rule**.
3. In **Rule name**, type a name only you will see, for example "Menu".
4. Under **WHEN**, click **A message has keywords**.
5. In **The message**, choose how to match:
   - **contains**: the word can be anywhere in the message.
   - **is exactly**: the whole message must be just this word.
   - **starts with**: the message must begin with this word.
6. In **Any of these words**, type your words separated by commas, for example `menu, catalog, list`. Upper or lower case does not matter.

   ![The WHEN part of the rule builder with keywords typed in](/docs-img/automation/keyword-when.webp)

7. Under **THEN**, write your reply in the message box. You can use **variables** (blanks that fill themselves), like `{{first_name|there}}` for the customer's first name, or "there" if the name is unknown.
8. To send a template instead, click **Add action**, choose **Reply with a template** and pick the template. Remove the empty text reply with its bin icon.
9. Leave **Reply only once every** on a limit, for example **Once every 6 hours**.
10. Click **Save rule**.

### Change the order of rules

1. Rules run from the top of the list. Drag a card by its handle to move it.
2. Or click the **⋯** button on a card and choose **Move up** or **Move down**.

### Turn a rule off, copy or delete it

1. Use the switch on the card to turn the rule off or on.
2. Click **⋯** and choose **Edit**, **Duplicate** or **Delete**. A copy starts switched off, just below the original.

## Check it worked

- The card shows your rule in a plain sentence, for example: When a message is exactly "menu", reply "…".
- The card counts how often it fired in 7 days and when it was **Last triggered**.
- Try it safely in the **Test it** box on the right. See [Test your rules](/docs/test-rules).

## Tips & common mistakes

- "contains" finds the word inside longer words too. "rate" also matches "grateful". Use **is exactly** for short words like "hi" or "menu".
- Add Hindi and Hinglish spellings: price, rate, kitna, kitne ka, daam.
- Up to 50 words per rule, 10 actions and 10 conditions.
- **Don't run other rules after this one** is on by default. When this rule fires, the rules below it, and your welcome or away message, are skipped for that message.
- Chatbot flows answer before rules. If a flow has the same keyword, the flow wins. See [Build a chatbot flow](/docs/flow-builder).
- STOP and START are always handled first, before any rule. People who opted out never get automatic replies. See [Opt-out and consent](/docs/opt-out).
- Replies go out after a short pause of 2 to 5 seconds, so they feel human.
- **matches a pattern (advanced)** is for technical users who know "regular expressions" (text patterns). Most people never need it.

> [!WARNING]
> Every automatic reply is sent from your number. Keep **Reply only once every** on, so the same person does not get the same message again and again. Avoid long or salesy replies to every message. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Build a rule: When, If, Then](/docs/rule-builder)
- [Test your rules](/docs/test-rules)
- [Start with a ready-made recipe](/docs/automation-recipes)
