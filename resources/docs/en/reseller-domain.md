---
title: Use your own domain
summary: Put the app on your own web address, like app.yourcompany.com, with a free SSL lock.
section: reseller
order: 3
minutes: 20
level: intermediate
app: /reseller/domains
next: [reseller-branding, reseller-customers, reseller-overview]
keywords: custom domain, own domain, dns, cname, txt record, a record, ssl, https, godaddy, hostinger, subdomain, verify domain
---

## What this does

Your customers can open the app on your own web address, like `app.sharmaconnect.in`, instead of the platform's address.
You add two **DNS records** at the company where you bought the domain. :app checks them and sets up the **SSL certificate** (the padlock and `https://`) for you.

Example: Sharma Digital adds `app.sharmaconnect.in`. An hour later their customers log in there and see the Sharma Connect brand.

## Before you start

- A domain you own, e.g. `sharmaconnect.in`, and a login at its **registrar** (the company you bought it from, like GoDaddy or Hostinger).
- Your branding set up: [Set your brand name, logo and colour](/docs/reseller-branding).

### Two words to know

- **DNS** is the internet's address book. It tells browsers where a web address lives. A **DNS record** is one line in that book.
- A **subdomain** is a name in front of your domain, like `app` in `app.sharmaconnect.in`. Use a subdomain for the app, so your main website keeps working.

## Steps

### 1. Add the domain in :app

1. In the reseller panel menu, click **Domains**.
2. In **Add a domain**, type the full address, e.g. `app.sharmaconnect.in`.
3. Click **Add domain**.

   ![The Domains page with the Add a domain box and the Add domain button highlighted](/docs-img/reseller/domains-add.webp)

4. A card for your domain appears with **Pending** badges and two records under **Add these DNS records at your domain provider:**

   ![A pending domain card with the CNAME and TXT records and their copy buttons](/docs-img/reseller/domain-dns-records.webp)

### 2. Understand the two records

| Type | What it does | Name (host) | Value |
|---|---|---|---|
| **CNAME** | Sends visitors of your address to the app's servers | your domain, e.g. `app.sharmaconnect.in` | the target shown on the card |
| **TXT** | Proves the domain is yours (like a secret note only the owner can write) | `_msgcrm-verify.` + your domain | a long code shown on the card |

Each value has a copy button. Use it, so nothing is mistyped.

### 3. Add them at your registrar

Every registrar looks a bit different, but the steps are the same. (GoDaddy: **My Products → DNS**. Hostinger: **Domains → DNS / Nameservers**.)

1. Sign in at your registrar and open your domain's **DNS** or **Manage DNS** page.
2. Click **Add record** (or **Add new record**).
3. For the first record, choose **Type**: `CNAME`.
4. In **Name** (or **Host**), type only the part before your domain: `app`.
5. In **Value** (or **Points to** / **Target**), paste the CNAME target from :app.
6. Leave **TTL** (how long the record is remembered) at the default, or choose 1 hour. Save.
7. Click **Add record** again. Choose **Type**: `TXT`.
8. In **Name**, type `_msgcrm-verify.app` (the TXT name from :app without `.sharmaconnect.in`).
9. In **Value**, paste the long code from :app. Save.

> [!TIP]
> Most registrars add your domain to the name by themselves. If you type the full `app.sharmaconnect.in` there, it may become `app.sharmaconnect.in.sharmaconnect.in`. Type only the short part.

### 4. Wait for the check

1. :app checks your records automatically every 10 minutes. DNS changes can take up to an hour.
2. To check right away, click **Check now** on the domain card.
3. When both records are found, the domain shows **Verified** and SSL shows **Issuing**. :app now creates the SSL certificate for you. You don't buy or upload anything.
4. When SSL shows **Active**, the card says **Live at https://…**. Your domain is ready.

## Check it worked

- The card shows **Verified** and **SSL: Active**.
- Open `https://app.sharmaconnect.in` in a browser. You see the login page with your brand and a padlock.

## Tips & common mistakes

- **"TXT record … not found or has a different value."** The TXT name or value is wrong, or not live yet. Check for extra spaces and the short-name tip above.
- **"… must point to … (CNAME) or its IP address (A record)."** The CNAME is missing or points elsewhere. Remove any old A or CNAME record for the same name first.
- Want to use your main domain without `app.` (like `sharmaconnect.in`)? Most registrars don't allow a CNAME there. You then need an **A record** with the platform's IP address. Ask support for it. A subdomain is easier.
- Using Cloudflare? Set the record to **DNS only** (grey cloud), not proxied, or the check fails.
- The automatic check runs for two weeks after you add a domain. After that, click **Check now**.
- If SSL shows **Failed**, check that the records are still there, then contact support.
- To remove a domain, click the bin button and confirm. Customers can then no longer use that address.

> [!NOTE]
> A note at the top of the page may say that automatic verification and SSL are still being rolled out. You can add your domain and records now; it goes live once verified. If the note shows another address, your customers can use that until then.

## Next

- [Add and manage customers](/docs/reseller-customers)
- [Set your brand name, logo and colour](/docs/reseller-branding)
