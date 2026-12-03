---
title: Import contacts from Excel or CSV
summary: Bring hundreds or thousands of contacts into :app from a spreadsheet in a few clicks.
section: contacts
order: 2
minutes: 10
level: beginner
app: /contacts/import
next: [tags, segments, number-checker]
keywords: import, upload, excel, xlsx, csv, spreadsheet, bulk upload, contact list, column mapping, error report
---

## What this does

You upload a spreadsheet, tell :app which column holds what, and it adds everyone for you. Big files run in the background, so you can keep working.

Example: Patel Sweets uploads its Diwali customer list of 2,000 buyers from Excel and tags them all "Diwali 2026".

## Before you start

- You must be the workspace **owner** or an **admin**. Other members don't see **Import**. See [Team members and roles](/docs/team-roles).
- Your file must be **Excel (.xlsx)** or **CSV (.csv)**, up to **20 MB** (about 200,000 rows).
- Check your plan's contact limit. See [How limits work](/docs/how-limits-work).

### Prepare your file

1. Put **column headings in the first row**. Every row below it is one person.
2. Add a column for the **phone number**. This is the only column you must have.
3. Add other columns if you have them: **Name**, **Email**, **Company**, **Tags**, **Stage**.
4. You can also add columns for your custom fields, like **City** or **Birthday**. Name the heading exactly like the field. See [Custom fields](/docs/custom-fields).

Example file:

| phone | name | email | company | tags |
|---|---|---|---|---|
| +91 98XXX XX210 | Asha Rao | asha@example.com | Rao Traders | VIP; Diwali 2026 |
| 98XXX XX345 | Vikram Singh | | | Wholesale |

**Phone number format**

- Best: with the country code, like `+91 98XXX XX210` or `9198XXXXX210`.
- A 10-digit Indian number is fine too. :app adds **+91** for you.
- A leading `0` or `0091` is also understood. Spaces and dashes are fine.
- For numbers outside India, always include the country code.

**Tags column**: put several tags in one cell, separated by a comma `,` or a semicolon `;`. New tag names are created for you.

**Stage column**: write the stage name exactly as in :app (for example "Customer"). Unknown names are left empty.

> [!TIP]
> Not sure about the layout? On the import page, click **Download a sample file** and fill it in.

## Steps

### Step 1: Upload the file

1. Open **Contacts** in the left menu.
2. Click **Import** at the top right.
3. Drag your file into the box, or click **Drop a CSV or Excel file here, or click to choose** and pick the file.

   ![The Import contacts page with the upload box and the sample file link](/docs-img/contacts/import-upload.webp)

4. Click **Upload and map columns**.

### Step 2: Map the columns

"Mapping" means telling :app what each column is. :app guesses from your headings. You only check and fix.

5. Look at the dropdown above each column. Make sure your phone column says **Phone number**.
6. Change any wrong guess. Choose **Name**, **Email**, **Company**, **Tags (comma or ; separated)**, **Stage** or one of your custom fields.
7. Choose **Don't import** for columns you don't need.
8. Check the preview rows below the headings. They show the first 5 rows of your file.

   ![The column mapping step with a dropdown above each column and preview rows below](/docs-img/contacts/import-map.webp)

9. Under **If a contact with the same number already exists**, pick one option:
   - **Fill in empty details only (recommended)**: keeps what you already have, and only fills blanks.
   - **Overwrite with values from the file**: the file wins. Empty cells in the file don't erase anything.
   - **Skip that row**: the existing contact is not touched at all.
10. Optional: under **Tag everyone in this file**, click a tag to add it to every person.
11. Optional: tick **These people agreed to receive WhatsApp messages from us** if they really did. This records their opt-in (permission) with the source "import".

    ![The duplicate options, the Tag everyone in this file tags and the opt-in checkbox](/docs-img/contacts/import-options.webp)

12. Click **Import … rows** (it shows your row count).

### Step 3: Wait for the import

13. Watch the progress bar. You can leave the page. The import keeps running in the background.
14. When it ends, read the four boxes: **Created**, **Updated**, **Skipped** and **Failed**.

    ![A finished import with the counts and the Download error report button](/docs-img/contacts/import-done.webp)

15. If some rows failed, click **Download error report**. It is a CSV with the row number, the phone and the reason.
16. Fix those rows in your file and import only them again.

## Check it worked

- You get a notice in the bell menu: "Import finished: your-file.xlsx" with the added, updated and failed counts. Email or WhatsApp notices follow your [notification settings](/docs/notification-settings).
- Click **View contacts**. Your new contacts are in the list.
- **Recent imports** at the bottom of the import page lists your last 10 imports. Click one to see its result again.

## Tips & common mistakes

- **Old .xls files are not accepted.** In Excel, choose **File → Save As → Excel Workbook (.xlsx)** or **CSV**.
- **"The file has no data rows."** The first row must be headings, with data starting in row 2.
- **Long numbers turn into 9.19E+11 in Excel.** Format the phone column as **Text** before typing or pasting numbers.
- **"Invalid or missing phone number"** in the error report: the phone cell is empty or too short. Check the digits.
- **"Duplicate of row … in this file"**: the same number is in the file twice. Only the first one is imported. These are counted as Skipped.
- **"Invalid email"**: fix the email or leave the cell empty.
- **"Plan contact limit reached"**: your plan is full. See [Plans and billing](/docs/billing-plans).
- A custom field value that doesn't fit is left empty. For a dropdown field, the cell must match one of its options exactly.
- People who opted out stay opted out. An import never turns them back on. See [Opt-out and consent](/docs/opt-out).
- After a big import, check which numbers are really on WhatsApp. See [Check numbers on WhatsApp](/docs/number-checker).

> [!WARNING]
> Importing a bought or scraped list and messaging it is the fastest way to get your number banned. Import only people who know your business. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Group contacts with tags](/docs/tags)
- [Build segments for campaigns](/docs/segments)
- [Check numbers on WhatsApp](/docs/number-checker)
