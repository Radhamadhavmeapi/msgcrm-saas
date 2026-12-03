---
title: Build segments for campaigns
summary: Save groups of contacts, as a fixed list or as a smart filter that updates itself.
section: contacts
order: 5
minutes: 6
level: intermediate
app: /contacts/segments
next: [campaigns, tags, lead-score]
keywords: segment, list, audience, dynamic segment, static list, saved filter, target group, save as segment
---

## What this does

A **segment** is a saved group of contacts. You use it to pick who gets a campaign. There are two kinds:

- **List**: a fixed group. You add people by hand. It changes only when you change it.
- **Dynamic**: a saved filter. New contacts that match join by themselves.

Example: Patel Sweets saves "Mumbai VIPs" as a dynamic segment (tag VIP). Every new VIP is in it the next time they send an offer.

## Before you start

- To create or delete segments, you must be the **owner** or an **admin**. See [Team members and roles](/docs/team-roles).
- Have some [tags](/docs/tags) or stages on your contacts. They make good filters.

## Steps

### Create a dynamic segment

1. Open **Contacts** in the left menu.
2. Click **Segments** in the row of links under the page title.
3. Click **New dynamic segment**. The contact list opens with the **Filters** panel.
4. Set your filters. For example, under **Tag** pick "VIP" and under **Replied** pick **Has replied**.
5. Optional: click a quick filter above the list too, like **🔥 Hot leads** or **No reply in 30 days**.
6. Check the list. It now shows only the matching contacts.
7. Click **Save as segment** in the Filters panel.

   ![The Filters panel with filters set and the Save as segment button highlighted](/docs-img/contacts/segments-save.webp)

8. Type a **Name**, like "Mumbai VIPs".
9. Click **Save segment**.

### Create a fixed list

10. On the **Segments** page, click **New list**.
11. Type a **Name**, like "Diwali hamper list".
12. Click **Create list**.

### Add contacts to a list

13. Go to **All contacts** and tick the contacts you want.
14. Click **More** in the bar that appears.
15. Click **Add to "your list name"**.

    ![Contacts selected and the More menu open with Add to Diwali hamper list](/docs-img/contacts/segments-add-to-list.webp)

You can also add one contact from its page: click **Actions** (the three dots) → **Add to "your list name"**.

## Check it worked

- The **Segments** page shows a card for each segment. It shows **Dynamic** or **List** and how many contacts are in it right now.

  ![The Segments page with a dynamic segment card and a list card](/docs-img/contacts/segments-list.webp)

- Click a card to see its contacts.
- When you create a campaign, you can pick the segment as the audience. See [Campaigns](/docs/campaigns).

## Tips & common mistakes

- **Save as segment** only shows when at least one filter is on, and only inside the **Filters** panel. Click **Filters** to open it.
- A dynamic segment's count changes over time. That is normal: it re-checks the filters every time.
- Deleting a segment never deletes contacts.
- You can't change a dynamic segment's filters later. Create a new one with the right filters and delete the old one.
- Opted-out contacts can be in a segment, but campaigns never send to them. See [Opt-out and consent](/docs/opt-out).

> [!WARNING]
> Smaller, well-chosen segments are safer than "everyone". People who expect your message reply more and report less. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Send a campaign to a segment](/docs/campaigns)
- [Group contacts with tags](/docs/tags)
- [Find hot leads with lead score](/docs/lead-score)
