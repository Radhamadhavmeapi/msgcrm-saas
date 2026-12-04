import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/hooks/use-trans';

type Settings = { typing_auto: boolean; typing_agents: boolean; read_receipts: boolean };
type Props = { settings: Settings; canUpdate: boolean };

/** Settings → WhatsApp: typing indicators and blue ticks for this workspace's numbers. */
export default function WhatsAppSettings({ settings, canUpdate }: Props) {
    const { t } = useTrans();
    const [form, setForm] = useState<Settings>(settings);
    const [saving, setSaving] = useState(false);
    const rows: { key: keyof Settings; title: string; hint: string }[] = [
        { key: 'typing_auto', title: t('Show typing before automatic replies'), hint: t('Bots, flows, keyword, AI, welcome and away replies show "typing…" for a moment (about 1–3.5 s, longer for longer messages) before they arrive. Campaigns never wait.') },
        { key: 'typing_agents', title: t('Show typing while agents type'), hint: t('Customers see "typing…" while someone on your team writes a reply in Live Chat.') },
        { key: 'read_receipts', title: t('Mark messages as read when a chat is opened (blue ticks)'), hint: t('Off: customers do not see blue ticks when your team reads their messages.') },
    ];

    return (
        <>
            <Head title={t('WhatsApp')} />
            <div className="space-y-6">
                <Heading variant="small" title={t('WhatsApp')} description={t('How your numbers look to customers while you chat.')} />
                <div className="divide-y rounded-xl border" data-test="whatsapp-settings">
                    {rows.map((r) => (
                        <label key={r.key} className="flex items-start justify-between gap-4 p-4">
                            <span className="grid gap-0.5">
                                <span className="text-sm font-medium">{r.title}</span>
                                <span className="text-xs text-muted-foreground">{r.hint}</span>
                            </span>
                            <Switch checked={form[r.key]} disabled={!canUpdate} onCheckedChange={(v) => setForm((f) => ({ ...f, [r.key]: v }))} aria-label={r.title} />
                        </label>
                    ))}
                </div>
                {canUpdate ? (
                    <Button disabled={saving} onClick={() => router.put('/settings/whatsapp', form, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) })}>
                        {saving && <Spinner />}
                        {t('Save')}
                    </Button>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Only owners and admins can change workspace settings.')}</p>
                )}
            </div>
        </>
    );
}
