import { Head, Link } from '@inertiajs/react';
import { IdentityHistory } from '@/components/inbox/safety-hints';
import type { SafetyInfo } from '@/components/inbox/safety-hints';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ContactProfileData } from '@/components/contacts/contact-profile';
import { ContactProfile } from '@/components/contacts/contact-profile';
import { PageBody } from '@/components/page-header';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';

/** Where "← Back" goes: ?from=<same-site path> (set by the contact drawer and board links), else a same-origin referrer, else /contacts. */
function backTarget(): { href: string; history: boolean } {
    if (typeof window === 'undefined') {
        return { href: '/contacts', history: false };
    }
    const from = new URLSearchParams(window.location.search).get('from');
    if (from && from.startsWith('/') && !from.startsWith('//')) {
        return { href: from, history: false };
    }
    try {
        const ref = document.referrer ? new URL(document.referrer) : null;
        if (ref && ref.origin === window.location.origin && ref.pathname !== window.location.pathname && !ref.pathname.startsWith('/login')) {
            return { href: ref.pathname + ref.search, history: window.history.length > 1 };
        }
    } catch {
        // ignore a malformed referrer
    }

    return { href: '/contacts', history: false };
}

function backLabel(href: string, t: (key: string) => string): string {
    const path = href.split('?')[0];
    if (path === '/contacts/pipeline') return t('Contact stages');
    if (path === '/pipeline') return t('Deals pipeline');
    if (path.startsWith('/live-chat')) return t('Live Chat');
    if (path === '/contacts') return t('Contacts');

    return t('Back');
}

export default function ContactShow(props: ContactProfileData) {
    const { t } = useTrans();
    const [back, setBack] = useState<{ href: string; history: boolean }>({ href: '/contacts', history: false });
    useEffect(() => setBack(backTarget()), []);

    return (
        <>
            <Head title={props.contact.name || formatPhone(props.contact.phone)} />
            <PageBody>
                <Link
                    href={back.href}
                    onClick={(e) => {
                        if (back.history && !e.metaKey && !e.ctrlKey && !e.shiftKey && e.button === 0) {
                            e.preventDefault();
                            window.history.back();
                        }
                    }}
                    className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    data-test="contact-back"
                >
                    <ArrowLeft className="size-4" />
                    {backLabel(back.href, t)}
                </Link>
                {(props as ContactProfileData & { safety?: SafetyInfo }).safety && (
                    <div className="max-w-xl">
                        <IdentityHistory safety={(props as ContactProfileData & { safety?: SafetyInfo }).safety} />
                    </div>
                )}
                <ContactProfile key={props.contact.id} data={props} />
            </PageBody>
        </>
    );
}

ContactShow.layout = ({ contact }: ContactProfileData) => ({
    breadcrumbs: [{ title: 'Contacts', href: '/contacts' }, { title: contact.name || `+${contact.phone}`, href: `/contacts/${contact.id}`, raw: true }],
});
