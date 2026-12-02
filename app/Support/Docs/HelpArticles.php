<?php

namespace App\Support\Docs;

/**
 * The help centre: one source for the in-app Help page and the public docs (/docs). English text
 * here; Hindi comes from lang/hi.json. ":app" is replaced with the brand name (white-label).
 */
class HelpArticles
{
    /** @return list<array{id: string, area: string, title: string, summary: string, steps: list<string>, href: string}> */
    public static function source(): array
    {
        $a = fn (string $id, string $area, string $title, string $summary, array $steps, string $href) => compact('id', 'area', 'title', 'summary', 'steps', 'href');

        return [
            $a('connect', 'Numbers', 'Connect a WhatsApp number', 'Link your phone as a device; nothing is installed on it.', ['Open Numbers and click Connect number.', 'Scan the QR code from WhatsApp → Linked devices, or choose Pairing code and enter the 8 characters.', 'Keep the phone online for the first few minutes while chats sync.'], '/numbers'),
            $a('health', 'Numbers', 'Keep a number healthy', 'New numbers need gentle sending to avoid bans.', ['Set hourly and daily caps on the number card.', 'Use Warm-up under Number tools for new numbers.', 'Watch the health ring: it drops when many messages fail or people block you.'], '/numbers'),
            $a('import', 'Contacts', 'Import contacts', 'Upload CSV or Excel and map the columns.', ['Open Contacts → Import.', 'Upload the file and match columns to name, phone, email and custom fields.', 'Choose tags for everyone in the file and start. You get a notice when it finishes.'], '/contacts/import'),
            $a('segments', 'Contacts', 'Tags, segments and opt-outs', 'Group people and respect those who said stop.', ['Add tags from a contact or in bulk from the list.', 'Save a filter as a segment to reuse it in campaigns.', 'Anyone who replies STOP is opted out and never messaged again.'], '/contacts/segments'),
            $a('pipeline', 'CRM', 'Track deals in the pipeline', 'Stages, values, owners and follow-up tasks for every lead.', ['Open Pipeline and add a deal, or create one from a chat in Live Chat.', 'Drag deals between stages; won and lost deals ask for a reason.', 'Add tasks with due dates; Sales reports show the forecast and win rate.'], '/pipeline'),
            $a('templates', 'Templates', 'Write a template', 'Reusable messages with variables and spintax.', ['Open Templates → New template and pick a type.', 'Use {{first_name|there}} for names with a fallback and {Hi|Hello} to vary wording.', 'Check the WhatsApp preview on the right, then save.'], '/templates/create'),
            $a('gallery', 'Templates', 'Start from the template gallery', 'Ready-made messages for your industry and festivals, in English, Hindi and Hinglish.', ['Open Templates → Gallery and search or filter by industry and use case.', 'Preview it in your language, then click Use template to copy it to your templates.', 'Templates with an image or video open the editor so you can pick your own file.'], '/templates/gallery'),
            $a('quick', 'Sending', 'Quick Send', 'Send one message to a few people right now.', ['Open Quick Send.', 'Pick a number, paste phone numbers or choose contacts, and write or pick a template.', 'Messages go out with short random delays.'], '/quick-send'),
            $a('campaigns', 'Sending', 'Run a campaign', 'Bulk sending that is safe for your numbers.', ['Open Campaigns → New campaign.', 'Choose the audience (tags, segment or pasted list), numbers and template.', 'Set delays, the sending window and batch pauses, then start or schedule it.', 'Watch live progress; pause or resume at any time.'], '/campaigns/create'),
            $a('inbox', 'Live Chat', 'Answer chats as a team', 'One shared inbox for every number.', ['Open Live Chat and pick a conversation.', 'Assign it to a teammate, add a label or an internal note.', 'Type / to insert a quick reply; mark it resolved when done.'], '/live-chat'),
            $a('transcript', 'Live Chat', 'Download a chat transcript', 'Save any conversation as PDF or plain text.', ['Open the chat in Live Chat.', 'Click the download icon in the chat header and choose PDF or Text.', 'Very long chats are prepared in the background and arrive in the bell.'], '/live-chat'),
            $a('automation', 'Automation', 'Auto-replies and scheduling', 'Answer common questions without lifting a finger.', ['Open Automation and choose a number.', 'Turn on welcome and away messages with your business hours.', 'Add keyword replies, scheduled messages and birthday greetings.'], '/automation'),
            $a('flows', 'Automation', 'Build a chatbot flow', 'Drag-and-drop menus, questions and hand-off to a human.', ['Open Chatbot flows → New flow, or start from the Flow gallery.', 'Connect blocks: message, menu, question, condition, webhook, hand-off.', 'Use Test to try it here, then Publish and choose its trigger keywords.'], '/flows'),
            $a('ai', 'AI', 'AI replies and knowledge base', 'Let AI answer from your own documents.', ['Open AI assistant and add documents, web pages or FAQs.', 'Turn on AI replies for a number under Automation.', 'Review answers in Live Chat; AI hands off when unsure.'], '/ai'),
            $a('groups', 'Groups', 'Work with WhatsApp groups', 'Post to groups and grab their members as contacts.', ['Open Groups and refresh the list for a number.', 'Schedule posts to one or many groups with a random pause between them and a daily limit.', 'Export members of one group, or of all groups at once without duplicates.'], '/groups'),
            $a('moderation', 'Groups', 'Welcome, moderate and auto-reply in groups', 'Keep groups friendly when your number is an admin.', ['Open a group and go to Automation.', 'Turn on the welcome message; new members are greeted with an @mention.', 'Turn on moderation: links outside your allowed domains are deleted, spam words get a warning and then removal. Group admins are never moderated.', 'Turn on keyword auto-replies to answer common questions inside the group.'], '/groups'),
            $a('channels', 'Channels', 'Post to a WhatsApp Channel', 'Broadcast updates to every follower of your channel.', ['Open Channels and create a channel, or add one your number administers by its link.', 'Post text, an image, a video or a link now, schedule it, or repeat it every day or week.', 'See the follower count and reactions. WhatsApp does not share follower lists, so they cannot be exported.'], '/channels'),
            $a('links', 'Growth', 'Click-to-chat links, QR codes and widgets', 'Let customers start the chat.', ['Open Links & QR and create a link with a pre-filled message.', 'Design a QR code and download it for print.', 'Copy the website widget snippet or share a lead form.'], '/links'),
            $a('exports', 'Data', 'Export your data', 'Deals, group members, campaign reports, chat transcripts and audit logs.', ['Use the Export button on the page (CSV or Excel).', 'Small exports download straight away; large ones are prepared in the background.', 'You get a bell notification with a download link that works for 24 hours. See all of them under My exports.'], '/exports'),
            $a('api', 'Developer', 'API keys and webhooks', 'Connect your own software.', ['Open Developer → API keys and create a key with only the scopes you need.', 'Read the API docs tab for examples in cURL, PHP, Node.js and Python.', 'Add a webhook to receive incoming messages and delivery updates.'], '/developer'),
            $a('integrations', 'Integrations', 'Shop and tool integrations', 'WooCommerce, Shopify, Zapier and Google Sheets.', ['Open Integrations and pick your tool.', 'Copy the webhook URL into the tool and set the same secret.', 'Turn on the WhatsApp messages you want for each event.'], '/integrations'),
            $a('billing', 'Billing', 'Plans, payments and invoices', 'Pay by UPI, bank transfer or card; download GST invoices.', ['Open Billing and choose a plan, monthly or yearly.', 'Pay online, scan the UPI QR and enter the UTR, or upload a bank receipt.', 'Invoices appear in Payments & invoices once the payment is approved.'], '/billing'),
            $a('reports', 'Reports', 'Read your reports', 'Delivery, replies, campaigns and your team.', ['Open Reports and pick a date range.', 'Compare campaigns and see which numbers and sources send most.', 'Download any table as CSV or the whole report as PDF.'], '/reports'),
            $a('team', 'Settings', 'Invite your team and set roles', 'Owners, admins and agents.', ['Open Settings → Members and invite by email.', 'Admins manage settings; agents work in Live Chat and contacts.', 'Choose your email and WhatsApp notices in Settings → Notifications.'], '/settings/members'),
            $a('panels', 'Settings', 'Switch between panels', 'Workspace, reseller and admin panels in one login.', ['Use the panel pill in the top bar (or the profile menu, or Ctrl K) to jump between panels.', 'Back to app at the top of the admin and reseller sidebars returns to your workspace.', 'After you log in you land in the panel you used last.'], '/dashboard'),
        ];
    }

    /** Translated for the current locale. @return list<array<string, mixed>> */
    public static function all(string $appName): array
    {
        $tr = fn (string $s) => str_replace(':app', $appName, __($s));

        return array_map(fn (array $a) => [
            ...$a,
            'area' => $tr($a['area']), 'title' => $tr($a['title']), 'summary' => $tr($a['summary']), 'steps' => array_map($tr, $a['steps']),
        ], self::source());
    }

    /** @return array<string, mixed>|null */
    public static function find(string $id, string $appName): ?array
    {
        return collect(self::all($appName))->firstWhere('id', $id);
    }
}
