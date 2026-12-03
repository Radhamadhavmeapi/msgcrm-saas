---
title: Start from the flow gallery
summary: Copy a ready-made chatbot flow, change the texts and publish it.
section: automation
order: 12
minutes: 5
level: beginner
app: /templates/gallery?tab=flows
next: [flow-builder, flow-nodes, template-gallery]
keywords: flow gallery, flow templates, ready made bot, lead capture, faq bot, appointment, order status, feedback, csat, catalog, support ticket, event registration
---

## What this does

The **flow gallery** has ready-made chatbot flows for common jobs. You copy one as a draft, put in your own details and publish it.
Example: Iyer Clinic copies "Appointment booking" and changes the time slots to its own clinic hours.

## Before you start

- Your plan must include the flow builder. Without it you can browse, but not use, a flow.
- You must be the workspace owner or an admin to use a flow.

## Steps

### The flows in the gallery

| Flow | What it does | Starts on words |
|---|---|---|
| **Lead capture** | Asks name, email and requirement, saves them, hands over to your team. | info, details, enquiry |
| **FAQ bot** | A menu with opening hours, location, delivery and "Talk to a person". | hi, hello, menu, help (exact) |
| **Appointment booking** | Asks a date and a time slot (morning, afternoon, evening), confirms, hands over. | appointment, book, booking |
| **Order status** | Asks the order number and looks it up in your system with an HTTP request. | order, status, track |
| **Feedback / CSAT** | Asks for a 1–5 rating, thanks happy customers, sends unhappy ones to your team. | feedback, review, rate |
| **Catalog menu** | A product menu: new arrivals, best sellers, today's offers, place an order. | catalog, products, price, rate list |
| **Support ticket** | Asks the problem type and details, gives a ticket number, hands over to support. | support, complaint, problem, issue |
| **Event registration** | Asks name, seats and session, then confirms the booking. | register, event, webinar, workshop |

### Copy a flow and publish it

1. Open **Chatbot flows** and click **Flow gallery** (or open **Templates** → gallery and click the **Flows** tab).

   ![The Flow gallery with cards for the ready-made chatbot flows](/docs-img/automation/flow-gallery.webp)

2. Type in **Search flows…** to find one, and choose **English** or **हिन्दी** (Hindi) in the language list. The Hindi version creates a flow with Hindi texts.
3. Click a card. A preview shows the conversation as WhatsApp bubbles.

   ![The preview of a gallery flow with its messages and the Use flow button](/docs-img/automation/flow-gallery-preview.webp)

4. Click **Use flow**. :app creates a **Draft** copy and opens the builder.
5. Click each box and replace the sample text in brackets, like "(your address here)" or "(product 1 – ₹price)", with your real details.
6. Click **Settings** and check the trigger words. Change them if they clash with your keyword rules.
7. Click **Test**, then **Start test**, and try every path.
8. Click **Publish**.

You can also pick these flows when you click **New flow** on the **Chatbot flows** page.

## Check it worked

- The flow appears on **Chatbot flows** with the **Live** badge.
- Send one of its trigger words from another phone. The bot should answer.

## Tips & common mistakes

- **Update contact** steps in these flows have no tags chosen. Click them and pick your tags, for example "Lead".
- **Order status** uses a sample address (example.com). Ask your developer for your real order address, or delete the HTTP step. Until then every lookup goes to the team.
- Words like "price", "order" or "hi" may already be used by your keyword rules. Flows answer first, so the rule will stop replying for those words.
- The gallery flow is a copy. Changing it never changes the gallery.

> [!WARNING]
> Before publishing, remove all sample text and test the flow end to end. A bot that sends placeholders or wrong prices makes customers report you. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Build a chatbot flow](/docs/flow-builder)
- [Every flow step explained](/docs/flow-nodes)
- [Use the template gallery](/docs/template-gallery)
