import { Head, router, useForm } from '@inertiajs/react';
import { ImageIcon, Package, Pencil, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { PipelineNav } from '@/components/crm/pipeline-nav';
import { money } from '@/components/crm/types';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

type Product = { id: number; name: string; sku: string | null; price: number; tax_rate: number; description: string | null; is_active: boolean; media_id: number | null; media: MediaItem | null };

function Editor({ product, onClose }: { product: Product | null; onClose: () => void }) {
    const { t } = useTrans();
    const [picking, setPicking] = useState(false);
    const [media, setMedia] = useState<MediaItem | null>(product?.media ?? null);
    const form = useForm({ name: product?.name ?? '', sku: product?.sku ?? '', price: product ? String(product.price) : '', tax_rate: product ? String(product.tax_rate) : '18', description: product?.description ?? '', is_active: product?.is_active ?? true });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => ({ ...x, price: Number(x.price), tax_rate: Number(x.tax_rate), media_id: media?.id ?? null }) as unknown as typeof x);
        product ? form.put(`/products/${product.id}`, { preserveScroll: true, onSuccess: onClose }) : form.post('/products', { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{product ? t('Edit product') : t('New product')}</DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor="pr-name">{t('Name')}</Label>
                        <Input id="pr-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required autoFocus />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid grid-cols-3 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="pr-sku">{t('SKU')}</Label>
                            <Input id="pr-sku" value={form.data.sku} onChange={(e) => form.setData('sku', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="pr-price">{t('Price')}</Label>
                            <Input id="pr-price" type="number" min="0" step="0.01" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} required />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="pr-tax">{t('GST %')}</Label>
                            <Input id="pr-tax" type="number" min="0" max="100" step="0.01" value={form.data.tax_rate} onChange={(e) => form.setData('tax_rate', e.target.value)} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="pr-desc">{t('Description')}</Label>
                        <Input id="pr-desc" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </div>
                    <div className="flex items-center gap-3">
                        <span className="flex size-12 items-center justify-center overflow-hidden rounded-lg border bg-surface-2">{media?.thumb_url ? <img src={media.thumb_url} alt="" className="size-full object-cover" /> : <ImageIcon className="size-5 text-muted-foreground" />}</span>
                        <Button type="button" variant="outline" size="sm" onClick={() => setPicking(true)}>{media ? t('Change image') : t('Choose image')}</Button>
                        {media && <Button type="button" variant="ghost" size="sm" onClick={() => setMedia(null)}>{t('Remove')}</Button>}
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Switch checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v)} />
                        {t('Available to add to deals')}
                    </label>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>{t('Save')}</Button>
                    </DialogFooter>
                </form>
                <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image']} onPick={(m) => { setMedia(m); setPicking(false); }} />
            </DialogContent>
        </Dialog>
    );
}

export default function Products({ products, filters, currency }: { products: Paginated<Product>; filters: { q?: string }; currency: string }) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<Product | 'new' | null>(null);

    return (
        <>
            <Head title={t('Products')} />
            <PageBody>
                <PageHeader icon={Package} tone="amber" title={t('Products & services')} description={t('Your price list. Pick products into deals; quotations show them with GST.')} actions={<Button variant="gradient" onClick={() => setEditing('new')}><Plus />{t('New product')}</Button>} />
                <PipelineNav current="products" />
                <SearchInput value={filters.q ?? ''} onSearch={(q: string) => router.get('/pipeline/products', q ? { q } : {}, { preserveState: true, replace: true })} placeholder={t('Search name or SKU')} />
                {products.data.length === 0 ? (
                    <EmptyState icon={Package} title={t('No products yet')} description={t('Add the things you sell so deals and quotations can use them.')} />
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {products.data.map((pr) => (
                            <li key={pr.id} className="flex min-w-0 gap-3 rounded-2xl border bg-card/80 p-3 shadow-soft">
                                <span className="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-surface-2">{pr.media?.thumb_url ? <img src={pr.media.thumb_url} alt="" className="size-full object-cover" /> : <Package className="size-6 text-muted-foreground" />}</span>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-medium">{pr.name}</p>
                                    <p className="truncate text-xs text-muted-foreground">{[pr.sku, pr.description].filter(Boolean).join(' · ') || '—'}</p>
                                    <p className="mt-1 flex items-center gap-2 text-sm">
                                        <span className="font-semibold tabular">{money(pr.price, currency)}</span>
                                        <span className="text-xs text-muted-foreground">+{pr.tax_rate}% GST</span>
                                        {!pr.is_active && <Badge variant="muted">{t('Hidden')}</Badge>}
                                    </p>
                                </div>
                                <div className="flex flex-col">
                                    <Button size="icon" variant="ghost" className="size-7" onClick={() => setEditing(pr)} aria-label={t('Edit :name', { name: pr.name })}><Pencil className="size-3.5" /></Button>
                                    <Button size="icon" variant="ghost" className="size-7" onClick={() => confirm(t('Delete ":name"?', { name: pr.name })) && router.delete(`/products/${pr.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: pr.name })}><Trash2 className="size-3.5" /></Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination page={products} />
            </PageBody>
            {editing && <Editor product={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
        </>
    );
}

Products.layout = { breadcrumbs: [{ title: 'Pipeline', href: '/pipeline' }, { title: 'Products', href: '/pipeline/products' }] };
