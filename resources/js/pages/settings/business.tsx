import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

type Business = { name: string; whatsapp: string; website: string; support_email: string; address: string; payment_link: string };
type Props = { business: Business; workspaceName: string; canUpdate: boolean };

export default function BusinessDetails({ business, workspaceName, canUpdate }: Props) {
    const { t } = useTrans();
    const fields: { key: keyof Business; label: string; variable: string; hint: string; type?: string; example: string }[] = [
        { key: 'name', label: t('Business name'), variable: 'business_name', hint: t('Leave empty to use the workspace name (:name).', { name: workspaceName }), example: 'Radha Sweets' },
        { key: 'whatsapp', label: t('WhatsApp number'), variable: 'business_whatsapp', hint: t('With country code. Messages use the sending number when there is one.'), type: 'tel', example: '+919876543210' },
        { key: 'website', label: t('Website'), variable: 'business_website', hint: '', type: 'url', example: 'https://example.com' },
        { key: 'support_email', label: t('Support email'), variable: 'support_email', hint: '', type: 'email', example: 'help@example.com' },
        { key: 'payment_link', label: t('Payment link'), variable: 'payment_link', hint: t('Your UPI, Razorpay or other payment link.'), type: 'url', example: 'https://rzp.io/l/yourshop' },
    ];

    return (
        <>
            <Head title={t('Business details')} />
            <div className="space-y-6">
                <Heading variant="small" title={t('Business details')} description={t('Used by business variables like {{business_name}} in every message.')} />
                <Form action="/settings/business" method="patch" options={{ preserveScroll: true }} className="space-y-5">
                    {({ processing, errors }) => (
                        <>
                            {fields.map((f) => (
                                <div key={f.key} className="grid gap-1.5">
                                    <Label htmlFor={`b-${f.key}`}>
                                        {f.label} <code className="ml-1 font-mono text-[11px] font-normal text-primary">{`{{${f.variable}}}`}</code>
                                    </Label>
                                    <Input id={`b-${f.key}`} name={f.key} type={f.type === 'url' ? 'text' : (f.type ?? 'text')} inputMode={f.type === 'url' ? 'url' : undefined} defaultValue={business[f.key]} disabled={!canUpdate} />
                                    <p className="text-xs text-muted-foreground">
                                        {f.hint ? `${f.hint} ` : ''}
                                        {t('e.g.')} {f.example}
                                    </p>
                                    <InputError message={errors[f.key]} />
                                </div>
                            ))}
                            <div className="grid gap-1.5">
                                <Label htmlFor="b-address">
                                    {t('Address')} <code className="ml-1 font-mono text-[11px] font-normal text-primary">{'{{business_address}}'}</code>
                                </Label>
                                <Textarea id="b-address" name="address" rows={2} defaultValue={business.address} disabled={!canUpdate} />
                                <p className="text-xs text-muted-foreground">{t('e.g.')} Shop 4, MG Road, Pune 411001</p>
                                <InputError message={errors.address} />
                            </div>
                            {canUpdate ? (
                                <Button disabled={processing}>
                                    {processing && <Spinner />}
                                    {t('Save')}
                                </Button>
                            ) : (
                                <p className="text-sm text-muted-foreground">{t('Only owners and admins can change workspace settings.')}</p>
                            )}
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

BusinessDetails.layout = {
    breadcrumbs: [{ title: 'Settings', href: '/settings/workspace' }],
};
