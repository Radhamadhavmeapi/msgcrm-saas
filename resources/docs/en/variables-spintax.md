---
title: Personalise messages with variables and spintax
summary: Put each customer's name and details in your messages, and make every message a little different.
section: messaging
order: 3
minutes: 8
level: beginner
app: /templates/create
next: [whatsapp-formatting, templates, campaigns]
keywords: variables, placeholders, first name, merge fields, personalise, fallback, spintax, spin, random text, custom fields, coupon code
---

## What this does

A **variable** is a blank that fills itself, like the customer's name. **Spintax** picks one of a few words at random, so bulk messages don't all look the same.
Example: Patel Sweets writes `{Hi|Hello|Namaste} {{first_name|there}}!` and Asha gets "Namaste Asha!" while a contact with no name gets "Hi there!".

## Before you start

- Save your contacts with names. See [Add a contact](/docs/add-contact).
- For business variables, fill in [Business details](/docs/business-details) (name, website, address, payment link).

## Steps

### Add a variable

1. Open any message box, for example **Templates** → **New template**.
2. Click a quick chip under the box, like **First name**. It adds `{{first_name|there}}`.
3. For more choices, click **All variables** in the toolbar.

   ![The All variables panel with a search box and grouped variables](/docs-img/messaging/variables-panel.webp)

4. Search or scroll, then click a variable to insert it.
5. Or type `{{` in the box. A list appears. Pick one with the arrow keys and press Enter.

### Add a fallback

6. After the variable name, type `|` and the word to use when the value is empty: `{{first_name|there}}`.
7. If the contact has no name, the customer sees "there" instead of a blank.

### Add spintax

8. Click **Spin** in the toolbar.
9. Type your options separated by commas, for example "Hi, Hello, Namaste".
10. Click **Insert**. :app adds `{Hi|Hello|Namaste}`.
11. Click **Show** under **Preview variants** to see a few versions of your message.

    ![The Spin helper showing different versions of the same message](/docs-img/messaging/spin-helper.webp)

### Preview for a real contact

12. Click **Preview** at the right end of the toolbar.
13. Pick a contact in **Preview as contact**, or **No contact (fallbacks)** to test your fallbacks.

### All variables

Write each variable with two curly brackets, for example `{{first_name}}`. The example is what the customer sees.

**Contact**

| Variable | Meaning | Example |
|---|---|---|
| `{{first_name}}` | First word of the contact's name | Priya |
| `{{last_name}}` | Last word of the name (empty for one-word names) | Sharma |
| `{{name}}` | The contact's full name | Priya Sharma |
| `{{phone}}` | WhatsApp number with country code | +91 98XXX XX210 |
| `{{email}}` | Email saved on the contact | priya@example.com |
| `{{company}}` | Company saved on the contact | Sharma Traders |
| `{{city}}` | From the contact's "city" custom field | Pune |
| `{{stage}}` | Lifecycle stage, like Lead or Customer | Customer |
| `{{tags}}` | All tags, separated by commas | VIP, Wholesale |
| `{{owner_name}}` | Team member who owns the contact | Rahul |
| `{{custom.<key>}}` | Any of your [custom fields](/docs/custom-fields), for example `{{custom.birthday}}` | 12 Mar 2026 |

**Business**

| Variable | Meaning | Example |
|---|---|---|
| `{{business_name}}` | From Settings → Business details | Patel Sweets |
| `{{business_whatsapp}}` | The number sending the message (or the one in Business details) | +91 98XXX XX111 |
| `{{business_website}}` | From Settings → Business details | https://example.com |
| `{{support_email}}` | From Settings → Business details | help@example.com |
| `{{business_address}}` | From Settings → Business details | SV Road, Andheri West |

**Date & time**

| Variable | Meaning | Example |
|---|---|---|
| `{{today}}` | Today's date in your workspace time zone | 03 Dec 2026 |
| `{{tomorrow}}` | Tomorrow's date | 04 Dec 2026 |
| `{{day_name}}` | Today's weekday | Thursday |
| `{{time}}` | Current time | 4:30 PM |
| `{{greeting}}` | Good morning (5 am–12 noon), Good afternoon (12–5 pm) or Good evening | Good evening |

**Deals & billing**

| Variable | Meaning | Example |
|---|---|---|
| `{{deal_title}}` | The deal being worked on, or the contact's latest open deal | Wedding order |
| `{{deal_value}}` | Deal value with currency | ₹12,500 |
| `{{deal_due_date}}` | Expected close date of the deal | 10 Dec 2026 |
| `{{invoice_amount}}` | Total of the deal's items (or its value) | ₹12,500 |
| `{{payment_link}}` | Your UPI or Razorpay link from Business details | https://rzp.io/l/example |

**Campaign**

| Variable | Meaning | Example |
|---|---|---|
| `{{coupon_code}}` | Set on each campaign (empty elsewhere, so use a fallback) | DIWALI20 |
| `{{offer_end_date}}` | Set on each campaign | 08 Dec 2026 |

**Links**

| Variable | Meaning | Example |
|---|---|---|
| `{{click_to_chat_link}}` | wa.me link that opens a chat with your number | https://wa.me/9198XXXXX111 |
| `{{form_link}}` | Link to your newest active [chat form](/docs/chat-forms) | https://…/f/example |
| `{{opt_out_text}}` | How to unsubscribe | Reply STOP to unsubscribe |

## Check it worked

- The preview shows real names instead of `{{...}}`.
- If you see "Unknown variable" in orange, the name is misspelt. It would be sent empty. Pick it again from **All variables**.

## Tips & common mistakes

- Always add a fallback to names: `{{first_name|there}}`. The quick chips do this for you.
- Spintax uses ONE curly bracket `{a|b|c}`. Variables use TWO `{{name}}`. Don't mix them up.
- You can put a variable inside spintax: `{Hi|Hello} {{first_name|there}}`. A customer's own name is never treated as spintax.
- Spintax can be nested: `{Hi|Hello {friend|ji}}`. The helper shows how many different messages are possible.
- `{{coupon_code}}` and `{{offer_end_date}}` are filled on the campaign's **Message** step. In other places, give them a fallback.
- Older names `{{full_name}}` and `{{date}}` still work.
- Some message boxes add their own variables (group welcome, forms, chatbot flows). They show in **All variables** under "This message".

> [!WARNING]
> Spintax helps, but it is not a free pass. Sending to people who never asked for your messages still gets numbers banned.
> Use 2–3 spins in each message (greeting, closing line, emoji) and follow [safe campaign speed](/docs/campaign-speed).

## Next

- [Make text bold, italic and more](/docs/whatsapp-formatting)
- [Create a template](/docs/templates)
- [Send a campaign](/docs/campaigns)
