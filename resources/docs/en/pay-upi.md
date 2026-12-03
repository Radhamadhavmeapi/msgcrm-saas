---
title: Pay with UPI, step by step
summary: Scan a QR code with Google Pay, PhonePe or Paytm, then send us the UTR number so we can confirm your payment.
section: account
order: 5
minutes: 8
level: beginner
app: /billing
next: [invoices, pay-bank-transfer, billing-plans]
keywords: upi, qr, scan, google pay, gpay, phonepe, paytm, bhim, utr, upi reference, transaction id, upi ref no, payment proof, screenshot, renew, pay
---

## What this does

You pay your plan with any UPI app by scanning a QR code. Then you type the payment's **UTR number** in :app.
Our team checks it and turns on your plan.

Example: Patel Sweets renews its plan. The owner scans the QR with PhonePe, pays ₹1,179, and types the UTR.

> [!NOTE]
> A **UTR** (Unique Transaction Reference) is the receipt number of a UPI payment. Every UPI payment gets one.
> It is usually **12 digits**, like `412345678901`. Banks use it to find your payment. Your UPI app shows it after you pay.

## Before you start

- A phone with a UPI app: Google Pay, PhonePe, Paytm, BHIM or your bank's app.
- Enough money in the bank account linked to that app.
- You must be the **Owner** (or have **Manage** on **Billing**). See [Team roles](/docs/team-roles).
- Fill your GST details first if you want them on the invoice. See [GST invoices](/docs/invoices).
- Use a computer for :app if you can. Then you can scan the QR with your phone easily.

## Steps

### Part 1: Open the payment window

1. In the left menu, click **Billing**.
2. Scroll to **Plans**. Click **Renew** on your plan, or **Choose** on a new plan.
3. A window opens. Check the **Total** at the bottom of the price box. This is the exact amount you will pay (GST included).
4. If you have a coupon, type it in **Coupon code** now. See [Coupons](/docs/coupons).

   ![The payment window with the price, GST, total and the Pay by UPI QR button highlighted](/docs-img/account/checkout-dialog.webp)

### Part 2: Get the QR code

5. Click **Pay by UPI QR**.
6. A QR code appears, with the name and UPI ID it pays to.
7. **Do not close this window.** You will type the UTR in it later.

### Part 3: Pay in your UPI app

8. Open Google Pay, PhonePe, Paytm or any UPI app on your phone.
9. Tap **Scan QR** (or **Scan & Pay**).
10. Point the camera at the QR code on your computer screen.
11. Check the name shown in your app. It must match the name under the QR in :app.
12. Check the amount. The QR fills it in. It must be the **exact Total**, including paise. Do not change it.
13. Tap **Pay** and enter your UPI PIN.
14. Wait for the green "Payment successful" screen.

> [!TIP]
> Using :app on your phone? Tap **Open UPI app** under the QR. Your UPI app opens with the amount filled in.

### Part 4: Find the UTR in your UPI app

15. On the success screen, or in your app's payment history, open this payment.
16. Find the UTR. Each app names it a little differently:
    - **Google Pay**: "UPI transaction ID". (Not the "Google transaction ID".)
    - **PhonePe**: open the payment and look for "UTR". (Not the "Transaction ID" that starts with T.)
    - **Paytm**: "UPI Ref. No." or "UPI Reference No."
    - **BHIM / bank apps**: "UTR", "RRN" or "UPI Ref No".
17. Copy the number. Most apps have a copy icon next to it.
18. Take a screenshot of the payment screen too. It helps if there is a problem.

### Part 5: Send us the UTR

19. Go back to the :app window with the QR.
20. Type or paste the number in **UTR / UPI reference number**.
21. If you want, add the screenshot in **Payment screenshot (optional)**. JPG, PNG, WebP or PDF, up to 5 MB.
22. You can write a short note in **Note for our team (optional)**.
23. Click **Submit for confirmation**.

### Part 6: Wait for approval

24. You see "Thanks! We will confirm your payment shortly."
25. Under **Payments & invoices**, the payment shows **In review**.
26. Our team matches your UTR with the bank. This is done by a person, so it can take a few hours on working days.
27. When it is approved, the status turns **Approved**, your plan date moves forward, and an **Invoice** button appears. You also get a notice in the bell and by email.

    ![The Payments & invoices table with an approved payment, a payment in review and a rejected payment with its reason](/docs-img/account/payments-invoices.webp)

## Check it worked

- The payment shows **Approved** under **Payments & invoices**.
- **Renews / expires** at the top shows the new date.
- Sending works again if it was paused.

## Tips & common mistakes

### If the payment is rejected

- The status shows **Rejected**, with the reason under it. You also get an email.
- Common reasons: wrong UTR, amount not matching the Total, or money not received yet.
- **If money left your bank, do not pay again.** Click **Resubmit** on the rejected row, type the **correct UTR of the payment you already made**, attach the screenshot and click **Submit for confirmation**. It goes back to **In review**.

   ![The Resubmit window for a rejected UPI payment, showing the reason and the UTR box](/docs-img/account/resubmit-dialog.webp)
- Still stuck? Open a [support ticket](/docs/support-tickets), choose **Billing & payments**, and attach the payment screenshot.

### Other common mistakes

- **Closed the window before typing the UTR?** The payment stays **Pending**. In **Payments & invoices**, click **Add UTR** on that row, type the UTR of the payment you already made and click **Submit for confirmation**. Do not pay again.
- **"Enter the 12-digit UTR / UPI reference number."** You typed the wrong number. Use only letters and digits, 10 to 22 characters. No spaces.
- **"This reference was already submitted."** That UTR is already used for another payment. Check you copied the right one.
- **Paid a different amount?** Do not try to fix it with a second payment. Open a support ticket with the screenshot.
- If the money left your bank but the app shows "pending" or "failed", wait. UPI usually settles or refunds it within a day.

> [!WARNING]
> Pay only to the UPI ID shown under the QR in :app. Nobody from our team will ever ask for your UPI PIN, OTP or ask you to "receive" money.

## Next

- [Download your GST invoice](/docs/invoices)
- [Pay by bank transfer instead](/docs/pay-bank-transfer)
- [Plans and usage](/docs/billing-plans)
