import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import Turnstile from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';

type Props = { email: string; action: string; turnstileSiteKey?: string | null };

// The emailed link opens this page; only the button (a POST to the same signed link) verifies the address,
// so mail scanners and link prefetchers that merely open the link verify nothing.
export default function ConfirmEmail({ email, action, turnstileSiteKey }: Props) {
    const { t } = useTrans();
    return (
        <>
            <Head title={t('Confirm your email')} />
            <Form action={action} method="post" className="space-y-6 text-center">
                {({ processing, errors }) => (
                    <>
                        <p className="text-sm text-muted-foreground">{t('Confirm that :email is your email address.', { email })}</p>
                        <Turnstile siteKey={turnstileSiteKey} error={errors.captcha} />
                        <InputError message={errors.email} />
                        <Button className="w-full" disabled={processing} data-test="confirm-email-button">
                            {processing && <Spinner />}
                            {t('Confirm my email')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ConfirmEmail.layout = {
    title: 'Confirm your email',
    description: 'One click to finish verifying your email address.',
};
