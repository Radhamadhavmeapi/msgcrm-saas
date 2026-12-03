---
title: Teach the AI with a knowledge base
summary: Add your price list, FAQ and policies so the AI can answer customers correctly.
section: automation
order: 13
minutes: 6
level: beginner
app: /ai
next: [ai-replies, flow-nodes, ban-safety]
keywords: knowledge base, ai, train ai, faq, documents, pdf, web page, upload, ai assistant, try it, chatgpt, claude
---

## What this does

The **knowledge base** is what the AI knows about your business. You add files, web pages or typed text, and the AI answers customers only from them.
Example: Patel Sweets adds its price list PDF and a note on delivery areas. The AI can now answer "Do you deliver to Navrangpura?"

## Before you start

- AI must be available on your account. Open **AI assistant**: if you see a yellow note at the top, read it.
  - "AI is not set up on this platform yet." The platform admin must add an AI provider key (in Admin → Settings → AI). Contact your provider's support.
  - "AI is not included in your plan." Click **See plans** and choose a plan with AI features. See [Plans and billing](/docs/billing-plans).
  - "This month's AI allowance is used up." Wait for next month or upgrade.
- You must be the workspace owner or an admin to add sources.

## Steps

1. In the left menu, under **AI & automation**, click **AI assistant**.

   ![The AI assistant page with the knowledge base on the left and the Try it box on the right](/docs/img/automation/ai-page.webp)

2. Under **Knowledge base**, pick how to add knowledge:
   - **File**: choose a PDF, Word (.docx), .txt, .md or .csv file, up to 20 MB.
   - **Web page**: paste a public address, like `https://yourshop.com/faq`.
   - **Text**: type a **Title**, for example "Delivery & returns", and paste your text.
3. Click **Add**.
4. Wait a moment. The source shows **Processing** while :app reads it, then **Ready** with the number of passages (small pieces of text the AI searches).

   ![A knowledge source in the list with the Ready badge](/docs/img/automation/knowledge-list.webp)

5. Test it in **Try it** on the right. Type a question a customer would ask, like "What is the price of kaju katli?", and click **Ask the AI**.
6. Read the answer and the **Confidence** (how sure the AI is). Open **Based on … passages** to see which text it used.

## Check it worked

- Every source shows **Ready**.
- **Try it** gives correct answers. If it says "No answer — this would be handed to your team.", the knowledge does not cover that question yet. Add it.

## Tips & common mistakes

- Write facts plainly: prices, timings, address, delivery areas, return rules, payment options. Question-and-answer lists work very well.
- A source shows **Failed** with a reason, for example a scanned PDF with no readable text, or a page that could not be loaded. Fix it and click the retry icon, or add the text by hand.
- Only public web pages work. Pages behind a login cannot be read, and pages over 5 MB are refused.
- Out-of-date prices give wrong answers. When something changes, delete the old source (bin icon) and add the new one.
- Up to 200 sources per workspace.
- The bar at the top shows **AI tokens this month** (a token is a small piece of text the AI reads or writes). Every answer uses some.
- **Where AI works** on the right lists where AI is used: auto-replies, the AI button in Templates, Quick Send and Live Chat, chat summaries, and the AI reply step in flows.

## Next

- [Let AI reply to customers](/docs/ai-replies)
- [Every flow step explained](/docs/flow-nodes)
- [Avoid a WhatsApp ban](/docs/ban-safety)
