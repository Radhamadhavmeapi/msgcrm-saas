---
title: Opt-out, opt-in and consent
summary: How STOP works, what "opted out" means across :app, and how to record consent.
section: automation
order: 8
minutes: 7
level: beginner
app: /contacts
next: [opted-out-contacts, ban-safety, campaigns]
keywords: opt out, opt-in, stop, unsubscribe, start, subscribe, consent, dnd, band karo, mat bhejo, permission, opted out
---

## What this does

**Opt-out** means a customer said "stop messaging me". **Opt-in** means they agreed to hear from you. :app remembers both for every contact, and never messages opted-out people.
Example: a customer replies STOP to a Patel Sweets offer. From then on, campaigns and auto-replies skip them by themselves.

## Before you start

- Nothing. Opt-out works from day one.
- To change consent by hand, you need access to Contacts. See [The contact profile](/docs/contact-profile).

## Steps

### How customers opt out and back in

1. A customer sends **STOP** or **UNSUBSCRIBE** as the whole message (upper or lower case). They are opted out at once.
2. If they later send **START** or **SUBSCRIBE**, they are opted back in.
3. These words are set by the platform admin for everyone. You cannot change them, but you can add your own words with a rule (next part).

### Add your own opt-out words

4. Open **Automation**, click the **Recipes** tab and click **Use recipe** on **Opt-out words**.
5. Check the words, for example `band karo, mat bhejo, no more messages, unsubscribe me`, and add any others your customers use.
6. Click **Save rule**. Anyone who writes one of these words is opted out. See [Start with a ready-made recipe](/docs/automation-recipes).

### Tell people how to stop

7. In campaigns and templates, add the variable `{{opt_out_text}}` (shown as **Opt-out text** in the variables list). It becomes "Reply STOP to unsubscribe".

### Opt a contact out or in by hand

8. Open **Contacts** and click the contact's name.
9. Find the **Consent** card. It says when and how they opted in or out.

   ![The Consent card on a contact profile with the Opt out and Record opt-in buttons](/docs/img/automation/opt-out-consent.webp)

10. Click **Opt out** if they asked you to stop (on the phone, in person, by email).
11. Click **Record opt-in** when they agreed to get messages, for example at your shop counter.
12. Click **Opt back in** only if an opted-out person asked to hear from you again. :app asks you to confirm.
13. For many contacts at once: tick them in the **Contacts** list and use **Opt out** or **Mark opted in** in the bulk menu.

### What "opted out" means everywhere

- **Contacts**: a red **Opted out** badge. The list has an **Opted out** filter and count.
- **Campaigns and Quick Send**: opted-out contacts are skipped and shown as "Opted out" in the report. See [Run a campaign](/docs/campaigns).
- **Schedules and birthday wishes**: skipped. See [Scheduled messages and birthday wishes](/docs/schedules-birthdays).
- **Automation**: no keyword replies, welcome, away, AI or flow replies, and no missed-call reply.
- **Live Chat**: replies are blocked with "This contact opted out. Replies are blocked until they are opted back in."
- **Pipeline messages and the API**: refused for that contact.
- **Import**: contacts who opted out stay opted out, even if your file says otherwise.
- **Merging duplicates**: an opt-out always survives the merge.
- **Number health**: you get a warning when several people opt out in one week (3 or more, or 2% of what you sent). See [Number health](/docs/number-health).

## Check it worked

- The contact shows **Opted out** in the Contacts list and on their profile.
- **Test it** on the Automation page says "This contact has opted out, so no automation replies to them." See [Test your rules](/docs/test-rules).

## Tips & common mistakes

- STOP must be the whole message. "Please stop" does not opt them out by itself. Add such phrases with the **Opt-out words** recipe.
- START only works for people who opted out by sending a keyword like STOP. If you or a rule opted them out, opt them back in from their profile, and only if they asked.
- The rule action **Mark as opted in** only records consent. It does not undo an opt-out.
- **Mark opted in** in the bulk menu does undo opt-outs for every ticked contact. Use it with great care.
- Write down where consent came from: a form, your shop, a purchase. See [Collect leads with chat forms](/docs/chat-forms).

> [!WARNING]
> Respecting STOP protects your number. People who cannot stop your messages press "Block" and "Report" in WhatsApp, and many reports can get your number banned.
> - Message only people who agreed to hear from you. Never buy or scrape number lists.
> - Add `{{opt_out_text}}` to every promotional message.
> - Never opt someone back in without their clear request.
> - If opt-outs rise, slow down: fewer messages, better timing, more useful content.
> See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Why some contacts are opted out](/docs/opted-out-contacts)
- [Avoid a WhatsApp ban](/docs/ban-safety)
- [Run a campaign](/docs/campaigns)
