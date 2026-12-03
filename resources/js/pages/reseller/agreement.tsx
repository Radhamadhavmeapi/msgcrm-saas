import { Head, useForm } from '@inertiajs/react';
import { ExternalLink, FileText } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';

type Props = { version: string | null; url: string | null; accepted_at: string | null; whitelabel: boolean };

export default function PartnerAgreement({ version, url, accepted_at, whitelabel }: Props) {
    const { t, locale } = useTrans();
    const form = useForm<{ accept: boolean }>({ accept: false });
    const date = (s: string) => new Date(s).toLocaleDateString(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short', year: 'numeric' });

    return (
        <>
            <Head title={t('Partner agreement')} />
            <PageBody>
                <PageHeader icon={FileText} tone="amber" title={t('Partner agreement')} description={t('The short version. Please read the full agreement before you accept.')} />
                <Card className="max-w-2xl">
                    <CardContent className="grid gap-4">
                        <ul className="grid list-disc gap-2 pl-5 text-sm">
                            <li>{t('We link numbers by QR, like WhatsApp Web. This is not the official WhatsApp Business API, and WhatsApp may restrict numbers that are misused. Neither we nor you can lift a restriction, and we are not liable for restricted numbers.')}</li>
                            <li>{t('Bulk unsolicited messaging is not allowed; accounts used for spam are suspended.')}</li>
                            <li>{whitelabel ? t('On white-label plans you handle first-line customer support and escalate to us.') : t('Reseller-plan tickets come to us.')}</li>
                        </ul>
                        {url && (
                            <a href={url} target="_blank" rel="noreferrer" className="inline-flex w-fit items-center gap-1.5 text-sm font-medium text-brand underline">
                                {t('Read the full agreement')}
                                <ExternalLink className="size-3.5" />
                            </a>
                        )}
                        {accepted_at ? (
                            <p className="rounded-xl bg-[color-mix(in_oklab,var(--success)_12%,transparent)] px-3 py-2 text-sm">{t('You accepted version :v on :date.', { v: version ?? '—', date: date(accepted_at) })}</p>
                        ) : (
                            <form
                                className="grid gap-3 border-t pt-4"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    form.post('/reseller/agreement');
                                }}
                            >
                                <label className="flex items-start gap-2 text-sm">
                                    <Checkbox className="mt-0.5" checked={form.data.accept} onCheckedChange={(v) => form.setData('accept', v === true)} />
                                    {t('I have read and accept the partner agreement (:version)', { version: version ?? '—' })}
                                </label>
                                <InputError message={form.errors.accept} />
                                <Button type="submit" variant="gradient" className="justify-self-start" disabled={!form.data.accept || form.processing}>
                                    {form.processing && <Spinner />}
                                    {t('Accept')}
                                </Button>
                            </form>
                        )}
                    </CardContent>
                </Card>
            </PageBody>
        </>
    );
}

PartnerAgreement.layout = {
    breadcrumbs: [
        { title: 'Partner programme', href: '/reseller/programme' },
        { title: 'Partner agreement', href: '/reseller/agreement' },
    ],
};
