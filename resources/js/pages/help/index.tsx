import { Head, Link } from '@inertiajs/react';
import { LifeBuoy, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';

type Article = { id: string; area: string; title: string; summary: string; steps: string[]; href: string };

// Each string goes through t() so the help centre reads in Hindi too.
const ARTICLES: Article[] = [
    { id: 'connect', area: 'Numbers', title: 'Connect a WhatsApp number', summary: 'Link your phone as a device; nothing is installed on it.', steps: ['Open Numbers and click Connect number.', 'Scan the QR code from WhatsApp → Linked devices, or choose Pairing code and enter the 8 characters.', 'Keep the phone online for the first few minutes while chats sync.'], href: '/numbers' },
    { id: 'health', area: 'Numbers', title: 'Keep a number healthy', summary: 'New numbers need gentle sending to avoid bans.', steps: ['Set hourly and daily caps on the number card.', 'Use Warm-up under Number tools for new numbers.', 'Watch the health ring: it drops when many messages fail or people block you.'], href: '/numbers' },
    { id: 'import', area: 'Contacts', title: 'Import contacts', summary: 'Upload CSV or Excel and map the columns.', steps: ['Open Contacts → Import.', 'Upload the file and match columns to name, phone, email and custom fields.', 'Choose tags for everyone in the file and start. You get a notice when it finishes.'], href: '/contacts/import' },
    { id: 'segments', area: 'Contacts', title: 'Tags, segments and opt-outs', summary: 'Group people and respect those who said stop.', steps: ['Add tags from a contact or in bulk from the list.', 'Save a filter as a segment to reuse it in campaigns.', 'Anyone who replies STOP is opted out and never messaged again.'], href: '/contacts/segments' },
    { id: 'templates', area: 'Templates', title: 'Write a template', summary: 'Reusable messages with variables and spintax.', steps: ['Open Templates → New template and pick a type.', 'Use {{first_name|there}} for names with a fallback and {Hi|Hello} to vary wording.', 'Check the WhatsApp preview on the right, then save.'], href: '/templates/create' },
    { id: 'quick', area: 'Sending', title: 'Quick Send', summary: 'Send one message to a few people right now.', steps: ['Open Quick Send.', 'Pick a number, paste phone numbers or choose contacts, and write or pick a template.', 'Messages go out with short random delays.'], href: '/quick-send' },
    { id: 'campaigns', area: 'Sending', title: 'Run a campaign', summary: 'Bulk sending that is safe for your numbers.', steps: ['Open Campaigns → New campaign.', 'Choose the audience (tags, segment or pasted list), numbers and template.', 'Set delays, the sending window and batch pauses, then start or schedule it.', 'Watch live progress; pause or resume at any time.'], href: '/campaigns/create' },
    { id: 'inbox', area: 'Live Chat', title: 'Answer chats as a team', summary: 'One shared inbox for every number.', steps: ['Open Live Chat and pick a conversation.', 'Assign it to a teammate, add a label or an internal note.', 'Type / to insert a quick reply; mark it resolved when done.'], href: '/live-chat' },
    { id: 'automation', area: 'Automation', title: 'Auto-replies and scheduling', summary: 'Answer common questions without lifting a finger.', steps: ['Open Automation and choose a number.', 'Turn on welcome and away messages with your business hours.', 'Add keyword replies, scheduled messages and birthday greetings.'], href: '/automation' },
    { id: 'flows', area: 'Automation', title: 'Build a chatbot flow', summary: 'Drag-and-drop menus, questions and hand-off to a human.', steps: ['Open Chatbot flows → New flow, or start from a template.', 'Connect blocks: message, menu, question, condition, webhook, hand-off.', 'Use Test to try it here, then Publish and choose its trigger keywords.'], href: '/flows' },
    { id: 'ai', area: 'AI', title: 'AI replies and knowledge base', summary: 'Let AI answer from your own documents.', steps: ['Open AI assistant and add documents, web pages or FAQs.', 'Turn on AI replies for a number under Automation.', 'Review answers in Live Chat; AI hands off when unsure.'], href: '/ai' },
    { id: 'groups', area: 'Groups', title: 'Work with WhatsApp groups', summary: 'Post to groups and grab their members as contacts.', steps: ['Open Groups and refresh the list for a number.', 'Schedule posts to one or many groups.', 'Export members of groups where you are admin.'], href: '/groups' },
    { id: 'links', area: 'Growth', title: 'Click-to-chat links, QR codes and widgets', summary: 'Let customers start the chat.', steps: ['Open Links & QR and create a link with a pre-filled message.', 'Design a QR code and download it for print.', 'Copy the website widget snippet or share a lead form.'], href: '/links' },
    { id: 'api', area: 'Developer', title: 'API keys and webhooks', summary: 'Connect your own software.', steps: ['Open Developer → API keys and create a key with only the scopes you need.', 'Read the API docs tab for examples in cURL, PHP, Node.js and Python.', 'Add a webhook to receive incoming messages and delivery updates.'], href: '/developer' },
    { id: 'integrations', area: 'Integrations', title: 'Shop and tool integrations', summary: 'WooCommerce, Shopify, Zapier and Google Sheets.', steps: ['Open Integrations and pick your tool.', 'Copy the webhook URL into the tool and set the same secret.', 'Turn on the WhatsApp messages you want for each event.'], href: '/integrations' },
    { id: 'billing', area: 'Billing', title: 'Plans, payments and invoices', summary: 'Pay by UPI, bank transfer or card; download GST invoices.', steps: ['Open Billing and choose a plan, monthly or yearly.', 'Pay online, scan the UPI QR and enter the UTR, or upload a bank receipt.', 'Invoices appear in Payments & invoices once the payment is approved.'], href: '/billing' },
    { id: 'reports', area: 'Reports', title: 'Read your reports', summary: 'Delivery, replies, campaigns and your team.', steps: ['Open Reports and pick a date range.', 'Compare campaigns and see which numbers and sources send most.', 'Download any table as CSV or the whole report as PDF.'], href: '/reports' },
    { id: 'team', area: 'Settings', title: 'Invite your team and set roles', summary: 'Owners, admins and agents.', steps: ['Open Settings → Members and invite by email.', 'Admins manage settings; agents work in Live Chat and contacts.', 'Choose your email and WhatsApp notices in Settings → Notifications.'], href: '/settings/members' },
];

export default function Help() {
    const { t } = useTrans();
    const [q, setQ] = useState('');
    const list = useMemo(
        () =>
            ARTICLES.map((a) => ({ ...a, tTitle: t(a.title), tSummary: t(a.summary), tArea: t(a.area), tSteps: a.steps.map((s) => t(s)) })).filter((a) => {
                const needle = q.trim().toLowerCase();
                return !needle || [a.tTitle, a.tSummary, a.tArea, ...a.tSteps, a.title, a.summary].join(' ').toLowerCase().includes(needle);
            }),
        [q, t],
    );

    return (
        <>
            <Head title={t('Help centre')} />
            <PageBody>
                <PageHeader icon={LifeBuoy} tone="emerald" title={t('Help centre')} description={t('Short guides for every part of the app.')} />
                <div className="relative max-w-xl">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search help, e.g. campaign, QR, invoice')} aria-label={t('Search help')} className="pl-9" autoFocus />
                </div>
                {list.length === 0 ? (
                    <EmptyState icon={Search} title={t('No guide matches “:q”', { q })} description={t('Try another word, or contact support from the profile menu.')} />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {list.map((a) => (
                            <article key={a.id} id={a.id} className="flex flex-col gap-2 rounded-2xl border bg-card/80 p-5 shadow-soft">
                                <p className="text-xs font-medium tracking-wide text-brand uppercase">{a.tArea}</p>
                                <h2 className="font-semibold">{a.tTitle}</h2>
                                <p className="text-sm text-muted-foreground">{a.tSummary}</p>
                                <ol className="mt-1 grid list-decimal gap-1 pl-5 text-sm">
                                    {a.tSteps.map((s) => (
                                        <li key={s}>{s}</li>
                                    ))}
                                </ol>
                                <Link href={a.href} className="mt-auto pt-2 text-sm font-medium text-brand">
                                    {t('Open')} →
                                </Link>
                            </article>
                        ))}
                    </div>
                )}
            </PageBody>
        </>
    );
}

Help.layout = { breadcrumbs: [{ title: 'Help centre', href: '/help' }] };
