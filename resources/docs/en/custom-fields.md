---
title: Add custom fields
summary: Save your own details on every contact, like City, Birthday or Customer type.
section: contacts
order: 4
minutes: 5
level: beginner
app: /contacts/settings/fields
next: [variables-spintax, import-contacts, segments]
keywords: custom field, extra field, city, birthday, dropdown, checkbox, date field, number field, bulk edit field
---

## What this does

A **custom field** is an extra box on every contact for information :app doesn't have by default. You choose the name and the type.

Example: Patel Sweets adds a **City** dropdown and a **Birthday** date, then sends "Hi {{first_name}}, free delivery in {{custom.city}} this week!"

## Before you start

- To add, edit or delete fields, you must be the **owner** or an **admin**. See [Team members and roles](/docs/team-roles).

## Steps

### Create a field

1. Open **Contacts** in the left menu.
2. Click **Fields & tags** in the row of links under the page title.
3. Stay on the **Custom fields** tab.
4. In **Add field**, type a **Label**, for example "City".
5. Pick a **Type**:
   - **Text**: any words, like an address.
   - **Number**: only numbers, like "Orders".
   - **Date**: a calendar date, like "Birthday".
   - **Dropdown**: a fixed list of choices, like Mumbai / Pune / Surat.
   - **Checkbox**: yes or no, like "Wants catalogue".
6. For a **Dropdown**, type the choices in **Options (one per line)**.
7. Click **Add field**.

   ![The Custom fields tab with the field list and the Add field form](/docs-img/contacts/fields-add.webp)

### Fill in a field for one contact

8. Open the contact and click **Actions** (the three dots) → **Edit**.
9. Scroll down to your fields and fill them in.
10. Click **Save**.

### Fill in a field for many contacts at once

11. In **All contacts**, tick the contacts you want.
12. Click **More** → **Edit a field…**.
13. Pick the field and type or choose the value.
14. Click **Apply to … contacts**. Leave the value empty to clear the field.

    ![The Edit a field window with a custom field and a value chosen](/docs-img/contacts/fields-bulk-edit.webp)

## Check it worked

- Open a contact and click the **Fields** tab. Your field and its value are listed.

  ![The Fields tab on a contact page showing City, Birthday and Orders](/docs-img/contacts/profile-fields-tab.webp)

## Tips & common mistakes

- Under each field you see a short code, like `city`. Use it in messages as `{{custom.city}}`. See [Variables](/docs/variables-spintax).
- You can rename a field or change its dropdown options later. You can't change its **Type**. Create a new field instead.
- A dropdown value must match one of the options. Others are not saved.
- To fill fields from a spreadsheet, name the column heading like the field label. See [Import contacts](/docs/import-contacts).
- Custom fields are included when you [export contacts](/docs/export-contacts).
- The same page has a **Lifecycle stages** tab. There you can rename, recolour and reorder contact stages (up to 12).

## Next

- [Use variables in messages](/docs/variables-spintax)
- [Import contacts with custom fields](/docs/import-contacts)
- [Build segments](/docs/segments)
