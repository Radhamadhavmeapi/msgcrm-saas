---
title: Send follow-up messages with a drip sequence
summary: Send a first message, then up to 5 follow-ups hours or days later, stopping when people reply.
section: messaging
order: 10
minutes: 6
level: intermediate
app: /campaigns/create
next: [campaigns, campaign-reports, schedules-birthdays]
keywords: drip, sequence, follow up, follow-up, reminder series, auto follow up, nurture, stop on reply, delay
---

## What this does

A **drip sequence** is a campaign with follow-ups. Everyone gets the first message, then each follow-up after the wait you set.
Example: Patel Sweets sends a wedding-order offer, then "Any questions?" 2 days later, then a last reminder 5 days later. Anyone who replies gets no more follow-ups.

## Before you start

- Know how to [start a campaign](/docs/campaigns).
- Optional: [create templates](/docs/templates) for each follow-up, or write them in the wizard.

## Steps

1. Click **Campaigns**, then **New campaign**, and finish **Step 1: Audience**.
2. On **Step 2: Message**, choose **Drip sequence**.
3. Pick or write the first message (**Use a template** or **Write a message**). This is step 1.
4. Click **Add follow-up**. A box called **Step 2** appears.
5. Set the wait: type a number and choose **hours later** or **days later**. The wait counts from the previous message.
6. In the next box, pick **Write a message** and type the follow-up, or pick **Template: …**.
7. Click **Add follow-up** again for more steps (up to 5 follow-ups).

   ![A drip sequence with two follow-ups, their waits and the stop on reply checkbox](/docs-img/messaging/drip-steps.webp)

8. Keep **Stop the sequence for anyone who replies** ticked.
9. Finish the **Numbers**, **Speed** and **Schedule** steps and launch the campaign.

## Check it worked

- The **Review** step shows, for example, "Diwali hamper offer + 2 follow-ups".
- On the campaign report, the **Setup** box lists each step with its wait, like "+2 days".
- In the **Recipients** table, people between steps show **Waiting** and when their next step is due.
- People who replied show **Replied** and get no more steps.

## Tips & common mistakes

- Waits can be from 1 hour up to 30 days.
- The campaign stays **Sending** until the last follow-up is due and sent. That can take days.
- Follow-ups also obey the campaign's speed, daily limits and send window. A follow-up may go out a little later than planned.
- Delete a follow-up with the bin button next to it.
- If a contact opts out (for example by replying STOP), all their remaining steps are skipped.
- A/B tests are not available for drip sequences.

> [!WARNING]
> Each follow-up is another message to the same person. Three or four unanswered messages feel like spam, and people block.
> Keep it to 2–3 follow-ups, leave at least a day between them, and always keep **Stop the sequence for anyone who replies** on.

## Next

- [Send a campaign](/docs/campaigns)
- [Read a campaign report](/docs/campaign-reports)
- [Schedule repeating and birthday messages](/docs/schedules-birthdays)
