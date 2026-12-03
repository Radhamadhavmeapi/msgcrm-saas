import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type PartnerInfo = { is_partner: boolean; monthly: boolean; interval: 'year' | 'month' | null; trials: { active: number; max: number }; included_left: number };

export default function CreateCustomer({ canAdd, partner }: { canAdd: boolean; partner?: PartnerInfo }) {
    const { t } = useTrans();
    const trialsFull = !!partner && partner.trials.active >= partner.trials.max;
    const [billing, setBilling] = useState<'charge' | 'trial'>('charge');
    const [tier, setTier] = useState<'starter' | 'premium'>('starter');
    const [interval, setPeriod] = useState<'year' | 'month'>(partner?.monthly && partner.interval === 'month' ? 'month' : 'year');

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
                                        {partner?.is_partner && (
                                            <div className="grid gap-3 rounded-xl border p-4">
                                                <input type="hidden" name="billing" value={billing} />
                                                <input type="hidden" name="tier" value={tier} />
                                                {partner.monthly && billing === 'charge' && <input type="hidden" name="interval" value={interval} />}
                                                <div className="grid gap-2">
                                                    <Label>{t('Billing')}</Label>
                                                    <div role="radiogroup" aria-label={t('Billing')} className="inline-flex w-fit rounded-xl border p-1 text-sm">
                                                        {(['charge', 'trial'] as const).map((b) => (
                                                            <button key={b} type="button" role="radio" aria-checked={billing === b} disabled={b === 'trial' && trialsFull} onClick={() => setBilling(b)} className={cn('rounded-lg px-3 py-1 disabled:opacity-50', billing === b && 'bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] font-medium text-brand')}>
                                                                {b === 'charge' ? t('Charge now') : t('Free trial')}
                                                            </button>
                                                        ))}
                                                    </div>
                                                    <p className="text-xs text-muted-foreground">{t('Trials running: :a of :m', { a: partner.trials.active, m: partner.trials.max })}</p>
                                                    <InputError message={errors.billing} />
                                                </div>
                                                <div className="grid gap-5 sm:grid-cols-2">
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="tier">{t('Tier')}</Label>
                                                        <Select value={tier} onValueChange={(v) => setTier(v === 'premium' ? 'premium' : 'starter')}>
                                                            <SelectTrigger id="tier" className="w-full">
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                <SelectItem value="starter">{t('Starter')}</SelectItem>
                                                                <SelectItem value="premium">{t('Premium')}</SelectItem>
                                                            </SelectContent>
                                                        </Select>
                                                        <InputError message={errors.tier} />
                                                    </div>
                                                    {partner.monthly && billing === 'charge' && (
                                                        <div className="grid gap-2">
                                                            <Label htmlFor="interval">{t('Billing period')}</Label>
                                                            <Select value={interval} onValueChange={(v) => setPeriod(v === 'month' ? 'month' : 'year')}>
                                                                <SelectTrigger id="interval" className="w-full">
                                                                    <SelectValue />
                                                                </SelectTrigger>
                                                                <SelectContent>
                                                                    <SelectItem value="year">{t('Yearly')}</SelectItem>
                                                                    <SelectItem value="month">{t('Monthly')}</SelectItem>
                                                                </SelectContent>
                                                            </Select>
                                                            <InputError message={errors.interval} />
                                                        </div>
                                                    )}
                                                </div>
                                                <p className="text-sm text-muted-foreground">
                                                    {billing === 'trial'
                                                        ? t('Free trial now; charge it later from Partner programme.')
                                                        : partner.included_left > 0 && interval === 'year'
                                                          ? t('Uses one of your included accounts')
                                                          : interval === 'month'
                                                            ? t('Charged at your monthly wholesale price.')
                                                            : t('Charged at your wholesale price, prorated to your billing date')}
                                                </p>
                                            </div>
                                        )}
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
