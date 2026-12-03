---
title: Fill in your business details
summary: Save your shop name, website, address and payment link once, and use them in every message.
section: account
order: 3
minutes: 4
level: beginner
app: /settings/business
next: [variables-spintax, templates, workspace-settings]
keywords: business details, business name, address, website, support email, payment link, upi link, business_name, variables, shop details
---

## What this does

You save your shop details once. Messages can then fill them in by themselves using **business variables**.
A **variable** is a blank that fills itself, like `{{business_name}}` becoming "Patel Sweets".

Example: Patel Sweets writes "Pay here: {{payment_link}}" in a template. Every customer gets the real UPI link.

## Before you start

- You must be the **Owner** or an **Admin**.
- Keep your website, support email and payment link ready.

## Steps

1. In the left menu, click **Settings**.
2. Click **Business details**.

   ![The Business details page with fields for name, WhatsApp number, website, email, payment link and address](/docs/img/account/business-details.webp)

3. Fill in the fields you need. Each field shows its variable next to the label:

   | Field | Variable | Example |
   |---|---|---|
   | **Business name** | `{{business_name}}` | Patel Sweets. Leave it empty to use the workspace name. |
   | **WhatsApp number** | `{{business_whatsapp}}` | +91 98XXX XX210 (with country code) |
   | **Website** | `{{business_website}}` | https://patelsweets.example |
   | **Support email** | `{{support_email}}` | help@patelsweets.example |
   | **Payment link** | `{{payment_link}}` | Your UPI, Razorpay or other payment link |
   | **Address** | `{{business_address}}` | Shop 4, MG Road, Pune 411001 |

4. Click **Save**.

## Check it worked

- A message "Business details saved." appears.
- Put `{{business_name}}` in a test message. The preview shows your shop name.

## Tips & common mistakes

- Write the WhatsApp number with the country code, like `+919876543210`. Otherwise you see an error.
- Website and payment link must start with `https://` (a payment link may also start with `upi://`).
- When a message goes out from a connected number, `{{business_whatsapp}}` uses that sending number.
- These details are for your **customers**. The name and GSTIN on **your** :app bill are set on the Billing page. See [GST invoices](/docs/invoices).

## Next

- [Use variables and spintax](/docs/variables-spintax)
- [Create a template](/docs/templates)
- [Change workspace name and time zone](/docs/workspace-settings)
