import { Form, Head } from '@inertiajs/react';
import Turnstile from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';

// Human check for accounts that have not passed it yet (needed to connect numbers, send messages and use the API).
export default function SecurityCheck({ turnstileSiteKey }: { turnstileSiteKey?: string | null }) {
    const { t } = useTrans();
    return (
        <>
            <Head title={t('Security check')} />
            <Form action="/security-check" method="post" className="space-y-6 text-center">
                {({ processing, errors }) => (
                    <>
                        <Turnstile siteKey={turnstileSiteKey} error={errors.captcha} />
                        <Button className="w-full" disabled={processing} data-test="security-check-button">
                            {processing && <Spinner />}
                            {t('Continue')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

SecurityCheck.layout = {
    title: 'Security check',
    description: 'A quick check before you connect numbers, send messages or use the API.',
};
