import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';

export default function CreateWorkspace({ hasWorkspaces }: { hasWorkspaces: boolean }) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Create workspace')} />
            <Form action="/workspaces" method="post" className="flex flex-col gap-6">
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="name">{t('Workspace name')}</Label>
                            <Input id="name" name="name" required autoFocus maxLength={100} placeholder={t('e.g. Sharma Traders')} />
                            <InputError message={errors.name} />
                        </div>
                        <Button type="submit" className="w-full" disabled={processing}>
                            {processing && <Spinner />}
                            {t('Create workspace')}
                        </Button>
                        <div className="text-center text-sm text-muted-foreground">
                            {hasWorkspaces ? (
                                <Link href="/dashboard" className="underline underline-offset-4">
                                    {t('Back to dashboard')}
                                </Link>
                            ) : (
                                <Link href="/logout" method="post" as="button" className="underline underline-offset-4">
                                    {t('Log out')}
                                </Link>
                            )}
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

CreateWorkspace.layout = {
    title: 'Create a workspace',
    description: 'A workspace holds your numbers, contacts and campaigns. You can invite your team later.',
};
