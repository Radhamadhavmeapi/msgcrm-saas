---
title: Get GST invoices for your payments
summary: Add your GSTIN and business name, then download a tax invoice PDF for every approved payment.
section: account
order: 8
minutes: 5
level: beginner
app: /billing
next: [billing-plans, pay-upi, wallet]
keywords: invoice, gst, gstin, tax invoice, bill, receipt, pdf, download, cgst, sgst, igst, input tax credit, itc, state code, company name
---

## What this does

Every approved payment gets a **tax invoice** (a GST bill) as a PDF. You can download it any time.
If you add your GSTIN, your accountant can claim the GST back.

Example: Patel Sweets adds "Patel Sweets Pvt Ltd" and its GSTIN. Its CA uses the invoices for the monthly GST return.

### GST in simple words

- **GST** is the tax on goods and services in India. Software plans like this usually have **18%** GST.
- **GSTIN** is your 15-character GST number, like `27ABCDE1234F1Z5`. Only GST-registered businesses have one. No GSTIN? You still get a normal invoice.
- **Input tax credit (ITC)**: a GST-registered business can subtract the GST it paid on business costs from the GST it owes. For this, your GSTIN must be on the invoice.
- **CGST + SGST or IGST**: if you and the seller are in the **same state**, the tax is split half central (CGST) and half state (SGST). If you are in **different states**, it is one tax: IGST. The total is the same.
- **State code**: the first 2 digits of your GSTIN show your state (27 is Maharashtra, 24 is Gujarat, 07 is Delhi). :app fills it from your GSTIN.

## Before you start

- You must be the **Owner** (or have **Manage** on **Billing**).
- Keep your GST certificate handy, to copy the legal name, GSTIN and address exactly.

## Steps

### Add your GST details (do this before you pay)

1. In the left menu, click **Billing**.
2. Scroll down to **Billing details (for GST invoices)**.

   ![The Billing details (for GST invoices) form with legal name, GSTIN, state code, email, WhatsApp and address](/docs-img/account/billing-details-gst.webp)

3. Type your **Business / legal name** exactly as on your GST certificate.
4. Type your **GSTIN** (optional). Capital letters are added for you.
5. No GSTIN? Type your **State code** (2 digits, like 27) so the right tax type is used.
6. Add a **Billing email**, a **WhatsApp for renewal reminders** number, and your **Address**.
7. Click **Save details**.

### Download an invoice

1. On the **Billing** page, scroll to **Payments & invoices**.
2. Find a payment with status **Approved**.
3. Click **Invoice** on that row. The PDF opens in a new tab.

   ![The Payments & invoices table with the Invoice button highlighted](/docs-img/account/payments-invoices.webp)

4. Save or print it from your browser.

## Check it worked

- You see "Billing details saved."
- The invoice says **Tax invoice** and has a number like `INV-2026-00012`.
- It shows your legal name, GSTIN and state code, the price, any discount, the GST lines and the total.

## Tips & common mistakes

- **Save GST details before paying.** The invoice is made at the moment the payment is approved, with the details saved then. Later changes do not update old invoices. To fix an old invoice, open a [support ticket](/docs/support-tickets) under **Billing & payments**.
- **"Enter a valid 15-character GSTIN."** Check for a typing mistake. Letters O and number 0 often get mixed up.
- **No invoice for a wallet top-up.** A top-up is an advance. The invoice comes when the wallet pays for a plan or add-on. See [Wallet](/docs/wallet).
- Pending, In review or Rejected payments have no invoice yet.
- Without a legal name, the invoice uses your workspace name.

## Next

- [Plans and usage](/docs/billing-plans)
- [Pay with UPI](/docs/pay-upi)
- [Use the wallet](/docs/wallet)
