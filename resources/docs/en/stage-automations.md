---
title: Automate actions when a deal changes stage
summary: Send a message, assign an owner or create a task by itself when a deal enters a stage.
section: pipeline
order: 6
minutes: 8
level: intermediate
app: /pipeline/settings
next: [kanban-board, templates, rule-builder]
keywords: stage automation, deal automation, follow up, sequence, auto message, assign owner, round robin, create task, add tag, webhook, when deal moves
---

## What this does

Each stage can do up to 10 jobs by itself. They run the moment a deal is moved into that stage.
Example: when a Patel Sweets deal moves to "Proposal sent", :app sends the price-list template and creates a "Call back" task for 2 days later.

These are the actions you can choose:

- **Send WhatsApp template**: sends one of your saved templates to the deal's contact.
- **Send WhatsApp message**: sends a message you type here. You can use **variables** (blanks that fill themselves), like `{{first_name|there}}`, `{{deal_title}}`, `{{deal_value}}` or `{{payment_link}}`.
- **Assign owner**: gives the deal to one team member, or to **Round robin (available agents)**, which takes turns.
- **Create task**: makes a task for the deal owner, due a number of days later.
- **Add tag**: adds a tag to the deal and to the contact.
- **Start sequence**: sends several templates, one after another, with a wait in hours between them.
- **Webhook out**: sends the deal details to another app's web address. This is for developers.

## Before you start

- You must be the workspace owner or an admin.
- For message actions: a connected number ([Connect your number with a QR code](/docs/connect-qr)) and, for templates, a saved template ([Create a message template](/docs/templates)).
- Your stages are set up. See [Set up pipelines and stages](/docs/pipelines-stages).

## Steps

1. Click **Pipeline** in the left menu.
2. Click the **Pipeline settings** tab.
3. Find the stage you want, inside your pipeline card.
4. Under that stage, click the drop-down **+ When a deal enters: add action**.

   ![The add action drop-down open under a stage, listing the actions](/docs/img/pipeline/stage-automation-add.webp)

5. Click an action, for example **Create task**.
6. Fill in its details. For a task: type the **Task title** and the number of days.

   ![A Create task action under a stage, with the task title filled in](/docs/img/pipeline/stage-automation-task.webp)

7. Add more actions the same way, if you want.
8. Click **Save pipeline**.

### Set up a sequence

1. In the drop-down, click **Start sequence**.
2. Click **Add step**.
3. Type the hours to wait, then pick the template to send.
4. Repeat for each message. Each wait counts from the step before.
5. Click **Save pipeline**.

## Check it worked

1. Make a test deal with your own number as the contact.
2. Move it into the stage on the board.
3. Open the deal. The **Timeline** shows a line like "Automation (create_task): created" or "Automation (send_template): sent …".

## Tips & common mistakes

- Actions run only when a deal **moves into** the stage: by drag and drop, the card menu, the stage bar on the deal page, **Edit deal** or a bulk move in the **List** tab. They do not run when a new deal is created in that stage.
- Messages go from your first connected number.
- If a message can't go out (for example, the contact opted out), the timeline shows "not sent" with the reason. The other actions still run.
- A sequence stops by itself when the deal leaves the stage, or is won or lost.
- A sequence can have up to 10 steps. Each wait can be up to 2,160 hours (90 days).
- To remove an action, click its bin button, then click **Save pipeline**.

> [!WARNING]
> Moving many deals at once sends many messages at once. Sending a lot quickly can get your number banned. Move deals in small batches and message only people who know you.

## Next

- [Use the Kanban board](/docs/kanban-board)
- [Create a message template](/docs/templates)
- [Build an automation rule](/docs/rule-builder)
