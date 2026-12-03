---
title: Every flow step explained
summary: What each of the 13 chatbot flow steps does, its settings, and a small example.
section: automation
order: 11
minutes: 12
level: intermediate
app: /flows
next: [flow-builder, flow-gallery, ai-replies]
keywords: flow steps, nodes, menu, question, condition, wait, delay, hand over, handoff, http request, webhook, ai reply, go to flow, end, variables
---

## What this does

A chatbot flow is built from **steps** (boxes). This guide explains every step type in the **Add a step** list: what it does, what you fill in, and an example.
Example: Patel Sweets' order bot uses **Ask a question** to get the order number and **HTTP request** to look it up.

## Before you start

- A flow open in the builder. See [Build a chatbot flow](/docs/flow-builder).
- Know about **variables**: blanks that fill themselves. `{{first_name}}` is the contact's first name, `{{custom.city}}` a custom field, and `{{var.answer}}` an answer saved earlier in this flow.

## Steps

1. In the builder, click a step type under **Add a step** on the left. The box appears on the canvas.

   ![The Add a step list in the flow builder with all step types](/docs-img/automation/flow-add-step.webp)

2. Click the box to open its settings on the right.
3. Every step except **Start** has **Label (optional)**: a short name shown on the box, for example "Ask city".
4. Connect the dots at the bottom of the box to the next step.

### Start

- **What it does**: the flow begins here when its trigger matches. Every flow has exactly one Start, and you cannot delete it.
- **Settings**: none in the box. Set the trigger with **Settings** at the top.
- **Example**: Start → **Menu** "How can we help?"

### Send message

- **What it does**: sends a message, then goes straight to the next step.
- **Settings**: **Message** (text with variables) or **…or send a template**.
- **Example**: "Thanks {{first_name}}! Our shop is open 9 AM to 8 PM. 🕘"

### Menu

- **What it does**: sends a question with a numbered list of options and waits. The customer replies with the number or the option text.
- **Settings**: **Question**; **Options** (2 to 10; **Add option**); **Save the choice to** (a contact field or a flow variable).
- **Outputs**: one dot per option, plus **other**. After one wrong reply, the bot asks again ("Please reply with a number from 1 to …"). After a second wrong reply, it takes the **other** path.
- **Example**: "What would you like? 1. Price list 2. Delivery 3. Talk to a person". Connect **other** to **Hand over to team**.

### Ask a question

- **What it does**: asks a question, waits for the answer, checks it and saves it.
- **Settings**: **Question**; **Expect**: **Any text**, **A number**, **An email**, **A phone number** or **A date**; **Save the answer to**: **Contact name**, **Contact email**, **Company**, a custom field (**Field: …**) or **Flow variable…**; **If the answer is not valid, say**.
- **Wrong answers**: the bot repeats your "not valid" text. After the third wrong answer it says it will get a team member and hands over.
- **Example**: "What is your email?" with **An email**, saved to **Contact email**, and the error text "Please send an email like name@example.com".

### Condition

- **What it does**: checks something and goes down the **yes** or **no** path.
- **Settings**: **Match**: **All rules must match** or **Any rule matches**; one or more rules (**Add rule**). A rule checks:
  - **Flow variable**: a saved answer, for example `answer`.
  - **Contact field**: `name`, `email`, `phone`, `stage` or `custom.city`.
  - **Tag**: **has tag** / **does not have**.
  - **Business hours**: **we are open** / **we are closed**. See [Set your business hours](/docs/business-hours).
  - **Time of day**: compare with a time like `18:00` (India time).
  - Compare with **=**, **≠**, **contains**, **>**, **<**, **is set** or **is empty**.
- **Example**: if **Business hours** **we are closed** → yes: "We'll call you tomorrow" / no: **Hand over to team**.

### Update contact

- **What it does**: changes the contact quietly, then moves on.
- **Settings**: **Add tags** (click tags); **Set stage** (or **Keep stage**); **Set a flow variable** (a name and a value).
- **Example**: add the tag "Bot lead" and set stage "Interested" after the customer gives their requirement.

### Wait

- **What it does**: pauses the flow, then continues by itself.
- **Settings**: **Wait (minutes)**, at least 1.
- **Example**: "Your order is booked ✅" → **Wait** 30 → "Anything else we can help with?"
- If the customer writes during the wait, the bot does not answer that message.

### Hand over to team

- **What it does**: ends the bot and opens the chat for your team in Live Chat. The flow card counts it under **to team**.
- **Settings**: **Message (optional)**; **Assign to** a team member or **Leave unassigned**.
- **Example**: "Connecting you to our team… 👩‍💼", assigned to Ramesh.

### HTTP request

- **What it does**: asks another system (like your order software) for information. For technical users.
- **Settings**: **Method** (GET, POST, PUT, PATCH, DELETE); **URL** (public http(s) only, variables allowed); **Headers** (**Add header**); **Body (JSON)** for non-GET; **Save from the response** (a path like `data.status` saved as `{{var.status}}`, **Add mapping**).
- **Outputs**: **ok** if it worked, **error** if not. The request waits at most 8 seconds.
- **Example**: GET `https://yourshop.com/api/orders/{{var.order}}`, save `status` → "Order {{var.order}} is {{var.status}}".

### Webhook out

- **What it does**: sends the flow's saved answers to another system, then moves on. For technical users.
- **Settings**: **URL** (public http(s) only).
- **Example**: send the lead's name, email and need to your Google Sheet or Zapier hook. See [Integrations](/docs/integrations).

### AI reply

- **What it does**: lets the AI answer the customer's last message from your knowledge base.
- **Settings**: **Instructions for the AI**, for example "Answer questions about our sweets and delivery. Be brief and friendly."
- **Outputs**: **replied** when the AI answered; **no AI** when AI is not available or not sure enough. AI must be set up by the platform admin and included in your plan. See [Let AI reply to customers](/docs/ai-replies).
- **Example**: AI reply → **replied**: **Menu** "Anything else?" / **no AI**: **Hand over to team**.

### Go to flow

- **What it does**: ends this flow and starts another live flow. Saved answers go along.
- **Settings**: **Continue in flow** (pick a flow).
- **Example**: a "Main menu" flow sends option 2 to your "Order status" flow.

### End

- **What it does**: finishes the flow. The flow card counts it under **finished**.
- **Settings**: **Message (optional)**.
- **Example**: "Thank you! Type *menu* to see the options again."

## Check it worked

- Click **Test**, then **Start test**, and walk through every path, including wrong answers.
- Click **Publish**. If a step is incomplete, you see a note such as "… needs a question and at least two options."

## Tips & common mistakes

- Each dot can have only one arrow. Drawing a new arrow from the same dot replaces the old one.
- A step with no arrow out ends the flow there.
- Menu options are sent as a numbered text list, not WhatsApp buttons.
- In test mode the contact is "Test User", tags are always "no", business hours are always "open", HTTP and webhook steps are skipped, and AI takes the **no AI** path.
- Contact fields (name, email, custom fields) saved by a question are written to the contact in live chats, but not in test mode.

> [!WARNING]
> Every **Send message**, **Menu** and **Question** sends a real WhatsApp message. Don't chain many messages without waiting for the customer, and always give a way to reach a person. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Build a chatbot flow](/docs/flow-builder)
- [Start from the flow gallery](/docs/flow-gallery)
- [Let AI reply to customers](/docs/ai-replies)
