---
title: Build a rule with When, If and Then
summary: Understand the three parts of an automation rule, with three worked examples.
section: automation
order: 3
minutes: 8
level: intermediate
app: /automation/keywords
next: [test-rules, keyword-replies, business-hours]
keywords: rule builder, when if then, trigger, condition, action, cooldown, automation rule, tag, stage, assign, notify, webhook
---

## What this does

Every automation rule is one sentence: **WHEN** something happens, **IF** some things are true, **THEN** do these actions.
Example: Patel Sweets says "When someone writes 'order', if they are tagged VIP, then assign the chat to Ramesh and notify him."

## Before you start

- A connected WhatsApp number. See [Connect your number with a QR code](/docs/connect-qr).
- You must be the workspace owner or an admin.
- Optional: tags, pipeline stages and team members, if your rule uses them. See [Tags](/docs/tags) and [Pipelines and stages](/docs/pipelines-stages).

## Steps

1. Open **Automation** and click **New rule**.

   ![The rule builder with the WHEN, IF and THEN cards](/docs/img/automation/rule-builder-dialog.webp)

2. Type a **Rule name**. Only you see it.
3. Watch the box **What this rule does** at the top. It rewrites your rule as a sentence while you work. Read it before you save.

### 1. WHEN: what starts the rule

4. Pick one of four starts:
   - **A message has keywords**: the message has words you choose, like "price". Then choose **contains**, **is exactly** or **starts with**, and type the words.
   - **Any message arrives**: every incoming message.
   - **A new contact writes**: their very first message to this number.
   - **A chat is resolved**: your team marks the chat as resolved in Live Chat.
5. If you have more than one number, tick the numbers under **On which numbers?** Leave all unticked to use every number.

### 2. IF: only when these are true (optional)

6. Click **Add condition** and pick one:
   - **Contact has tag** or **Contact doesn't have tag**, then click the tags.
   - **Contact stage is**, then click the stages.
   - **During business hours** or **Outside business hours**. These use each number's hours. See [Set your business hours](/docs/business-hours).
7. Add more conditions if needed. All of them must be true for the rule to run.

### 3. THEN: what to do

8. Click **Add action** and pick from the list:
   - **Reply with a message**: write the reply. Variables like `{{first_name|there}}` work.
   - **Reply with a template**: pick a saved template.
   - **Start a chatbot flow**: pick a flow. See [Build a chatbot flow](/docs/flow-builder).
   - **Add a tag**: click one or more tags.
   - **Move to a stage**: pick a stage.
   - **Assign to a team member**: the chat goes to that person in Live Chat.
   - **Notify me**: sends a notice to the owners and admins, or to one person you pick.
   - **Send to a webhook**: sends the rule name, phone, contact id and message to another system (for technical users).
   - **Opt the contact out**: stops all campaigns and automatic replies to them. See [Opt-out and consent](/docs/opt-out).
   - **Mark as opted in**: records that they agreed to hear from you.
9. Use the up and down arrows to change the order. Actions run from top to bottom.

### Last settings

10. **Reply only once every**: choose **Always reply**, **Once an hour**, **Once every 6 hours**, **Once a day** or **Custom…** (in hours). This only limits replies and flows. Tags, stages and other actions still run every time.
11. **Don't run other rules after this one**: when on, the rules below this one and the welcome or away message are skipped for that message.
12. **Rule is on**: switch off to pause the rule without deleting it.
13. Click **Save rule**.

### Worked examples

**Example 1: Price list, not too often**
- WHEN: **A message has keywords**, **contains**: `price, rate, kitna`
- IF: nothing
- THEN: **Reply with a message**: "Hi {{first_name|there}}! Kaju katli ₹900/kg, Soan papdi ₹400/kg."
- **Reply only once every**: **Once every 6 hours**
- In plain words: anyone who asks about price gets the list, but not more than once in 6 hours.

**Example 2: Night-time message for new customers only**
- WHEN: **Any message arrives**
- IF: **Outside business hours** and **Contact doesn't have tag** "Customer"
- THEN: **Reply with a message**: "Thanks! We open at 9 AM and will reply then." and **Add a tag** "Night lead"
- **Reply only once every**: **Once a day**; **Don't run other rules after this one**: off
- In plain words: at night, people who have not bought yet get one polite reply a day and a tag, so your team can follow up in the morning.

**Example 3: VIP orders go straight to a person**
- WHEN: **A message has keywords**, **contains**: `order, bulk`
- IF: **Contact has tag** "VIP"
- THEN: **Assign to a team member** "Ramesh", then **Notify me** "Ramesh", then **Move to a stage** "Interested"
- In plain words: when a VIP talks about an order, Ramesh gets the chat and a notice at once, and the contact moves to the "Interested" stage.

## Check it worked

- The new rule appears on the **Keyword replies** tab with its sentence.
- Use the **Test it** box to try a sample message. See [Test your rules](/docs/test-rules).

## Tips & common mistakes

- Order matters. Rules run from the top of the list. Put specific rules (like "VIP order") above general ones (like "Any message").
- A rule with **Any message arrives** and **Don't run other rules after this one** switched on will block every rule below it. Keep such rules at the bottom.
- Up to 10 conditions and 10 actions per rule.
- If **Opt the contact out** is in a rule, its replies are skipped, so you never message someone while opting them out.
- A rule that starts a flow does nothing if the contact is already inside a flow.
- Agents can see rules but only owners and admins can change them.

> [!WARNING]
> Rules with **Any message arrives** reply a lot. Always set **Reply only once every** for them. Too many automatic messages can make customers block or report your number. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Test your rules](/docs/test-rules)
- [Set up keyword replies](/docs/keyword-replies)
- [Set your business hours](/docs/business-hours)
