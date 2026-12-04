---
title: Use the Kanban board
summary: See every deal by stage, move deals with drag and drop, and open a deal on the side with its chat.
section: pipeline
order: 3
minutes: 6
level: beginner
app: /pipeline
next: [contacts-vs-deals, stage-automations, sales-reports]
keywords: kanban, board, deals pipeline, drag and drop, move deal, columns, mark won, mark lost, weighted value, forecast, filter deals, search deals, deal drawer, side panel, drawer, unread chat, overdue task, no activity, stale deals, show won lost, quick actions, column total, mobile board
---

## What this does

The board shows one column for each stage. Each card in a column is a deal. Move a card to show the sale has moved on.
Click a card and the deal opens on the right, with the customer's WhatsApp chat first. The board stays where it was.

Example: Patel Sweets drags "Wedding sweets order" from "Proposal sent" to "Negotiation" after the customer replies on WhatsApp.

## Before you start

- You have at least one deal. See [Create a deal](/docs/create-deal).

## Steps

### Read the board

1. Click **Pipeline** in the left menu. The **Deals pipeline** page opens on the **Board** tab.

   ![The Pipeline board with stage columns and deal cards](/docs-img/pipeline/board-overview.webp)

2. Look at the boxes at the top: **Open deals**, **Pipeline value**, **Weighted value** and **Won (30 days)**. Weighted value is the deal value × the stage probability. It is your forecast.
3. Look at a column header. It shows the number of deals, the total value in ₹ and, after "≈", the weighted value.
4. Look at a card. It shows:
   - The deal title and value.
   - The person's photo, name and number.
   - A small dot if their chat has unread messages. Point at the dot to see the last message.
   - The next task's due date. It turns red when the task is overdue.
   - The expected close date. It turns red when it has passed.
   - The days since the last activity, like "4d".
5. A card with a soft amber edge has had no activity for 3 days or more. Give it a nudge.

### Open a deal on the side

1. Click a deal card. The deal opens in a panel on the right.

   ![The Deals pipeline board with a deal open in the side panel](/docs-img/pipeline/deal-drawer.webp)

2. The top of the panel shows the title, the value, the pipeline and stage, the owner and the expected close date. Use the **Won** and **Lost** buttons to close the deal. **Lost** asks for a reason.
3. The **Chat** tab opens first. It shows the WhatsApp chat with this person. Type a reply, type **/** for quick replies, or send a template or a file. It sends from the same chat and number as Live Chat.
4. Click **Details** for the contact card, line items, quotation and payments.
5. Use **Notes**, **Tasks**, **Files**, **Timeline** and **Audit** like on the contact page. They are shared with the contact. See [Contacts vs deals](/docs/contacts-vs-deals).
6. Press the **↑** and **↓** arrow keys, or the **Previous** and **Next** arrows at the top of the panel, to see the next deal in the same column.
7. Click **Open full page** to see the whole deal page.
8. To close the panel, press **Esc**, click **×**, or use your browser's Back button. The board stays where you left it.

### Move a deal

1. Press and hold a card.
2. Drag it to another column and let go.
3. If you drop it on a **Won** or **Lost** column, a box asks why. Click a reason.
4. Click **Mark won** or **Mark lost**. For a lost deal, a reason is required.

   ![The Mark as won box with a list of reasons](/docs-img/pipeline/close-deal-dialog.webp)

### Use quick actions

1. Point at a card. Small buttons appear on it:
   - **Open chat** opens the deal on the side, on its **Chat** tab.
   - **Add task** adds a reminder for this deal.
   - **Move to** (next stage name) moves the card one column on.
2. For more, click the **⋯** button on a card.

   ![A deal card's menu open, with Move to stage highlighted](/docs-img/pipeline/deal-card-menu.webp)

3. Choose an action:
   - **WhatsApp chat** opens the chat with this customer in a side panel.
   - **Call** phones the customer.
   - **Add task** creates a reminder for this deal.
   - **Move to stage** moves the deal without dragging.
   - **Mark won** or **Mark lost** closes the deal.
   - **Edit** changes the title, value, owner and more.

### Find deals

1. Type in the search box. It finds a name, phone number, business name or deal title.
2. Use the filters above the board:
   - **Owner**: **All owners**, **Mine**, **No owner** or one person.
   - **Tag** and **Source**. Source also lists where marketing leads came from, like an ad name, organic or partner.
   - **Created**: pick a date range.
   - Quick buttons: **Unread chat**, **Overdue task** and **No activity in 7 days**.

   ![The filter bar above the deals board](/docs-img/pipeline/board-filters.webp)

3. Your filters are saved for you. They stay the next time you open the board. Click **Clear filters** to reset them.
4. Won and lost deals are hidden. Click **Show won / lost** to see the ones closed in the last 30 days.

### On a phone

1. Swipe left and right to move between columns.
2. Tap a card. The deal opens as a full-screen sheet. Tap **×** or use Back to return to the board.
3. Dragging can be hard on a small screen. Tap **⋯** on the card instead, then **Move to stage**, and pick the stage.

   ![The deal menu on a phone, with Move to stage highlighted](/docs-img/pipeline/board-mobile-menu.webp)

## Check it worked

- The card is now in the new column, and the column totals change.
- Click the deal card. In the side panel, the **Timeline** shows "Moved from … to …".

## Tips & common mistakes

- To see deals closed more than 30 days ago, use the **List** tab and set **Any status** to **Won** or **Lost**.
- The **List** tab also lets you sort, filter by value or close date, change many deals at once and export.
- Keyboard: press Tab to select a card, then press a number (1 to 9) to move it to that column. Press Enter to open it on the side.
- To open the deal page in a new browser tab, hold **Ctrl** (**Cmd** on a Mac) and click the card.
- Win rate and the reasons deals were lost are on **Pipeline** → **Reports**. See [Read your sales reports](/docs/sales-reports).
- Moving a deal into a stage runs that stage's automations, if you set any. See [Automate actions when a deal changes stage](/docs/stage-automations).
- A new or won deal can also move the person on the **Contact stages** board. See [Set up pipelines and stages](/docs/pipelines-stages).

> [!WARNING]
> If a stage sends WhatsApp messages automatically, moving many deals at once sends many messages. Sending lots of messages quickly can get your number banned.

## Next

- [Contacts vs deals: how they work together](/docs/contacts-vs-deals)
- [Automate actions when a deal changes stage](/docs/stage-automations)
- [Read your sales reports](/docs/sales-reports)
