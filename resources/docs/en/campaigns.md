---
title: Send a campaign to many contacts
summary: Walk through the 6-step campaign wizard: audience, message, numbers, speed, schedule and review.
section: messaging
order: 7
minutes: 10
level: intermediate
app: /campaigns/create
next: [campaign-speed, campaign-reports, ab-tests]
keywords: campaign, bulk message, broadcast, mass message, send to all, segment, tags, wizard, schedule campaign, coupon
---

## What this does

A **campaign** sends a message to many contacts at a safe, slow speed. :app spaces the messages out, skips people who opted out and shows live progress.
Example: Patel Sweets sends its "Diwali hamper offer" to all 60 contacts from the "Sales line" number, between 10 am and 7 pm.

## Before you start

- [Connect at least one number](/docs/connect-qr).
- [Add or import your contacts](/docs/import-contacts). Only message people who gave you their number.
- [Create a template](/docs/templates), or be ready to write the message in the wizard.
- You need a role that can manage the workspace (owner or admin). See [Team roles](/docs/team-roles).

## Steps

1. In the left menu, click **Campaigns**.
2. Click **New campaign**.

   ![The Campaigns page with the New campaign button highlighted](/docs/img/messaging/campaigns-list.webp)

### Step 1: Audience

3. Type a **Campaign name**, for example "Diwali offer 2026". Customers don't see it.
4. Choose who gets the message:
   - **All contacts**: everyone who is subscribed.
   - **A segment**: a saved list. See [Segments](/docs/segments).
   - **Contacts with tags**: click one or more tags. Anyone with at least one of them is included.
   - **Paste numbers**: one per line or comma separated.
5. Read the box below: "60 people will receive this." Opted-out contacts are already left out.

   ![Step 1 Audience with the campaign name, audience choices and the number of people](/docs/img/messaging/campaign-step-audience.webp)

6. Click **Next**.

### Step 2: Message

7. Pick the campaign type:
   - **One message**: everyone gets one message. You can [A/B test](/docs/ab-tests) two templates.
   - **Drip sequence**: follow-up messages after a delay. See [Drip sequences](/docs/drip-sequences).
8. Choose **Use a template** and pick one, or **Write a message** and type it.
9. Optional: fill **Coupon code** and **Offer end date**. They fill `{{coupon_code}}` and `{{offer_end_date}}` in this campaign's messages.
10. Check the **Preview** on the right.

    ![Step 2 Message with a template chosen and the WhatsApp preview](/docs/img/messaging/campaign-step-message.webp)

11. Click **Next**.

### Step 3: Numbers

12. Tick the numbers to send from. Messages rotate across all ticked numbers.
13. If one number disconnects, the others carry on.

    ![Step 3 Numbers with the Sales line number ticked](/docs/img/messaging/campaign-step-numbers.webp)

14. Click **Next**.

### Step 4: Speed

15. Set the gap between messages, hourly and daily limits and pauses. The defaults are safe for most numbers: an 8–20 second gap and a 5-minute pause after every 50 messages.
16. Read the estimate: "About … messages an hour". Read [Safe campaign speed](/docs/campaign-speed) before you change anything.
17. Click **Next**.

### Step 5: Schedule

18. Choose **Start now**, or **Schedule** and pick the date and time in **Start at**.
19. Check the **Time zone**. It starts with your workspace time zone.
20. Turn on **Only send during these hours** to send only in daytime, for example 09:00 to 20:00. Messages wait outside these hours.
21. Click **Next**.

### Step 6: Review

22. Check every line: **Name**, **Audience**, **Message**, **Numbers**, **Speed**, **When** and **Send window**.

    ![Step 6 Review with the campaign summary and the Launch campaign button](/docs/img/messaging/campaign-step-review.webp)

23. To change something, click **Back**, or click an earlier step at the top.
24. When all is right, click **Launch campaign** (or **Schedule campaign** if you picked a time).

## Check it worked

- The campaign's report page opens. The status says **Sending** or **Scheduled**.
- The progress bar fills as messages go out. See [Read a campaign report](/docs/campaign-reports).
- The campaign is listed on the **Campaigns** page under **Active**.

## Tips & common mistakes

- **Next** stays grey until the step is complete. For example, Step 1 needs a name and at least 1 person.
- Your plan may limit campaigns per month. The wizard shows "… of … campaigns used this month".
- The campaign pauses by itself if your plan's monthly message limit is reached, or no number is connected. It shows the reason next to the status.
- To send the same campaign again, open it, click **More actions** (⋯) and **Duplicate**. The wizard opens with everything filled in.
- People who reply STOP are opted out automatically and get no more messages.

> [!WARNING]
> Campaigns are where most numbers get banned.
> - Only send to people who know your business and agreed to hear from you.
> - Keep the safe speed. Don't lower the gaps to finish faster.
> - Use spintax and the customer's name so messages are not all identical.
> - Add `{{opt_out_text}}` so people can stop messages without blocking you.
>
> Read [Safe campaign speed](/docs/campaign-speed) and [Stay safe from WhatsApp bans](/docs/ban-safety).

## Next

- [Set a safe campaign speed](/docs/campaign-speed)
- [Read a campaign report](/docs/campaign-reports)
- [A/B test two messages](/docs/ab-tests)
