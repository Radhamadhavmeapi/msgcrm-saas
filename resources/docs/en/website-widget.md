---
title: Add a WhatsApp button to your website
summary: Show a floating "Chat with us" button on your website that opens WhatsApp.
section: growth
order: 2
minutes: 10
level: beginner
app: /links/widgets
next: [click-to-chat-links, chat-forms]
keywords: website widget, whatsapp button, chat button, floating button, embed code, snippet, script, wordpress, wix, shopify, html, website chat
---

## What this does

The **website widget** is a round WhatsApp button in the corner of your website. It can show a small greeting bubble. A click opens a WhatsApp chat with you.
Example: Patel Sweets adds the button to its website. A visitor clicks "Chat with us" and asks about wedding boxes on WhatsApp.

## Before you start

- You must be the workspace owner or an admin.
- A click-to-chat link. The widget opens it. See [Create click-to-chat links and QR codes](/docs/click-to-chat-links).
- A way to edit your website, or someone who can.

## Steps

### Create the widget

1. Click **Links & QR** in the left menu.
2. Click the **Website widget** tab.
3. Click **New widget**.
4. Keep or change the name at the top. Only you see it.
5. In the drop-down below it, choose the link the button should open.
6. Type the **Button text**, like "Chat with us".
7. Type an **Agent name (optional)**. It shows above the greeting.
8. Type the greeting bubble text, like "Hi! 👋 How can we help you?".
9. Click the colour box to pick the button colour.
10. Choose **Bottom right** or **Bottom left**.
11. Keep **Show on phones** ticked to show it on mobiles too.
12. In **Greeting after**, type how many seconds to wait before the bubble shows (0 to 60).
13. Check the preview on the right, then click **Save widget**.

    ![The New website widget form with a live preview of the button](/docs-img/growth/widget-dialog.webp)

14. Under your widget, click the copy button next to the code. This one line of code is called a **snippet**.

    ![A saved widget with its code snippet and copy button highlighted](/docs-img/growth/widget-snippet.webp)

### Paste the code on your website

Paste it once, and it shows on every page that has it. Pick your kind of website:

**WordPress**

1. In WordPress, go to **Plugins** → **Add New**.
2. Search for "WPCode" (Insert Headers and Footers), then install and activate it.
3. Go to **Code Snippets** → **Header & Footer**.
4. Paste the code in the **Footer** box.
5. Click **Save Changes**.

**Wix**

1. In your Wix dashboard, go to **Settings**.
2. Open **Custom code** (under Advanced).
3. Click **+ Add Custom Code** and paste the code.
4. Choose **All pages**, and place the code in **Body - end**.
5. Click **Apply**. (Wix allows this only on a paid plan with your own domain.)

**Shopify**

1. Go to **Online Store** → **Themes**.
2. Click **⋯** next to your theme, then **Edit code**.
3. Open the file `theme.liquid` (under Layout).
4. Paste the code just before `</body>`, near the end of the file.
5. Click **Save**.

**Other site builders** (Squarespace and similar): look for "custom code", "code injection" or "footer code" in the settings, and paste it in the footer.

**Plain HTML website**

1. Open each page's `.html` file in a text editor.
2. Paste the code just before `</body>`, near the end:

   ```html
       <!-- your page content -->
       <script src="https://your-app-address/w/abc123.js" async></script>
     </body>
   </html>
   ```

3. Save the file and upload it to your website again.

Use your own code from :app. The address above is only an example.

## Check it worked

1. Open your website in a new browser window.
2. The button shows in the corner you chose.
3. After the seconds you set, the greeting bubble pops up.
4. Click the button. WhatsApp opens a chat with your number.

## Tips & common mistakes

- Changes you save in :app show on your website within about 5 minutes. You don't need to paste the code again.
- If the button doesn't show: check the code is on the page, check the linked link is **Active**, and clear your website's cache.
- Visitors who close the bubble won't see it again until they open the site in a new tab or window.
- Clicks on the widget are counted under your link, with the source **Website widget**.
- If you delete the widget or its link, the button disappears from your website.
- Paste the code only once per page. A second copy is ignored.

## Next

- [Create click-to-chat links and QR codes](/docs/click-to-chat-links)
- [Collect leads with a chat form](/docs/chat-forms)
