---
title: Collect payments from your customers
summary: Take your customers' plan payments by UPI, bank transfer or Razorpay, approve them, and send GST invoices.
section: reseller
order: 6
minutes: 10
level: beginner
app: /reseller/payments
next: [reseller-plans, reseller-customers, reseller-overview]
keywords: reseller payments, upi, bank transfer, razorpay, approve payment, reject payment, invoice, gst, gstin, manual payment, cash, cheque, utr
---

## What this does

You can collect your customers' payments yourself, straight into your own UPI, bank account or Razorpay.
When a payment is approved, the customer's plan starts or renews at once, and an invoice with your details is made.

Example: Iyer Clinic pays ₹999 to Sharma Digital's UPI ID and enters the UTR number. Sharma Digital checks the bank app, clicks **Approve**, and the clinic's plan runs for another month.

## Before you start

- Your own plans: [Create your own plans](/docs/reseller-plans).
- Your UPI ID, bank details, or Razorpay keys (from your Razorpay dashboard).
- For GST invoices: your GSTIN and registered address.

## Steps

### Set up your payment methods

1. In the reseller panel menu, click **Payments**.
2. Click **Payment methods**.

   ![The Payments page with the To review tab and the Payment methods button highlighted](/docs/img/reseller/payments.webp)

3. **UPI**: switch it on. Type your **UPI ID** (e.g. `sharmadigital@okhdfcbank`) and **Payee name**.
4. **Bank transfer**: switch it on. Fill **Account name**, **Account number**, **IFSC** and **Bank name**.
5. **Razorpay** (optional): switch it on. Paste your **Key ID**, **Key secret** and **Webhook secret**.
6. If you use Razorpay, copy the **Razorpay webhook URL** shown below those boxes. In your Razorpay dashboard, add a webhook with this URL and the events `payment.captured` and `payment.failed`, using the same webhook secret.
7. Under **Invoice details**, fill **Company name on invoices**, **GSTIN**, the **State code** (2 digits, e.g. `27` for Maharashtra), an **Invoice prefix** (e.g. `SD-`) and your **Registered address**.

   ![The Your payment methods window with UPI, Bank transfer, Razorpay and Invoice details](/docs/img/reseller/payment-methods-dialog.webp)

8. Click **Save**.

### Approve or reject a payment

1. Your customers pay from their **Billing** page using your methods. UPI and bank payments wait in the **To review** tab.
2. Look at the row: customer, plan, amount, method and **Ref** (the UTR or transaction number they typed).
3. If there is a **Proof** button, click it to see their screenshot.
4. Check your bank or UPI app that the money really arrived.
5. Click **Approve** and confirm. The plan is applied right away.

   ![A payment waiting for review with the Proof, Approve and Reject buttons](/docs/img/reseller/payment-review.webp)

6. If the money didn't arrive, click **Reject**, type a reason (e.g. `UTR not found in our bank statement`) and click **Reject**. The customer sees the reason and can try again.

### Record a cash or cheque payment

1. Click **Manual payment**.
2. Choose the **Customer**.
3. Choose **Plan** and the plan, or **Wallet top-up** and an amount in ₹.
4. Type the **Reference (receipt / cheque no.)**.
5. Click **Record and apply**. It is applied and invoiced at once.

## Check it worked

- The page header says **You collect your customers' payments. Review UPI and bank transfers here.**
- Approved payments move to the **Approved** tab and show an **Invoice** button.
- On the **Customers** page, the customer's plan shows the new **until** date.
- The **Revenue** box on the **Overview** page includes the payment.

## Tips & common mistakes

- If no method is switched on, the platform collects your customers' payments instead.
- Razorpay payments are confirmed automatically through the webhook. You don't need to approve them.
- Approving a renewal of the same plan adds one month (or year) after the current expiry date, so the customer never loses days.
- Secrets are stored encrypted. To keep a saved secret, leave its box empty when you save.
- Always check the money in your bank before you click **Approve**. An approval can't be undone from this page.

## Next

- [Add and manage customers](/docs/reseller-customers)
- [Create your own plans](/docs/reseller-plans)
