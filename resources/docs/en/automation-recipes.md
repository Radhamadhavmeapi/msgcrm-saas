---
title: Start with a ready-made recipe
summary: Pick a recipe and get a working auto-reply rule in one minute.
section: automation
order: 1
minutes: 3
level: beginner
app: /automation/recipes
next: [keyword-replies, rule-builder, test-rules]
keywords: recipe, ready made, auto reply, automatic reply, price reply, welcome, away, hot leads, hand off, review, opt out words
---

## What this does

A **recipe** is a ready-made automatic reply rule. You pick one, the rule builder opens already filled in, you change the words and save.
Example: Patel Sweets uses the "Answer price questions" recipe. Anyone who writes "rate" or "kitna" gets the price list at once.

## Before you start

- A connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- You must be the workspace owner or an admin. Agents can only look at rules. See [Team and roles](/docs/team-roles).

## Steps

1. In the left menu, under **AI & automation**, click **Automation**.
2. Click the **Recipes** tab (or the **Recipes** button at the top).

   ![The Recipes tab of the Automation page with the recipe cards](/docs-img/automation/recipes-gallery.webp)

3. Read the cards. There are nine recipes:
   - **Answer price questions**: replies with your price list to "price", "rate", "cost", "kitna", "kitne ka".
   - **Welcome new contacts**: greets people the first time they message you.
   - **Away after hours**: tells people you are closed (at most once every 6 hours per person).
   - **Send catalog on "menu"**: replies with your first template when someone types exactly "menu", "catalog" or "catalogue".
   - **Tag hot leads**: adds a tag to people who say "buy", "order", "interested", "book", "booking" and notifies you.
   - **Hand off to a person**: when someone asks for "agent" or "human", assigns the chat to a team member and notifies the team.
   - **Opt-out words**: stops messaging people who write "band karo", "mat bhejo" or "no more messages".
   - **Ask for a review**: after your team marks a chat as resolved, asks for a review (at most once every 30 days).
   - **Birthday wishes**: opens the birthday section of the **Schedules** tab instead of the rule builder.
4. Click **Use recipe** on the card you want.

   ![The rule builder opened from the Answer price questions recipe, already filled in](/docs-img/automation/recipes-builder-filled.webp)

5. Read the blue box **What this rule does** at the top. It explains the rule in one plain sentence.
6. Change the reply text under **THEN**. Replace the "• …" lines with your real prices or details.
7. Check the words under **Any of these words**. Add the spellings your customers use.
8. Click **Save rule**.

## Check it worked

- You land on the **Keyword replies** tab. Your new rule is at the bottom of the list with a switch that is on.
- In the **Test it** box on the right, type a sample message such as "rate kya hai" and click **Run test**. You should see "Rule … fires" and the reply. See [Test your rules](/docs/test-rules).

## Tips & common mistakes

- Recipes use what you already have. "Send catalog on menu" picks your first template, "Tag hot leads" picks a tag with "hot" or "lead" in its name, and "Hand off to a person" picks your first team member. Check these before saving.
- "Tag hot leads" needs a tag to exist. Create one first. See [Tags](/docs/tags).
- If the button is grey, you are not an owner or admin.
- A recipe is only a starting point. You can change every part later. See [Build a rule: When, If, Then](/docs/rule-builder).

> [!WARNING]
> Automatic replies go out from your own WhatsApp number. Keep replies short and useful, and keep the "Reply only once every" limit on. Many identical messages in a short time can get a number reported or banned. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Set up keyword replies](/docs/keyword-replies)
- [Build a rule: When, If, Then](/docs/rule-builder)
- [Test your rules](/docs/test-rules)
