import { Check, CheckCheck, Clock, Search } from 'lucide-react';
import { useState } from 'react';
import { initials } from '@/components/contacts/tag-pill';
import type { ChatMessage } from '@/components/inbox/message-bubble';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';

type ChatRef = { id: number; name: string | null; phone: string; opted_out: boolean };

/** Pick up to 5 chats to forward a message to. */
export function ForwardDialog({ chats, onClose, onSubmit, busy, error }: { chats: ChatRef[]; onClose: () => void; onSubmit: (ids: number[]) => void; busy: boolean; error: string | null }) {
    const { t } = useTrans();
    const [q, setQ] = useState('');
    const [ids, setIds] = useState<number[]>([]);
    const shown = chats.filter((c) => !q || (c.name ?? '').toLowerCase().includes(q.toLowerCase()) || c.phone.includes(q.replace(/\D/g, '') || '§')).slice(0, 50);

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md" data-test="forward-dialog">
                <DialogHeader>
                    <DialogTitle>{t('Forward message')}</DialogTitle>
                    <DialogDescription>{t('Pick up to 5 chats. Each gets it as a normal reply from that chat\'s number.')}</DialogDescription>
                </DialogHeader>
                <div className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search name or number')} className="pl-8" aria-label={t('Search chats')} />
                </div>
                <ul className="max-h-72 overflow-y-auto">
                    {shown.map((c) => {
                        const on = ids.includes(c.id);

                        return (
                            <li key={c.id}>
                                <label className="flex cursor-pointer items-center gap-3 rounded-md px-2 py-1.5 hover:bg-accent">
                                    <Checkbox checked={on} disabled={c.opted_out || (!on && ids.length >= 5)} onCheckedChange={(v) => setIds((x) => (v ? [...x, c.id] : x.filter((y) => y !== c.id)))} />
                                    <span className="flex size-8 items-center justify-center rounded-full bg-[var(--chat-panel)] text-xs font-semibold">{initials(c.name, c.phone)}</span>
                                    <span className="min-w-0 flex-1 truncate text-sm">{c.name || formatPhone(c.phone)}</span>
                                    {c.opted_out && <span className="text-[11px] text-muted-foreground">{t('Opted out')}</span>}
                                </label>
                            </li>
                        );
                    })}
                </ul>
                {error && <p className="text-sm text-destructive-foreground">{error}</p>}
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>{t('Cancel')}</Button>
                    <Button variant="gradient" disabled={!ids.length || busy} onClick={() => onSubmit(ids)}>{t('Forward (:n)', { n: ids.length })}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Sent / delivered / read times of one message. */
export function MessageInfoDialog({ m, onClose, format }: { m: ChatMessage; onClose: () => void; format: (iso: string) => string }) {
    const { t } = useTrans();
    const rows = m.direction === 'out'
        ? [
              { icon: <CheckCheck className="size-4 text-[#53bdeb]" />, label: t('Read'), at: m.read_at },
              { icon: <CheckCheck className="size-4" />, label: t('Delivered'), at: m.delivered_at },
              { icon: <Check className="size-4" />, label: t('Sent'), at: m.sent_at ?? m.created_at },
          ]
        : [{ icon: <Clock className="size-4" />, label: t('Received'), at: m.created_at }];

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-sm" data-test="message-info">
                <DialogHeader>
                    <DialogTitle>{t('Message info')}</DialogTitle>
                    <DialogDescription className="line-clamp-3">{m.interactive?.body ?? m.body ?? m.label ?? `[${m.type}]`}</DialogDescription>
                </DialogHeader>
                <dl className="grid gap-2 text-sm">
                    {rows.map((r) => (
                        <div key={r.label} className="flex items-center gap-2">
                            {r.icon}
                            <dt className="font-medium">{r.label}</dt>
                            <dd className="ml-auto text-muted-foreground">{r.at ? format(r.at) : '—'}</dd>
                        </div>
                    ))}
                    {m.sender && <div className="flex gap-2 text-xs text-muted-foreground"><dt>{t('Sent by')}</dt><dd className="ml-auto">{m.sender}</dd></div>}
                    {m.interactive?.delivery && <div className="flex gap-2 text-xs text-muted-foreground"><dt>{t('Delivery')}</dt><dd className="ml-auto">{m.interactive.delivery}</dd></div>}
                </dl>
            </DialogContent>
        </Dialog>
    );
}

/** Send a location pin (typed coordinates or this device's position). */
export function LocationDialog({ onClose, onSubmit }: { onClose: () => void; onSubmit: (l: { lat: number; lng: number; name: string; address: string }) => void }) {
    const { t } = useTrans();
    const [lat, setLat] = useState('');
    const [lng, setLng] = useState('');
    const [name, setName] = useState('');
    const [address, setAddress] = useState('');
    const [err, setErr] = useState<string | null>(null);
    const ok = Number.isFinite(parseFloat(lat)) && Number.isFinite(parseFloat(lng)) && Math.abs(parseFloat(lat)) <= 90 && Math.abs(parseFloat(lng)) <= 180;
    const here = () =>
        navigator.geolocation?.getCurrentPosition(
            (p) => { setLat(p.coords.latitude.toFixed(6)); setLng(p.coords.longitude.toFixed(6)); },
            () => setErr(t('Could not read this device\'s location.')),
        );

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Send location')}</DialogTitle>
                    <DialogDescription>{t('Paste coordinates (from a maps app) or use this device\'s position.')}</DialogDescription>
                </DialogHeader>
                <div className="grid grid-cols-2 gap-2">
                    <div className="grid gap-1"><Label htmlFor="loc-lat">{t('Latitude')}</Label><Input id="loc-lat" inputMode="decimal" value={lat} onChange={(e) => setLat(e.target.value)} placeholder="19.0760" /></div>
                    <div className="grid gap-1"><Label htmlFor="loc-lng">{t('Longitude')}</Label><Input id="loc-lng" inputMode="decimal" value={lng} onChange={(e) => setLng(e.target.value)} placeholder="72.8777" /></div>
                    <div className="col-span-2 grid gap-1"><Label htmlFor="loc-name">{t('Place name (optional)')}</Label><Input id="loc-name" value={name} maxLength={200} onChange={(e) => setName(e.target.value)} /></div>
                    <div className="col-span-2 grid gap-1"><Label htmlFor="loc-addr">{t('Address (optional)')}</Label><Input id="loc-addr" value={address} maxLength={300} onChange={(e) => setAddress(e.target.value)} /></div>
                </div>
                {err && <p className="text-sm text-destructive-foreground">{err}</p>}
                <DialogFooter className="gap-2 sm:justify-between">
                    <Button variant="outline" onClick={here}>{t('Use my location')}</Button>
                    <Button variant="gradient" disabled={!ok} onClick={() => onSubmit({ lat: parseFloat(lat), lng: parseFloat(lng), name, address })}>{t('Send')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Send a contact card (name + phone). */
export function ContactCardDialog({ onClose, onSubmit }: { onClose: () => void; onSubmit: (c: { name: string; phone: string }) => void }) {
    const { t } = useTrans();
    const [name, setName] = useState('');
    const [phone, setPhone] = useState('');
    const ok = name.trim().length > 0 && phone.replace(/\D/g, '').length >= 8;

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{t('Send contact')}</DialogTitle>
                    <DialogDescription>{t('The customer can save or message this contact.')}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <div className="grid gap-1"><Label htmlFor="cc-name">{t('Name')}</Label><Input id="cc-name" value={name} maxLength={100} onChange={(e) => setName(e.target.value)} /></div>
                    <div className="grid gap-1"><Label htmlFor="cc-phone">{t('Phone with country code')}</Label><Input id="cc-phone" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="+91 98765 43210" /></div>
                </div>
                <DialogFooter>
                    <Button variant="gradient" disabled={!ok} onClick={() => onSubmit({ name: name.trim(), phone })}>{t('Send')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
