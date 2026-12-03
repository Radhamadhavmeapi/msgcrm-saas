---
title: Collect leads with a chat form
summary: Share a small form page that saves the visitor as a contact, then opens WhatsApp with a ready message.
section: growth
order: 3
minutes: 6
level: beginner
app: /links/forms
next: [click-to-chat-links, tags, lead-score]
keywords: chat form, lead form, enquiry form, opt-in, consent, landing page, collect leads, form submissions, whatsapp form
---

## What this does

A **chat form** is a small web page with a few questions. When someone fills it in, :app saves them as a contact with their consent. Then WhatsApp opens with a ready message to you.
Example: Patel Sweets shares a "Diwali enquiry" form. A customer fills in name and city, and WhatsApp opens with "Hi! I am Riya. I want 20 hampers."

## Before you start

- You must be the workspace owner or an admin.
- Optional: a tag to mark these leads. See [Use tags](/docs/tags).
- Optional: custom fields, like City, to ask extra questions. See [Custom fields](/docs/custom-fields).

## Steps

1. Click **Links & QR** in the left menu.
2. Click the **Chat forms** tab.
3. Click **New form**.

   ![The Chat forms tab with the New form button highlighted](/docs-img/growth/forms-list.webp)

4. Type an **Internal name**. Only you see it.
5. Type the **Title shown to visitors**, like "Chat with us on WhatsApp".
6. Type a short description, if you want.
7. Under **Fields (phone is always asked)**, choose each question and type its label. Tick **Required** if it must be filled.
8. Click **Add field** to add more. You can pick Name, Email, Company, Message or your custom fields.
9. In **Open WhatsApp chat with**, check the number, with country code.
10. In **Tag new contacts**, choose a tag, or leave **No tag**.
11. In **Prefilled WhatsApp message**, type the message. Use `{{name}}`, `{{email}}`, `{{message}}` or a custom field like `{{custom.city}}` to fill in the answers.
12. Type the **Button text**, like "Continue on WhatsApp".
13. Type a **Short path (optional)**, like `diwali-enquiry`. Leave it empty to get one made for you.
14. Type your own consent text, if you want. If you leave it empty, a standard line is used.
15. Click **Save form**.

    ![The New chat form with fields, number, tag and message filled in](/docs-img/growth/form-dialog.webp)

16. Click the copy button next to the form's address. Share it in posts, ads, emails or as a QR code.

## Check it worked

1. Open the form address on your phone.
2. Fill in the form, tick the consent box and tap the button.

   ![The public chat form as a visitor sees it](/docs-img/growth/form-public.webp)

3. WhatsApp opens with your message ready. The visitor still has to tap send.
4. In :app, the form's **submissions** count goes up by 1.
5. Open **Contacts**. The person is there, with the source **Chat form** and your tag.

## Tips & common mistakes

- A form can have up to 12 fields.
- Visitors must tick the consent box. New contacts are saved as opted in (they agreed to get messages).
- If the person is already a contact, :app only fills empty details. It never overwrites what you have, and never changes their opt-out.
- If your plan's contact limit is full, the visitor still goes to WhatsApp, but no new contact is saved.
- One visitor can send a form up to 20 times a day. This stops spam.
- Filling a form adds points to the contact's [lead score](/docs/lead-score).

> [!WARNING]
> Consent from the form is for the messages you said you'd send. Don't add these people to bulk campaigns they didn't ask for. Spam reports can get your number banned.

## Next

- [Create click-to-chat links and QR codes](/docs/click-to-chat-links)
- [Use tags](/docs/tags)
