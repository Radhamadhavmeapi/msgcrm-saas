import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';

export default function CreateCustomer({ canAdd }: { canAdd: boolean }) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Add customer')} />
            <PageBody>
                <PageHeader title={t('Add customer')} description={t('Creates a login for your customer and their own workspace.')} />
                <Card className="max-w-2xl">
                    <CardContent>
                        {!canAdd ? (
                            <p className="text-sm text-muted-foreground">{t('You have reached your customer limit. Contact support to raise it.')}</p>
                        ) : (
                            <Form action="/reseller/customers" method="post" className="grid gap-5">
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-5 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="name">{t('Full name')}</Label>
                                                <Input id="name" name="name" required autoFocus />
                                                <InputError message={errors.name} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="email">{t('Email address')}</Label>
                                                <Input id="email" name="email" type="email" required />
                                                <InputError message={errors.email} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="phone">{t('Phone (optional)')}</Label>
                                                <Input id="phone" name="phone" type="tel" placeholder="+91" />
                                                <InputError message={errors.phone} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="workspace_name">{t('Workspace name')}</Label>
                                                <Input id="workspace_name" name="workspace_name" required />
                                                <InputError message={errors.workspace_name} />
                                            </div>
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="password">{t('Password (optional)')}</Label>
                                            <Input id="password" name="password" type="password" autoComplete="new-password" />
                                            <p className="text-xs text-muted-foreground">
                                                {t('Leave empty to email the customer a link to set their own password.')}
                                            </p>
                                            <InputError message={errors.password} />
                                        </div>
                                        <div className="flex gap-2">
                                            <Button disabled={processing}>
                                                {processing && <Spinner />}
                                                {t('Create customer')}
                                            </Button>
                                            <Button variant="outline" asChild>
                                                <Link href="/reseller/customers">{t('Cancel')}</Link>
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        )}
                    </CardContent>
                </Card>
            </PageBody>
        </>
    );
}

CreateCustomer.layout = {
    breadcrumbs: [
        { title: 'Customers', href: '/reseller/customers' },
        { title: 'Add customer', href: '/reseller/customers/create' },
    ],
};
