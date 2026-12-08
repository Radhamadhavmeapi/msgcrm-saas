import { Badge } from "@/components/ui/badge";
import { LiveDot } from "@/components/ui/live-dot";
import { useTrans } from "@/hooks/use-trans";
import type { CampaignCard } from "@/hooks/use-campaign-live";

export function CampaignStatus({
    c,
}: {
    c: Pick<CampaignCard, "status" | "status_reason" | "paused_until">;
}) {
    const { t } = useTrans();
    const label: Record<string, string> = {
        draft: t("Draft"),
        scheduled: t("Scheduled"),
        running: t("Sending"),
        paused: t("Paused"),
        completed: t("Completed"),
        cancelled: t("Cancelled"),
    };
    const reason: Record<string, string> = {
        waiting_for_number: t("waiting for a connected number"),
        outside_window: t("outside the send window"),
        plan_limit: t("monthly message limit reached"),
        plan_expired: t("plan expired — renew to continue"),
        paused_by_user: t("paused by you"),
        number_safety: t("paused by the Safety Shield"),
        number_disconnected: t("a number disconnected"),
        daily_limit: t("daily limit reached — continues tomorrow"),
    };
    const variant =
        c.status === "running"
            ? "brand"
            : c.status === "completed"
              ? "secondary"
              : c.status === "cancelled"
                ? "outline"
                : c.status === "paused"
                  ? "outline"
                  : "ai";
    const sub =
        c.status === "running" &&
        c.paused_until &&
        new Date(c.paused_until) > new Date()
            ? t("batch pause")
            : c.status_reason
              ? reason[c.status_reason]
              : null;

    return (
        <span className="inline-flex flex-wrap items-center gap-1.5">
            <Badge variant={variant as "brand"}>
                {c.status === "running" && (
                    <LiveDot status="connected" className="mr-1" />
                )}
                {label[c.status] ?? c.status}
            </Badge>
            {sub && (
                <span className="text-xs text-muted-foreground">{sub}</span>
            )}
        </span>
    );
}

export function CampaignProgress({
    c,
    className,
}: {
    c: Pick<
        CampaignCard,
        "total" | "sent" | "failed" | "skipped" | "delivered" | "read"
    >;
    className?: string;
}) {
    const pct = (n: number) =>
        c.total ? Math.min(100, (n / c.total) * 100) : 0;

    return (
        <div className={className}>
            <div
                className="flex h-2 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={c.total}
                aria-valuenow={c.sent + c.failed + c.skipped}
            >
                <div
                    className="bg-[var(--tile-sky)]"
                    style={{ width: `${pct(c.read)}%` }}
                />
                <div
                    className="bg-brand-gradient"
                    style={{ width: `${pct(Math.max(0, c.sent - c.read))}%` }}
                />
                <div
                    className="bg-destructive"
                    style={{ width: `${pct(c.failed)}%` }}
                />
                <div
                    className="bg-muted-foreground/40"
                    style={{ width: `${pct(c.skipped)}%` }}
                />
            </div>
        </div>
    );
}
