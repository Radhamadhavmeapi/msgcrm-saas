import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowDownLeft, ArrowLeft, ArrowUpRight, LogOut, QrCode, RefreshCw, Send, Trash2, Wrench } from 'lucide-react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { ConnectDialog } from '@/components/numbers/connect-dialog';
import { relativeTime } from '@/components/numbers/number-card';
import { NumberStatusBadge } from '@/components/numbers/number-status';
import { PageBody, PageHeader } from '@/components/page-header';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useNumbersLive } from '@/hooks/use-numbers-live';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';
import type { Linking, WaNumberCard } from '@/types';

type Msg = { id: number; direction: 'in' | 'out'; type: string; body: string | null; remote_phone: string | null; remote_name: string | null; status: string; created_at: string };

type Props = {
    number: WaNumberCard;
    linking: Linking | null;
    stats: { received_today: number; sent_today: number };
    recent: Msg[];
    canManage: boolean;
    workspaceId: number;
};

function Section({ title, description, children, className }: { title: string; description?: string; children: React.ReactNode; className?: string }) {
    return (
        <section className={cn('rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm', className)}>
            <h2 className="text-sm font-semibold">{title}</h2>
            {description && <p className="mt-0.5 text-xs text-muted-foreground">{description}</p>}
            <div className="mt-4">{children}</div>
        </section>
    );
}

function Confirm({ trigger, title, description, action, onConfirm }: { trigger: React.ReactNode; title: string; description: string; action: string; onConfirm: () => void }) {
    const { t } = useTrans();

    return (
        <Dialog>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="rounded-2xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">{t('Cancel')}</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button variant="destructive" onClick={onConfirm}>
                            {action}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function NumberShow({ number: initial, linking: initialLinking, stats, recent, canManage, workspaceId }: Props) {
    const { t, locale } = useTrans();
    const initialList = useMemo(() => [initial], [initial]);
    const { numbers, linking } = useNumbersLive(workspaceId, initialList, initialLinking);
    const number = numbers.find((n) => n.id === initial.id) ?? initial;
    const [relink, setRelink] = useState(!!initialLinking);
    const linkingNow = linking[number.id] ?? null;
    const connected = number.status === 'connected';

    return (
        <>
            <Head title={number.name || formatPhone(number.phone) || t('Number')} />
            <PageBody>
                <Link href="/numbers" className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" />
                    {t('Numbers')}
                </Link>
                <PageHeader
                    title={number.name || t('New number')}
                    description={
                        <span className="flex flex-wrap items-center gap-2">
                            <NumberStatusBadge status={number.status} />
                            {number.phone && <span className="tabular">{formatPhone(number.phone)}</span>}
                            {connected && number.connected_at && <span>· {t('connected :when', { when: relativeTime(number.connected_at, locale) ?? '' })}</span>}
                            {!connected && number.last_error && <Badge variant="muted">{t(`error.${number.last_error}`) !== `error.${number.last_error}` ? t(`error.${number.last_error}`) : number.last_error}</Badge>}
                        </span>
                    }
                    actions={
                        canManage && (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href={`/numbers/${number.id}/tools`}>
                                        <Wrench />
                                        {t('Profile & tools')}
                                    </Link>
                                </Button>
                                {(number.status === 'disconnected' || number.status === 'connecting') && (
                                    <Button variant="outline" onClick={() => router.post(`/numbers/${number.id}/reconnect`, {}, { preserveScroll: true })}>
                                        <RefreshCw />
                                        {t('Reconnect')}
                                    </Button>
                                )}
                                {!connected && (
                                    <Button variant="gradient" onClick={() => setRelink(true)}>
                                        <QrCode />
                                        {t('Link again')}
                                    </Button>
                                )}
                                {connected && (
                                    <Confirm
                                        trigger={
                                            <Button variant="outline">
                                                <LogOut />
                                                {t('Log out')}
                                            </Button>
                                        }
                                        title={t('Log out this number?')}
                                        description={t('The device is unlinked from WhatsApp. Its session is archived (not deleted) and you can link it again any time.')}
                                        action={t('Log out')}
                                        onConfirm={() => router.post(`/numbers/${number.id}/logout`, {}, { preserveScroll: true })}
                                    />
                                )}
                            </>
                        )
                    }
                />

                <div className="grid gap-4 lg:grid-cols-3">
                    <div className="grid gap-4 lg:col-span-2">
                        <Section title={t('Recent messages')} description={t(':in received and :out sent today', { in: stats.received_today, out: stats.sent_today })}>
                            {recent.length === 0 ? (
                                <EmptyState illustration="chat" title={t('No messages yet')} description={t('Messages to and from this number will show here.')} className="border-0 bg-transparent py-6" />
                            ) : (
                                <ul className="grid gap-2">
                                    {recent.map((m) => (
                                        <li key={m.id} className="flex gap-3 rounded-xl border bg-surface/50 p-3">
                                            <span className={cn('mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full', m.direction === 'in' ? 'bg-[color-mix(in_oklab,var(--ai-from)_14%,transparent)] text-ai' : 'bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] text-brand')}>
                                                {m.direction === 'in' ? <ArrowDownLeft className="size-4" /> : <ArrowUpRight className="size-4" />}
                                            </span>
                                            <div className="grid min-w-0 flex-1 gap-0.5">
                                                <span className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                                    <span className="truncate">
                                                        {m.remote_name ? `${m.remote_name} · ` : ''}
                                                        <span className="tabular">{formatPhone(m.remote_phone)}</span>
                                                    </span>
                                                    <span className="shrink-0">{relativeTime(m.created_at, locale)}</span>
                                                </span>
                                                <span className="text-sm break-words">{m.body ?? <em className="text-muted-foreground">[{m.type}]</em>}</span>
                                                {m.direction === 'out' && <span className="text-[11px] text-muted-foreground">{t(`msg.${m.status}`)}</span>}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>
                    </div>

                    <div className="grid content-start gap-4">
                        {canManage && (
                            <Section title={t('Settings')} description={t('Caps protect the number from being flagged.')}>
                                <Form action={`/numbers/${number.id}`} method="patch" options={{ preserveScroll: true }} className="grid gap-4">
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="name">{t('Name')}</Label>
                                                <Input id="name" name="name" defaultValue={number.name ?? ''} maxLength={100} />
                                                <InputError message={errors.name} />
                                            </div>
                                            <div className="grid grid-cols-2 gap-3">
                                                <div className="grid gap-2">
                                                    <Label htmlFor="hourly_cap">{t('Per hour')}</Label>
                                                    <Input id="hourly_cap" name="hourly_cap" type="number" min={1} defaultValue={number.hourly_cap ?? ''} placeholder="—" />
                                                    <InputError message={errors.hourly_cap} />
                                                </div>
                                                <div className="grid gap-2">
                                                    <Label htmlFor="daily_cap">{t('Per day')}</Label>
                                                    <Input id="daily_cap" name="daily_cap" type="number" min={1} defaultValue={number.daily_cap ?? ''} placeholder="—" />
                                                    <InputError message={errors.daily_cap} />
                                                </div>
                                            </div>
                                            <Button disabled={processing} className="w-fit">
                                                {processing && <Spinner />}
                                                {t('Save')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </Section>
                        )}

                        {canManage && (
                            <Section title={t('Send test message')} description={t('Temporary tool to check the number works.')}>
                                <Form action={`/numbers/${number.id}/test-message`} method="post" options={{ preserveScroll: true }} resetOnSuccess={['text']} className="grid gap-3">
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="to">{t('To (with country code)')}</Label>
                                                <Input id="to" name="to" inputMode="tel" placeholder="+91 98765 43210" required />
                                                <InputError message={errors.to} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="text">{t('Message')}</Label>
                                                <Textarea id="text" name="text" rows={3} maxLength={1000} defaultValue={t('Hello from :app 👋', { app: 'MsgCrm' })} required />
                                                <InputError message={errors.text} />
                                            </div>
                                            <Button variant="gradient" disabled={processing || !connected} className="w-fit">
                                                {processing ? <Spinner /> : <Send />}
                                                {t('Send')}
                                            </Button>
                                            {!connected && <p className="text-xs text-muted-foreground">{t('Connect the number first.')}</p>}
                                        </>
                                    )}
                                </Form>
                            </Section>
                        )}

                        {canManage && (
                            <Section title={t('Remove number')} description={t('Unlinks the device and removes the number from this workspace. Message history is kept.')} className="border-[color-mix(in_oklab,var(--destructive)_30%,transparent)]">
                                <Confirm
                                    trigger={
                                        <Button variant="outline" className="text-destructive-foreground">
                                            <Trash2 />
                                            {t('Remove')}
                                        </Button>
                                    }
                                    title={t('Remove this number?')}
                                    description={t('It frees a slot on your plan. The WhatsApp session is archived, not deleted.')}
                                    action={t('Remove')}
                                    onConfirm={() => router.delete(`/numbers/${number.id}`)}
                                />
                            </Section>
                        )}
                    </div>
                </div>
            </PageBody>

            {canManage && <ConnectDialog open={relink} onOpenChange={setRelink} linking={relink ? linkingNow : null} relinkId={number.id} />}
        </>
    );
}

const numberLabel = (n: { name?: string | null; phone?: string | null }) => n.name || (n.phone ? `+${n.phone}` : 'Number');

NumberShow.layout = ({ number }: Props) => ({
    breadcrumbs: [{ title: 'Numbers', href: '/numbers' }, { title: numberLabel(number), href: `/numbers/${number.id}`, raw: true }],
});
