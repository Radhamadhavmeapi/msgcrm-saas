import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Copy, FileSpreadsheet, Plug, ShoppingBag, ShoppingCart, Trash2, Webhook } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { IconTile } from '@/components/ui/icon-tile';
import type { TileTone } from '@/components/ui/icon-tile';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { useClipboard } from '@/hooks/use-clipboard';
import { MessageEditor } from '@/components/messaging/message-editor';
import { useTrans } from '@/hooks/use-trans';

const storeVars = (t: (k: string) => string) => [
    { key: 'customer_name', label: t('Customer name'), description: t('Name on the order.'), example: 'Priya Sharma' },
    { key: 'order_id', label: t('Order number'), description: t('The store order number.'), example: '#1042' },
    { key: 'order_total', label: t('Order total'), description: t('Total with currency.'), example: '₹1,250' },
    { key: 'order_status', label: t('Order status'), description: t('e.g. shipped, delivered.'), example: 'shipped' },
    { key: 'tracking_url', label: t('Tracking link'), description: t('Shipment tracking link.'), example: 'https://track.example/123' },
    { key: 'checkout_url', label: t('Checkout link'), description: t('Abandoned cart: link back to the cart.'), example: 'https://shop.example/cart/abc' },
    { key: 'items', label: t('Items'), description: t('Items in the order.'), example: 'Kaju katli × 2' },
];

type Rule = { enabled?: boolean; template_id?: number | null; text?: string | null; delay_minutes?: number };
type Row = { id: number; type: string; name: string; wa_number_id: number | null; settings: { rules?: Record<string, Rule>; tag_id?: number | null; create_contacts?: boolean } | null; is_active: boolean; events_count: number; last_event_at: string | null; url: string; has_secret: boolean; log: { event: string; status: string; summary: string | null; created_at: string }[] };
type Props = { integrations: Row[]; events: Record<string, string[]>; templates: { id: number; name: string }[]; numbers: { id: number; name: string | null; phone: string | null }[]; tags: { id: number; name: string }[] };

const META: Record<string, { icon: typeof Plug; tone: TileTone }> = {
    woocommerce: { icon: ShoppingCart, tone: 'violet' },
    shopify: { icon: ShoppingBag, tone: 'emerald' },
    webhook: { icon: Webhook, tone: 'indigo' },
    sheets: { icon: FileSpreadsheet, tone: 'teal' },
};

/** Google Apps Script for Sheets, written with the brand the customer sees (white-label: no platform name). */
function sheetsScript(url: string, app: string): string {
    const name = (app || 'CRM').replace(/['\\\n\r]/g, '').slice(0, 60);

    return `// ${name} ↔ Google Sheets. Extensions → Apps Script, paste, save, then:
// 1) Triggers → Add trigger → onEdit-like "On change" for sendNewRows (new rows → ${name})
// 2) Deploy → New deployment → Web app (anyone) and paste its URL as a ${name} webhook
//    (Developer → Webhooks) to append incoming messages / new contacts to the sheet.
const WEBHOOK_URL = '${url}';
const LOG_SHEET = '${name}';

function sendNewRows() {
  const sheet = SpreadsheetApp.getActiveSheet();
  const rows = sheet.getDataRange().getValues();
  const head = rows[0].map(String);
  const props = PropertiesService.getDocumentProperties();
  const last = Number(props.getProperty('lastRow') || 1);
  for (let i = last; i < rows.length; i++) {
    const data = {};
    head.forEach((h, j) => (data[h.toLowerCase()] = String(rows[i][j])));
    if (data.phone) UrlFetchApp.fetch(WEBHOOK_URL, { method: 'post', contentType: 'application/json', payload: JSON.stringify(data), muteHttpExceptions: true });
  }
  props.setProperty('lastRow', String(rows.length));
}

function doPost(e) {
  const body = JSON.parse(e.postData.contents);
  const d = body.data || {};
  const book = SpreadsheetApp.getActiveSpreadsheet();
  const sheet = book.getSheetByName(LOG_SHEET) || book.insertSheet(LOG_SHEET);
  if (sheet.getLastRow() === 0) sheet.appendRow(['time', 'event', 'phone', 'name', 'text']);
  sheet.appendRow([body.created_at, body.event, d.from || d.phone || '', d.name || '', d.text || '']);
  return ContentService.createTextOutput('ok');
}`;
}

function IntegrationDialog({ row, type, open, onOpenChange, p }: { row: Row | null; type: string; open: boolean; onOpenChange: (o: boolean) => void; p: Props }) {
    const { t } = useTrans();
    const appName = (usePage().props as { brand?: { app_name?: string } }).brand?.app_name ?? '';
    const [, copy] = useClipboard();
    const label: Record<string, string> = {
        order_created: t('Order placed'),
        order_shipped: t('Order shipped / completed'),
        order_cancelled: t('Order cancelled'),
        abandoned_cart: t('Abandoned checkout'),
        incoming: t('Every incoming request'),
        new_row: t('New sheet row'),
    };
    const form = useForm({
        type,
        name: row?.name ?? ({ woocommerce: 'WooCommerce', shopify: 'Shopify', webhook: 'Zapier / Make', sheets: 'Google Sheets' } as Record<string, string>)[type],
        secret: '',
        wa_number_id: row?.wa_number_id ? String(row.wa_number_id) : '',
        settings: { rules: row?.settings?.rules ?? {}, tag_id: row?.settings?.tag_id ?? null, create_contacts: row?.settings?.create_contacts ?? true },
        is_active: row?.is_active ?? true,
    });
    const s = form.data.settings;
    const setRule = (ev: string, patch: Rule) => form.setData('settings', { ...s, rules: { ...s.rules, [ev]: { ...(s.rules[ev] ?? {}), ...patch } } });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{row ? t('Edit :name', { name: row.name }) : t('Connect :name', { name: form.data.name })}</DialogTitle>
                    <DialogDescription>
                        {type === 'woocommerce' && t('WooCommerce → Settings → Advanced → Webhooks: add "Order created" and "Order updated" with the URL below (API version WP REST v3) and the same secret.')}
                        {type === 'shopify' && t('Shopify admin → Settings → Notifications → Webhooks: add Order creation, Order fulfillment, Order cancellation and Checkout creation (JSON) with the URL below. Paste the signing key shown there as the secret.')}
                        {type === 'webhook' && t('In Zapier, Make or Pabbly add a "Webhook / HTTP POST" step to the URL below with JSON: {"phone": "...", "name": "...", "tags": [...], "template_id": 12, "vars": {...}}.')}
                        {type === 'sheets' && t('Paste the Apps Script below into your Google Sheet. Columns named phone, name, email become contacts; new rows can trigger a message.')}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, wa_number_id: d.wa_number_id || null, secret: d.secret || null }) as typeof d);
                        const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
                        row ? form.put(`/integrations/${row.id}`, done) : form.post('/integrations', done);
                    }}
                >
                    {row && (
                        <div className="grid gap-1.5">
                            <Label>{t('Webhook URL')}</Label>
                            <div className="flex gap-2">
                                <code className="flex-1 overflow-x-auto rounded-lg bg-muted px-3 py-2 text-xs whitespace-nowrap">{row.url}</code>
                                <Button type="button" size="icon" variant="outline" className="size-9 shrink-0" onClick={() => copy(row.url)} aria-label={t('Copy')}>
                                    <Copy className="size-4" />
                                </Button>
                            </div>
                        </div>
                    )}
                    {row && type === 'sheets' && (
                        <div className="grid gap-1.5">
                            <div className="flex items-center justify-between">
                                <Label>{t('Apps Script')}</Label>
                                <Button type="button" size="sm" variant="outline" onClick={() => copy(sheetsScript(row.url, appName))}>
                                    <Copy className="size-3.5" />
                                    {t('Copy script')}
                                </Button>
                            </div>
                            <pre className="max-h-48 overflow-auto rounded-lg bg-zinc-950 p-3 text-[11px] text-zinc-100">{sheetsScript(row.url, appName)}</pre>
                        </div>
                    )}
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} aria-label={t('Name')} required />
                        {(type === 'woocommerce' || type === 'shopify' || type === 'webhook') && (
                            <Input type="password" value={form.data.secret} onChange={(e) => form.setData('secret', e.target.value)} placeholder={row?.has_secret ? t('Secret set (leave empty to keep)') : t('Signing secret (recommended)')} aria-label={t('Signing secret')} autoComplete="new-password" />
                        )}
                        <Select value={form.data.wa_number_id || 'auto'} onValueChange={(v) => form.setData('wa_number_id', v === 'auto' ? '' : v)}>
                            <SelectTrigger aria-label={t('Send from')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="auto">{t('First connected number')}</SelectItem>
                                {p.numbers.map((n) => (
                                    <SelectItem key={n.id} value={String(n.id)}>
                                        {n.name || n.phone}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select value={s.tag_id ? String(s.tag_id) : 'none'} onValueChange={(v) => form.setData('settings', { ...s, tag_id: v === 'none' ? null : Number(v) })}>
                            <SelectTrigger aria-label={t('Tag contacts')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">{t('No tag')}</SelectItem>
                                {p.tags.map((x) => (
                                    <SelectItem key={x.id} value={String(x.id)}>
                                        {t('Tag: :name', { name: x.name })}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={s.create_contacts} onCheckedChange={(v) => form.setData('settings', { ...s, create_contacts: v === true })} />
                        {t('Save customers as contacts')}
                    </label>
                    <fieldset className="grid gap-3">
                        <legend className="mb-1 text-sm font-medium">{t('WhatsApp messages')}</legend>
                        {(p.events[type] ?? []).map((ev) => {
                            const r = s.rules[ev] ?? {};

                            return (
                                <div key={ev} className="grid gap-2 rounded-xl border p-3">
                                    <label className="flex items-center justify-between text-sm font-medium">
                                        {label[ev]}
                                        <Switch checked={!!r.enabled} onCheckedChange={(v) => setRule(ev, { enabled: v })} />
                                    </label>
                                    {r.enabled && (
                                        <>
                                            <Select value={r.template_id ? String(r.template_id) : 'text'} onValueChange={(v) => setRule(ev, { template_id: v === 'text' ? null : Number(v) })}>
                                                <SelectTrigger aria-label={t('Template')}>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="text">{t('Write a message')}</SelectItem>
                                                    {p.templates.map((x) => (
                                                        <SelectItem key={x.id} value={String(x.id)}>
                                                            {t('Template: :name', { name: x.name })}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            {!r.template_id && <MessageEditor compact rows={2} value={r.text ?? ''} onChange={(v) => setRule(ev, { text: v })} aria-label={t('Message')} extraGroupLabel={t('Store order')} extraVariables={storeVars(t)} hint={t('e.g. Hi {{customer_name}}, order {{order_id}} ({{order_total}}) is confirmed!')} />}
                                            {ev === 'abandoned_cart' && (
                                                <label className="flex items-center gap-2 text-xs">
                                                    {t('Send after')}
                                                    <Input type="number" min={15} value={r.delay_minutes ?? 60} onChange={(e) => setRule(ev, { delay_minutes: Number(e.target.value) })} className="h-8 w-20" />
                                                    {t('minutes, unless they order')}
                                                </label>
                                            )}
                                        </>
                                    )}
                                </div>
                            );
                        })}
                        <p className="text-xs text-muted-foreground">{t('Variables: {{customer_name}}, {{order_id}}, {{order_total}}, {{order_status}}, {{items}}, {{tracking_url}}, {{checkout_url}} (and any field you send). Opted-out customers are never messaged.')}</p>
                    </fieldset>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {row ? t('Save') : t('Create and show the webhook URL')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Integrations(p: Props) {
    const { t, locale } = useTrans();
    const [open, setOpen] = useState<{ row: Row | null; type: string } | null>(null);
    const cards = [
        { type: 'woocommerce', name: 'WooCommerce', desc: t('Order confirmations, shipping updates and cancellations on WhatsApp.') },
        { type: 'shopify', name: 'Shopify', desc: t('Orders, fulfilments and abandoned-checkout reminders.') },
        { type: 'webhook', name: 'Zapier / Make / Pabbly', desc: t('Any app that can POST JSON: create contacts and send templates.') },
        { type: 'sheets', name: 'Google Sheets', desc: t('New rows become contacts (and messages); log chats into a sheet.') },
    ];

    return (
        <>
            <Head title={t('Integrations')} />
            <PageBody>
                <PageHeader icon={Plug} tone="violet" title={t('Integrations')} description={t('Connect your store and tools so WhatsApp messages go out automatically.')} />
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((c) => {
                        const M = META[c.type];

                        return (
                            <button key={c.type} type="button" onClick={() => setOpen({ row: null, type: c.type })} className="flex flex-col items-start gap-3 rounded-2xl border bg-card/80 p-5 text-left shadow-soft hover-lift">
                                <IconTile icon={M.icon} tone={M.tone} />
                                <span className="font-semibold">{c.name}</span>
                                <span className="text-sm text-muted-foreground">{c.desc}</span>
                                <span className="mt-auto text-sm font-medium text-brand">{t('Connect')} →</span>
                            </button>
                        );
                    })}
                </div>
                {p.integrations.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-sm font-medium">{t('Connected')}</h2>
                        {p.integrations.map((i) => {
                            const M = META[i.type];

                            return (
                                <div key={i.id} className="grid gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                    <div className="flex flex-wrap items-center gap-3">
                                        <IconTile icon={M.icon} tone={M.tone} size="sm" />
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-medium">{i.name}</span>
                                            <span className="text-xs text-muted-foreground">{t(':n events', { n: i.events_count })}{i.last_event_at && ` · ${t('last :when', { when: relativeTime(i.last_event_at, locale) ?? '' })}`}</span>
                                        </span>
                                        {!i.is_active && <Badge variant="outline">{t('Off')}</Badge>}
                                        <Button variant="outline" size="sm" onClick={() => setOpen({ row: i, type: i.type })}>
                                            {t('Settings')}
                                        </Button>
                                        <Button variant="ghost" size="icon" className="size-8" onClick={() => confirm(t('Remove this integration? Its webhook address stops working.')) && router.delete(`/integrations/${i.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: i.name })}>
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                    {i.log.length > 0 && (
                                        <ul className="grid gap-1 border-t pt-2 text-xs">
                                            {i.log.map((l, k) => (
                                                <li key={k} className="flex items-center gap-2">
                                                    <Badge variant={l.status === 'processed' ? 'brand' : l.status === 'failed' ? 'destructive' : 'outline'} className="text-[10px]">
                                                        {l.status}
                                                    </Badge>
                                                    <span className="font-mono">{l.event}</span>
                                                    <span className="min-w-0 flex-1 truncate text-muted-foreground">{l.summary}</span>
                                                    <span className="text-muted-foreground">{relativeTime(l.created_at, locale)}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            );
                        })}
                    </section>
                )}
            </PageBody>
            {open && <IntegrationDialog key={(open.row?.id ?? 'new') + open.type} row={open.row} type={open.type} open onOpenChange={(o) => !o && setOpen(null)} p={p} />}
        </>
    );
}

Integrations.layout = { breadcrumbs: [{ title: 'Integrations', href: '/integrations' }] };
