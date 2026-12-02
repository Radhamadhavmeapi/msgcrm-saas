import { Link, usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

/** Top-bar link to the changelog with an unread dot. */
export function WhatsNewButton() {
    const { t } = useTrans();
    const unread = (usePage().props as { changelogUnread?: number }).changelogUnread ?? 0;

    return (
        <Button variant="ghost" size="icon" className="relative rounded-full" asChild>
            <Link href="/whats-new" aria-label={unread ? t("What's new (:n unread)", { n: unread }) : t("What's new")} data-test="whats-new">
                <Sparkles className="size-4" />
                {unread > 0 && <span className="absolute top-1.5 right-1.5 size-2 rounded-full bg-[var(--ai-from)] ring-2 ring-background" aria-hidden />}
            </Link>
        </Button>
    );
}
