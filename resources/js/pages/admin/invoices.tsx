import { Head, router } from '@inertiajs/react';
import { Download, FileText } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

type Inv = { id: number; number: string; buyer: { name?: string; gstin?: string | null }; total: string; cgst: string; sgst: string; igst: string; issued_at: string };
const inr = (n: number | string) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(n));

export default function Invoices({ invoices, totals, filters }: { invoices: Paginated<Inv>; totals: { month: number; tax_month: number }; filters: { search: string } }) {
    const { t } = useTrans();
    const [q, setQ] = useState(filters.search);

    return (
        <>
            <Head title={t('Invoices')} />
            <PageBody>
                <PageHeader
                    icon={FileText}
                    tone="sky"
                    title={t('Invoices')}
                    description={t('GST tax invoices issued for approved payments.')}
                    stats={[
                        { label: t('Invoiced this month'), value: inr(totals.month) },
                        { label: t('GST this month'), value: inr(totals.tax_month) },
                    ]}
                />
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/admin/invoices', { search: q || undefined }, { preserveState: true });
                    }}
                >
                    <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search number or customer')} aria-label={t('Search')} className="max-w-sm" />
                </form>
                {invoices.data.length === 0 ? (
                    <EmptyState icon={FileText} title={t('No invoices yet')} description={t('An invoice is created automatically when a plan or add-on payment is approved.')} />
                ) : (
                    <div className="overflow-x-auto rounded-2xl border bg-card/80">
                        <table className="w-full text-sm">
                            <thead className="bg-surface-2/80 text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2 text-left font-medium">{t('Number')}</th>
                                    <th className="px-3 py-2 text-left font-medium">{t('Customer')}</th>
                                    <th className="px-3 py-2 text-left font-medium">{t('Date')}</th>
                                    <th className="px-3 py-2 text-right font-medium">GST</th>
                                    <th className="px-3 py-2 text-right font-medium">{t('Total')}</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {invoices.data.map((i) => (
                                    <tr key={i.id} className="border-t">
                                        <td className="px-3 py-2 font-mono text-xs">{i.number}</td>
                                        <td className="px-3 py-2">
                                            {i.buyer.name}
                                            {i.buyer.gstin && <span className="ml-1 text-xs text-muted-foreground">{i.buyer.gstin}</span>}
                                        </td>
                                        <td className="px-3 py-2">{new Date(i.issued_at).toLocaleDateString('en-IN')}</td>
                                        <td className="px-3 py-2 text-right tabular">{inr(Number(i.cgst) + Number(i.sgst) + Number(i.igst))}</td>
                                        <td className="px-3 py-2 text-right font-medium tabular">{inr(i.total)}</td>
                                        <td className="px-3 py-2 text-right">
                                            <Button asChild size="sm" variant="ghost">
                                                <a href={`/admin/invoices/${i.id}`} target="_blank" rel="noreferrer">
                                                    <Download className="size-3.5" />
                                                    PDF
                                                </a>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={invoices} />
            </PageBody>
        </>
    );
}

Invoices.layout = { breadcrumbs: [{ title: 'Invoices', href: '/admin/invoices' }] };
