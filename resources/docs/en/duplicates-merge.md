---
title: Find and merge duplicate contacts
summary: Clean up people who were saved twice, so each customer has one history.
section: contacts
order: 10
minutes: 4
level: intermediate
app: /contacts/duplicates
next: [contact-profile, import-contacts, tags]
keywords: duplicates, duplicate contacts, merge, combine, clean up, same name, same email, double entry
---

## What this does

The **Duplicates** page lists contacts that share the same email address or the same name. You pick the one to keep, and :app moves everything from the others into it.

Example: "Priya Mehta" was saved once from a chat and once from an import with her second number. Patel Sweets merges them into one contact.

## Before you start

- You must be the workspace **owner** or an **admin**. See [Team members and roles](/docs/team-roles).
- Good to know: two contacts can never have the same phone number in :app. So duplicates are always the same person with **different numbers**.

## Steps

1. Open **Contacts** in the left menu.
2. Click **Duplicates** in the row of links under the page title.
3. Look at each group. The label shows why they match: **Same email** or **Same name**.
4. Check they really are the same person. Two different customers can share a common name.
5. Click the contact you want to keep. Pick the one with the WhatsApp number the customer uses now.

   ![The Duplicates page with a Same name group, one contact selected and the Merge button](/docs-img/contacts/duplicates.webp)

6. Click **Merge**.
7. Click **OK** to confirm. This can't be undone.

## Check it worked

- You see "… contacts merged." and the kept contact's page opens.
- Its **Notes** tab has a new note: "Merged from … (+number)." It records the other number.
- The group is gone from the **Duplicates** page.

## Tips & common mistakes

What moves to the kept contact:

- Empty details are filled in from the others: name, email, company, stage, owner and opt-in.
- Custom field values that the kept contact doesn't have yet.
- Tags, list memberships, notes, tasks and chat messages.
- An opt-out. If any of them opted out, the kept contact stays opted out. See [Opt-out and consent](/docs/opt-out).

What doesn't move:

- The other phone numbers. Only the kept contact's number stays. The others are written in the note.
- Deals, tasks, notes, messages and chats. They all move to the contact you keep, so nothing is lost.

More tips:

- Each group shows up to 10 contacts. Merge, then come back for the rest.
- The page shows "No duplicates found" when everything is tidy.
- Duplicates often come from importing a person again with another number. Clean your file before you import. See [Import contacts](/docs/import-contacts).

## Next

- [The contact page](/docs/contact-profile)
- [Import contacts](/docs/import-contacts)
- [Group contacts with tags](/docs/tags)
