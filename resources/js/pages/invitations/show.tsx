import { Head, Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

type Props = {
    state: 'invalid' | 'accepted' | 'expired' | 'guest' | 'mismatch' | 'ready';
    token: string;
    workspace: string | null;
    email: string | null;
    role: string | null;
};

export default function ShowInvitation({ state, token, workspace, email, role }: Props) {
    const { t } = useTrans();

    const messages: Record<Props['state'], string> = {
        invalid: t('This invitation link is not valid.'),
        accepted: t('This invitation has already been used.'),
        expired: t('This invitation has expired. Ask for a new one.'),
        guest: t('Log in or create an account with :email to accept.', { email: email ?? '' }),
        mismatch: t('This invitation is for :email. Log in with that account to accept it.', { email: email ?? '' }),
        ready: t('Join :workspace as :role.', { workspace: workspace ?? '', role: t(`role.${role}`) }),
    };

    return (
        <>
            <Head title={t('Invitation')} />
            <div className="flex flex-col gap-6 text-center">
                {workspace && state !== 'invalid' && (
                    <p className="text-lg font-semibold">{workspace}</p>
                )}
                <p className="text-sm text-muted-foreground">{messages[state]}</p>

                {state === 'ready' && (
                    <Button onClick={() => router.post(`/invitations/${token}/accept`)}>
                        {t('Accept invitation')}
                    </Button>
                )}
                {state === 'guest' && (
                    <div className="grid gap-2">
                        <Button asChild>
                            <Link href="/login">{t('Log in')}</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href="/register">{t('Create account')}</Link>
                        </Button>
                    </div>
                )}
                {state === 'mismatch' && (
                    <Button asChild variant="outline">
                        <Link href="/logout" method="post" as="button">
                            {t('Log out')}
                        </Link>
                    </Button>
                )}
                {['invalid', 'accepted', 'expired'].includes(state) && (
                    <Button asChild variant="outline">
                        <Link href="/dashboard">{t('Go to dashboard')}</Link>
                    </Button>
                )}
            </div>
        </>
    );
}

ShowInvitation.layout = {
    title: 'Workspace invitation',
    description: '',
};
