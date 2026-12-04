---
title: Contacts vs deals: how they work together
summary: A contact is a person. A deal is one sale for that person. See how they link, what they share and which board to use.
section: pipeline
order: 8
minutes: 5
level: beginner
app: /pipeline
next: [create-deal, kanban-board, pipelines-stages]
keywords: contact vs deal, contacts and deals, difference, person, sale, opportunity, lifecycle stage, lead, prospect, customer, inactive, contact stages, deals pipeline, stage sync, deal badges, deals tab, shared notes, which board
---

## What this does

A **contact** is a person. Each person is one row in your contacts, with one journey stage: **Lead** → **Prospect** → **Customer**, or **Inactive**.
A **deal** is one sale or opportunity for that person, in a pipeline. One person can have several deals.

Example: Asha Shah is one contact. She has two deals: "Diwali hampers for staff" (₹48,000) and "Wedding sweets order" (₹62,000). She is a **Prospect** until one of them is won. Then she becomes a **Customer**.

## Before you start

- Your pipeline is set up. See [Set up pipelines and stages](/docs/pipelines-stages).
- You have a few contacts. See [Add a contact](/docs/add-contact).

## Steps

### Know which is which

| | Contact | Deal |
| --- | --- | --- |
| What it is | A person | One sale for that person |
| How many | One per person | As many as you need |
| Stage | Lead, Prospect, Customer, Inactive | Your pipeline stages, like "Proposal sent" |
| Board | **Contacts** → **Contact stages** | **Pipeline** |
| Has a value in ₹ | No | Yes |

### Go from a contact to their deals

1. Open a contact. For example, click their card on **Contacts** → **Contact stages**.
2. Look at the top. Each open deal shows as a badge with its stage and value.

   ![The deal badges at the top of a contact](/docs-img/contacts/deal-badges.webp)

3. Click a badge. The deal opens on the side. You stay on the same board.
4. Or click the **Deals** tab to see all their deals, open and closed. Click one to open it.
5. Cards on the **Contact stages** board also show their newest open deal as a badge. Click it to open the deal.

### Go from a deal to its contact

1. Click a deal card on the **Pipeline** board. The deal opens on the side.
2. Click the **Details** tab. The contact card is at the top.
3. Click **Open contact**. The contact opens in the same panel. Use your browser's Back button to return to the deal.

   ![A deal open on the side of the Pipeline board](/docs-img/pipeline/deal-drawer.webp)

### Let deals move the contact stage

1. Click **Pipeline** → **Pipeline settings** and find **Contact stage sync**. All rules are on at the start.
2. This is what the rules do:

   | When this happens | The contact's stage becomes |
   | --- | --- |
   | A new deal is made for someone with no stage, or a Lead | **Prospect** |
   | One of their deals is won | **Customer** |
   | All of a Prospect's deals are lost, and none are open | **Lead** |
   | After going back to Lead, the days you set pass (0 = never) | **Inactive** |

3. A stage set by these rules shows a small wand icon. You can still change it by hand.

   ![The Contact stage sync card in Pipeline settings](/docs-img/pipeline/stage-sync-settings.webp)

### Know what is shared

1. These are shared between a person and all their deals:
   - **Notes**: a note added on a deal also shows on the contact's **Timeline**, tagged with the deal name.
   - **Tasks**, **Files**, **Timeline** and **Audit**.
   - The WhatsApp **Chat**. A deal's **Chat** tab is the same chat as in Live Chat.
2. These belong to the deal only:
   - The value in ₹.
   - Line items and the quotation.
   - Payments.
   - The pipeline and pipeline stage, owner and expected close date.

### Pick the right board

1. Use **Contact stages** to see people: who is new, who to follow up, who has bought. Good for nurturing leads.
2. Use **Pipeline** to see money: what is in each sales step, how much it is worth, and what will close soon.
3. Start a deal from a person with **＋ Add to pipeline**. See [Create a deal](/docs/create-deal).

## Check it worked

- Add a deal for a Lead. Their card moves to **Prospect** on **Contact stages**, with the wand icon.
- Add a note on the deal. Open the contact. The note is on their **Timeline**, with the deal name.

## Tips & common mistakes

- Don't make a new contact for each sale. Use one contact and add a deal for each sale.
- The rules never move a **Customer** back. A customer who buys again just gets a new deal.
- Your deal stage automations still run as before. See [Automate actions when a deal changes stage](/docs/stage-automations).
- Moving a card on **Contact stages** does not move any deal. Moving a deal does not change the contact's stage, except through the rules above.

> [!TIP]
> Not sure where to start? Work leads on **Contact stages**. When someone shows real interest, click **＋ Add to pipeline** and follow the sale on **Pipeline**.

## Next

- [Create a deal](/docs/create-deal)
- [Use the Kanban board](/docs/kanban-board)
- [Set up pipelines and stages](/docs/pipelines-stages)
