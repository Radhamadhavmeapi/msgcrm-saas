---
title: Test your rules before customers see them
summary: Use the "Test it" box to see which rule fires and what it replies. Nothing is sent.
section: automation
order: 4
minutes: 3
level: beginner
app: /automation/keywords
next: [rule-builder, keyword-replies, welcome-away]
keywords: test, test it, dry run, try rule, preview reply, which rule fires, debug
---

## What this does

The **Test it** box is a practice run (a "dry run"). You type a pretend customer message, and :app shows which flow or rule would answer and the exact reply.
Nothing is sent, saved or counted. Example: Patel Sweets types "kitna hai?" to check the price rule before going live.

## Before you start

- At least one connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- At least one rule. See [Set up keyword replies](/docs/keyword-replies).

## Steps

1. Open **Automation**. The **Keyword replies** tab opens.
2. Find the **Test it** box on the right (below the rules on a phone).
3. In **Pretend this happened**, choose:
   - **A message arrives**: a normal message.
   - **A new contact's first message**: the very first message from someone new.
   - **The chat is resolved**: your team closes the chat.
4. In **Sample message**, type what a customer might write, for example `rate kya hai`.
5. In **As contact**, choose **Unknown contact** or a real contact. A real contact lets you check name variables, tags and stages.
6. If you have more than one number, pick it in **On number**.
7. Click **Run test**.

   ![The Test it box with a sample message and the result showing which rule fires](/docs-img/automation/test-it-result.webp)

## Check it worked

The result shows, in order:
- **Flow … starts.** if a chatbot flow would answer first. Rules do not run then.
- **Rule "…" fires** for each rule that matches, with its actions and the reply in a green chat bubble.
- A crossed-out action with a reason, if it would be skipped. For example: "Skipped: already replied to this contact recently", or "Skipped: the contact is being opted out".
- "The last rule stops the others (and welcome / away)." if a rule has **Don't run other rules after this one** on.
- The **Welcome message**, **Away message**, **Holiday message** or **AI auto-reply** that would go out after the rules.
- "Nothing would reply to this message." when nothing matches.
- "This contact has opted out, so no automation replies to them." for opted-out contacts.

## Tips & common mistakes

- The test uses your rules exactly as they are saved. Save the rule first, then test.
- The away message depends on the time right now. Test at night to see it, or check your hours. See [Set your business hours](/docs/business-hours).
- Test with misspellings and Hinglish too ("prise", "kitne ka") to see if your keywords catch them.
- If no number is connected, the **Run test** button is grey.
- To test a chatbot flow step by step, use the **Test** button inside the flow builder. See [Build a chatbot flow](/docs/flow-builder).

## Next

- [Build a rule with When, If and Then](/docs/rule-builder)
- [Set up keyword replies](/docs/keyword-replies)
- [Welcome and away messages](/docs/welcome-away)
