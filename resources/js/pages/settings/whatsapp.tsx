import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { ExperimentalBadge } from '@/components/inbox/interactive-composer';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import { formatDateTime } from '@/lib/time';
import { SendingSafetyForm } from '@/components/numbers/sending-safety-form';
import type { SafetyValues } from '@/components/numbers/sending-safety-form';

type Settings = { typing_auto: boolean; typing_agents: boolean; read_receipts: boolean; interactive: 'auto' | 'text' | 'native' };
type Props = { settings: Settings; canUpdate: boolean; textMenus: { id: number; name: string; until: string }[]; safety: { recommended: SafetyValues; values: SafetyValues } };

/** Settings → WhatsApp: typing indicators and blue ticks for this workspace's numbers. */
export default function WhatsAppSettings({ settings, canUpdate, textMenus, safety }: Props) {
    const { t } = useTrans();
    const [form, setForm] = useState<Settings>(settings);
    const [saving, setSaving] = useState(false);
    const modes: { value: Settings['interactive']; title: string; hint: string }[] = [
        { value: 'text', title: t('Always text menu (recommended)'), hint: t('Always a numbered text menu ("Reply with a number"). Works on every phone.') },
        { value: 'auto', title: t('Auto (experimental)'), hint: t('Native buttons and lists; if WhatsApp refuses them, a numbered text menu goes instead. After 3 refusals in a row a number uses text menus for 24 hours. On QR-linked numbers WhatsApp sometimes accepts a native menu that the customer\'s phone does not show: test on your own phone first.') },
        { value: 'native', title: t('Always native'), hint: t('Native buttons and lists only. If WhatsApp refuses them, the message fails.') },
    ];
    const rows: { key: 'typing_auto' | 'typing_agents' | 'read_receipts'; title: string; hint: string }[] = [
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
                <div className="grid gap-2" data-test="interactive-mode">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="text-sm font-medium">{t('Interactive messages')}</h3>
                        <ExperimentalBadge />
                    </div>
                    <p className="text-xs text-muted-foreground">{t('Buttons, lists and link buttons in Live Chat, chatbot menus, templates and Quick Send.')}</p>
                    <div className="grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label={t('Interactive messages')}>
                        {modes.map((m) => (
                            <button
                                key={m.value}
                                type="button"
                                role="radio"
                                aria-checked={form.interactive === m.value}
                                disabled={!canUpdate}
                                onClick={() => setForm((f) => ({ ...f, interactive: m.value }))}
                                className={cn('grid gap-1 rounded-xl border p-3 text-left transition-colors', form.interactive === m.value ? 'border-primary bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]' : 'hover:bg-accent/60')}
                            >
                                <span className="text-sm font-medium">{m.title}</span>
                                <span className="text-xs text-muted-foreground">{m.hint}</span>
                            </button>
                        ))}
                    </div>
                    {textMenus.map((n) => (
                        <p key={n.id} className="text-xs text-muted-foreground">
                            {t(':number uses text menus until :until (native refused 3 times in a row).', { number: n.name, until: formatDateTime(n.until) })}
                        </p>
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
                <div id="sending-safety" className="grid gap-3 border-t pt-6">
                    <Heading variant="small" title={t('Sending safety')} description={t('Applies to campaigns on all your numbers. Prefilled with what MsgCRM recommends; a number can have its own settings on its page. STOP / UNSUBSCRIBE / "band karo" opt-outs and the consent tick always apply.')} />
                    <SendingSafetyForm url="/settings/sending-safety" recommended={safety.recommended} values={safety.values} canUpdate={canUpdate} />
                </div>
            </div>
        </>
    );
}
