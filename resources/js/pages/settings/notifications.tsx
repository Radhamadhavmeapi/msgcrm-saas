import { Head, Link, useForm } from '@inertiajs/react';
import Heading from '@/components/heading';
import { ChatAlertsSettings } from '@/components/inbox/chat-alerts-settings';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/hooks/use-trans';

type Kind = { key: string; email: boolean; whatsapp: boolean };

const LABELS: Record<string, [string, string]> = {
    number_disconnected: ['Number disconnected', 'When a WhatsApp number drops and needs reconnecting.'],
    campaign_completed: ['Campaign finished', 'A summary when a campaign has sent to everyone.'],
    campaign_paused: ['Campaign paused for safety', 'When a number gets too many failures or STOP replies, or disconnects, and its campaigns pause.'],
    payment: ['Payments', 'When a payment is received, approved or rejected.'],
    plan_expiry: ['Plan renewal', 'Reminders before your plan expires, and if sending pauses.'],
    import_finished: ['Contact import finished', 'When a contact import you started is done.'],
    support: ['Support tickets', 'Replies to your tickets (and new tickets, for support staff).'],
    export_ready: ['Export ready', 'When a large export has finished. Always in the bell; email is off by default.'],
};

export default function Notifications({ kinds, phone, whatsappAvailable }: { kinds: Kind[]; phone: string | null; whatsappAvailable: boolean }) {
    const { t } = useTrans();
    const form = useForm({ prefs: Object.fromEntries(kinds.map((k) => [k.key, { email: k.email, whatsapp: k.whatsapp }])) as Record<string, { email: boolean; whatsapp: boolean }> });
    const set = (k: string, ch: 'email' | 'whatsapp', v: boolean) => form.setData('prefs', { ...form.data.prefs, [k]: { ...form.data.prefs[k], [ch]: v } });
    const wa = whatsappAvailable && !!phone;

    return (
        <>
            <Head title={t('Notifications')} />
            <div className="space-y-6">
                <Heading variant="small" title={t('Notifications')} description={t('You always see notices in the bell menu. Choose what else reaches you by email or WhatsApp.')} />
                {!wa && (
                    <p className="rounded-xl bg-muted px-4 py-3 text-sm text-muted-foreground">
                        {!whatsappAvailable ? (
                            t('WhatsApp notices are not enabled on this platform yet.')
                        ) : (
                            <>
                                {t('Add your mobile number to get WhatsApp notices.')}{' '}
                                <Link href="/settings/profile" className="text-brand underline">
                                    {t('Profile')}
                                </Link>
                            </>
                        )}
                    </p>
                )}
                <div className="overflow-hidden rounded-2xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-surface-2/80 text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 text-left font-medium">{t('Notice')}</th>
                                <th className="px-4 py-2 font-medium">{t('Email')}</th>
                                <th className="px-4 py-2 font-medium">WhatsApp</th>
                            </tr>
                        </thead>
                        <tbody>
                            {kinds.map((k) => (
                                <tr key={k.key} className="border-t">
                                    <td className="px-4 py-3">
                                        <p className="font-medium">{t(LABELS[k.key]?.[0] ?? k.key)}</p>
                                        <p className="text-xs text-muted-foreground">{t(LABELS[k.key]?.[1] ?? '')}</p>
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <Switch checked={form.data.prefs[k.key].email} onCheckedChange={(v) => set(k.key, 'email', v)} aria-label={t(':notice by email', { notice: t(LABELS[k.key]?.[0] ?? k.key) })} />
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <Switch checked={form.data.prefs[k.key].whatsapp} disabled={!wa} onCheckedChange={(v) => set(k.key, 'whatsapp', v)} aria-label={t(':notice on WhatsApp', { notice: t(LABELS[k.key]?.[0] ?? k.key) })} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Button variant="gradient" disabled={form.processing || !form.isDirty} onClick={() => form.put('/settings/notifications', { preserveScroll: true })}>
                    {t('Save')}
                </Button>
                <ChatAlertsSettings />
            </div>
        </>
    );
}

Notifications.layout = { breadcrumbs: [{ title: 'Notification settings', href: '/settings/notifications' }] };
