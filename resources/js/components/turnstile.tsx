import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import InputError from '@/components/input-error';

type TurnstileApi = {
    render: (el: HTMLElement, options: Record<string, unknown>) => string;
    reset: (id?: string) => void;
    remove: (id: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
let loading: Promise<void> | null = null;

function load(): Promise<void> {
    if (window.turnstile) return Promise.resolve();
    loading ??= new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = SRC;
        s.async = true;
        s.onload = () => resolve();
        s.onerror = () => {
            loading = null;
            reject(new Error('Turnstile did not load'));
        };
        document.head.appendChild(s);
    });

    return loading;
}

/**
 * Cloudflare Turnstile check inside an auth <Form> (the server sends the site key only on the platform domain).
 * The widget adds a hidden "cf-turnstile-response" field to the form; it is reset after every submit.
 */
export default function Turnstile({ siteKey, error }: { siteKey?: string | null; error?: string }) {
    const box = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!siteKey || !box.current) return;
        let id: string | undefined;
        let gone = false;
        load()
            .then(() => {
                if (!gone && box.current && window.turnstile) {
                    id = window.turnstile.render(box.current, { sitekey: siteKey, size: 'flexible', theme: 'auto', 'response-field-name': 'cf-turnstile-response' });
                }
            })
            .catch(() => {});
        const off = router.on('finish', () => {
            if (id && window.turnstile) window.turnstile.reset(id);
        });

        return () => {
            gone = true;
            off();
            if (id && window.turnstile) window.turnstile.remove(id);
        };
    }, [siteKey]);

    if (!siteKey) return null;

    return (
        <div className="grid gap-2">
            <div ref={box} className="min-h-[65px]" />
            <InputError message={error} />
        </div>
    );
}
