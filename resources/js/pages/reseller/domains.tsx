import { Form, Head, router } from '@inertiajs/react';
import { Check, Copy, Globe, Trash2 } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useClipboard } from '@/hooks/use-clipboard';
import { useAsk } from '@/components/admin/confirm-dialog';
import { useTrans } from '@/hooks/use-trans';

type Domain = {
    id: number;
    domain: string;
    verified: boolean;
    ssl_status: string;
    txt_name: string;
    txt_value: string;
    last_error: string | null;
    created_at: string;
};

function CopyValue({ value }: { value: string }) {
    const [copied, copy] = useClipboard();
    const { t } = useTrans();

    return (
        <div className="flex min-w-0 items-center gap-1">
            <code className="truncate rounded bg-muted px-1.5 py-0.5 font-mono text-xs">{value}</code>
            <Button type="button" variant="ghost" size="icon" className="size-7 shrink-0" onClick={() => copy(value)} aria-label={t('Copy')}>
                {copied ? <Check className="size-3.5" /> : <Copy className="size-3.5" />}
            </Button>
        </div>
    );
}

export default function Domains({ domains, cnameTarget, fallbackHost }: { domains: Domain[]; cnameTarget: string; fallbackHost: string | null }) {
    const ask = useAsk();
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Domains')} />
            <PageBody>
                <PageHeader icon={Globe} tone="amber" title={t('Domains')} description={t('Serve the app on your own domain, e.g. app.yourcompany.com.')} />

                <Alert>
                    <AlertDescription>
                        {t('Automatic DNS verification and SSL certificates are being rolled out. Add your domain and DNS records now; it goes live once verified.')}
                        {fallbackHost && ' ' + t('Until then your customers can use :host.', { host: fallbackHost })}
                    </AlertDescription>
                </Alert>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Add a domain')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Form action="/reseller/domains" method="post" resetOnSuccess options={{ preserveScroll: true }} className="flex flex-col gap-2 sm:flex-row">
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid flex-1 gap-1">
                                        <Input name="domain" placeholder="app.yourcompany.com" required aria-label={t('Domain')} />
                                        <InputError message={errors.domain} />
                                    </div>
                                    <Button disabled={processing} className="sm:self-start">
                                        {processing && <Spinner />}
                                        {t('Add domain')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                {domains.length === 0 ? (
                    <EmptyState icon={Globe} title={t('No custom domains yet')} />
                ) : (
                    domains.map((d) => (
                        <Card key={d.id}>
                            <CardHeader className="flex flex-row items-start justify-between gap-4">
                                <div className="min-w-0 space-y-1">
                                    <CardTitle className="truncate">{d.domain}</CardTitle>
                                    <CardDescription className="flex flex-wrap items-center gap-2">
                                        <StatusBadge status={d.verified ? 'verified' : 'pending'} />
                                        <span className="text-xs">{t('SSL')}:</span>
                                        <StatusBadge status={d.ssl_status} />
                                    </CardDescription>
                                </div>
                                {d.ssl_status !== 'active' && (
                                    <Button variant="outline" size="sm" onClick={() => router.post(`/reseller/domains/${d.id}/verify`, {}, { preserveScroll: true })}>
                                        {t('Check now')}
                                    </Button>
                                )}
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('Remove')}
                                    className="text-muted-foreground hover:text-destructive"
                                    onClick={() => ask(t('Remove :domain?', { domain: d.domain }), () => router.delete(`/reseller/domains/${d.id}`, { preserveScroll: true }))}
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </CardHeader>
                            <CardContent>
                                {!d.verified && (
                                    <>
                                        <p className="mb-3 text-sm text-muted-foreground">{t('Add these DNS records at your domain provider:')}</p>
                                        <div className="grid gap-3 rounded-lg border p-3 text-sm sm:grid-cols-[6rem_1fr_1fr]">
                                            <span className="font-medium">CNAME</span>
                                            <CopyValue value={d.domain} />
                                            <CopyValue value={cnameTarget} />
                                            <span className="font-medium">TXT</span>
                                            <CopyValue value={d.txt_name} />
                                            <CopyValue value={d.txt_value} />
                                        </div>
                                    </>
                                )}
                                {d.verified && d.ssl_status === 'issuing' && <p className="text-sm text-muted-foreground">{t('Verified. The SSL certificate is being issued; your domain goes live when SSL shows active.')}</p>}
                                {d.verified && d.ssl_status === 'active' && <p className="text-sm text-muted-foreground">{t('Live at https://:domain', { domain: d.domain })}</p>}
                                {d.last_error && <p className="mt-3 text-sm text-destructive">{d.last_error}</p>}
                                {!d.verified && <p className="mt-2 text-xs text-muted-foreground">{t('We check automatically every 10 minutes. DNS changes can take up to an hour.')}</p>}
                            </CardContent>
                        </Card>
                    ))
                )}
            </PageBody>
        </>
    );
}

Domains.layout = { breadcrumbs: [{ title: 'Domains', href: '/reseller/domains' }] };
