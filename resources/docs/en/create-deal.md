---
title: Create a deal
summary: Add a sale or enquiry to your pipeline in under a minute, for one person or many at once.
section: pipeline
order: 2
minutes: 4
level: beginner
app: /pipeline
next: [kanban-board, contacts-vs-deals, quotations]
keywords: new deal, add deal, add to pipeline, opportunity, sale, enquiry, order, lead, deal value, expected close, owner, duplicate deal, already in pipeline, create anyway, bulk add, add many to pipeline, create deal from chat, plan price
---

## What this does

A **deal** is one sale or opportunity. It has a title, a value and a stage. One contact can have several deals.
Example: Patel Sweets creates the deal "50 Diwali hampers for Acme" worth ₹75,000 for a corporate customer.

There are two ways to make one:

- **＋ Add to pipeline** on a person. Fast, with smart defaults. Best when you start from a contact or a chat.
- **New deal** on the **Pipeline** page. A full form, with tags and source.

## Before you start

- Add the customer as a contact first, if you can. See [Add a contact](/docs/add-contact).
- Your pipeline stages are ready. See [Set up pipelines and stages](/docs/pipelines-stages).

## Steps

### Add one person to a pipeline

1. Open the contact. For example, click their card on **Contacts** → **Contact stages**.
2. Click **＋ Add to pipeline** at the top of the contact.
3. A small form opens. It is already filled in:
   - **Pipeline**: the last one you used.
   - **Stage**: the first stage of that pipeline.
   - **Title**: their business or name, then the pipeline, like "Acme Foods – Sales".
   - **Value**: their plan price when it is known, like ₹7,188 for a yearly Starter plan. Otherwise it is empty.
   - **Owner**: you.
   - **Expected close**: empty. Pick a date if you like.

   ![The Add to pipeline form with pipeline, stage, title, value and owner filled in](/docs-img/pipeline/add-to-pipeline.webp)

4. Change anything you need.
5. Click **Create deal**. The deal appears on the board, and a badge for it shows at the top of the contact.

### If they are already in that pipeline

1. If the person already has an open deal in the pipeline you picked, the form says **Already in (pipeline) at (stage). Open it?**

   ![The form saying the person is already in the Sales pipeline, with Open deal and Create anyway](/docs-img/pipeline/duplicate-guard.webp)

2. Click **Open deal** to go to that deal instead. This is usually what you want.
3. If it really is a second sale, click **Create anyway**.

### Add many people at once

1. Go to **Contacts** → **Contact stages**. Tick the cards you want, or click **Select all**.
   You can also tick rows in the **Contacts** list.
2. Click **Add to pipeline…**.
3. Pick the pipeline, stage, value and owner. Each person gets their own deal.

   ![The Add to pipeline box for many people, with the number who will be skipped](/docs-img/pipeline/bulk-add-to-pipeline.webp)

4. If some people already have an open deal in that pipeline, the form tells you how many. They are skipped. Click **Create anyway** only if you want a second deal for them too.
5. Click **Create 12 deals** (the button shows your number). A message tells you how many were made and how many were skipped.

### Use the full New deal form

1. Click **Pipeline** in the left menu.
2. Click **New deal** at the top right.

   ![The Pipeline board with the New deal button highlighted](/docs-img/pipeline/new-deal-button.webp)

3. In **Title**, type a short name, like "50 Diwali hampers for Acme".
4. Under **Contact**, type the customer's name or number.
5. Click the right contact in the list. If the title is empty, it fills in as "Deal with" + their name.
6. In **Value**, type the amount. Leave it empty if you don't know yet.
7. In **Expected close**, pick the date you expect the sale to close.
8. Check the **Stage**. Change it if needed.
9. In **Owner**, choose the team member who handles this deal. **Me** is the default.
10. In **Source**, choose where the customer came from. **From the contact** uses the contact's own source.
11. Click any tags you want to add.
12. Click **Create deal**.

    ![The New deal form filled in, with the Create deal button at the bottom](/docs-img/pipeline/new-deal-dialog.webp)

## Check it worked

- The deal card appears in its stage column on the board.
- The column's total value goes up.
- The contact shows a badge for the new deal at the top.

## Tips & common mistakes

- In Live Chat, click **Create deal** in the customer panel on the right. It opens the same **Add to pipeline** form.
- To start a deal in a certain stage on the board, click **Add deal** at the bottom of that column.
- A new deal can move the person from Lead to **Prospect** on the **Contact stages** board. See [Contacts vs deals](/docs/contacts-vs-deals).
- A deal without a contact is allowed. But you can't chat or send a quotation from it. Open the deal and click **Link a contact** later.
- Add products as **line items** to get the exact value with GST. See [Send a quotation PDF on WhatsApp](/docs/quotations).

> [!NOTE]
> Stage automations run when a deal is **moved into** a stage. They do not run when you create a new deal in that stage.

## Next

- [Use the Kanban board](/docs/kanban-board)
- [Contacts vs deals: how they work together](/docs/contacts-vs-deals)
- [Send a quotation PDF on WhatsApp](/docs/quotations)
