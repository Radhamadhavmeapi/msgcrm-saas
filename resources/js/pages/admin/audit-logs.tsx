import { ScrollText } from 'lucide-react';
import { Head, router } from '@inertiajs/react';
import type { AuditEntry } from '@/components/audit-list';
import { AuditList } from '@/components/audit-list';
import { ExportMenu } from '@/components/export-menu';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Card, CardContent } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

type Props = {
    logs: Paginated<AuditEntry>;
    filters: { action: string; search: string };
    actions: string[];
};

export default function AuditLogs({ logs, filters, actions }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Audit log')} />
            <PageBody>
                <PageHeader
                    icon={ScrollText}
                    tone="violet"
                    title={t('Audit log')}
                    description={t('Every sensitive action, who did it, from where. Entries cannot be edited or deleted.')}
                    actions={<ExportMenu href={`/admin/audit-logs/export?${new URLSearchParams(Object.entries(filters).filter(([, v]) => v) as [string, string][]).toString()}`} testId="audit-export" />}
                />
                <div className="flex flex-col gap-3 sm:flex-row">
                    <SearchInput value={filters.search} placeholder={t('Actor email or IP')} />
                    <Select
                        value={filters.action || 'all'}
                        onValueChange={(v) =>
                            router.get('/admin/audit-logs', { ...(filters.search ? { search: filters.search } : {}), ...(v !== 'all' ? { action: v } : {}) }, { preserveState: true, replace: true })
                        }
                    >
                        <SelectTrigger className="w-full sm:w-64" aria-label={t('Action')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{t('All actions')}</SelectItem>
                            {actions.map((a) => (
                                <SelectItem key={a} value={a}>
                                    {a}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <Card>
                    <CardContent>
                        <AuditList entries={logs.data} showMeta />
                    </CardContent>
                </Card>
                <Pagination page={logs} />
            </PageBody>
        </>
    );
}

AuditLogs.layout = { breadcrumbs: [{ title: 'Audit log', href: '/admin/audit-logs' }] };
