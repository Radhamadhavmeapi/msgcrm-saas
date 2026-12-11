import { Head } from '@inertiajs/react';
import { Smartphone } from 'lucide-react';
import Heading from '@/components/heading';
import { useTrans } from '@/hooks/use-trans';

type Props = { platform: { version: string; commit: string | null; label: string }; appVersion: { name: string; code: number } | null };

/** Settings → About: platform version (and app version inside the Android app). */
export default function About({ platform, appVersion }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('About')} />
            <div className="space-y-6">
                <Heading variant="small" title={t('About')} description={t('Versions, useful when you contact support.')} />
                <dl className="divide-y rounded-xl border text-sm" data-test="about">
                    <div className="flex min-h-11 items-center justify-between gap-4 px-4 py-3">
                        <dt className="text-muted-foreground">{t('Platform version')}</dt>
                        <dd className="font-medium tabular-nums">{platform.label}</dd>
                    </div>
                    <div className="flex min-h-11 items-center justify-between gap-4 px-4 py-3">
                        <dt className="text-muted-foreground">{t('App version')}</dt>
                        <dd className="font-medium tabular-nums">{appVersion ? `${appVersion.name} (${appVersion.code})` : t('Web browser')}</dd>
                    </div>
                </dl>
                <a href="/app" className="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-medium text-brand hover:bg-muted" data-test="get-app">
                    <Smartphone className="size-4" />
                    {t('Get the app')} →
                </a>
            </div>
        </>
    );
}

About.layout = {
    breadcrumbs: [{ title: 'Settings', href: '/settings/profile' }],
};
