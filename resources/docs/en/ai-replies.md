---
title: Let AI reply to customers
summary: Turn on AI auto-replies for a number. The AI answers from your knowledge base and hands over when unsure.
section: automation
order: 14
minutes: 6
level: intermediate
app: /automation/welcome
next: [knowledge-base, flow-nodes, assign-transfer]
keywords: ai reply, ai auto reply, chatbot ai, gpt, claude, automatic answer, confidence, handoff, persona, tone, language, hinglish
---

## What this does

**AI auto-reply** lets the AI answer incoming WhatsApp messages on one number, using only your knowledge base. When it is not sure, the chat goes to your team.
Example: at 11 PM a customer asks Patel Sweets "Is sugar-free barfi available?" The AI answers from the price list in seconds.

## Before you start

- AI must be available on your account. Open **AI assistant** and check for a yellow note:
  - "AI is not set up on this platform yet.": only the platform admin can add the AI provider key. Contact your provider's support.
  - "AI is not included in your plan.": you need a plan with AI features. See [Plans and billing](/docs/billing-plans).
  - "This month's AI allowance is used up.": wait for next month or upgrade.
- A knowledge base with your business facts. See [Teach the AI with a knowledge base](/docs/knowledge-base).
- You must be the workspace owner or an admin.

## Steps

1. Open **Automation** and click the **Welcome & away** tab.
2. If you have more than one number, pick it in the **Number** list.
3. Find **AI auto-reply** and turn on its switch.

   ![The AI auto-reply card with assistant name, tone, language, confidence slider and instructions](/docs-img/automation/ai-auto-reply.webp)

4. Fill in the settings:
   - **Assistant name**: the name it uses, for example "Priya from Patel Sweets".
   - **Tone**: how it should sound, for example "friendly and concise".
   - **Language**: for example "Hinglish". Leave it empty to reply in the customer's language.
   - **Hand over when confidence is below**: the slider (30%–95%, default 70%). Higher means fewer but safer AI replies.
   - **Extra instructions**: rules for the AI, for example "Always mention free delivery above ₹999. Never discuss competitors."
   - **Message when handing over (optional)**: sent when the AI passes the chat to your team, for example "Let me get a team member to help you with that. 🙏"
5. Click **Save automatic replies**.

## Check it worked

- On the **Keyword replies** tab, use **Test it**. When no rule fires, the result shows **AI auto-reply** ("The AI assistant writes a reply."). See [Test your rules](/docs/test-rules).
- Ask a test question from another phone. The AI reply appears in Live Chat.
- To check answers without sending anything, use **Try it** on the **AI assistant** page.

## Tips & common mistakes

- AI auto-reply replaces the welcome and away messages on that number. Keyword rules and chatbot flows still run first.
- When a team member replies in Live Chat, the AI stays quiet in that chat for 30 minutes.
- When the AI is not sure, the chat is opened for your team, and the hand-over message is sent at most once every 6 hours per person.
- If AI stops being available (plan, setup or monthly allowance), every message is handed to your team instead.
- In **Holiday mode**, the holiday message is sent instead of AI replies.
- The AI never invents prices or policies on purpose; it is told to answer only from your knowledge. Still, check its answers in Live Chat often, especially in the first week.
- In chatbot flows, use the **AI reply** step for AI answers at one point of a conversation. See [Every flow step explained](/docs/flow-nodes).
- AI also helps your team: the AI button in Templates, Quick Send and Live Chat can rewrite, shorten, translate or turn text into Hinglish, and each contact profile can show a chat summary.

> [!WARNING]
> The AI sends real messages from your number. Keep the knowledge base correct and the confidence slider at 70% or higher. Wrong or pushy answers make customers block and report you. See [Avoid a WhatsApp ban](/docs/ban-safety).

## Next

- [Teach the AI with a knowledge base](/docs/knowledge-base)
- [Every flow step explained](/docs/flow-nodes)
- [Assign and transfer chats](/docs/assign-transfer)
