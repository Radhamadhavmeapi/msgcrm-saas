import { Link, router } from "@inertiajs/react";
import { PlayCircle, ShieldAlert } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { useTrans } from "@/hooks/use-trans";
import { cn } from "@/lib/utils";

/** From App\Support\Numbers\NumberSafety::health(). */
export type NumberSafety = {
    level: "green" | "yellow" | "red";
    why: string;
    paused: boolean;
    reason: string | null;
    paused_at: string | null;
    rates: { failed: number; not_on_whatsapp: number; opted_out: number };
    sample: number;
    day: number;
    daily_limit: number | null;
    sent_today: number;
    recommended_today?: number;
    next_step?: { limit: number; date: string } | null;
    own_limit?: boolean;
    auto_pause?: boolean;
};

/** "Recommended today: 20/day, grows to 50 on 11 Dec" + the owner's own setting when different. */
export function SafetyRecommendation({ safety, className, href }: { safety?: NumberSafety | null; className?: string; href?: string }) {
    const { t } = useTrans();
    if (!safety || safety.recommended_today == null) {
        return null;
    }
    const grows = safety.next_step ? t(', grows to :n on :date', { n: safety.next_step.limit, date: new Date(safety.next_step.date + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) }) : '';
    const over = safety.daily_limit != null && safety.daily_limit > safety.recommended_today;
    if (safety.daily_limit == null) {
        // No limit is the default: show the recommendation and a way to turn a limit on.
        return (
            <p className={cn('text-xs text-muted-foreground', className)} data-test="safety-recommendation">
                {t('Recommended for this number today: :n/day', { n: safety.recommended_today })}
                {grows} –{' '}
                {href ? (
                    <Link href={href} className="font-medium text-brand underline-offset-2 hover:underline">
                        {t('turn on limit')}
                    </Link>
                ) : (
                    <span className="font-medium text-brand">{t('turn on limit')}</span>
                )}
                {safety.auto_pause === false && <span className="ml-1 font-medium text-destructive">· {t('auto-pause off')}</span>}
            </p>
        );
    }

    return (
        <p className={cn('text-xs text-muted-foreground', className)}>
            {t('Recommended today: :n/day', { n: safety.recommended_today })}
            {grows}
            {safety.own_limit && (
                <span className={cn('ml-1', over && 'font-medium text-warning')}>
                    · {t('Your setting: :n/day', { n: safety.daily_limit })}
                </span>
            )}
            {safety.auto_pause === false && <span className="ml-1 font-medium text-destructive">· {t('auto-pause off')}</span>}
        </p>
    );
}

const LEVEL = {
    green: { dot: "bg-success", label: "Healthy" },
    yellow: { dot: "bg-warning", label: "Watch" },
    red: { dot: "bg-destructive", label: "At risk" },
} as const;

/** Green / yellow / red dot with a short label; the reason is in the tooltip. */
export function SafetyLevel({
    safety,
    className,
    withLimit = false,
}: {
    safety?: NumberSafety | null;
    className?: string;
    withLimit?: boolean;
}) {
    const { t } = useTrans();
    if (!safety) {
        return null;
    }
    const l = LEVEL[safety.level] ?? LEVEL.green;

    return (
        <span
            className={cn(
                "inline-flex items-center gap-1.5 text-xs",
                className,
            )}
            title={safety.why}
        >
            <span className={cn("size-2 rounded-full", l.dot)} aria-hidden />
            <span className="font-medium">{t(l.label)}</span>
            {withLimit && (
                <span className="text-muted-foreground tabular">
                    ·{" "}
                    {safety.daily_limit == null
                        ? t("day :day · :sent sent today · no limit", { day: safety.day, sent: safety.sent_today })
                        : t("day :day · :sent/:limit today", {
                              day: safety.day,
                              sent: safety.sent_today,
                              limit: safety.daily_limit,
                          })}
                </span>
            )}
        </span>
    );
}

/** Resume after a safety pause: shows the warning first. */
export function SafetyResumeButton({
    url,
    size = "sm",
}: {
    url: string;
    size?: "sm" | "default";
}) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);

    return (
        <>
            <Button
                type="button"
                size={size}
                variant="outline"
                onClick={() => setOpen(true)}
            >
                <PlayCircle />
                {t("Resume")}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t("Resume sending?")}</DialogTitle>
                        <DialogDescription>
                            {t(
                                "WhatsApp blocks numbers that keep messaging people who fail, are not on WhatsApp or reply STOP. Clean your list and check your message first. If the problem continues, sending pauses again.",
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setOpen(false)}
                        >
                            {t("Cancel")}
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={busy}
                            onClick={() => {
                                setBusy(true);
                                router.post(
                                    url,
                                    {},
                                    {
                                        preserveScroll: true,
                                        onFinish: () => (
                                            setBusy(false),
                                            setOpen(false)
                                        ),
                                    },
                                );
                            }}
                        >
                            {t("I understand, resume")}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

/** The paused reason with the Resume button (number card, number page, campaign page). */
export function SafetyPausedBanner({
    reason,
    resumeUrl,
}: {
    reason: string;
    resumeUrl?: string | null;
}) {
    const { t } = useTrans();

    return (
        <div
            role="alert"
            className="relative z-10 flex flex-wrap items-center gap-3 rounded-xl border border-[color-mix(in_oklab,var(--destructive)_40%,transparent)] bg-[color-mix(in_oklab,var(--destructive)_8%,transparent)] p-3 text-sm"
        >
            <ShieldAlert className="size-5 shrink-0 text-destructive" />
            <div className="min-w-0 flex-1">
                <p className="font-medium">
                    {t("Paused by the Safety Shield")}
                </p>
                <p className="text-muted-foreground">{reason}</p>
            </div>
            {resumeUrl && <SafetyResumeButton url={resumeUrl} />}
        </div>
    );
}
