---
title: Build a chatbot flow
summary: Draw a whole WhatsApp conversation with menus and questions, test it, and publish it.
section: automation
order: 10
minutes: 15
level: intermediate
app: /flows
next: [flow-nodes, flow-gallery, test-rules]
keywords: chatbot, flow, bot, flow builder, menu bot, drag and drop, publish, trigger, test mode, versions, analytics
---

## What this does

A **chatbot flow** is a full conversation drawn as boxes and arrows: a menu, questions, answers and a hand-over to your team. It runs by itself on WhatsApp.
Example: Patel Sweets' bot shows a menu (1. Prices 2. Delivery 3. Talk to a person) when someone writes "hi".

## Before you start

- A connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- You must be the workspace owner or an admin to build and publish. Others can look and test.
- Your plan must include the flow builder. If not, the page shows "The flow builder is not included in your plan." with a **See plans** button. See [Plans and billing](/docs/billing-plans).
- Use a computer. On a phone the list of steps to add is hidden.

## Steps

### Create the flow

1. In the left menu, under **AI & automation**, click **Chatbot flows**.
2. Click **New flow**.

   ![The New flow window with a name box, Blank flow and the ready-made flow templates](/docs-img/automation/flow-new-dialog.webp)

3. Type a **Name**, for example "Sweets menu bot".
4. Pick **Blank flow** or a ready-made template, like **FAQ bot**. See [Start from the flow gallery](/docs/flow-gallery).
5. Click **Create and open builder**.

### Add and connect steps

6. The canvas shows a green **Start** box. On the left, under **Add a step**, click a step type, for example **Menu**. It appears in the middle.

   ![The flow builder: steps on the canvas, the Add a step list on the left and step settings on the right](/docs-img/automation/flow-builder-canvas.webp)

7. Click the new box. Its settings open on the right. Fill them in, for example the question and the options. See [Every flow step explained](/docs/flow-nodes).
8. Connect two boxes: drag from the small dot at the bottom of one box to the top of the next box. An arrow appears.
9. A **Menu** has one dot per option, plus **other** for wrong answers. Connect each dot to the right next step.
10. To remove a box, click it and click the bin icon (**Delete step**), or press the Delete key.
11. Your work saves by itself. Watch for **Draft saved** at the top.

### Choose when the flow starts

12. Click **Settings**.

   ![The Flow settings window with the trigger, keywords and the talk-to-a-person keyword](/docs-img/automation/flow-settings.webp)

13. In **Start this flow when**, choose one:
    - **A message has a keyword**: then pick **contains**, **is exactly** or **starts with** and type the keywords, like `hi, hello, menu`.
    - **A new contact writes for the first time**
    - **Any message (when no other flow matches)**
    - **Someone replies to a campaign**: pick one campaign or **Any campaign**.
    - **Someone taps a button / list item**
    - **Your system calls a webhook** (for developers; the address appears after you save).
14. If you have more than one number, tick numbers under **Only on these numbers (none = all)**.
15. **"Talk to a person" keyword**: when the customer types this word (default `agent`), the bot stops and the chat goes to Live Chat.
16. **Give up waiting after (minutes)**: if the customer does not answer for this long (default 60), the flow ends quietly.
17. Click **Save settings**.

### Test it

18. Click **Test**. A chat panel opens on the right.
19. Click **Start test** and reply as the customer in the box at the bottom. Click **Reset** to start again. Nothing is sent and no contact is changed.

   ![Test mode: a pretend WhatsApp chat with the bot on the right side of the builder](/docs-img/automation/flow-test-mode.webp)

### Publish

20. Click **Publish**. If something is missing, a red note tells you what, for example "Connect the Start step to the first step." Fix it and click **Publish** again.
21. The badge changes from **Draft** to **Live**. Use **Pause** to stop the flow and **Turn on** to start it again.

## Check it worked

- The flow card on **Chatbot flows** shows **Live**, the trigger, and counts for **started**, **finished** and **to team**.
- Send the keyword from another phone. The bot should answer.
- Click **Analytics** in the builder to see on each box how many people reached it, and how many stopped there (↓).

## Tips & common mistakes

- Changes are a draft until you click **Publish** again. Customers keep using the last published version.
- **Versions** (the clock icon) lets you load an older published version into the editor. Publish it to make it live.
- Flows answer before keyword rules. While someone is inside a flow, your rules and welcome or away messages do not reply to them.
- If a customer writes during a **Wait** step, the bot does not answer it. Your keyword rules and your team handle that message.
- A flow can have up to 200 steps. Your plan may also limit how many flows you can create; then the **New flow** button is grey.
- In test mode, **HTTP request** and **Webhook out** are skipped, and **AI reply** takes the **no AI** path.
- People who opted out never enter a flow. See [Opt-out, opt-in and consent](/docs/opt-out).
- You can also start a flow from a keyword rule with the action **Start a chatbot flow**. See [Build a rule with When, If and Then](/docs/rule-builder).

> [!WARNING]
> Bots that send many messages in a row, or never let people reach a human, annoy customers. Keep menus short, always include a "Talk to a person" option, and avoid the **Any message** trigger unless you really need it. Complaints and blocks can get your number banned. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Every flow step explained](/docs/flow-nodes)
- [Start from the flow gallery](/docs/flow-gallery)
- [Test your rules](/docs/test-rules)
