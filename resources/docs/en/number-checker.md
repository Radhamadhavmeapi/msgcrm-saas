---
title: Check numbers on WhatsApp
summary: Find out which of your contacts actually use WhatsApp, before you send them a campaign.
section: contacts
order: 8
minutes: 4
level: beginner
app: /contacts
next: [campaigns, segments, ban-safety]
keywords: whatsapp checker, number checker, check numbers, verify numbers, valid numbers, not on whatsapp, clean list
---

## What this does

The **WhatsApp checker** asks WhatsApp, through your connected number, whether each contact's number has a WhatsApp account. No message is sent.

Example: Patel Sweets imports 800 numbers from an old billing book. The checker finds 90 that are not on WhatsApp, so they leave them out of the Diwali campaign.

## Before you start

- Connect a WhatsApp number and keep it online. See [Connect with a QR code](/docs/connect-qr).
- Have some contacts. See [Import contacts](/docs/import-contacts).

## Steps

### Check many contacts

1. Open **Contacts** in the left menu.
2. Tick the box next to each contact to check. Tick the box in the header to pick the whole page.
3. Optional: to check every contact in the list, not only this page, click **Select all …**.
4. Click **More** in the bar that appears.
5. Click **Check WhatsApp**.

   ![Contacts selected and the More menu open with Check WhatsApp highlighted](/docs-img/contacts/checker-bulk.webp)

6. You see "Checking … contacts on WhatsApp. Results appear in a few minutes."

### Check one contact

7. Open the contact's page.
8. Click **Actions** (the three dots) → **Check WhatsApp**.

### See the results

9. Wait a few minutes, then reload the page.
10. Click **Filters**.
11. Under **WhatsApp**, pick **Not on WhatsApp**. The list now shows only numbers without WhatsApp.

    ![The Filters panel with WhatsApp set to Not on WhatsApp](/docs-img/contacts/checker-filter.webp)

## Check it worked

- Numbers without WhatsApp get a grey **Not on WhatsApp** badge in the **Status** column.
- On a contact's page, the top card shows **On WhatsApp** or **Not on WhatsApp**.
- The **WhatsApp** filter also has **On WhatsApp** and **Not checked**.

## Tips & common mistakes

- **"Connect a WhatsApp number first to check contacts."** You need at least one connected number.
- :app checks 25 numbers at a time with a short pause in between. About 500 numbers take a few minutes.
- Only one check runs at a time in your workspace. Wait for the first one to finish before you start another, or the second one is ignored.
- If your number disconnects during a check, the check stops. Reconnect and run it again for the contacts still **Not checked**.
- When a contact messages you, they are marked as on WhatsApp automatically.
- To leave non-WhatsApp numbers out of campaigns, save a dynamic segment with **WhatsApp** set to **On WhatsApp**. See [Segments](/docs/segments).
- To delete them, filter **Not on WhatsApp**, select all, and click **More** → **Delete** (owner and admins only).

> [!WARNING]
> Check in sensible amounts, like a few hundred at a time. Checking huge lists again and again can look unusual to WhatsApp. Never use the checker to test random or bought numbers. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Send a campaign](/docs/campaigns)
- [Build segments](/docs/segments)
- [Avoid a WhatsApp ban](/docs/ban-safety)
