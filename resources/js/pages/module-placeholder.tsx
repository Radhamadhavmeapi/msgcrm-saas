import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Construction } from 'lucide-react';
import { useEffect } from 'react';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useTrans } from '@/hooks/use-trans';
import { mainNavItems } from '@/lib/navigation';

type Props = {
    module: string;
    title: string;
    description: string;
    milestone: string;
};

export default function ModulePlaceholder({ module, title, description, milestone }: Props) {
    const { t } = useTrans();
    useEffect(() => {
        setLayoutProps({ breadcrumbs: [{ title, href: `/${module}` }] });
    }, [module, title]);

    const Icon = mainNavItems.find((i) => i.href === `/${module}`)?.icon ?? Construction;

    return (
        <>
            <Head title={t(title)} />
            <PageBody>
                <PageHeader title={t(title)} description={t(description)} />
                <Card className="border-dashed">
                    <CardContent className="flex flex-col items-center gap-4 py-16 text-center">
                        <div className="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                            <Icon className="size-7" />
                        </div>
                        <div className="space-y-2">
                            <Badge variant="secondary">{t('Coming soon')}</Badge>
                            <p className="text-lg font-semibold">{t(':module is on its way', { module: t(title) })}</p>
                            <p className="mx-auto max-w-md text-sm text-muted-foreground">{t(description)}</p>
                            <p className="text-xs text-muted-foreground">{t('Planned for milestone :m', { m: milestone })}</p>
                        </div>
                        <Button asChild variant="outline" size="sm">
                            <Link href="/dashboard">{t('Back to dashboard')}</Link>
                        </Button>
                    </CardContent>
                </Card>
            </PageBody>
        </>
    );
}

