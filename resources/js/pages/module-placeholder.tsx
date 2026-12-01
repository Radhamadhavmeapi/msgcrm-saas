import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Check, Rocket } from 'lucide-react';
import { useEffect } from 'react';
import type { IllustrationName } from '@/components/illustrations';
import { Illustration } from '@/components/illustrations';
import { PageBody } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Stagger, StaggerItem } from '@/components/ui/motion';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Props = {
    module: string;
    title: string;
    description: string;
    milestone: string;
    illustration: IllustrationName;
    features: string[];
};

export default function ModulePlaceholder({ module, title, description, milestone, illustration, features }: Props) {
    const { t } = useTrans();
    const ai = module === 'automation';

    useEffect(() => {
        setLayoutProps({ breadcrumbs: [{ title, href: `/${module}` }] });
    }, [module, title]);

    return (
        <>
            <Head title={t(title)} />
            <PageBody>
                <section className={cn('relative overflow-hidden rounded-3xl p-6 shadow-soft sm:p-10', ai ? 'border-gradient-ai' : 'border-gradient')}>
                    <div className={cn('pointer-events-none absolute -top-24 -right-24 size-72 rounded-full opacity-25 blur-3xl', ai ? 'bg-ai-gradient' : 'bg-brand-gradient')} />
                    <div className="pointer-events-none absolute inset-0 bg-grid opacity-60 mask-radial" />
                    <div className="relative grid items-center gap-8 lg:grid-cols-[1.2fr_1fr]">
                        <div className="space-y-5">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge variant={ai ? 'ai' : 'brand'} className="gap-1">
                                    <Rocket className="size-3" />
                                    {t('Coming soon')}
                                </Badge>
                                <Badge variant="muted">{t('Planned for milestone :m', { m: milestone })}</Badge>
                            </div>
                            <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">
                                <span className={ai ? 'text-gradient-ai' : 'text-gradient'}>{t(title)}</span>
                            </h1>
                            <p className="max-w-xl text-muted-foreground">{t(description)}</p>
                            <Stagger className="grid gap-2.5 sm:grid-cols-2">
                                {features.map((f) => (
                                    <StaggerItem key={f}>
                                        <div className="flex h-full gap-2.5 rounded-xl border bg-surface/60 p-3 text-sm">
                                            <span className={cn('mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full', ai ? 'bg-ai-gradient text-white' : 'bg-brand-gradient text-primary-foreground')}>
                                                <Check className="size-3" />
                                            </span>
                                            {t(f)}
                                        </div>
                                    </StaggerItem>
                                ))}
                            </Stagger>
                            <div className="flex flex-wrap gap-2 pt-1">
                                <Button asChild variant={ai ? 'ai' : 'gradient'}>
                                    <Link href="/dashboard">{t('Back to dashboard')}</Link>
                                </Button>
                            </div>
                        </div>
                        <div className="flex justify-center">
                            <Illustration name={illustration} className="w-full max-w-sm animate-float" />
                        </div>
                    </div>
                </section>
            </PageBody>
        </>
    );
}
