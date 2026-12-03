---
title: Create a message template
summary: Save a message once and reuse it in Quick Send, campaigns and automations.
section: messaging
order: 1
minutes: 5
level: beginner
app: /templates
next: [variables-spintax, template-gallery, quick-send]
keywords: template, saved message, reusable message, poll, image message, location, contact card, buttons, list, caption
---

## What this does

A **template** is a saved message you can send again and again. It can be text, a photo, a video, a document, a poll and more.
Example: Patel Sweets saves a "Diwali hamper offer" with a photo once, then uses it in every festival campaign.

## Before you start

- Nothing. You can create templates before you [connect a number](/docs/connect-qr).
- For photo, video, audio or document templates, it helps to upload the file first in the [Media library](/docs/media-library).

## Steps

1. In the left menu, click **Templates**.
2. Click **New template**.

   ![The Templates page with the New template button highlighted](/docs-img/messaging/templates-list.webp)

3. Type a **Template name**, for example "Diwali offer". Only your team sees this name.
4. Under **Message type**, pick one: **Text**, **Image**, **Video**, **Audio**, **Document**, **Location**, **Contact card** or **Poll**.
5. For a photo, video, audio or document: click **Choose from media library** and pick or upload the file.
6. Write your text in the **Message** box (for media it is called **Caption (optional)**).

   ![The New template page with a name, a message and the live WhatsApp preview](/docs-img/messaging/template-editor.webp)

7. Check the **Live preview** on the right. It shows the message as a sample customer (Asha Sharma) would see it.
8. Click **Save template**.

### Other message types

- **Location**: fill **Latitude**, **Longitude**, **Place name** and **Address**. Tip: in Google Maps, right-click a place to copy its latitude and longitude.
- **Contact card**: fill **Contact name** and **Phone number**. The customer can save it with one tap.
- **Poll**: type a **Question** and at least 2 **Options** (up to 12). Turn on **Allow more than one answer** if people may pick several.
- **Interactive** (marked **Beta**): **Reply buttons** (up to 3), **Link / call buttons** (up to 2) and **List** (up to 10 options).

## Check it worked

- Your template appears as a card on the **Templates** page.
- The card shows the type (for example "Image") and a short preview of the text.
- Open the **⋯** menu on a card to **Edit**, **Send with Quick Send**, **Duplicate** or **Delete** it.

## Tips & common mistakes

- Text messages can be up to 4,096 characters. Captions under a photo, video or document can be up to 1,024.
- Audio templates have no caption. WhatsApp shows voice notes without text.
- Use [variables](/docs/variables-spintax) like `{{first_name|there}}` so every customer sees their own name.
- The **AI** button under the message box can improve, shorten or translate your text (if your plan includes AI).
- A file used by a template can't be deleted from the Media library. Change the template first.

> [!NOTE]
> Interactive buttons and lists don't show on every phone, because your number works as a linked device.
> :app always sends a plain-text copy too, so some people see the message twice.
> For choices, a **Poll** is the reliable option. Click **Use a poll instead** to switch.

> [!WARNING]
> WhatsApp blocks numbers that send the same text to many people who don't know them.
> Only message people who gave you their number, and use spintax so messages differ a little.
> Read [Stay safe from WhatsApp bans](/docs/ban-safety).

## Next

- [Personalise with variables and spintax](/docs/variables-spintax)
- [Start from a ready-made template](/docs/template-gallery)
- [Send a template with Quick Send](/docs/quick-send)
