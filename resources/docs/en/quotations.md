---
title: Send a quotation PDF on WhatsApp
summary: Turn a deal's items into a GST quotation PDF and send it to the customer on WhatsApp.
section: pipeline
order: 5
minutes: 5
level: beginner
app: /pipeline
next: [products, stage-automations, kanban-board]
keywords: quotation, quote, estimate, proforma, PDF, GST, send quote on WhatsApp, price quote, terms, logo
---

## What this does

:app makes a PDF quotation from a deal's line items. It shows your logo, your details, each item with GST, the total, a "valid until" date and your terms. One click sends it to the customer on WhatsApp.
Example: Patel Sweets sends Acme a quotation for 50 Diwali hampers, and Acme gets the PDF in their WhatsApp chat.

## Before you start

- A connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- A deal linked to a contact. See [Create a deal](/docs/create-deal).
- Your products, if you want to pick items quickly. See [Add your products and prices](/docs/products).
- Optional: your business / legal name, address and GSTIN under **Billing** → **Billing details (for GST invoices)**. The quotation shows them as the seller. See [Plans and billing](/docs/billing-plans).

## Steps

### One-time setup (owner or admin)

1. Click **Pipeline** in the left menu.
2. Click the **Pipeline settings** tab.
3. Scroll down to the **Quotations** card.
4. In **Valid for**, type how many days the prices hold. It starts at 15.
5. Click **Choose logo** and pick your logo from the media library.
6. In **Terms**, type your terms, like delivery or payment rules.
7. Click **Save settings**.

   ![The Quotations card with Valid for, Choose logo and Terms](/docs-img/pipeline/quotation-settings.webp)

### Make and send a quotation

1. Click the **Board** tab and click the deal's title.
2. Click the **Line items** tab.
3. Click **+ Add from products** and pick an item. Or click **Custom line** and type one.
4. Fill in **Qty**, **Price**, **Disc. %** and **GST %** for each line.
5. Click **Save items**.

   ![A deal's Line items tab with the Quotation PDF and Send on WhatsApp buttons highlighted](/docs-img/pipeline/deal-line-items.webp)

6. Click **Quotation PDF** to check it. It opens in a new tab.
7. Click **Send on WhatsApp**.
8. In the box, check the number it is sent from.
9. Edit the message that goes with the PDF, if you want.
10. Click **Send**.

    ![The Send quotation on WhatsApp box with the number and message](/docs-img/pipeline/quotation-send-dialog.webp)

## Check it worked

- You see "Quotation sent on WhatsApp."
- The deal's **Timeline** shows "Quotation … sent to" the customer's number.
- The PDF is saved in the deal's **Files** tab.
- The customer gets the PDF in their WhatsApp chat with you.

## Tips & common mistakes

- **Send** really sends the PDF to the customer. Check the items first.
- The PDF uses the items you saved. Click **Save items** before you send.
- The quotation number looks like `Q-2026-00012`: the year plus the deal number. The "valid until" date is today plus your **Valid for** days.
- **Send on WhatsApp** only shows when the deal has a contact.
- **Send** stays grey if the contact opted out or no number is connected.
- Prefer to send it yourself? Click **Quotation PDF**, download it and share it any way you like.

> [!WARNING]
> Send quotations only to customers who asked for one. Unwanted messages lead to reports and can get your number banned.

## Next

- [Add your products and prices](/docs/products)
- [Automate actions when a deal changes stage](/docs/stage-automations)
