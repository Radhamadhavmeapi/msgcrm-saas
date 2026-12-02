import { router, usePage } from '@inertiajs/react';
import { BellRing, Download, Play, Volume2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/hooks/use-trans';
import type { ChatAlertSettings, ChatShared, SoundName } from '@/lib/chat-alerts';
import { canInstall, hasPushSubscription, installApp, onInstallable, playSound, pushSupported, SOUNDS, subscribePush, unsubscribePush } from '@/lib/chat-alerts';
import { postJson } from '@/lib/http';

/** Settings -> Notifications: which chats alert me, sound, push on this device, install the app. */
export function ChatAlertsSettings() {
    const { t } = useTrans();
    const chat = usePage<{ chat: ChatShared }>().props.chat;
    const [s, setS] = useState<ChatAlertSettings | null>(chat?.alerts ?? null);
    const [device, setDevice] = useState<'unsupported' | 'off' | 'on' | 'blocked'>('off');
    const [installable, setInstallable] = useState(canInstall());
    const [note, setNote] = useState<string | null>(null);

    useEffect(() => {
        if (!pushSupported()) return setDevice('unsupported');
        if (Notification.permission === 'denied') return setDevice('blocked');
        void hasPushSubscription().then((on) => setDevice(on ? 'on' : 'off'));
    }, []);
    useEffect(() => {
        const off = onInstallable(() => setInstallable(true));

        return () => void off();
    }, []);

    if (!chat || !s) return null;
    const dirty = JSON.stringify(s) !== JSON.stringify(chat.alerts);
    const soundLabel: Record<SoundName, string> = { chime: t('Chime'), pop: t('Pop'), ding: t('Ding'), bell: t('Bell') };

    const toggleDevice = async (on: boolean) => {
        setNote(null);
        if (!on) {
            await unsubscribePush();
            return setDevice('off');
        }
        if ((await Notification.requestPermission()) !== 'granted') return setDevice('blocked');
        if (!chat.vapidPublic) return setNote(t('Background push is not set up on this platform yet; notifications show while the app is open.'));
        setDevice((await subscribePush(chat.vapidPublic).catch(() => false)) ? 'on' : 'off');
    };

    return (
        <section className="space-y-4">
            <Heading variant="small" title={t('Live Chat alerts')} description={t('Sound and notifications for new customer messages.')} />
            <div className="grid gap-4 rounded-xl border p-4">
                <div className="grid gap-2">
                    <Label>{t('Alert me about')}</Label>
                    <div role="radiogroup" className="grid gap-2 sm:grid-cols-3">
                        {(
                            [
                                ['all', t('All chats'), t('Every new message in this workspace')],
                                ['assigned', t('Only assigned to me'), t('Chats assigned to you, plus @mentions')],
                                ['mentions', t('Only mentions'), t('When a teammate @mentions you in a note')],
                            ] as const
                        ).map(([key, label, hint]) => (
                            <button key={key} type="button" role="radio" aria-checked={s.scope === key} aria-current={s.scope === key ? 'page' : undefined} onClick={() => setS({ ...s, scope: key })} className="nav-item grid gap-0.5 rounded-xl border p-3 text-left text-sm">
                                <span className="font-medium">{label}</span>
                                <span className="text-xs text-muted-foreground">{hint}</span>
                            </button>
                        ))}
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <label className="flex items-center gap-2 text-sm">
                        <Switch checked={s.sound} onCheckedChange={(v) => setS({ ...s, sound: v })} />
                        <Volume2 className="size-4 text-muted-foreground" />
                        {t('Play a sound')}
                    </label>
                    <Select value={s.sound_name} onValueChange={(v) => { setS({ ...s, sound_name: v as SoundName }); playSound(v as SoundName); }} disabled={!s.sound}>
                        <SelectTrigger className="h-8 w-32" aria-label={t('Sound')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {SOUNDS.map((n) => (
                                <SelectItem key={n} value={n}>
                                    {soundLabel[n]}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Button type="button" variant="ghost" size="sm" disabled={!s.sound} onClick={() => playSound(s.sound_name)}>
                        <Play className="size-3.5" />
                        {t('Preview')}
                    </Button>
                </div>
                <label className="flex items-center gap-2 text-sm">
                    <Switch checked={s.push} onCheckedChange={(v) => setS({ ...s, push: v })} />
                    <BellRing className="size-4 text-muted-foreground" />
                    {t('Push notifications (also when the tab is in the background or closed)')}
                </label>
                <div>
                    <Button variant="gradient" size="sm" disabled={!dirty} onClick={() => router.put('/settings/chat-alerts', s, { preserveScroll: true })}>
                        {t('Save alerts')}
                    </Button>
                </div>
            </div>

            <div className="grid gap-3 rounded-xl border p-4 text-sm">
                <p className="font-medium">{t('This device')}</p>
                {device === 'unsupported' ? (
                    <p className="text-muted-foreground">{t('This browser does not support push notifications. On iPhone, add the app to your Home Screen first.')}</p>
                ) : device === 'blocked' ? (
                    <p className="text-muted-foreground">{t('Notifications are blocked for this site. Allow them from the lock icon in the address bar.')}</p>
                ) : (
                    <label className="flex items-center gap-2">
                        <Switch checked={device === 'on'} onCheckedChange={toggleDevice} />
                        {device === 'on' ? t('Notifications on for this browser') : t('Turn on notifications for this browser')}
                    </label>
                )}
                {note && <p className="text-xs text-muted-foreground">{note}</p>}
                <div className="flex flex-wrap gap-2">
                    {device === 'on' && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={async () => {
                                const r = await postJson<{ sent: number }>('/push/test');
                                setNote(r.ok && r.data.sent > 0 ? t('Test sent. Switch to another tab to see it.') : t('Could not send a test right now.'));
                            }}
                        >
                            {t('Send a test')}
                        </Button>
                    )}
                    {installable && (
                        <Button size="sm" variant="outline" onClick={() => void installApp().then(() => setInstallable(false))}>
                            <Download className="size-3.5" />
                            {t('Install the app')}
                        </Button>
                    )}
                </div>
            </div>
        </section>
    );
}
