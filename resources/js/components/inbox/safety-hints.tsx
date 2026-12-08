import { AlertTriangle, BadgeCheck, Flag, History, ShieldAlert } from 'lucide-react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Anti-fraud hints from the server (Support\Safety\Safety::card / listFlags). All optional. */
export type SafetyInfo = {
    name_mismatch?: string | null;
    changed?: { name: string | null; photo: string | null };
    risk?: string | null;
    suspicious?: 'foreign' | 'blocked' | null;
    known?: boolean;
    photo_match?: { id: number; name: string } | null;
    history?: { field: 'name' | 'photo'; old: string | null; new: string | null; at: string | null }[];
};

function ago(iso: string, t: (k: string, r?: Record<string, string | number>) => string): string {
    const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86400000);
    if (days <= 0) return t('today');
    if (days === 1) return t('yesterday');
    return t(':n days ago', { n: days });
}

/** Red banner at the top of a chat: a new / changed contact asks for payment or an OTP. */
export function RiskBanner({ safety }: { safety?: SafetyInfo | null }) {
    const { t } = useTrans();
    if (!safety?.risk) return null;

    return (
        <div role="alert" className="flex items-start gap-2 border-b border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/60 dark:text-red-200" data-test="risk-banner">
            <ShieldAlert className="mt-0.5 size-4 shrink-0" />
            <span>{t('Careful – new contact asking for payment/OTP. Verify before acting.')}</span>
        </div>
    );
}

/** "✓ Known customer" badge. */
export function KnownBadge({ safety, className }: { safety?: SafetyInfo | null; className?: string }) {
    const { t } = useTrans();
    if (!safety?.known) return null;

    return (
        <span className={cn('inline-flex shrink-0 items-center gap-0.5 rounded px-1 text-[10px] leading-4 font-medium text-emerald-700 ring-1 ring-emerald-600/40 dark:text-emerald-300', className)} title={t('Known customer')} data-test="known-badge">
            <BadgeCheck className="size-3" />
            {t('Known customer')}
        </span>
    );
}

/** Small flag in the chat list: foreign country code never seen before, or a number blocked earlier. */
export function SuspiciousFlag({ safety }: { safety?: SafetyInfo | null }) {
    const { t } = useTrans();
    if (!safety?.suspicious) return null;
    const label = safety.suspicious === 'blocked' ? t('You blocked this number before') : t('New country for this workspace');

    return (
        <span className="inline-flex shrink-0 items-center text-amber-600 dark:text-amber-400" title={label} aria-label={label} data-test="suspicious-flag">
            <Flag className="size-3.5" />
        </span>
    );
}

/** "⚠ WhatsApp name: X" next to the saved name. */
export function NameMismatch({ safety }: { safety?: SafetyInfo | null }) {
    const { t } = useTrans();
    if (!safety?.name_mismatch) return null;

    return (
        <span className="inline-flex min-w-0 items-center gap-0.5 truncate text-[11px] font-normal text-amber-700 dark:text-amber-300" data-test="name-mismatch">
            <AlertTriangle className="size-3 shrink-0" />
            <span className="truncate">{t('WhatsApp name: :name', { name: safety.name_mismatch })}</span>
        </span>
    );
}

/** Identity card section: name / photo changes, history, same photo as another contact. */
export function IdentityHistory({ safety }: { safety?: SafetyInfo | null }) {
    const { t } = useTrans();
    if (!safety) return null;
    const { changed, photo_match: match, history = [] } = safety;
    if (!changed?.name && !changed?.photo && !match && !safety.name_mismatch && !safety.known) return null;

    return (
        <div className="grid gap-1.5 rounded-lg border p-3 text-xs" data-test="identity-safety">
            <div className="flex items-center gap-1.5 font-medium">
                <History className="size-3.5" />
                {t('Identity')}
            </div>
            <KnownBadge safety={safety} className="w-fit" />
            <NameMismatch safety={safety} />
            {changed?.name && <span className="text-amber-700 dark:text-amber-300">{t('Name changed :when', { when: ago(changed.name, t) })}</span>}
            {changed?.photo && <span className="text-amber-700 dark:text-amber-300">{t('Photo changed :when', { when: ago(changed.photo, t) })}</span>}
            {match && (
                <a href={`/contacts/${match.id}`} className="text-amber-700 underline underline-offset-2 dark:text-amber-300" data-test="photo-match">
                    {t('Same photo as :name', { name: match.name })}
                </a>
            )}
            {history.length > 0 && (
                <ul className="grid gap-0.5 text-muted-foreground">
                    {history.map((h, i) => (
                        <li key={i}>
                            {h.at ? new Date(h.at).toLocaleDateString() : ''} · {h.field === 'name' ? t(':old → :new', { old: h.old ?? '—', new: h.new ?? '—' }) : t('Profile photo changed')}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
