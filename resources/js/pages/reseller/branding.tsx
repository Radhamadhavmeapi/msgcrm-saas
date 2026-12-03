import { Head, useForm } from '@inertiajs/react';
import { ImageUp, Palette, X } from 'lucide-react';
import type { FormEvent } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

type Branding = {
    app_name: string;
    primary_color: string | null;
    support_email: string | null;
    support_phone: string | null;
    footer_text: string | null;
    support_whatsapp: string | null;
    terms_url: string | null;
    privacy_url: string | null;
    mail_from_name: string | null;
    logo_url: string | null;
    favicon_url: string | null;
};

export default function ResellerBranding({ branding }: { branding: Branding }) {
    const { t } = useTrans();
    const form = useForm({
        app_name: branding.app_name ?? '',
        primary_color: branding.primary_color ?? '',
        support_email: branding.support_email ?? '',
        support_phone: branding.support_phone ?? '',
        footer_text: branding.footer_text ?? '',
        support_whatsapp: branding.support_whatsapp ?? '',
        terms_url: branding.terms_url ?? '',
        privacy_url: branding.privacy_url ?? '',
        mail_from_name: branding.mail_from_name ?? '',
        logo: null as File | null,
        favicon: null as File | null,
        remove_logo: false,
        remove_favicon: false,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/reseller/branding', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.setData((d) => ({ ...d, logo: null, favicon: null, remove_logo: false, remove_favicon: false })),
        });
    };

    const color = /^#[0-9a-fA-F]{6}$/.test(form.data.primary_color) ? form.data.primary_color : '#0f9f6e';
    const logoPreview = form.data.logo
        ? URL.createObjectURL(form.data.logo)
        : form.data.remove_logo
          ? null
          : branding.logo_url;

    const fileField = (field: 'logo' | 'favicon', label: string, hint: string, current: string | null) => (
        <div className="grid gap-2">
            <Label htmlFor={field}>{label}</Label>
            <div className="flex items-center gap-3">
                <label
                    htmlFor={field}
                    className="flex h-9 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm hover:bg-muted"
                >
                    <ImageUp className="size-4" />
                    {form.data[field]?.name ?? t('Choose file')}
                </label>
                <input
                    id={field}
                    type="file"
                    accept={field === 'logo' ? 'image/png,image/jpeg,image/webp,image/svg+xml,.svg' : 'image/png,image/x-icon,image/vnd.microsoft.icon,.ico,image/svg+xml,.svg'}
                    className="sr-only"
                    onChange={(e) => form.setData(field, e.target.files?.[0] ?? null)}
                />
                {(current || form.data[field]) && !form.data[`remove_${field}`] && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="gap-1 text-muted-foreground"
                        onClick={() => form.setData((d) => ({ ...d, [field]: null, [`remove_${field}`]: true }))}
                    >
                        <X className="size-3.5" />
                        {t('Remove')}
                    </Button>
                )}
            </div>
            <p className="text-xs text-muted-foreground">{hint}</p>
            <InputError message={form.errors[field]} />
        </div>
    );

    return (
        <>
            <Head title={t('Branding')} />
            <PageBody>
                <PageHeader icon={Palette} tone="amber" title={t('Branding')} description={t('How your customers see the app on your domain. Your customers never see our name.')} />
                <div className="grid gap-6 lg:grid-cols-5">
                    <Card className="lg:col-span-3">
                        <CardContent>
                            <form onSubmit={submit} className="grid gap-5">
                                <div className="grid gap-2">
                                    <Label htmlFor="app_name">{t('App name')}</Label>
                                    <Input id="app_name" value={form.data.app_name} onChange={(e) => form.setData('app_name', e.target.value)} required maxLength={60} />
                                    <InputError message={form.errors.app_name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="primary_color">{t('Brand colour')}</Label>
                                    <div className="flex items-center gap-2">
                                        <input
                                            type="color"
                                            aria-label={t('Brand colour')}
                                            value={color}
                                            onChange={(e) => form.setData('primary_color', e.target.value)}
                                            className="h-9 w-12 cursor-pointer rounded-md border bg-transparent p-1"
                                        />
                                        <Input
                                            id="primary_color"
                                            value={form.data.primary_color}
                                            onChange={(e) => form.setData('primary_color', e.target.value)}
                                            placeholder="#0f9f6e"
                                            className="w-32 font-mono"
                                        />
                                    </div>
                                    <InputError message={form.errors.primary_color} />
                                </div>
                                {fileField('logo', t('Logo'), t('PNG, JPG, WebP or SVG, up to 1 MB. Square works best.'), branding.logo_url)}
                                {fileField('favicon', t('Favicon'), t('PNG, ICO or SVG, up to 256 KB.'), branding.favicon_url)}
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="support_email">{t('Support email')}</Label>
                                        <Input id="support_email" type="email" value={form.data.support_email} onChange={(e) => form.setData('support_email', e.target.value)} />
                                        <InputError message={form.errors.support_email} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="support_phone">{t('Support phone')}</Label>
                                        <Input id="support_phone" value={form.data.support_phone} onChange={(e) => form.setData('support_phone', e.target.value)} />
                                        <InputError message={form.errors.support_phone} />
                                    </div>
                                </div>
                                <div className="grid gap-2">
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {([['support_whatsapp', t('Support WhatsApp'), '+91 98765 43210'], ['mail_from_name', t('E-mail sender name'), t('Your brand name')], ['terms_url', t('Terms of service link'), 'https://'], ['privacy_url', t('Privacy policy link'), 'https://']] as const).map(([k, label, ph]) => (
                                            <div key={k} className="grid gap-2">
                                                <Label htmlFor={k}>{label}</Label>
                                                <Input id={k} value={form.data[k]} placeholder={ph} onChange={(e) => form.setData(k, e.target.value)} />
                                                <InputError message={form.errors[k]} />
                                            </div>
                                        ))}
                                    </div>
                                    <Label htmlFor="footer_text">{t('Footer text')}</Label>
                                    <Textarea id="footer_text" value={form.data.footer_text} onChange={(e) => form.setData('footer_text', e.target.value)} maxLength={500} rows={2} />
                                    <InputError message={form.errors.footer_text} />
                                </div>
                                <div>
                                    <Button disabled={form.processing}>
                                        {form.processing && <Spinner />}
                                        {t('Save branding')}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="h-fit lg:col-span-2">
                        <CardHeader>
                            <CardTitle>{t('Preview')}</CardTitle>
                            <CardDescription>{t('Sidebar header and buttons on your domain.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            <div className="flex items-center gap-2 rounded-lg border bg-sidebar p-3">
                                {logoPreview ? (
                                    <img src={logoPreview} alt="" className="size-8 rounded-md object-contain" />
                                ) : (
                                    <div className="flex size-8 items-center justify-center rounded-lg text-white" style={{ background: color }}>
                                        <AppLogoIcon className="size-[18px]" />
                                    </div>
                                )}
                                <span className="truncate text-sm font-semibold">{form.data.app_name || '—'}</span>
                            </div>
                            <button type="button" className="h-9 rounded-md text-sm font-medium text-white" style={{ background: color }}>
                                {t('Primary button')}
                            </button>
                            {form.data.footer_text && <p className="text-xs text-muted-foreground">{form.data.footer_text}</p>}
                        </CardContent>
                    </Card>
                </div>
            </PageBody>
        </>
    );
}

ResellerBranding.layout = { breadcrumbs: [{ title: 'Branding', href: '/reseller/branding' }] };
