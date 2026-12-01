import { Head, Link } from '@inertiajs/react';
import { Wrench } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

export default function Maintenance({ message }: { message: string | null }) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Maintenance')} />
            <div className="flex flex-col items-center gap-4 text-center">
                <div className="flex size-14 items-center justify-center rounded-2xl bg-[color-mix(in_oklab,var(--warning)_16%,transparent)] text-warning">
                    <Wrench className="size-7" />
                </div>
                <p className="text-sm text-muted-foreground">{message || t('We are doing some maintenance. Please check back shortly.')}</p>
                <Button asChild variant="ghost">
                    <Link href="/logout" method="post" as="button">
                        {t('Log out')}
                    </Link>
                </Button>
            </div>
        </>
    );
}

Maintenance.layout = { title: 'Back soon', description: '' };
