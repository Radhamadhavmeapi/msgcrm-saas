---
title: Export contacts to Excel or CSV
summary: Download your contacts, or just a filtered group, as a spreadsheet with the columns you choose.
section: contacts
order: 9
minutes: 3
level: beginner
app: /contacts
next: [import-contacts, segments, my-exports]
keywords: export, download, excel, xlsx, csv, backup, contact list download, spreadsheet
---

## What this does

Export saves your contacts into a file you can open in Excel or Google Sheets. You pick which columns go in.

Example: Patel Sweets exports all "Wholesale" contacts with name, phone and city to share with its delivery partner.

## Before you start

- You must be the workspace **owner** or an **admin**. Other members don't see **Export**. See [Team members and roles](/docs/team-roles).

## Steps

1. Open **Contacts** in the left menu.
2. Optional: narrow the list first. Use the search box, a quick filter, or **Filters** (for example **Tag** = "Wholesale" or a **Segment**). Only the contacts you see are exported.
3. Click **Export** at the top right.
4. Pick the format: **Excel (.xlsx)** or **CSV**.
5. Tick the columns you want. Click **Select all** for every column, or **Only phone and name** for a short file.

   ![The Export contacts window with the format buttons and column checkboxes](/docs-img/contacts/export-dialog.webp)

6. Click **Download**.

## Check it worked

- A file named like `contacts-2026-12-03.xlsx` lands in your browser's downloads.
- Open it. The first row has the column names, and each row below is one contact.

## Tips & common mistakes

- The export uses your current search and filters. Click **Clear** in the Filters panel first if you want everyone.
- Phone numbers come out in full international format, like `+9198XXXXX210`.
- Tags come in one cell, separated by `;`.
- In the file, the `status` column shows `subscribed` or `opted_out`. The `on_whatsapp` column shows `yes`, `no`, or empty if never checked.
- Column headings in the file are short codes, like `phone`, `name` and `tags`. Custom fields come last, under their code (like `city`).
- The file downloads straight away. It does not appear under [My exports](/docs/my-exports). That page is for other, larger exports like deals and reports.
- CSV is best for moving contacts to another tool. Excel is easier to read.

> [!WARNING]
> An export holds your customers' private numbers. Share it only with people who need it, and delete copies you no longer need.

## Next

- [Import contacts](/docs/import-contacts)
- [Build segments](/docs/segments)
- [My exports](/docs/my-exports)
