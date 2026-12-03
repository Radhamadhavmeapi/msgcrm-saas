---
title: Use the Kanban board
summary: See every deal by stage, move deals with drag and drop, and open a customer on the side.
section: pipeline
order: 3
minutes: 5
level: beginner
app: /pipeline
next: [stage-automations, sales-reports, create-deal]
keywords: kanban, board, deals pipeline, drag and drop, move deal, columns, mark won, mark lost, weighted value, filter deals, deal list, side panel, drawer
---

## What this does

The board shows one column for each stage. Each card in a column is a deal. Move a card to show the sale has moved on.
Example: Patel Sweets drags "Wedding sweets order" from "Proposal sent" to "Negotiation" after the customer calls back.

## Before you start

- You have at least one deal. See [Create a deal](/docs/create-deal).

## Steps

### Read the board

1. Click **Pipeline** in the left menu. The **Deals pipeline** page opens on the **Board** tab.

   ![The Pipeline board with stage columns and deal cards](/docs-img/pipeline/board-overview.webp)

2. Look at the boxes at the top: **Open deals**, **Pipeline value**, **Weighted value** and **Won (30 days)**. Weighted value is the deal value × the stage probability.
3. Look at a column header. It shows the number of deals, the total value and, after "≈", the weighted value.
4. Look at a card. It shows the title, the customer, the value and the expected close date. The date turns red when it has passed.
5. A red alarm-clock badge on a card means that deal has overdue tasks.

### Open a deal's customer on the side

1. Click a deal card. A panel opens on the right with the customer's full contact view. The deal is highlighted on its **Deals** tab.

   ![The Deals pipeline board with a customer open in the side panel](/docs-img/pipeline/deal-drawer.webp)

2. Use the panel like the contact page: **Chat**, **New deal**, **Add task**, **Add note**, change the stage or owner, and the tabs.
3. Press the up and down arrow keys, or the **Previous** and **Next** arrows at the top of the panel, to see the next deal in the same column.
4. Click **Open full page** to leave the board and see the whole contact page.
5. To close the panel, press **Esc**, click **×**, click the board, or use your browser's Back button. The board stays where you left it.

### Move a deal

1. Press and hold a card.
2. Drag it to another column and let go.
3. If you drop it on a **Won** or **Lost** column, a box asks why. Click a reason.
4. Click **Mark won** or **Mark lost**. For a lost deal, a reason is required.

   ![The Mark as won box with a list of reasons](/docs-img/pipeline/close-deal-dialog.webp)

### Use the card menu

1. Click the **⋯** button on a card.

   ![A deal card's menu open, with Move to stage highlighted](/docs-img/pipeline/deal-card-menu.webp)

2. Choose an action:
   - **WhatsApp chat** opens the chat with this customer in a side panel.
   - **Call** phones the customer.
   - **Add task** creates a reminder for this deal.
   - **Move to stage** moves the deal without dragging.
   - **Mark won** or **Mark lost** closes the deal.
   - **Edit** changes the title, value, owner and more.

### Find deals

1. Type in the **Search deals or contacts** box.
2. Use the owner drop-down: **All owners**, **My deals**, **No owner** or one person.
3. Use the **All sources** and **All tags** drop-downs to narrow the board.

### On a phone

1. Dragging can be hard on a small screen. Tap **⋯** on the card instead.
2. Tap **Move to stage** and pick the stage.

   ![The deal menu on a phone, with Move to stage highlighted](/docs-img/pipeline/board-mobile-menu.webp)

## Check it worked

- The card is now in the new column, and the column totals change.
- Click the deal card. In the side panel, the **Timeline** shows "Moved from … to …".

## Tips & common mistakes

- Won and lost deals stay on the board for 30 days. To see older ones, use the **List** tab and set **Any status** to **Won** or **Lost**.
- The **List** tab also lets you sort, filter by value or close date, change many deals at once and export.
- Keyboard: press Tab to select a card, then press a number (1 to 9) to move it to that column. Press Enter to open its customer on the side.
- To open the deal page itself in a new browser tab, hold **Ctrl** (**Cmd** on a Mac) and click the deal title.
- A deal without a customer opens the deal page instead of the side panel.
- Moving a deal into a stage runs that stage's automations, if you set any. See [Automate actions when a deal changes stage](/docs/stage-automations).

> [!WARNING]
> If a stage sends WhatsApp messages automatically, moving many deals at once sends many messages. Sending lots of messages quickly can get your number banned.

## Next

- [Automate actions when a deal changes stage](/docs/stage-automations)
- [Read your sales reports](/docs/sales-reports)
