import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import type { AdminReseller } from './index';

export default function ResellerForm({ reseller }: { reseller: AdminReseller | null }) {
    const { t } = useTrans();
    const editing = reseller !== null;

    const field = (name: string, label: string, errors: Record<string, string>, props: React.ComponentProps<typeof Input> = {}) => (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            <Input id={name} name={name} {...props} />
            <InputError message={errors[name]} />
        </div>
    );

    return (
        <>
            <Head title={editing ? reseller.name : t('New reseller')} />
            <PageBody>
                <PageHeader
                    title={editing ? reseller.name : t('New reseller')}
                    description={editing ? t('Change the name and commercial limits.') : t('Creates the reseller, its owner login and default branding.')}
                />
                <Form
                    action={editing ? `/admin/resellers/${reseller.id}` : '/admin/resellers'}
                    method={editing ? 'patch' : 'post'}
                    className="grid max-w-3xl gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Reseller')}</CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-5 sm:grid-cols-2">
                                    {field('name', t('Name'), errors, { defaultValue: reseller?.name, required: true })}
                                    {editing ? (
                                        <div className="grid gap-2">
                                            <Label>{t('Slug')}</Label>
                                            <p className="font-mono text-sm">{reseller.slug}</p>
                                        </div>
                                    ) : (
                                        field('slug', t('Slug (used in :example)', { example: 'slug.msgcrm.in' }), errors, {
                                            required: true,
                                            pattern: '[a-z0-9]([a-z0-9-]*[a-z0-9])?',
                                            placeholder: 'acme',
                                        })
                                    )}
                                </CardContent>
                            </Card>

                            {!editing && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle>{t('Owner login')}</CardTitle>
                                        <CardDescription>{t('A new owner gets an email to set their password. An existing user can be used too.')}</CardDescription>
                                    </CardHeader>
                                    <CardContent className="grid gap-5 sm:grid-cols-2">
                                        {field('owner_name', t('Full name'), errors, { required: true })}
                                        {field('owner_email', t('Email address'), errors, { type: 'email', required: true })}
                                    </CardContent>
                                </Card>
                            )}

                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Limits')}</CardTitle>
                                    <CardDescription>{t('Leave empty for unlimited.')}</CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-5 sm:grid-cols-2">
                                    {field('max_workspaces', t('Customer workspaces'), errors, { type: 'number', min: 0, defaultValue: reseller?.max_workspaces ?? '' })}
                                    {field('max_numbers', t('WhatsApp numbers'), errors, { type: 'number', min: 0, defaultValue: reseller?.max_numbers ?? '' })}
                                    {field('monthly_message_pool', t('Messages per month'), errors, { type: 'number', min: 0, defaultValue: reseller?.monthly_message_pool ?? '' })}
                                    {field('credits', t('Credits (₹)'), errors, { type: 'number', min: 0, step: '0.01', defaultValue: reseller?.credits ?? '' })}
                                    {field('commission_rate', t('Commission (% of customer payments the platform collects)'), errors, { type: 'number', min: 0, max: 100, step: '0.01', defaultValue: reseller?.commission_rate ?? '' })}
                                </CardContent>
                            </Card>

                            <div className="flex gap-2">
                                <Button disabled={processing}>
                                    {processing && <Spinner />}
                                    {editing ? t('Save') : t('Create reseller')}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href="/admin/resellers">{t('Cancel')}</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </PageBody>
        </>
    );
}

ResellerForm.layout = ({ reseller }: { reseller: AdminReseller | null }) => ({
    breadcrumbs: [
        { title: 'Resellers', href: '/admin/resellers' },
        reseller ? { title: reseller.name, href: `/admin/resellers/${reseller.id}/edit`, raw: true } : { title: 'New reseller', href: '/admin/resellers/create' },
    ],
});
