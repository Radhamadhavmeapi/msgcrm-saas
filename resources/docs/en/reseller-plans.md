---
title: Create your own plans
summary: Set your own plan names, prices, limits and features for your customers.
section: reseller
order: 4
minutes: 8
level: beginner
app: /reseller/plans
next: [reseller-payments, reseller-customers, reseller-overview]
keywords: reseller plans, pricing, price, limits, features, package, monthly, yearly, hidden plan
---

## What this does

A **plan** is a package you sell: a price plus limits (numbers, messages, contacts…) and features (API, chatbot…).
Your customers see your plans on their **Billing** page and can buy them.

Example: Sharma Digital makes three plans: "Starter" at ₹499 a month with 1 number, "Business" at ₹999 with 2 numbers, and "Pro" at ₹1,999 with the chatbot and API.

## Before you start

- Access to the reseller panel: [Get to know the reseller panel](/docs/reseller-overview).
- Know your own limits. They are on the **Overview** page under **Your limits**.

## Steps

1. In the reseller panel menu, click **Plans**.
2. Click **New plan**.

   ![The Plans page with plan cards and the New plan button highlighted](/docs-img/reseller/plans.webp)

3. In **Name**, type the plan name, e.g. `Business`.
4. In **₹ / month**, type the monthly price, e.g. `999`.
5. Optional: in **₹ / year**, type a yearly price, e.g. `9999`.
6. Fill in the limits. An empty box means **Unlimited**:
   - **WhatsApp numbers**
   - **Messages per month**
   - **Contacts**
   - **Team members**
   - **Storage (MB)**
   - **Chatbot flows**
   - **Campaigns per month**
   - **API calls per month**

   ![The New plan window with name, prices, limits, features and switches](/docs-img/reseller/plan-dialog.webp)

7. Under **Features**, tick what this plan includes: **api**, **webhooks** (integrations and webhooks), **chatbot**, **flow builder**, **ai** and **group tools**.
8. Keep **Customers can buy it** on to show the plan on your customers' Billing page. Turn it off for a private plan you give only by hand.
9. Keep **Active** on.
10. Click **Save**.

## Check it worked

- A message says **Plan saved.**
- A card for the plan shows the price per month, numbers and messages per month, and `0 customers`.
- A **Hidden** badge means **Customers can buy it** is off. An **Off** badge means the plan is not active.

## Tips & common mistakes

- If the platform gave you a cap on numbers or messages, those two boxes can't be empty, and can't go above your cap. The window shows your caps at the top.
- To change a plan, click **Edit** on its card.
- You can't delete a plan while customers are on it (the bin button is grey). Move them to another plan first, or switch **Active** off.
- Until you add any plans, your customers see the platform's plans.
- Put a customer on a plan by hand from the **Customers** page: [Add and manage customers](/docs/reseller-customers).

## Next

- [Collect payments from your customers](/docs/reseller-payments)
- [Add and manage customers](/docs/reseller-customers)
