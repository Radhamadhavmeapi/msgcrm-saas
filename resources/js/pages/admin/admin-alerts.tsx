import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    BellRing,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    FileText,
    ListChecks,
    Mail,
    Moon,
    Plus,
    RotateCcw,
    ScrollText,
    Send,
    Settings2,
    Smartphone,
    Trash2,
    Users,
    XCircle,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { Fragment, useMemo, useRef, useState } from 'react';
import { useAsk } from '@/components/admin/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Channel = 'email' | 'whatsapp' | 'inapp' | 'push';
type TemplateField = 'subject' | 'email' | 'whatsapp' | 'inapp';
type Templates = Record<TemplateField, string>;
type SettingValue = string | number | boolean | null;
type WaNumber = {
    id: number;
    name: string | null;
    phone: string | null;
    status: string;
    workspace: string | null;
};
type Recipient = {
    id: number;
    channel: 'email' | 'whatsapp';
    address: string;
    label: string | null;
    enabled: boolean;
    groups: string[] | null;
};
type AlertEvent = {
    key: string;
    label: string;
    group: string;
    channels: Channel[];
    defaults: Channel[];
    locked: Channel[];
    critical: boolean;
    whatsapp_note: string | null;
    vars: string[];
    templates: Templates;
    default_templates: Templates;
    sample: Record<string, string>;
};
type Delivery = {
    id: number;
    event: string;
    channel: Channel;
    recipient: string;
    status: 'queued' | 'sent' | 'failed' | 'bundled' | 'fallback' | 'skipped';
    subject: string | null;
    body: string | null;
    error: string | null;
    attempts: number;
    critical: boolean;
    send_after: string | null;
    sent_at: string | null;
    created_at: string;
    bundle_id: number | string | null;
};
type TestResult = {
    channel: 'email' | 'whatsapp';
    ok: boolean;
    message: string;
    results: {
        recipient: string;
        status: string;
        error: string | null;
        message_id?: string | null;
        from?: string | null;
    }[];
};
type PlatformNumber = {
    id: number;
    name: string | null;
    phone: string | null;
    label: string;
    status: string;
};
type Props = {
    tab: 'setup' | 'events' | 'templates' | 'log';
    settings: Record<string, SettingValue>;
    numbers: WaNumber[];
    sender: { id: number; phone: string | null; status: string } | null;
    fallback: PlatformNumber | null;
    active: PlatformNumber | null;
    fromChoices: string[];
    from: { address: string; name: string; reply_to: string | null };
    recipients: Recipient[];
    groups: Record<string, string>;
    events: AlertEvent[];
    matrix: Record<string, Partial<Record<Channel, boolean>>>;
    stats: {
        whatsapp_last_hour: number;
        whatsapp_per_hour: number;
        queued: number;
        failed_7d: number;
        quiet_until: string | null;
    };
    filters: {
        channel?: string | null;
        status?: string | null;
        event?: string | null;
    };
    log: {
        data: Delivery[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    testResult?: TestResult | null;
};

const URL_BASE = '/admin/admin-alerts';
const CHANNELS: Channel[] = ['email', 'whatsapp', 'inapp', 'push'];
const STATUSES = [
    'queued',
    'sent',
    'failed',
    'bundled',
    'fallback',
    'skipped',
] as const;
const TEMPLATE_MAX: Record<TemplateField, number> = {
    subject: 250,
    email: 2000,
    whatsapp: 1000,
    inapp: 300,
};
const str = (v: SettingValue | undefined) =>
    v === null || v === undefined ? '' : String(v);
const showAddress = (channel: string, address: string) =>
    channel === 'whatsapp' ? `+${address.replace(/^\+/, '')}` : address;

/** Same rule as AdminAlerts::render(): fill {{vars}}, then drop empty " · " parts and leftovers like "()". */
export function renderTemplate(
    template: string,
    vars: Record<string, string>,
): string {
    const text = template.replace(
        /\{\{\s*([a-z0-9_]+)\s*\}\}/gi,
        (_, name: string) => String(vars[name] ?? '').trim(),
    );
    const lines = text.split('\n').map((line) => {
        const parts = line
            .split(' · ')
            .map((p) => p.trim())
            .filter((p) => p !== '' && !/^(Ph|from|·|,)$/u.test(p));
        let out = parts.join(' · ');
        out = out
            .replace(/\(\s*\)/gu, '')
            .replace(/\s+,/gu, ',')
            .replace(/,\s*(?=·|$|–|-)/gu, ' ')
            .replace(/\s{2,}/gu, ' ')
            .replace(/\s+–\s*$/u, '')
            .replace(/:\s*$/u, '');

        return out.replace(/^[ ,]+|[ ,]+$/g, '');
    });

    return lines
        .join('\n')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}

/** WhatsApp-style *bold* in the preview bubble. */
function WaText({ text }: { text: string }) {
    return (
        <>
            {text
                .split(/(\*[^*\n]+\*)/g)
                .map((part, i) =>
                    /^\*[^*\n]+\*$/.test(part) ? (
                        <strong key={i}>{part.slice(1, -1)}</strong>
                    ) : (
                        <Fragment key={i}>{part}</Fragment>
                    ),
                )}
        </>
    );
}

function Card({
    title,
    description,
    icon: Icon,
    children,
    footer,
    onSubmit,
}: {
    title: string;
    description?: ReactNode;
    icon?: typeof Mail;
    children: ReactNode;
    footer?: ReactNode;
    onSubmit?: (e: FormEvent) => void;
}) {
    const Tag = onSubmit ? 'form' : 'section';

    return (
        <Tag
            onSubmit={onSubmit}
            className="rounded-2xl border bg-card/80 shadow-soft backdrop-blur-sm"
        >
            <div className="flex items-start gap-3 border-b px-5 py-4">
                {Icon && (
                    <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                        <Icon className="size-4" />
                    </div>
                )}
                <div>
                    <h2 className="font-semibold">{title}</h2>
                    {description && (
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
            </div>
            <div className="grid gap-5 p-5">{children}</div>
            {footer && (
                <div className="flex flex-wrap items-center justify-end gap-2 border-t px-5 py-3">
                    {footer}
                </div>
            )}
        </Tag>
    );
}

function Field({
    label,
    hint,
    error,
    children,
    htmlFor,
}: {
    label: ReactNode;
    hint?: ReactNode;
    error?: string;
    children: ReactNode;
    htmlFor?: string;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function Toggle({
    label,
    hint,
    checked,
    onChange,
}: {
    label: string;
    hint?: string;
    checked: boolean;
    onChange: (v: boolean) => void;
}) {
    return (
        <label className="flex cursor-pointer items-start justify-between gap-4 rounded-xl border bg-surface/50 p-4">
            <span className="grid gap-0.5">
                <span className="text-sm font-medium">{label}</span>
                {hint && (
                    <span className="text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </span>
            <Switch checked={checked} onCheckedChange={onChange} />
        </label>
    );
}

function useLabels() {
    const { t, locale } = useTrans();
    const channel: Record<Channel, string> = {
        email: t('E-mail'),
        whatsapp: t('WhatsApp'),
        inapp: t('In-app bell'),
        push: t('Browser push'),
    };
    const status: Record<string, string> = {
        queued: t('Queued'),
        sent: t('Sent'),
        failed: t('Failed'),
        bundled: t('Bundled'),
        fallback: t('Fallback'),
        skipped: t('Skipped'),
    };
    const fmt = (iso: string) =>
        new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(iso));

    return { t, channel, status, fmt };
}

export default function AdminAlerts(props: Props) {
    const { t } = useTrans();
    const { tab } = props;
    const tabs = [
        { key: 'setup', name: t('Setup'), icon: Settings2 },
        { key: 'events', name: t('Events'), icon: ListChecks },
        { key: 'templates', name: t('Templates'), icon: FileText },
        { key: 'log', name: t('Delivery log'), icon: ScrollText },
    ] as const;

    return (
        <>
            <Head title={t('Admin alerts')} />
            <PageBody>
                <div className="grid gap-6" data-test="admin-alerts-page">
                    <PageHeader
                        icon={BellRing}
                        tone="indigo"
                        title={t('Admin alerts')}
                        description={t(
                            'Who gets told about leads, payments, outages and other platform events, and how.',
                        )}
                    />
                    <nav
                        aria-label={t('Admin alerts sections')}
                        className="flex gap-1 overflow-x-auto rounded-xl border bg-card/60 p-1 sm:w-fit"
                    >
                        {tabs.map((item) => (
                            <button
                                key={item.key}
                                type="button"
                                aria-current={
                                    tab === item.key ? 'page' : undefined
                                }
                                data-active={tab === item.key}
                                onClick={() =>
                                    router.get(
                                        URL_BASE,
                                        { tab: item.key },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    )
                                }
                                className={cn(
                                    'nav-item flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm whitespace-nowrap text-muted-foreground',
                                    tab === item.key &&
                                        'bg-background text-foreground shadow-sm',
                                )}
                            >
                                <item.icon className="size-4" />
                                {item.name}
                            </button>
                        ))}
                    </nav>
                    {tab === 'setup' && (
                        <>
                            <SendersCard {...props} />
                            <RecipientsCard {...props} />
                        </>
                    )}
                    {tab === 'events' && <EventsTab {...props} />}
                    {tab === 'templates' && <TemplatesTab {...props} />}
                    {tab === 'log' && <LogTab {...props} />}
                </div>
            </PageBody>
        </>
    );
}

/* ------------------------------------------------------------------ Setup: senders */

function NumberSelect({
    id,
    value,
    onChange,
    numbers,
    savedId,
    noneLabel,
}: {
    id: string;
    value: string;
    onChange: (v: string) => void;
    numbers: WaNumber[];
    savedId: string;
    noneLabel: string;
}) {
    const { t } = useLabels();

    return (
        <Select
            value={value || '__none'}
            onValueChange={(v) => onChange(v === '__none' ? '' : v)}
        >
            <SelectTrigger id={id}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent className="max-h-72">
                <SelectItem value="__none">{noneLabel}</SelectItem>
                {numbers.map((n) => (
                    <SelectItem
                        key={n.id}
                        value={String(n.id)}
                        // Disconnected numbers can't be picked (one already saved stays shown).
                        disabled={
                            n.status !== 'connected' && String(n.id) !== savedId
                        }
                    >
                        {[
                            n.name,
                            n.phone ? `+${n.phone.replace(/^\+/, '')}` : null,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                        {' — '}
                        {n.status === 'connected'
                            ? t('Connected')
                            : t('Not connected')}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function SendersCard({
    settings,
    numbers,
    sender,
    fallback,
    active,
    fromChoices,
    stats,
}: Props) {
    const { t, fmt } = useLabels();
    const form = useForm({
        alerts: {
            enabled:
                settings['alerts.enabled'] === null ||
                settings['alerts.enabled'] === undefined
                    ? true
                    : !!settings['alerts.enabled'],
        },
        admin_alerts: {
            sender_number_id: str(settings['admin_alerts.sender_number_id']),
            fallback_number_id: str(
                settings['admin_alerts.fallback_number_id'],
            ),
            mail_from_name:
                str(settings['admin_alerts.mail_from_name']) || 'MsgCRM Alerts',
            mail_from_address: str(settings['admin_alerts.mail_from_address']),
            mail_reply_to: str(settings['admin_alerts.mail_reply_to']),
            quiet_enabled: !!settings['admin_alerts.quiet_enabled'],
            quiet_start: str(settings['admin_alerts.quiet_start']) || '23:00',
            quiet_end: str(settings['admin_alerts.quiet_end']) || '07:00',
        },
    });
    const errors = form.errors as Record<string, string | undefined>;
    const aa = form.data.admin_alerts;
    const set = <K extends keyof typeof aa>(key: K, value: (typeof aa)[K]) =>
        form.setData((d) => ({
            ...d,
            admin_alerts: { ...d.admin_alerts, [key]: value },
        }));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            alerts: { enabled: d.alerts.enabled },
            admin_alerts: {
                ...d.admin_alerts,
                sender_number_id: d.admin_alerts.sender_number_id
                    ? Number(d.admin_alerts.sender_number_id)
                    : null,
                fallback_number_id: d.admin_alerts.fallback_number_id
                    ? Number(d.admin_alerts.fallback_number_id)
                    : null,
                mail_from_address: d.admin_alerts.mail_from_address || null,
                mail_reply_to: d.admin_alerts.mail_reply_to.trim() || null,
            },
        }));
        form.put(`${URL_BASE}/senders`, { preserveScroll: true });
    };

    const senderBadge = sender ? (
        <Badge variant={sender.status === 'connected' ? 'success' : 'danger'}>
            {sender.status === 'connected' ? <CheckCircle2 /> : <XCircle />}
            {sender.phone ?? ''} ·{' '}
            {sender.status === 'connected'
                ? t('Connected')
                : t('Not connected')}
        </Badge>
    ) : (
        <Badge variant="muted">{t('No WhatsApp sender')}</Badge>
    );

    return (
        <Card
            title={t('Senders')}
            description={t('Where alerts come from.')}
            icon={Send}
            onSubmit={submit}
            footer={
                <Button
                    type="submit"
                    variant="gradient"
                    disabled={form.processing}
                    data-test="admin-alerts-save"
                >
                    {form.processing && <Spinner />}
                    {t('Save changes')}
                </Button>
            }
        >
            <Toggle
                label={t('Send admin alerts')}
                hint={t(
                    'Switch off to stop every admin alert (e-mail, WhatsApp, bell and push).',
                )}
                checked={form.data.alerts.enabled}
                onChange={(c) =>
                    form.setData((d) => ({ ...d, alerts: { enabled: c } }))
                }
            />
            <InputError message={errors['alerts.enabled']} />

            <div className="grid gap-5 sm:grid-cols-2">
                <div className="grid content-start gap-5">
                    <Field
                        label={t('Platform WhatsApp number')}
                        htmlFor="aa-sender"
                        error={errors['admin_alerts.sender_number_id']}
                        hint={t(
                            "The one number every platform WhatsApp message goes from: admin alerts, follow-ups, renewal and payment notices, notification copies. Numbers from the master admin workspaces; customers' own chats and campaigns never use it.",
                        )}
                    >
                        <NumberSelect
                            id="aa-sender"
                            value={aa.sender_number_id}
                            onChange={(v) => set('sender_number_id', v)}
                            numbers={numbers}
                            savedId={str(
                                settings['admin_alerts.sender_number_id'],
                            )}
                            noneLabel={t('None (platform WhatsApp off)')}
                        />
                    </Field>
                    <Field
                        label={t('Fallback number (optional)')}
                        htmlFor="aa-fallback"
                        error={errors['admin_alerts.fallback_number_id']}
                        hint={t(
                            'Used only while the Platform WhatsApp number is disconnected. Without it (or if it is down too), alerts go by e-mail.',
                        )}
                    >
                        <NumberSelect
                            id="aa-fallback"
                            value={aa.fallback_number_id}
                            onChange={(v) => set('fallback_number_id', v)}
                            numbers={numbers.filter(
                                (n) => String(n.id) !== aa.sender_number_id,
                            )}
                            savedId={str(
                                settings['admin_alerts.fallback_number_id'],
                            )}
                            noneLabel={t('No fallback')}
                        />
                    </Field>
                </div>
                <div className="grid content-start gap-2">
                    <Label>{t('Sender status')}</Label>
                    <div className="flex flex-wrap gap-1.5">
                        {senderBadge}
                        {fallback && (
                            <Badge
                                variant={
                                    fallback.status === 'connected'
                                        ? 'muted'
                                        : 'danger'
                                }
                            >
                                {t('Fallback')}: {fallback.phone ?? ''}
                            </Badge>
                        )}
                    </div>
                    <p className="text-xs" data-test="platform-active-sender">
                        {active
                            ? t('Sending now from :n', { n: active.label })
                            : sender
                              ? t('No connected sender: alerts go by e-mail')
                              : t('Platform WhatsApp is off')}
                    </p>
                    <ul className="grid gap-0.5 text-xs text-muted-foreground">
                        <li>
                            {t('WhatsApp sent in the last hour: :n/:max', {
                                n: stats.whatsapp_last_hour,
                                max: stats.whatsapp_per_hour,
                            })}
                        </li>
                        <li>
                            {t('Waiting in the queue: :n', { n: stats.queued })}
                        </li>
                        <li
                            className={cn(
                                stats.failed_7d > 0 && 'text-destructive',
                            )}
                        >
                            {t('Failed in the last 7 days: :n', {
                                n: stats.failed_7d,
                            })}
                        </li>
                        {stats.quiet_until && (
                            <li className="flex items-center gap-1">
                                <Moon className="size-3" />
                                {t(
                                    'Quiet hours: WhatsApp alerts wait until :time',
                                    { time: fmt(stats.quiet_until) },
                                )}
                            </li>
                        )}
                    </ul>
                </div>
            </div>
            <p className="rounded-xl border bg-surface/50 p-3 text-xs text-muted-foreground">
                {t(
                    'WhatsApp alerts: max 1 message every 5 seconds and 30 an hour; more than 3 alerts within 2 minutes are combined into one message. If the sender is disconnected or a message fails twice, the alert goes by e-mail.',
                )}
            </p>

            <div className="grid gap-5 sm:grid-cols-3">
                <Field
                    label={t('E-mail From name')}
                    htmlFor="aa-from-name"
                    error={errors['admin_alerts.mail_from_name']}
                >
                    <Input
                        id="aa-from-name"
                        value={aa.mail_from_name}
                        maxLength={80}
                        onChange={(e) => set('mail_from_name', e.target.value)}
                    />
                </Field>
                <Field
                    label={t('From address')}
                    htmlFor="aa-from-address"
                    error={errors['admin_alerts.mail_from_address']}
                >
                    <Select
                        value={aa.mail_from_address || '__none'}
                        onValueChange={(v) =>
                            set('mail_from_address', v === '__none' ? '' : v)
                        }
                    >
                        <SelectTrigger id="aa-from-address">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__none">
                                {t('System address (default)')}
                            </SelectItem>
                            {fromChoices.map((a) => (
                                <SelectItem key={a} value={a}>
                                    {a}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Field>
                <Field
                    label={t('Reply-To')}
                    htmlFor="aa-reply-to"
                    error={errors['admin_alerts.mail_reply_to']}
                    hint={t('Optional.')}
                >
                    <Input
                        id="aa-reply-to"
                        type="email"
                        value={aa.mail_reply_to}
                        placeholder="you@example.com"
                        onChange={(e) => set('mail_reply_to', e.target.value)}
                    />
                </Field>
            </div>

            <div className="grid gap-4 rounded-xl border bg-surface/50 p-4">
                <label className="flex cursor-pointer items-center justify-between gap-4">
                    <span className="flex items-center gap-2 text-sm font-medium">
                        <Moon className="size-4" />
                        {t('Quiet hours')}
                    </span>
                    <Switch
                        checked={aa.quiet_enabled}
                        onCheckedChange={(c) => set('quiet_enabled', c)}
                    />
                </label>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label={t('From')}
                        htmlFor="aa-quiet-start"
                        error={errors['admin_alerts.quiet_start']}
                    >
                        <Input
                            id="aa-quiet-start"
                            type="time"
                            value={aa.quiet_start}
                            disabled={!aa.quiet_enabled}
                            onChange={(e) => set('quiet_start', e.target.value)}
                        />
                    </Field>
                    <Field
                        label={t('Until')}
                        htmlFor="aa-quiet-end"
                        error={errors['admin_alerts.quiet_end']}
                    >
                        <Input
                            id="aa-quiet-end"
                            type="time"
                            value={aa.quiet_end}
                            disabled={!aa.quiet_enabled}
                            onChange={(e) => set('quiet_end', e.target.value)}
                        />
                    </Field>
                </div>
                <p className="text-xs text-muted-foreground">
                    {t(
                        'IST. WhatsApp alerts wait until the end; e-mails still go. Critical alerts (backup, RAM/disk, sender disconnected, queue failures, outages) ignore quiet hours.',
                    )}
                </p>
            </div>
        </Card>
    );
}

/* ------------------------------------------------------------------ Setup: recipients */

function RecipientsCard({ recipients, groups, testResult }: Props) {
    const { t, channel: channelLabel } = useLabels();
    const ask = useAsk();
    const [testing, setTesting] = useState<string | null>(null);

    const sendTest = (ch: 'email' | 'whatsapp') =>
        router.post(
            `${URL_BASE}/test/${ch}`,
            {},
            {
                preserveScroll: true,
                onStart: () => setTesting(ch),
                onFinish: () => setTesting(null),
            },
        );

    return (
        <Card
            title={t('Recipients')}
            description={t(
                'Who receives admin alerts. Each recipient can be limited to some groups of events.',
            )}
            icon={Users}
        >
            <div className="grid gap-6 lg:grid-cols-2">
                <RecipientList
                    channel="email"
                    recipients={recipients.filter((r) => r.channel === 'email')}
                    groups={groups}
                />
                <RecipientList
                    channel="whatsapp"
                    recipients={recipients.filter(
                        (r) => r.channel === 'whatsapp',
                    )}
                    groups={groups}
                />
            </div>
            <div className="grid gap-3 border-t pt-4">
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={!!testing}
                        onClick={() => sendTest('email')}
                        data-test="admin-alerts-test-email"
                    >
                        {testing === 'email' ? <Spinner /> : <Mail />}
                        {t('Send test e-mail')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={!!testing}
                        data-test="admin-alerts-test-whatsapp"
                        onClick={() =>
                            ask(
                                t('Send a test WhatsApp?'),
                                () => sendTest('whatsapp'),
                                {
                                    description: t(
                                        'Sends one real WhatsApp message to each enabled WhatsApp recipient.',
                                    ),
                                    destructive: false,
                                    confirmLabel: t('Send test'),
                                },
                            )
                        }
                    >
                        {testing === 'whatsapp' ? <Spinner /> : <Smartphone />}
                        {t('Send test WhatsApp')}
                    </Button>
                    <span className="text-xs text-muted-foreground">
                        {t('Goes to every enabled recipient on that channel.')}
                    </span>
                </div>
                {testResult && (
                    <div
                        role="status"
                        className={cn(
                            'grid gap-1.5 rounded-xl border p-3 text-sm',
                            testResult.ok
                                ? 'border-[color-mix(in_oklab,var(--success)_35%,transparent)] bg-[color-mix(in_oklab,var(--success)_10%,transparent)]'
                                : 'border-[color-mix(in_oklab,var(--destructive)_35%,transparent)] bg-[color-mix(in_oklab,var(--destructive)_10%,transparent)]',
                        )}
                        data-test="admin-alerts-test-result"
                    >
                        <p className="flex items-center gap-2 font-medium">
                            {testResult.ok ? (
                                <CheckCircle2 className="size-4 text-success" />
                            ) : (
                                <XCircle className="size-4 text-destructive" />
                            )}
                            {channelLabel[testResult.channel]}:{' '}
                            {testResult.message}
                        </p>
                        {testResult.results.length > 0 && (
                            <ul className="grid gap-0.5 text-xs">
                                {testResult.results.map((r, i) => (
                                    <li key={i}>
                                        {r.recipient} ·{' '}
                                        <StatusBadge status={r.status} />
                                        {r.from && (
                                            <span className="text-muted-foreground">
                                                {' '}
                                                · {t('from')} {r.from}
                                            </span>
                                        )}
                                        {r.message_id && (
                                            <span className="font-mono text-muted-foreground">
                                                {' '}
                                                · {r.message_id}
                                            </span>
                                        )}
                                        {r.error && (
                                            <span className="text-muted-foreground">
                                                {' '}
                                                · {r.error}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
            </div>
        </Card>
    );
}

function RecipientList({
    channel,
    recipients,
    groups,
}: {
    channel: 'email' | 'whatsapp';
    recipients: Recipient[];
    groups: Record<string, string>;
}) {
    const { t } = useTrans();
    const ask = useAsk();
    const form = useForm({ channel, address: '', label: '' });
    const groupKeys = Object.keys(groups);

    const update = (
        r: Recipient,
        patch: Partial<Pick<Recipient, 'enabled' | 'groups'>>,
    ) =>
        router.put(
            `${URL_BASE}/recipients/${r.id}`,
            {
                address: showAddress(r.channel, r.address),
                label: r.label,
                enabled: patch.enabled ?? r.enabled,
                groups: patch.groups !== undefined ? patch.groups : r.groups,
            },
            { preserveScroll: true },
        );

    const toggleGroup = (r: Recipient, key: string, on: boolean) => {
        const current = r.groups ?? groupKeys;
        const next = on
            ? [...new Set([...current, key])]
            : current.filter((g) => g !== key);
        update(r, {
            groups: groupKeys.every((g) => next.includes(g))
                ? null
                : groupKeys.filter((g) => next.includes(g)),
        });
    };

    const add = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            channel: d.channel,
            address: d.address.trim(),
            label: d.label.trim() || null,
            enabled: true,
            groups: null,
        }));
        form.post(`${URL_BASE}/recipients`, {
            preserveScroll: true,
            onSuccess: () => form.reset('address', 'label'),
        });
    };

    return (
        <div className="grid content-start gap-3">
            <h3 className="flex items-center gap-2 text-sm font-semibold">
                {channel === 'email' ? (
                    <Mail className="size-4" />
                ) : (
                    <Smartphone className="size-4" />
                )}
                {channel === 'email' ? t('E-mail') : t('WhatsApp')}
                <Badge variant="muted">{recipients.length}</Badge>
            </h3>
            {recipients.length === 0 ? (
                <p className="rounded-xl border border-dashed p-3 text-sm text-muted-foreground">
                    {t('No recipients yet.')}
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {recipients.map((r) => {
                        const groupText =
                            r.groups === null
                                ? t('All groups')
                                : r.groups.length === 0
                                  ? t('No groups')
                                  : r.groups
                                        .map((g) => t(groups[g] ?? g))
                                        .join(', ');

                        return (
                            <li
                                key={r.id}
                                className={cn(
                                    'flex flex-wrap items-center gap-3 px-3 py-2.5',
                                    !r.enabled && 'opacity-60',
                                )}
                                data-test="admin-alerts-recipient"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="tabular truncate text-sm font-medium">
                                        {showAddress(r.channel, r.address)}
                                    </p>
                                    {r.label && (
                                        <p className="truncate text-xs text-muted-foreground">
                                            {r.label}
                                        </p>
                                    )}
                                </div>
                                <Popover>
                                    <PopoverTrigger asChild>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="max-w-48"
                                            title={groupText}
                                        >
                                            <span className="truncate">
                                                {groupText}
                                            </span>
                                            <ChevronDown className="size-3.5" />
                                        </Button>
                                    </PopoverTrigger>
                                    <PopoverContent
                                        align="end"
                                        className="w-56 p-2"
                                    >
                                        <p className="px-2 pb-1 text-xs font-medium text-muted-foreground">
                                            {t('Alert groups')}
                                        </p>
                                        {groupKeys.map((g) => (
                                            <label
                                                key={g}
                                                className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-accent"
                                            >
                                                <Checkbox
                                                    checked={
                                                        r.groups === null ||
                                                        r.groups.includes(g)
                                                    }
                                                    onCheckedChange={(v) =>
                                                        toggleGroup(
                                                            r,
                                                            g,
                                                            v === true,
                                                        )
                                                    }
                                                />
                                                {t(groups[g])}
                                            </label>
                                        ))}
                                        {r.groups !== null && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                className="mt-1 w-full"
                                                onClick={() =>
                                                    update(r, { groups: null })
                                                }
                                            >
                                                {t('All groups')}
                                            </Button>
                                        )}
                                    </PopoverContent>
                                </Popover>
                                <Switch
                                    checked={r.enabled}
                                    onCheckedChange={(c) =>
                                        update(r, { enabled: c })
                                    }
                                    aria-label={t('Enabled')}
                                />
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={t('Delete')}
                                    onClick={() =>
                                        ask(
                                            t(
                                                'Remove :address from the alert recipients?',
                                                {
                                                    address: showAddress(
                                                        r.channel,
                                                        r.address,
                                                    ),
                                                },
                                            ),
                                            () =>
                                                router.delete(
                                                    `${URL_BASE}/recipients/${r.id}`,
                                                    { preserveScroll: true },
                                                ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </li>
                        );
                    })}
                </ul>
            )}
            <form
                onSubmit={add}
                className="grid gap-2 rounded-xl border bg-surface/50 p-3"
            >
                <div className="grid gap-2 sm:grid-cols-[1fr_10rem_auto]">
                    <Input
                        type={channel === 'email' ? 'email' : 'tel'}
                        value={form.data.address}
                        placeholder={
                            channel === 'email'
                                ? 'you@example.com'
                                : '+919167696213'
                        }
                        aria-label={
                            channel === 'email'
                                ? t('E-mail address')
                                : t('WhatsApp number')
                        }
                        onChange={(e) =>
                            form.setData('address', e.target.value)
                        }
                    />
                    <Input
                        value={form.data.label}
                        maxLength={80}
                        placeholder={t('Label (optional)')}
                        aria-label={t('Label (optional)')}
                        onChange={(e) => form.setData('label', e.target.value)}
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing || !form.data.address.trim()}
                    >
                        {form.processing ? <Spinner /> : <Plus />}
                        {t('Add')}
                    </Button>
                </div>
                {channel === 'whatsapp' && (
                    <p className="text-xs text-muted-foreground">
                        {t('International format with +')}
                    </p>
                )}
                <InputError
                    message={
                        form.errors.address ??
                        (form.errors as Record<string, string | undefined>)
                            .label
                    }
                />
            </form>
        </div>
    );
}

/* ------------------------------------------------------------------ Events matrix */

function EventsTab({ events, groups, matrix }: Props) {
    const { t, channel: channelLabel } = useLabels();
    const [local, setLocal] = useState(
        () => JSON.parse(JSON.stringify(matrix)) as Props['matrix'],
    );
    const [saving, setSaving] = useState(false);
    const dirty = JSON.stringify(local) !== JSON.stringify(matrix);

    const set = (event: string, ch: Channel, on: boolean) =>
        setLocal((m) => ({ ...m, [event]: { ...m[event], [ch]: on } }));
    const reset = () =>
        setLocal(
            Object.fromEntries(
                events.map((e) => [
                    e.key,
                    Object.fromEntries(
                        e.channels.map((ch) => [
                            ch,
                            e.defaults.includes(ch) || e.locked.includes(ch),
                        ]),
                    ),
                ]),
            ),
        );
    const save = () =>
        router.put(
            `${URL_BASE}/matrix`,
            { matrix: local },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    return (
        <Card
            title={t('Events')}
            description={t(
                'Choose which channels each event uses. Recipients still only get the groups they chose.',
            )}
            icon={ListChecks}
            footer={
                <>
                    {dirty && (
                        <span className="mr-auto text-xs text-warning">
                            {t('Unsaved changes')}
                        </span>
                    )}
                    <Button type="button" variant="ghost" onClick={reset}>
                        <RotateCcw />
                        {t('Reset to defaults')}
                    </Button>
                    <Button
                        type="button"
                        variant="gradient"
                        disabled={saving}
                        onClick={save}
                        data-test="admin-alerts-matrix-save"
                    >
                        {saving && <Spinner />}
                        {t('Save changes')}
                    </Button>
                </>
            }
        >
            <div className="-mx-5 -my-5 overflow-x-auto">
                <table className="w-full min-w-[40rem] text-sm">
                    <thead className="text-xs text-muted-foreground">
                        <tr className="border-b">
                            <th className="px-5 py-2 text-left font-medium">
                                {t('Event')}
                            </th>
                            {CHANNELS.map((ch) => (
                                <th
                                    key={ch}
                                    className="px-3 py-2 text-center font-medium"
                                >
                                    {channelLabel[ch]}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {Object.entries(groups).map(([gKey, gLabel]) => {
                            const rows = events.filter((e) => e.group === gKey);
                            if (rows.length === 0) return null;

                            return (
                                <Fragment key={gKey}>
                                    <tr className="border-b bg-muted/40">
                                        <th
                                            colSpan={5}
                                            className="px-5 py-1.5 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                        >
                                            {t(gLabel)}
                                        </th>
                                    </tr>
                                    {rows.map((e) => (
                                        <tr
                                            key={e.key}
                                            className="border-b last:border-0"
                                        >
                                            <td className="px-5 py-2">
                                                <span>{t(e.label)}</span>
                                                {e.critical && (
                                                    <Badge
                                                        variant="danger"
                                                        className="ml-2"
                                                        title={t(
                                                            'Ignores quiet hours',
                                                        )}
                                                    >
                                                        {t('critical')}
                                                    </Badge>
                                                )}
                                            </td>
                                            {CHANNELS.map((ch) => {
                                                if (!e.channels.includes(ch)) {
                                                    return (
                                                        <td
                                                            key={ch}
                                                            className="px-3 py-2 text-center text-muted-foreground"
                                                        >
                                                            —
                                                        </td>
                                                    );
                                                }
                                                const locked =
                                                    e.locked.includes(ch);

                                                return (
                                                    <td
                                                        key={ch}
                                                        className="px-3 py-2 text-center"
                                                    >
                                                        <span
                                                            className="inline-flex items-center gap-1.5"
                                                            title={
                                                                locked
                                                                    ? t(
                                                                          'Always on',
                                                                      )
                                                                    : undefined
                                                            }
                                                        >
                                                            <Checkbox
                                                                checked={
                                                                    locked ||
                                                                    !!local[
                                                                        e.key
                                                                    ]?.[ch]
                                                                }
                                                                disabled={
                                                                    locked
                                                                }
                                                                aria-label={`${t(e.label)}: ${channelLabel[ch]}`}
                                                                onCheckedChange={(
                                                                    v,
                                                                ) =>
                                                                    set(
                                                                        e.key,
                                                                        ch,
                                                                        v ===
                                                                            true,
                                                                    )
                                                                }
                                                            />
                                                            {ch ===
                                                                'whatsapp' &&
                                                                e.whatsapp_note && (
                                                                    <span className="text-xs text-muted-foreground">
                                                                        {t(
                                                                            e.whatsapp_note,
                                                                        )}
                                                                    </span>
                                                                )}
                                                        </span>
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </Fragment>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </Card>
    );
}

/* ------------------------------------------------------------------ Templates */

function TemplatesTab({ events }: Props) {
    const { t } = useTrans();
    const [key, setKey] = useState(events[0]?.key ?? '');
    const event = events.find((e) => e.key === key);

    if (!event) return <EmptyState icon={FileText} title={t('No events')} />;

    return (
        <div className="grid gap-4">
            <div className="grid max-w-md gap-2">
                <Label htmlFor="aa-template-event">{t('Event')}</Label>
                <Select value={key} onValueChange={setKey}>
                    <SelectTrigger id="aa-template-event">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent className="max-h-80">
                        {events.map((e) => (
                            <SelectItem key={e.key} value={e.key}>
                                {t(e.label)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            <TemplateEditor key={event.key} event={event} />
        </div>
    );
}

function TemplateEditor({ event }: { event: AlertEvent }) {
    const { t } = useTrans();
    const ask = useAsk();
    const errors = usePage().props.errors as Record<string, string>;
    const [values, setValues] = useState<Templates>({ ...event.templates });
    const [saving, setSaving] = useState(false);
    const [focused, setFocused] = useState<TemplateField>('subject');
    const refs = useRef<
        Partial<
            Record<TemplateField, HTMLInputElement | HTMLTextAreaElement | null>
        >
    >({});

    const showWa = event.channels.includes('whatsapp');
    const showInapp =
        event.channels.includes('inapp') || event.channels.includes('push');
    const vars = useMemo(
        () => [...new Set([...event.vars, 'link'])],
        [event.vars],
    );
    const preview = (field: TemplateField) =>
        renderTemplate(values[field] ?? '', event.sample);
    const differs = (field: TemplateField) =>
        values[field] !== event.default_templates[field];
    const anyCustom = (Object.keys(TEMPLATE_MAX) as TemplateField[]).some(
        (f) => event.templates[f] !== event.default_templates[f],
    );

    const insertVar = (name: string) => {
        const el = refs.current[focused];
        const token = `{{${name}}}`;
        const cur = values[focused] ?? '';
        const start = el?.selectionStart ?? cur.length;
        const end = el?.selectionEnd ?? cur.length;
        setValues((v) => ({
            ...v,
            [focused]: cur.slice(0, start) + token + cur.slice(end),
        }));
        requestAnimationFrame(() => {
            el?.focus();
            el?.setSelectionRange(start + token.length, start + token.length);
        });
    };

    const save = () =>
        router.put(`${URL_BASE}/templates/${event.key}`, values, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
        });
    const resetToDefault = () =>
        ask(
            t('Reset this template to the default?'),
            () =>
                router.delete(`${URL_BASE}/templates/${event.key}`, {
                    preserveScroll: true,
                    onSuccess: () => setValues({ ...event.default_templates }),
                }),
            {
                description: t(
                    "Your changes to this event's texts are removed.",
                ),
                confirmLabel: t('Reset to default'),
            },
        );

    const fieldLabel = (field: TemplateField, label: string) => (
        <span className="flex items-center gap-2">
            {label}
            {differs(field) ? (
                <Badge variant="warning">{t('Edited')}</Badge>
            ) : (
                <Badge variant="muted">{t('Default')}</Badge>
            )}
        </span>
    );
    const common = (field: TemplateField) => ({
        id: `aa-tpl-${field}`,
        value: values[field] ?? '',
        maxLength: TEMPLATE_MAX[field],
        onFocus: () => setFocused(field),
        onChange: (e: { target: { value: string } }) =>
            setValues((v) => ({ ...v, [field]: e.target.value })),
    });

    return (
        <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <Card
                title={t(event.label)}
                description={t(
                    'Click a variable to insert it where the cursor is. Empty variables are left out.',
                )}
                icon={FileText}
                footer={
                    <>
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={!anyCustom}
                            onClick={resetToDefault}
                        >
                            <RotateCcw />
                            {t('Reset to default')}
                        </Button>
                        <Button
                            type="button"
                            variant="gradient"
                            disabled={saving}
                            onClick={save}
                            data-test="admin-alerts-template-save"
                        >
                            {saving && <Spinner />}
                            {t('Save template')}
                        </Button>
                    </>
                }
            >
                <div className="flex flex-wrap gap-1.5">
                    {vars.map((v) => (
                        <button
                            key={v}
                            type="button"
                            onClick={() => insertVar(v)}
                            className="rounded-full border bg-surface/60 px-2 py-0.5 font-mono text-xs hover:bg-accent"
                        >
                            {`{{${v}}}`}
                        </button>
                    ))}
                </div>
                <Field
                    label={fieldLabel('subject', t('E-mail subject'))}
                    htmlFor="aa-tpl-subject"
                    error={errors.subject}
                >
                    <Input
                        {...common('subject')}
                        ref={(el) => void (refs.current.subject = el)}
                    />
                </Field>
                <Field
                    label={fieldLabel('email', t('E-mail text'))}
                    htmlFor="aa-tpl-email"
                    error={errors.email}
                >
                    <Textarea
                        rows={4}
                        {...common('email')}
                        ref={(el) => void (refs.current.email = el)}
                    />
                </Field>
                {showWa && (
                    <Field
                        label={fieldLabel('whatsapp', t('WhatsApp message'))}
                        htmlFor="aa-tpl-whatsapp"
                        error={errors.whatsapp}
                        hint={t('*text* shows bold in WhatsApp.')}
                    >
                        <Textarea
                            rows={4}
                            {...common('whatsapp')}
                            ref={(el) => void (refs.current.whatsapp = el)}
                        />
                    </Field>
                )}
                {showInapp && (
                    <Field
                        label={fieldLabel('inapp', t('Bell and push text'))}
                        htmlFor="aa-tpl-inapp"
                        error={errors.inapp}
                    >
                        <Textarea
                            rows={2}
                            {...common('inapp')}
                            ref={(el) => void (refs.current.inapp = el)}
                        />
                    </Field>
                )}
            </Card>

            <div className="grid content-start gap-4">
                <h3 className="text-sm font-semibold">
                    {t('Preview with sample data')}
                </h3>
                <div className="rounded-2xl border bg-card/80 p-4 shadow-soft">
                    <p className="mb-2 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                        <Mail className="size-3.5" />
                        {t('E-mail')}
                    </p>
                    <p className="font-semibold break-words">
                        {preview('subject')}
                    </p>
                    <p className="mt-2 text-sm break-words whitespace-pre-wrap text-muted-foreground">
                        {preview('email')}
                    </p>
                </div>
                {showWa && (
                    <div className="rounded-2xl border bg-[#e5ddd5] p-4 shadow-soft dark:bg-[#0b141a]">
                        <p className="mb-2 flex items-center gap-1.5 text-xs font-medium text-[#54656f] dark:text-[#8696a0]">
                            <Smartphone className="size-3.5" />
                            {t('WhatsApp')}
                        </p>
                        <div className="ml-auto w-fit max-w-[90%] rounded-lg rounded-tr-none bg-[#d9fdd3] px-3 py-2 text-sm break-words whitespace-pre-wrap text-[#111b21] shadow-sm dark:bg-[#005c4b] dark:text-[#e9edef]">
                            <WaText text={preview('whatsapp')} />
                        </div>
                    </div>
                )}
                {showInapp && (
                    <div className="rounded-2xl border bg-card/80 p-4 shadow-soft">
                        <p className="mb-2 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                            <BellRing className="size-3.5" />
                            {t('In-app bell')}
                        </p>
                        <p className="text-sm break-words whitespace-pre-wrap">
                            {preview('inapp')}
                        </p>
                    </div>
                )}
            </div>
        </div>
    );
}

/* ------------------------------------------------------------------ Delivery log */

function StatusBadge({ status }: { status: string }) {
    const { status: label } = useLabels();
    const variant =
        status === 'sent'
            ? 'success'
            : status === 'queued'
              ? 'brand'
              : status === 'failed' || status === 'fallback'
                ? 'danger'
                : 'muted';

    return <Badge variant={variant}>{label[status] ?? status}</Badge>;
}

function LogTab({ events, log, filters }: Props) {
    const { t, channel: channelLabel, status: statusLabel, fmt } = useLabels();
    const [open, setOpen] = useState<number | null>(null);
    const eventLabel = useMemo(
        () =>
            Object.fromEntries(events.map((e) => [e.key, e.label])) as Record<
                string,
                string
            >,
        [events],
    );
    const labelFor = (key: string) =>
        key === 'test' ? t('Test') : eventLabel[key] ? t(eventLabel[key]) : key;

    const filter = (name: 'channel' | 'status' | 'event', value: string) => {
        const next = { ...filters, [name]: value === '__all' ? null : value };
        const query = Object.fromEntries(
            Object.entries(next).filter(([, v]) => v),
        );
        router.get(
            URL_BASE,
            { tab: 'log', ...query },
            { preserveState: true, preserveScroll: true },
        );
    };
    const page = (url: string | null) =>
        url &&
        router.get(url, {}, { preserveState: true, preserveScroll: true });
    const retry = (d: Delivery) =>
        router.post(
            `${URL_BASE}/deliveries/${d.id}/retry`,
            {},
            { preserveScroll: true },
        );

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-end gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="aa-f-channel" className="text-xs">
                        {t('Channel')}
                    </Label>
                    <Select
                        value={filters.channel || '__all'}
                        onValueChange={(v) => filter('channel', v)}
                    >
                        <SelectTrigger id="aa-f-channel" className="w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__all">
                                {t('All channels')}
                            </SelectItem>
                            {CHANNELS.map((ch) => (
                                <SelectItem key={ch} value={ch}>
                                    {channelLabel[ch]}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="aa-f-status" className="text-xs">
                        {t('Status')}
                    </Label>
                    <Select
                        value={filters.status || '__all'}
                        onValueChange={(v) => filter('status', v)}
                    >
                        <SelectTrigger id="aa-f-status" className="w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__all">
                                {t('All statuses')}
                            </SelectItem>
                            {STATUSES.map((s) => (
                                <SelectItem key={s} value={s}>
                                    {statusLabel[s]}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="aa-f-event" className="text-xs">
                        {t('Event')}
                    </Label>
                    <Select
                        value={filters.event || '__all'}
                        onValueChange={(v) => filter('event', v)}
                    >
                        <SelectTrigger id="aa-f-event" className="w-64">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent className="max-h-80">
                            <SelectItem value="__all">
                                {t('All events')}
                            </SelectItem>
                            <SelectItem value="test">{t('Test')}</SelectItem>
                            {events.map((e) => (
                                <SelectItem key={e.key} value={e.key}>
                                    {t(e.label)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <p className="ml-auto text-xs text-muted-foreground">
                    {t('Entries are kept for 90 days.')}
                </p>
            </div>

            {log.data.length === 0 ? (
                <EmptyState
                    icon={ScrollText}
                    title={t('Nothing in the log')}
                    description={t('Alerts appear here once they are sent.')}
                />
            ) : (
                <div className="overflow-x-auto rounded-2xl border bg-card/80 shadow-soft">
                    <table
                        className="w-full min-w-[56rem] text-sm"
                        data-test="admin-alerts-log"
                    >
                        <thead className="text-xs text-muted-foreground">
                            <tr className="border-b">
                                <th className="w-8 px-2 py-2" />
                                <th className="px-3 py-2 text-left font-medium">
                                    {t('Time')}
                                </th>
                                <th className="px-3 py-2 text-left font-medium">
                                    {t('Event')}
                                </th>
                                <th className="px-3 py-2 text-left font-medium">
                                    {t('Channel')}
                                </th>
                                <th className="px-3 py-2 text-left font-medium">
                                    {t('Recipient')}
                                </th>
                                <th className="px-3 py-2 text-left font-medium">
                                    {t('Status')}
                                </th>
                                <th className="px-3 py-2 text-left font-medium">
                                    {t('Error')}
                                </th>
                                <th className="px-3 py-2 text-right font-medium">
                                    {t('Attempts')}
                                </th>
                                <th className="px-3 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {log.data.map((d) => {
                                const canRetry =
                                    ['failed', 'fallback', 'skipped'].includes(
                                        d.status,
                                    ) &&
                                    ['email', 'whatsapp', 'push'].includes(
                                        d.channel,
                                    );
                                const expanded = open === d.id;

                                return (
                                    <Fragment key={d.id}>
                                        <tr
                                            className="cursor-pointer border-b hover:bg-accent/40"
                                            onClick={() =>
                                                setOpen(expanded ? null : d.id)
                                            }
                                            title={d.subject ?? undefined}
                                        >
                                            <td className="px-2 py-2 text-muted-foreground">
                                                {expanded ? (
                                                    <ChevronDown className="size-4" />
                                                ) : (
                                                    <ChevronRight className="size-4" />
                                                )}
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                {fmt(d.created_at)}
                                            </td>
                                            <td className="px-3 py-2">
                                                {labelFor(d.event)}
                                                {d.critical && (
                                                    <Badge
                                                        variant="danger"
                                                        className="ml-1.5"
                                                        title={t(
                                                            'Ignores quiet hours',
                                                        )}
                                                    >
                                                        {t('critical')}
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-3 py-2">
                                                {channelLabel[d.channel] ??
                                                    d.channel}
                                            </td>
                                            <td className="tabular px-3 py-2">
                                                {showAddress(
                                                    d.channel,
                                                    d.recipient,
                                                )}
                                            </td>
                                            <td className="px-3 py-2">
                                                <StatusBadge
                                                    status={d.status}
                                                />
                                            </td>
                                            <td
                                                className="max-w-56 truncate px-3 py-2 text-xs text-muted-foreground"
                                                title={d.error ?? undefined}
                                            >
                                                {d.error ?? ''}
                                            </td>
                                            <td className="tabular px-3 py-2 text-right">
                                                {d.attempts}
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                {canRetry && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            retry(d);
                                                        }}
                                                    >
                                                        <RotateCcw className="size-3.5" />
                                                        {t('Retry')}
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                        {expanded && (
                                            <tr className="border-b bg-muted/30">
                                                <td />
                                                <td
                                                    colSpan={8}
                                                    className="px-3 py-3"
                                                >
                                                    <div className="grid gap-2 text-sm">
                                                        {d.subject && (
                                                            <p className="font-medium break-words">
                                                                {d.subject}
                                                            </p>
                                                        )}
                                                        {d.body && (
                                                            <p className="break-words whitespace-pre-wrap text-muted-foreground">
                                                                {d.body}
                                                            </p>
                                                        )}
                                                        {d.error && (
                                                            <p className="text-xs break-words text-destructive">
                                                                {d.error}
                                                            </p>
                                                        )}
                                                        <p className="flex flex-wrap gap-x-4 text-xs text-muted-foreground">
                                                            {d.sent_at && (
                                                                <span>
                                                                    {t(
                                                                        'Sent at :time',
                                                                        {
                                                                            time: fmt(
                                                                                d.sent_at,
                                                                            ),
                                                                        },
                                                                    )}
                                                                </span>
                                                            )}
                                                            {d.send_after && (
                                                                <span>
                                                                    {t(
                                                                        'Waits until :time',
                                                                        {
                                                                            time: fmt(
                                                                                d.send_after,
                                                                            ),
                                                                        },
                                                                    )}
                                                                </span>
                                                            )}
                                                            {d.bundle_id !=
                                                                null && (
                                                                <span>
                                                                    {t(
                                                                        'Combined into message #:id',
                                                                        {
                                                                            id: d.bundle_id,
                                                                        },
                                                                    )}
                                                                </span>
                                                            )}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        )}
                                    </Fragment>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
            {(log.prev_page_url || log.next_page_url) && (
                <div className="flex items-center justify-between gap-2 text-sm">
                    <span className="text-xs text-muted-foreground">
                        {t(':from–:to of :total', {
                            from: log.from ?? 0,
                            to: log.to ?? 0,
                            total: log.total,
                        })}
                    </span>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={!log.prev_page_url}
                            onClick={() => page(log.prev_page_url)}
                        >
                            {t('Previous')}
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={!log.next_page_url}
                            onClick={() => page(log.next_page_url)}
                        >
                            {t('Next')}
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}

AdminAlerts.layout = {
    breadcrumbs: [{ title: 'Admin alerts', href: '/admin/admin-alerts' }],
};
