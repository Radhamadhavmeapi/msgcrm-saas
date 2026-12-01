import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

export default function WorkspaceSuspended({
    workspaceName,
    canSwitch,
}: {
    workspaceName: string;
    canSwitch: boolean;
}) {
    const { t } = useTrans();
    const { workspaces, workspace } = usePage().props;
    const others = (workspaces ?? []).filter((w) => w.id !== workspace?.id);

    return (
        <>
            <Head title={t('Workspace suspended')} />
            <div className="flex flex-col gap-4 text-center">
                <p className="text-sm text-muted-foreground">
                    {t(':workspace is suspended. Your data is safe, but the workspace cannot be used until it is reactivated. Please contact support.', {
                        workspace: workspaceName,
                    })}
                </p>
                {canSwitch &&
                    others.map((w) => (
                        <Button
                            key={w.id}
                            variant="outline"
                            onClick={() => router.post(`/workspaces/${w.id}/switch`)}
                        >
                            {t('Switch to :workspace', { workspace: w.name })}
                        </Button>
                    ))}
                <Button asChild variant="ghost">
                    <Link href="/logout" method="post" as="button">
                        {t('Log out')}
                    </Link>
                </Button>
            </div>
        </>
    );
}

WorkspaceSuspended.layout = {
    title: 'Workspace suspended',
    description: '',
};
