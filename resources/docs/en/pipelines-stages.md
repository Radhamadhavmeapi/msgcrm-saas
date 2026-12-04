---
title: Set up pipelines and stages
summary: Shape the steps of your sales, from new enquiry to won or lost.
section: pipeline
order: 1
minutes: 5
level: beginner
app: /pipeline/settings
next: [contacts-vs-deals, create-deal, kanban-board]
keywords: pipeline, deals pipeline, stages, contact stages, sales process, funnel, probability, weighted forecast, won, lost, default pipeline, rename stage, currency, lost reasons, won reasons, contact stage sync, lead prospect customer, inactive, auto stage
---

## What this does

A **pipeline** is the list of steps a sale goes through. Each step is a **stage**, like "New lead" or "Negotiation".
Example: Patel Sweets keeps one pipeline for Diwali gift orders and another for wedding orders.

:app has two boards. Don't mix them up:

- **Deals pipeline** (left menu **Pipeline**): each sale you're working on, with value in ₹ and its own stages. This guide sets these up.
- **Contact stages** (**Contacts** → **Contact stages**): where each person is in their journey (Lead → Prospect → Customer). You change those stages in **Contacts** → **Fields & tags** → **Lifecycle stages**.

The two boards stay in step on their own. See **Keep contact stages in step with deals** below, and [Contacts vs deals](/docs/contacts-vs-deals).

## Before you start

- You must be the workspace owner or an admin to change pipelines. See [Team and roles](/docs/team-roles).
- Nothing else. The first time you open **Pipeline**, :app creates a pipeline called **Sales** for you.

## Steps

### Change the stages

1. Click **Pipeline** in the left menu.
2. Click the **Pipeline settings** tab.

   ![The Pipeline page with the Pipeline settings tab highlighted](/docs-img/pipeline/settings-tab.webp)

3. Find the card with your pipeline's name. Each row in it is one stage.
4. Click a stage name and type a new name.
5. Choose the stage type: **Open**, **Won** or **Lost**. "Open" means the sale is still in progress.
6. For an open stage, type the **probability**. This is your guess (in %) that a deal in this stage will be won. The board uses it for the **Weighted value** forecast.
7. Click the small colour box to pick a colour for the stage.
8. To add a step, click **Add stage**. The new stage goes just before your Won and Lost stages.

   ![A pipeline card with its stages and the Add stage button highlighted](/docs-img/pipeline/settings-stages.webp)

9. Use the up and down arrows on a row to change the order.
10. Click **Save pipeline**.

### Add another pipeline

1. Scroll down below your pipeline cards.
2. Type a name in the box **New pipeline, e.g. Admissions**.
3. Click **Add pipeline**.

   ![The new pipeline name box filled with "Wedding orders" and the Add pipeline button highlighted](/docs-img/pipeline/settings-add-pipeline.webp)

4. The new pipeline gets the six standard stages: New lead (10%), Qualified (30%), Proposal sent (60%), Negotiation (80%), Won and Lost. Change them as shown above.
5. To show this pipeline first on the board, switch on **Default pipeline**.
6. Click **Save pipeline**.

### Set currency and won/lost reasons

1. On the same page, scroll to the **Deals** card.
2. Type your **Currency** as a 3-letter code, like `INR`.
3. Type your **Won reasons (one per line)** and **Lost reasons (one per line)**. People pick from these when they close a deal. When someone clicks **Lost** on a deal, this list is what they choose from.
4. Click **Save settings**.

### Keep contact stages in step with deals

A person's stage on **Contact stages** can follow their deals. You don't have to move them by hand.

1. On the same page, find the **Contact stage sync** card.

   ![The Contact stage sync card with its switches](/docs-img/pipeline/stage-sync-settings.webp)

2. Make sure **Keep contact stages in step with deals** is on. It is on at the start.
3. Each rule below it has its own switch. All are on at the start:

   | When this happens | The person's contact stage becomes |
   | --- | --- |
   | A new deal is made for someone with no stage, or a Lead | **Prospect** |
   | One of their deals is won | **Customer** |
   | All of a Prospect's deals are lost, and none are open | **Lead** |

4. In **Then mark them Inactive after (0 = never)**, type a number of days. After that many days back as a Lead, they move to **Inactive**. Leave 0 to never do this.
5. Switch off any rule you don't want.
6. Click **Save settings**.

## Check it worked

- Click the **Board** tab. The page is called **Deals pipeline**, and the columns show your stage names, in your order.
- With more than one pipeline, a drop-down appears next to the tabs. Use it to switch pipelines.

## Tips & common mistakes

- A pipeline needs 2 to 20 stages, and at least one **Open** stage.
- You can't remove a stage that still has deals. Its bin button stays grey. Move the deals out first.
- **Delete pipeline** only shows for a pipeline with no deals. You always keep at least one pipeline.
- Won stages always count as 100%, and Lost stages as 0%.
- **Weighted value** is the deal value × the stage probability. Honest probabilities give you a better forecast.
- One person can have many deals. Their journey stage (Lead, Prospect, Customer) stays on the **Contact stages** board.
- The sync rules never move a **Customer** back. You can still change anyone's stage by hand at any time.
- A stage set by the rules shows a small wand icon ("auto") next to it.
- Your stage automations still run as before. See [Automate actions when a deal changes stage](/docs/stage-automations).

> [!TIP]
> Keep it short. 4 to 6 open stages are enough for most small businesses.

## Next

- [Contacts vs deals: how they work together](/docs/contacts-vs-deals)
- [Create a deal](/docs/create-deal)
- [Use the Kanban board](/docs/kanban-board)
