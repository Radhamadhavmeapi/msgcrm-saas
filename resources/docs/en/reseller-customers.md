---
title: Add and manage customers
summary: Create a login and workspace for a customer, set their plan and expiry, and suspend or reactivate them.
section: reseller
order: 5
minutes: 6
level: beginner
app: /reseller/customers
next: [reseller-plans, reseller-payments, reseller-overview]
keywords: reseller customers, add customer, new client, workspace, suspend, reactivate, plan expiry, renew, client account
---

## What this does

Each of your customers gets a **workspace**: their own private space in the app, with their own numbers, contacts and team.
From the **Customers** page you create customers, give them a plan, and suspend or reactivate them.

Example: Sharma Digital adds "Iyer Clinic" with the email of Dr. Iyer. Dr. Iyer gets an email, sets a password and starts using "Sharma Connect".

## Before you start

- Access to the reseller panel: [Get to know the reseller panel](/docs/reseller-overview).
- Optional but useful: your own plans: [Create your own plans](/docs/reseller-plans).

## Steps

### Add a customer

1. In the reseller panel menu, click **Customers**.
2. Click **Add customer**.

   ![The Customers page with the customer list and the Add customer button highlighted](/docs-img/reseller/customers.webp)

3. In **Full name**, type the customer's name.
4. In **Email address**, type their email. They log in with it.
5. Optional: type their **Phone (optional)** with country code, e.g. `+91 98XXX XX210`.
6. In **Workspace name**, type their business name, e.g. `Iyer Clinic`.
7. Leave **Password (optional)** empty. :app then emails the customer a link to set their own password.

   ![The Add customer form with Full name, Email address, Phone, Workspace name and Password](/docs-img/reseller/customer-create.webp)

8. Click **Create customer**.

### Give a customer a plan

1. In the list, click the text in the **Plan** column for that customer (it says **Default** if they have no plan).
2. In the window **Plan for …**, choose one of your plans, or **Default (no plan)**.
3. Pick the date in **Expires on**. It must be after today. Leave it empty for no expiry.

   ![The Plan for window with the plan box and the Expires on date](/docs-img/reseller/customer-plan-dialog.webp)

4. Click **Save**.

### Suspend or reactivate

1. On the customer's row, click **Suspend**. Their workspace is blocked at once: they see a "suspended" page and their API keys stop working. Their data is kept.
2. To undo, click **Reactivate** on the same row.
3. To do many at once, tick the boxes on the left of the rows, then click **Suspend** or **Reactivate** at the top of the list.

## Check it worked

- A message says **Customer created. We emailed … a link to set their password.**
- The customer appears in the list with status **Active**, their owner email and the plan.
- After you set a plan, the **Plan** column shows the plan name and **until** the expiry date.

## Tips & common mistakes

- **"The email has already been taken."** That email already has an account on the platform. Use another email for this customer.
- The customer's email is trusted because you added it, so they don't need to verify it.
- If **Customer limit reached** shows instead of **Add customer**, you used all your customer workspaces. Contact support to raise the limit.
- After the expiry date, the customer gets a short **Grace period**, then **Sending paused**. Their data stays. Extend the date, or approve their payment, to restart sending.
- Use the search box (**Search by name or email**) and the **All**, **Active** and **Suspended** chips to find customers fast.

## Next

- [Collect payments from your customers](/docs/reseller-payments)
- [Create your own plans](/docs/reseller-plans)
