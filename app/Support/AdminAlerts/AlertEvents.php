<?php

namespace App\Support\AdminAlerts;

/**
 * Every admin alert event: its group (recipients choose groups), which channels it can use and which are on by
 * default, whether it is critical (ignores quiet hours) and its default templates. Templates use {{variables}};
 * empty variables are dropped together with their " · " separator, so short WhatsApp lines stay tidy.
 */
class AlertEvents
{
    public const CHANNELS = ['email', 'whatsapp', 'inapp', 'push'];

    public const GROUPS = ['leads' => 'Leads', 'signups' => 'Sign-ups', 'billing' => 'Payments', 'partners' => 'Partners', 'support' => 'Support', 'safety' => 'Abuse', 'security' => 'Security', 'system' => 'System'];

    private const ALL = ['email', 'whatsapp', 'inapp', 'push'];

    private const NO_WA = ['email', 'inapp', 'push'];

    /**
     * @return array<string, array{label: string, group: string, channels: list<string>, defaults: list<string>, critical?: bool, locked?: list<string>,
     *     whatsapp_note?: string, vars: list<string>, templates: array{subject: string, email: string, whatsapp: string, inapp: string}, sample: array<string, string>}>
     */
    public static function all(): array
    {
        $watch = fn (string $label, string $group, array $defaults, bool $critical, array $channels = self::ALL) => [
            'label' => $label, 'group' => $group, 'channels' => $channels, 'defaults' => $defaults, 'critical' => $critical,
            'vars' => ['icon', 'title', 'detail', 'link'],
            'templates' => ['subject' => '{{icon}}: {{title}}', 'email' => '{{detail}}', 'whatsapp' => "*{{icon}}: {{title}}*\n{{detail}}\n{{link}}", 'inapp' => '{{detail}}'],
            'sample' => ['icon' => '🔴 Critical', 'title' => 'Off-server backup failed', 'detail' => 'Upload to the bucket timed out.', 'link' => 'https://login.msgcrm.in/admin'],
        ];
        $leadSample = ['business' => 'Sharma Clinic', 'city' => 'Thane', 'name' => 'Ravi Sharma', 'business_type' => 'Clinic', 'team' => '2-5 staff', 'phone' => '+91 98765 43210',
            'email' => 'ravi@example.com', 'customers' => '100-500', 'interests' => 'Campaigns, Chatbot', 'message' => 'Need reminders for patients', 'services' => 'Ads, Websites',
            'website' => 'pixelmedia.in', 'reason' => '', 'source' => 'Meta ad "Biz - Never miss a customer" · utm meta / dec-biz', 'result' => 'Qualified', 'plan' => 'Free White-label',
            'clients' => '11-50 clients', 'link' => 'https://login.msgcrm.in/admin/marketing-leads?lead=42'];

        return [
            'lead_qualified' => [
                'label' => 'New qualified demo lead', 'group' => 'leads', 'channels' => self::ALL, 'defaults' => self::ALL, 'full_details' => true,
                'vars' => ['business', 'city', 'name', 'business_type', 'team', 'customers', 'interests', 'message', 'phone', 'email', 'source', 'result', 'reason', 'link'],
                'templates' => [
                    'subject' => 'New lead: {{business}} ({{city}}) – {{result}}',
                    'email' => '{{name}} from {{business}} asked for a demo.',
                    'whatsapp' => "✅ *New demo lead*\n*Business:* {{business}} ({{business_type}})\n*Name:* {{name}}\n*Phone:* {{phone}}\n*Email:* {{email}}\n*City:* {{city}}\n*Team size:* {{team}}\n*Customers/month:* {{customers}}\n*Interests:* {{interests}}\n*Message:* {{message}}\n*Qualification:* {{result}}{{reason}}\n*Source:* {{source}}\n{{link}}",
                    'inapp' => '{{name}} · {{business_type}} · {{city}} · {{source}}',
                ],
                'sample' => $leadSample,
            ],
            'partner_application' => [
                'label' => 'New partner application', 'group' => 'leads', 'channels' => self::ALL, 'defaults' => self::ALL, 'full_details' => true,
                'vars' => ['business', 'city', 'name', 'business_type', 'team', 'plan', 'clients', 'services', 'website', 'phone', 'email', 'source', 'result', 'reason', 'link'],
                'templates' => [
                    'subject' => 'New partner application: {{business}} ({{city}}) – {{result}}',
                    'email' => '{{name}} from {{business}} applied to the partner programme.',
                    'whatsapp' => "🤝 *New partner application*\n*Business:* {{business}} ({{business_type}})\n*Name:* {{name}}\n*Phone:* {{phone}}\n*Email:* {{email}}\n*City:* {{city}}\n*Team size:* {{team}}\n*Clients:* {{clients}}\n*Services:* {{services}}\n*Partner plan:* {{plan}}\n*Website:* {{website}}\n*Qualification:* {{result}}{{reason}}\n*Source:* {{source}}\n{{link}}",
                    'inapp' => '{{name}} · {{plan}} · {{city}}',
                ],
                'sample' => $leadSample,
            ],
            'followup_reply' => [
                'label' => 'Follow-up reply (a lead or customer answered a follow-up)', 'group' => 'leads', 'channels' => self::ALL, 'defaults' => self::ALL,
                'vars' => ['name', 'business', 'text', 'link'],
                'templates' => ['subject' => 'Follow-up reply from {{name}} ({{business}})', 'email' => '{{name}} ({{business}}) replied to a follow-up: "{{text}}". Automatic follow-ups to them have stopped.', 'whatsapp' => "Follow-up reply 💬 {{name}} · {{business}}\n{{text}}\n{{link}}", 'inapp' => '{{text}}'],
                'sample' => ['name' => 'Ravi Sharma', 'business' => 'Sharma Clinic', 'text' => 'Yes, please share the pricing', 'link' => 'https://login.msgcrm.in/admin/followups'],
            ],
            'followups_digest' => [
                'label' => 'Follow-ups due today (daily summary at 9:30 IST)', 'group' => 'leads', 'channels' => ['email'], 'defaults' => ['email'],
                'vars' => ['count', 'date', 'link'],
                'templates' => ['subject' => 'Follow-ups due today: {{count}} people ({{date}})', 'email' => '{{count}} people need a follow-up today. Open Follow-ups to send them a message.', 'whatsapp' => '', 'inapp' => ''],
                'sample' => ['count' => '12', 'date' => '3 Dec 2026', 'link' => 'https://login.msgcrm.in/admin/followups'],
            ],
            'lead_not_fit_digest' => [
                'label' => 'Not-fit leads (daily summary at 9:00 IST)', 'group' => 'leads', 'channels' => ['email'], 'defaults' => ['email'],
                'vars' => ['count', 'date', 'link'],
                'templates' => ['subject' => 'Not-fit leads: {{count}} on {{date}}', 'email' => '{{count}} leads were saved as "not a fit" in the last 24 hours. No contact, deal or alert was made for them.', 'whatsapp' => '', 'inapp' => ''],
                'sample' => ['count' => '4', 'date' => '3 Dec 2026', 'link' => 'https://login.msgcrm.in/admin/marketing-leads?status=not_fit'],
            ],
            'signup' => [
                'label' => 'New sign-up (account registered)', 'group' => 'signups', 'channels' => self::ALL, 'defaults' => self::ALL, 'full_details' => true,
                'vars' => ['name', 'email', 'verified', 'phone', 'wa_link', 'workspace', 'plan', 'trial_end', 'ref', 'source', 'country', 'time', 'link'],
                'templates' => [
                    'subject' => 'New sign-up: {{name}} ({{workspace}})',
                    'email' => '{{name}} created an account.',
                    'whatsapp' => "🎉 *New sign-up*\n*Name:* {{name}}\n*Phone:* {{phone}} {{wa_link}}\n*Email:* {{email}} (verified: {{verified}})\n*Workspace:* {{workspace}}\n*Plan:* {{plan}}\n*Trial ends:* {{trial_end}}\n*Source:* {{source}}\n*Country:* {{country}}\n*Signed up:* {{time}}\n{{link}}",
                    'inapp' => '{{email}} · {{plan}} · {{source}}',
                ],
                'sample' => ['name' => 'Ravi Sharma', 'email' => 'ravi@example.com', 'verified' => 'no', 'phone' => '+91 98765 43210', 'wa_link' => 'wa.me/919876543210', 'workspace' => "Ravi's workspace",
                    'plan' => 'Premium (trial)', 'trial_end' => '8 Dec 2026, 3:45 PM', 'ref' => 'Partner: Pixel Media (PXM4K2QR)', 'source' => 'Meta ad "Biz - Never miss a customer"',
                    'country' => 'India (+91)', 'time' => '6 Dec 2026, 3:45 PM IST', 'link' => 'https://login.msgcrm.in/admin/users/12'],
            ],
            'signup_milestone' => [
                'label' => 'Sign-up e-mail verified / first number connected', 'group' => 'signups', 'channels' => self::ALL, 'defaults' => self::NO_WA,
                'vars' => ['milestone', 'name', 'email', 'workspace', 'link'],
                'templates' => ['subject' => '{{milestone}}: {{name}} ({{workspace}})', 'email' => '{{name}} ({{email}}): {{milestone}}.', 'whatsapp' => "{{milestone}} ✅ {{name}} · {{workspace}}\n{{link}}", 'inapp' => '{{email}} · {{workspace}}'],
                'sample' => ['milestone' => 'First number connected', 'name' => 'Ravi Sharma', 'email' => 'ravi@example.com', 'workspace' => "Ravi's workspace", 'link' => 'https://login.msgcrm.in/admin/workspaces/12'],
            ],
            'trial_ended_digest' => [
                'label' => 'Trials ended without payment (daily summary at 9:30 IST)', 'group' => 'signups', 'channels' => self::ALL, 'defaults' => ['email', 'whatsapp', 'inapp'], 'full_details' => true,
                'vars' => ['count', 'date', 'list', 'link'],
                'templates' => ['subject' => 'Trials ended without payment: {{count}} ({{date}})', 'email' => '{{count}} trials ended in the last 24 hours without a payment.',
                    'whatsapp' => "⏰ *Trials ended without payment: {{count}}*\n{{list}}\n{{link}}", 'inapp' => '{{count}} trials ended without payment'],
                'sample' => ['count' => '2', 'date' => '6 Dec 2026', 'list' => "• Ravi Sharma · +91 98765 43210 · Premium\n• Anita Rao · +91 99887 76655 · Starter", 'link' => 'https://login.msgcrm.in/admin/followups?stages[]=trial_ended'],
            ],
            'payment_received' => [
                'label' => 'First payment / new subscription', 'group' => 'billing', 'channels' => self::ALL, 'defaults' => self::ALL, 'full_details' => true,
                'vars' => ['kind', 'amount', 'what', 'workspace', 'customer', 'phone', 'email', 'method', 'invoice', 'link'],
                'templates' => ['subject' => '{{kind}}: {{amount}} from {{workspace}}', 'email' => '{{workspace}} paid {{amount}} for {{what}} by {{method}}.',
                    'whatsapp' => "💰 *{{kind}}*\n*Customer:* {{customer}}\n*Phone:* {{phone}}\n*Email:* {{email}}\n*Workspace:* {{workspace}}\n*Plan:* {{what}}\n*Amount:* {{amount}} (incl. GST)\n*Method:* {{method}}\n*Invoice:* {{invoice}}\n{{link}}", 'inapp' => '{{what}} · {{method}}'],
                'sample' => ['kind' => 'First payment', 'amount' => '₹706.82', 'what' => 'Starter (monthly)', 'workspace' => 'Sharma Clinic', 'customer' => 'Ravi Sharma', 'phone' => '+91 98765 43210',
                    'email' => 'ravi@example.com', 'method' => 'RAZORPAY', 'invoice' => 'INV-2026-0042', 'link' => 'https://login.msgcrm.in/admin/payments'],
            ],
            'payment_attention' => [
                'label' => 'Payment failed / manual payment awaiting approval', 'group' => 'billing', 'channels' => self::ALL, 'defaults' => self::ALL, 'full_details' => true,
                'vars' => ['state', 'amount', 'what', 'workspace', 'customer', 'phone', 'email', 'method', 'invoice', 'reason', 'link'],
                'templates' => ['subject' => '{{state}}: {{amount}} from {{workspace}}', 'email' => '{{state}}: {{amount}} for {{what}} ({{method}}). {{reason}}',
                    'whatsapp' => "⚠️ *{{state}}*\n*Customer:* {{customer}}\n*Phone:* {{phone}}\n*Email:* {{email}}\n*Workspace:* {{workspace}}\n*Plan:* {{what}}\n*Amount:* {{amount}} (incl. GST)\n*Method:* {{method}}\n*Invoice:* {{invoice}}\n*Note:* {{reason}}\n{{link}}", 'inapp' => '{{what}} · {{method}} · {{reason}}'],
                'sample' => ['state' => 'Payment awaiting approval', 'amount' => '₹706.82', 'what' => 'Starter (monthly)', 'workspace' => 'Sharma Clinic', 'customer' => 'Ravi Sharma', 'phone' => '+91 98765 43210',
                    'email' => 'ravi@example.com', 'method' => 'UPI', 'invoice' => 'issued on approval', 'reason' => 'UTR 4123…', 'link' => 'https://login.msgcrm.in/admin/payments'],
            ],
            'subscription_ended' => [
                'label' => 'Subscription expired / cancelled', 'group' => 'billing', 'channels' => self::ALL, 'defaults' => self::NO_WA,
                'vars' => ['state', 'plan', 'workspace', 'link'],
                'templates' => ['subject' => '{{state}}: {{workspace}} ({{plan}})', 'email' => "{{workspace}}'s {{plan}} plan: {{state}}. Sending is paused until they renew.", 'whatsapp' => "{{state}} · {{workspace}} · {{plan}}\n{{link}}", 'inapp' => '{{plan}}'],
                'sample' => ['state' => 'Plan expired', 'plan' => 'Starter', 'workspace' => 'Sharma Clinic', 'link' => 'https://login.msgcrm.in/admin/workspaces/12'],
            ],
            'refund_marked' => [
                'label' => 'Refund marked', 'group' => 'billing', 'channels' => self::ALL, 'defaults' => self::NO_WA,
                'vars' => ['amount', 'workspace', 'by', 'link'],
                'templates' => ['subject' => 'Refund marked: {{amount}} for {{workspace}}', 'email' => '{{by}} marked payment of {{amount}} from {{workspace}} as refunded.', 'whatsapp' => "Refund · {{amount}} · {{workspace}}\n{{link}}", 'inapp' => 'by {{by}}'],
                'sample' => ['amount' => '₹1,179', 'workspace' => 'Sharma Clinic', 'by' => 'Admin', 'link' => 'https://login.msgcrm.in/admin/payments'],
            ],
            'partner_charge_paid' => [
                'label' => 'Partner fee or wholesale charge paid', 'group' => 'partners', 'channels' => self::ALL, 'defaults' => self::ALL,
                'vars' => ['partner', 'amount', 'what', 'link'],
                'templates' => ['subject' => 'Partner paid: {{amount}} from {{partner}}', 'email' => '{{partner}} paid {{amount}}: {{what}}.', 'whatsapp' => "Partner paid 💰 {{amount}} · {{partner}} · {{what}}\n{{link}}", 'inapp' => '{{what}}'],
                'sample' => ['partner' => 'Pixel Media', 'amount' => '₹29,499', 'what' => 'Paid White-label partner fee', 'link' => 'https://login.msgcrm.in/admin/partners'],
            ],
            'partner_payout' => [
                'label' => 'Partner payout requested', 'group' => 'partners', 'channels' => self::ALL, 'defaults' => self::ALL,
                'vars' => ['partner', 'amount', 'method', 'link'],
                'templates' => ['subject' => 'Payout requested: {{amount}} by {{partner}}', 'email' => '{{partner}} asked for a payout of {{amount}} by {{method}}.', 'whatsapp' => "Payout request · {{amount}} · {{partner}} · {{method}}\n{{link}}", 'inapp' => '{{method}}'],
                'sample' => ['partner' => 'Pixel Media', 'amount' => '₹2,400', 'method' => 'UPI', 'link' => 'https://login.msgcrm.in/admin/partners?tab=payouts'],
            ],
            'partner_warning' => [
                'label' => 'Partner condition warning / domain sleeping', 'group' => 'partners', 'channels' => self::ALL, 'defaults' => self::NO_WA,
                'vars' => ['partner', 'state', 'reason', 'link'],
                'templates' => ['subject' => '{{state}}: {{partner}}', 'email' => '{{partner}}: {{state}}. {{reason}}', 'whatsapp' => "{{state}} · {{partner}}\n{{link}}", 'inapp' => '{{reason}}'],
                'sample' => ['partner' => 'Pixel Media', 'state' => 'Partner condition missed', 'reason' => 'No live paid customer', 'link' => 'https://login.msgcrm.in/admin/partners'],
            ],
            'ticket_new' => [
                'label' => 'New support ticket', 'group' => 'support', 'channels' => self::ALL, 'defaults' => self::ALL, 'whatsapp_note' => 'urgent only',
                'vars' => ['ref', 'subject', 'priority', 'workspace', 'name', 'link'],
                'templates' => ['subject' => 'New ticket {{ref}} ({{priority}}): {{subject}}', 'email' => '{{name}} ({{workspace}}) opened a {{priority}} ticket.', 'whatsapp' => "Urgent ticket 🆘 {{ref}} · {{subject}} · {{workspace}}\n{{link}}", 'inapp' => '{{priority}} · {{workspace}}'],
                'sample' => ['ref' => 'T-1042', 'subject' => 'Number keeps disconnecting', 'priority' => 'urgent', 'workspace' => 'Sharma Clinic', 'name' => 'Ravi Sharma', 'link' => 'https://login.msgcrm.in/admin/tickets/1042'],
            ],
            'ticket_updated' => [
                'label' => 'Support ticket reply / status change', 'group' => 'support', 'channels' => self::ALL, 'defaults' => self::ALL,
                'vars' => ['ref', 'subject', 'what', 'status', 'by', 'workspace', 'link'],
                'templates' => ['subject' => 'Ticket {{ref}}: {{what}} ({{status}})', 'email' => '{{by}} · {{workspace}}: {{subject}}. Status: {{status}}.', 'whatsapp' => "Ticket {{ref}} · {{what}} · {{status}}\n{{subject}} · {{workspace}}\n{{link}}", 'inapp' => '{{what}} · {{status}} · {{workspace}}'],
                'sample' => ['ref' => 'T-1042', 'subject' => 'Number keeps disconnecting', 'what' => 'Reply sent', 'status' => 'Replied', 'by' => 'Asha (MsgCRM)', 'workspace' => 'Sharma Clinic', 'link' => 'https://login.msgcrm.in/admin/tickets/1042'],
            ],
            'abuse' => [
                'label' => 'Abuse report', 'group' => 'safety', 'channels' => self::ALL, 'defaults' => self::ALL,
                'vars' => ['workspace', 'signals', 'link'],
                'templates' => ['subject' => 'Abuse signals: {{workspace}}', 'email' => '{{workspace}} was flagged: {{signals}}. Review it under Admin → Abuse & safety.', 'whatsapp' => "Abuse ⚠️ {{workspace}} · {{signals}}\n{{link}}", 'inapp' => '{{signals}}'],
                'sample' => ['workspace' => 'Sharma Clinic', 'signals' => '34% failed, 12 opt-outs', 'link' => 'https://login.msgcrm.in/admin/abuse'],
            ],
            'capacity' => [
                'label' => 'Capacity 80% / 100% of live WhatsApp sessions', 'group' => 'system', 'channels' => self::ALL, 'defaults' => self::ALL,
                'vars' => ['title', 'detail', 'link'],
                'templates' => ['subject' => '{{title}}', 'email' => '{{detail}}', 'whatsapp' => "{{title}}\n{{link}}", 'inapp' => '{{detail}}'],
                'sample' => ['title' => 'WhatsApp capacity at 80%: 16/20 live sessions', 'detail' => 'Plan more memory or raise the limit before it is full.', 'link' => 'https://login.msgcrm.in/admin/partners?tab=capacity'],
            ],
            'number_safety_pause' => [
                'label' => 'Number auto-paused by the Safety Shield', 'group' => 'safety', 'channels' => self::ALL, 'defaults' => self::ALL, 'full_details' => true,
                'vars' => ['number', 'workspace', 'reason', 'campaigns', 'at', 'link'],
                'templates' => [
                    'subject' => 'Number auto-paused: {{number}} ({{workspace}})',
                    'email' => '{{number}} in {{workspace}} was paused at {{at}}. {{reason}}',
                    'whatsapp' => "🛡️ *Number auto-paused*\n*Number:* {{number}}\n*Workspace:* {{workspace}}\n*Reason:* {{reason}}\n*Campaigns paused:* {{campaigns}}\n*At:* {{at}}\n{{link}}",
                    'inapp' => '{{number}} · {{workspace}} · {{reason}}',
                ],
                'sample' => ['number' => 'Sales (+91 98765 43210)', 'workspace' => 'Sharma Clinic', 'reason' => 'Too many messages failed (over 10% of the last 50).', 'campaigns' => 'Diwali offer', 'at' => '8 Dec 2026, 11:16 AM IST', 'link' => 'https://login.msgcrm.in/admin/workspaces/12'],
            ],
            'qr_not_scanned' => [
                'label' => 'New number added but QR not scanned (30 min)', 'group' => 'signups', 'channels' => self::ALL, 'defaults' => self::ALL, 'full_details' => true,
                'vars' => ['name', 'phone', 'wa_link', 'email', 'workspace', 'number', 'added', 'link'],
                'templates' => [
                    'subject' => 'New number added but QR not scanned: {{name}} ({{workspace}})',
                    'email' => '{{name}} added a WhatsApp number {{added}} and has not scanned the QR code yet. Help them on WhatsApp.',
                    'whatsapp' => "📵 *New number added but QR not scanned*\n*Name:* {{name}}\n*Phone:* {{phone}} {{wa_link}}\n*Email:* {{email}}\n*Workspace:* {{workspace}}\n*Number:* {{number}}\n*Added:* {{added}}\n{{link}}",
                    'inapp' => '{{name}} · {{workspace}} · added {{added}}',
                ],
                'sample' => ['name' => 'Ravi Sharma', 'phone' => '+91 98765 43210', 'wa_link' => 'wa.me/919876543210', 'email' => 'ravi@example.com', 'workspace' => 'Sharma Clinic', 'number' => 'Clinic WhatsApp', 'added' => '7 Dec 2026, 11:13 PM IST (32 min ago)', 'link' => 'https://login.msgcrm.in/admin/workspaces/12'],
            ],
            // Security (App\Support\Security): brute force / reset floods, firewall bans, admin sign-ins from a new device or country.
            'security_attack_started' => [
                'label' => 'Attack in progress (over 50 blocked attempts in 10 minutes)', 'group' => 'security', 'channels' => self::ALL, 'defaults' => self::ALL, 'critical' => true,
                'vars' => ['count', 'kinds', 'countries', 'status', 'link'],
                'templates' => [
                    'subject' => '🛡️ Security: attack in progress ({{count}} blocked in 10 min)',
                    'email' => '{{count}} attempts were blocked in the last 10 minutes ({{kinds}}). Top countries: {{countries}}. {{status}} You get at most one update every 6 hours while it continues, and a message when it stops.',
                    'whatsapp' => "🛡️ *Security: attack in progress*\n*Blocked (10 min):* {{count}}\n*What:* {{kinds}}\n*From:* {{countries}}\n{{status}}\n{{link}}",
                    'inapp' => '{{count}} blocked in 10 min: {{kinds}}',
                ],
                'sample' => ['count' => '184', 'kinds' => 'failed sign-ins 120, Turnstile failures 40, blocklisted IPs 24', 'countries' => 'US 150, RU 20', 'status' => 'Everything was blocked; no action is needed unless a notice says otherwise.', 'link' => 'https://login.msgcrm.in/admin/security'],
            ],
            'security_attack_update' => [
                'label' => 'Attack still in progress (at most every 6 hours)', 'group' => 'security', 'channels' => self::ALL, 'defaults' => ['email', 'whatsapp', 'inapp'],
                'vars' => ['since', 'total', 'count', 'kinds', 'link'],
                'templates' => [
                    'subject' => '🛡️ Security: attack still in progress since {{since}}',
                    'email' => 'Still going since {{since}}: {{total}} attempts blocked so far, {{count}} in the last 10 minutes ({{kinds}}).',
                    'whatsapp' => "🛡️ *Security: attack still in progress*\n*Since:* {{since}}\n*Blocked so far:* {{total}}\n*Last 10 min:* {{count}} ({{kinds}})\n{{link}}",
                    'inapp' => 'Since {{since}}: {{total}} blocked',
                ],
                'sample' => ['since' => '2 Jan, 3:10 AM IST', 'total' => '12,480', 'count' => '96', 'kinds' => 'failed sign-ins 80, API refused 16', 'link' => 'https://login.msgcrm.in/admin/security'],
            ],
            'security_attack_stopped' => [
                'label' => 'Attack stopped (2 quiet hours)', 'group' => 'security', 'channels' => self::ALL, 'defaults' => ['email', 'whatsapp', 'inapp'],
                'vars' => ['since', 'until', 'total', 'peak', 'link'],
                'templates' => [
                    'subject' => '✅ Security: attack stopped',
                    'email' => 'The attack that started {{since}} stopped around {{until}}. {{total}} attempts were blocked (peak {{peak}} in 10 minutes).',
                    'whatsapp' => "✅ *Security: attack stopped*\n*From:* {{since}}\n*To:* {{until}}\n*Blocked:* {{total}} (peak {{peak}} / 10 min)",
                    'inapp' => 'Stopped: {{total}} blocked',
                ],
                'sample' => ['since' => '2 Jan, 3:10 AM IST', 'until' => '2 Jan, 5:40 AM IST', 'total' => '12,480', 'peak' => '420', 'link' => 'https://login.msgcrm.in/admin/security'],
            ],
            'security_daily_summary' => [
                'label' => 'Daily security summary (9:00 AM IST)', 'group' => 'security', 'channels' => self::ALL, 'defaults' => ['email', 'whatsapp'],
                'vars' => ['day', 'headline', 'summary', 'link'],
                'templates' => [
                    'subject' => '🛡️ Security summary {{day}}: {{headline}}',
                    'email' => '{{summary}}',
                    'whatsapp' => "🛡️ *Security summary {{day}}*\n{{summary}}\n{{link}}",
                    'inapp' => '{{headline}}',
                ],
                'sample' => ['day' => '1 Jan', 'headline' => 'All quiet', 'summary' => "Blocked attempts: 12\nNew bans: 0\nSign-ups: 3 real, 0 blocked\nNothing needs you.", 'link' => 'https://login.msgcrm.in/admin/security'],
            ],
            'security_suspended_login' => [
                'label' => 'Correct password for a suspended account', 'group' => 'security', 'channels' => self::ALL, 'defaults' => self::ALL, 'critical' => true,
                'vars' => ['name', 'email', 'ip', 'country', 'link'],
                'templates' => [
                    'subject' => '🛡️ Security: sign-in attempt on suspended account {{email}}',
                    'email' => 'Someone entered the right password for the suspended account {{name}} ({{email}}) from {{ip}} ({{country}}). The sign-in was refused. Consider resetting its password.',
                    'whatsapp' => "🛡️ *Security: suspended account sign-in*\n*Account:* {{name}} ({{email}})\n*From:* {{ip}} ({{country}})\nRefused.\n{{link}}",
                    'inapp' => '{{email}} from {{ip}} ({{country}})',
                ],
                'sample' => ['name' => 'Artex Probe', 'email' => 'probe@example.com', 'ip' => '203.0.113.9', 'country' => 'US', 'link' => 'https://login.msgcrm.in/admin/users/209'],
            ],
            'security_new_admin' => [
                'label' => 'New admin user', 'group' => 'security', 'channels' => self::ALL, 'defaults' => self::ALL, 'critical' => true,
                'vars' => ['name', 'email', 'role', 'by', 'link'],
                'templates' => [
                    'subject' => '🛡️ Security: new admin {{email}}',
                    'email' => '{{name}} ({{email}}) became an admin ({{role}}), by {{by}}. If you did not expect this, remove the role now.',
                    'whatsapp' => "🛡️ *Security: new admin*\n*Who:* {{name}} ({{email}})\n*Role:* {{role}}\n*By:* {{by}}\n{{link}}",
                    'inapp' => '{{email}} · {{role}}',
                ],
                'sample' => ['name' => 'Priya', 'email' => 'priya@example.com', 'role' => 'Super admin', 'by' => 'Admin (admin@example.com)', 'link' => 'https://login.msgcrm.in/admin/users/12'],
            ],
            'security_new_account_key' => [
                'label' => 'API key created on a new account (under 7 days old)', 'group' => 'security', 'channels' => self::ALL, 'defaults' => self::ALL, 'critical' => true,
                'vars' => ['name', 'email', 'workspace', 'age', 'scopes', 'ip', 'link'],
                'templates' => [
                    'subject' => '🛡️ Security: API key on a new account ({{email}})',
                    'email' => '{{name}} ({{email}}) created an API key in "{{workspace}}" (account created {{age}}) from {{ip}}. Scopes: {{scopes}}.',
                    'whatsapp' => "🛡️ *Security: API key on a new account*\n*User:* {{name}} ({{email}})\n*Workspace:* {{workspace}} ({{age}})\n*Scopes:* {{scopes}}\n*IP:* {{ip}}\n{{link}}",
                    'inapp' => '{{email}} · {{workspace}}',
                ],
                'sample' => ['name' => 'Artex Probe', 'email' => 'probe@example.com', 'workspace' => "Artex Probe's workspace", 'age' => '1 hour ago', 'scopes' => 'messages.send, contacts.read', 'ip' => '203.0.113.9', 'link' => 'https://login.msgcrm.in/admin/workspaces/107'],
            ],
            'security_admin_email_changed' => [
                'label' => 'Email changed on an admin account', 'group' => 'security', 'channels' => self::ALL, 'defaults' => self::ALL, 'critical' => true,
                'vars' => ['name', 'old', 'new', 'by', 'ip', 'link'],
                'templates' => [
                    'subject' => '🛡️ Security: admin email changed ({{name}})',
                    'email' => 'The admin account {{name}} changed its email from {{old}} to {{new}} (by {{by}}, IP {{ip}}). If this was not expected, take the account back now.',
                    'whatsapp' => "🛡️ *Security: admin email changed*\n*Admin:* {{name}}\n*From:* {{old}}\n*To:* {{new}}\n*By:* {{by}} · {{ip}}\n{{link}}",
                    'inapp' => '{{old}} → {{new}}',
                ],
                'sample' => ['name' => 'Priya', 'old' => 'priya@example.com', 'new' => 'priya@other.example', 'by' => 'Priya (priya@example.com)', 'ip' => '203.0.113.9', 'link' => 'https://login.msgcrm.in/admin/users/12'],
            ],
            'security_admin_login' => [
                'label' => 'Admin sign-in from a new device or country', 'group' => 'security', 'channels' => self::ALL, 'defaults' => self::ALL, 'critical' => true,
                'vars' => ['name', 'email', 'why', 'device', 'country', 'ip', 'link'],
                'templates' => [
                    'subject' => '🛡️ Security: admin sign-in from {{why}} ({{name}})',
                    'email' => '{{name}} ({{email}}) signed in to the admin account from {{why}}: {{device}}, {{country}}, IP {{ip}}. If this was not them, reset the password and sign out all sessions.',
                    'whatsapp' => "🛡️ *Security: admin sign-in from {{why}}*\n*Admin:* {{name}} ({{email}})\n*Device:* {{device}}\n*Country:* {{country}} · {{ip}}\n{{link}}",
                    'inapp' => '{{name}}: {{device}}, {{country}} ({{ip}})',
                ],
                'sample' => ['name' => 'Priya', 'email' => 'priya@example.com', 'why' => 'a new device', 'device' => 'Firefox on Windows', 'country' => 'IN', 'ip' => '203.0.113.9', 'link' => 'https://login.msgcrm.in/admin/users/1'],
            ],
            'sender_disconnected' => [
                'label' => 'Alert sender number disconnected', 'group' => 'system', 'channels' => self::NO_WA, 'defaults' => self::NO_WA, 'critical' => true, 'locked' => ['email'],
                'vars' => ['number', 'detail', 'link'],
                'templates' => ['subject' => '🔴 Alert sender number disconnected: {{number}}', 'email' => '{{detail}} WhatsApp alerts are sent by e-mail until it is reconnected.', 'whatsapp' => '', 'inapp' => '{{detail}}'],
                'sample' => ['number' => '+91 91523 46237', 'detail' => 'The number is not connected.', 'link' => 'https://login.msgcrm.in/admin/admin-alerts'],
            ],
            'sender_silent' => $watch('Platform number connected but not working (probe failed twice, no delivery receipts, decrypt errors)', 'system', self::ALL, true),
            'backup_failed' => $watch('Backup failed', 'system', self::ALL, true),
            'ssl' => $watch('SSL renewal failed / certificate expiring in 7 days', 'system', self::NO_WA, false),
            'queue_failures' => $watch('Queue failures (more than 10 failed jobs in 15 min)', 'system', self::ALL, true),
            'resources' => $watch('RAM or disk over 90%', 'system', self::ALL, true),
            'platform_down' => $watch('Site, API, engine or queue down', 'system', self::ALL, true),
            'numbers_down' => $watch('Customer number disconnected for long', 'system', self::NO_WA, false),
            'interactive_text_mode' => $watch('Interactive messages switched to text menus on a number (3 native failures in a row)', 'system', self::NO_WA, false),
        ];
    }

    /** @return array<string, mixed> */
    public static function get(string $event): array
    {
        return self::all()[$event] ?? throw new \InvalidArgumentException("Unknown admin alert event {$event}");
    }

    public static function critical(string $event): bool
    {
        return (bool) (self::all()[$event]['critical'] ?? false);
    }
}
