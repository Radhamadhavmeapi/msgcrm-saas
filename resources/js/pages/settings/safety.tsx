import { Head, router } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/hooks/use-trans';

type Key = 'name_mismatch' | 'change_history' | 'risky_message' | 'suspicious' | 'known_customer' | 'duplicate_photo' | 'agent_prompt';
type Props = { settings: Record<Key, boolean>; canUpdate: boolean };

/** Settings → Safety: anti-fraud hints in Live Chat and contacts. Everything stays inside this workspace. */
export default function SafetySettings({ settings, canUpdate }: Props) {
    const { t } = useTrans();
    const [form, setForm] = useState(settings);
    const [saving, setSaving] = useState(false);
    const rows: { key: Key; title: string; hint: string }[] = [
        { key: 'name_mismatch', title: t('Name mismatch warning'), hint: t('Shows "⚠ WhatsApp name: …" when the saved name and the WhatsApp name clearly differ.') },
        { key: 'change_history', title: t('Name and photo change history'), hint: t('Records when a contact changes their WhatsApp name or profile photo and shows it on the contact.') },
        { key: 'risky_message', title: t('Risky-message alert'), hint: t('Red banner when a new contact (or one who just changed name or photo) asks for payment, UPI, bank details or an OTP.') },
        { key: 'suspicious', title: t('Suspicious-number flag'), hint: t('Flags new chats from a country you never chatted with, or from a number you blocked before.') },
        { key: 'known_customer', title: t('Known customer badge'), hint: t('✓ for contacts with a won deal, or 10+ messages over 30+ days.') },
        { key: 'duplicate_photo', title: t('Duplicate photo warning'), hint: t('Warns when a contact uses the same profile photo as another contact with a different number.') },
        { key: 'agent_prompt', title: t('Confirm before sending payment or OTP details'), hint: t('Asks your team to confirm before sending bank details, a UPI ID, an OTP-like code or a card number.') },
    ];
    const save = () => {
        setSaving(true);
        router.put('/settings/safety', form, { preserveScroll: true, onFinish: () => setSaving(false) });
    };

    return (
        <>
            <Head title={t('Safety')} />
            <div className="space-y-6">
                <Heading variant="small" title={t('Safety')} description={t('Warnings that help your team spot fake or risky chats. Checks only use this workspace\'s own data.')} />
                <div className="divide-y rounded-xl border" data-test="safety-settings">
                    {rows.map((r) => (
                        <label key={r.key} className="flex min-h-11 items-start justify-between gap-4 p-4">
                            <span className="grid gap-0.5">
                                <span className="text-sm font-medium">{r.title}</span>
                                <span className="text-xs text-muted-foreground">{r.hint}</span>
                            </span>
                            <Switch checked={form[r.key]} disabled={!canUpdate} onCheckedChange={(v) => setForm((f) => ({ ...f, [r.key]: v }))} aria-label={r.title} />
                        </label>
                    ))}
                </div>
                {canUpdate && (
                    <Button onClick={save} disabled={saving} className="min-h-11 gap-1.5">
                        {saving ? <Spinner /> : <ShieldAlert className="size-4" />}
                        {t('Save')}
                    </Button>
                )}
            </div>
        </>
    );
}

SafetySettings.layout = {
    breadcrumbs: [{ title: 'Settings', href: '/settings/workspace' }],
};
