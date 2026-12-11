import { Dismissible } from "@/components/dismiss-button";
import { Link, router } from "@inertiajs/react";
import {
    ArrowDownLeft,
    ArrowUpRight,
    Clock,
    Copy,
    ExternalLink,
    LogOut,
    MessagesSquare,
    MoreHorizontal,
    PauseCircle,
    PlayCircle,
    RefreshCw,
} from "lucide-react";
import { NumberStatusBadge } from "@/components/numbers/number-status";
import {
    SafetyLevel,
    SafetyRecommendation,
    SafetyPausedBanner,
} from "@/components/numbers/safety-shield";
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { ProgressRing } from "@/components/ui/progress-ring";
import { useClipboard } from "@/hooks/use-clipboard";
import { useTrans } from "@/hooks/use-trans";
import { formatPhone } from "@/lib/phone";
import { QrExpiredBanner } from "@/components/numbers/qr-expired-banner";
import { formatDateTime } from "@/lib/time";
import { cn } from "@/lib/utils";
import type { WaNumberCard } from "@/types";

export function relativeTime(
    iso: string | null,
    locale: string,
): string | null {
    if (!iso) {
        return null;
    }

    const diff = (new Date(iso).getTime() - Date.now()) / 1000;
    const rtf = new Intl.RelativeTimeFormat(locale === "hi" ? "hi" : "en", {
        numeric: "auto",
    });
    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ["day", 86400],
        ["hour", 3600],
        ["minute", 60],
    ];

    // Relative time is never shown on its own: always after the full time ("7 Dec 2026, 11:16 PM IST (14 min ago)").
    const full = formatDateTime(iso);
    for (const [unit, sec] of units) {
        if (Math.abs(diff) >= sec) {
            return `${full} (${rtf.format(Math.round(diff / sec), unit)})`;
        }
    }

    return `${full} (${rtf.format(0, "second")})`;
}

export function NumberCard({
    number,
    canManage = false,
}: {
    number: WaNumberCard;
    canManage?: boolean;
}) {
    const { t, locale } = useTrans();
    const [, copy] = useClipboard();
    const connected = number.status === "connected";
    const health = number.health ?? number.health_score;
    const initials = (number.name || number.phone || "#")
        .replace(/[^\p{L}\d]/gu, "")
        .slice(0, 2)
        .toUpperCase();

    return (
        <div
            className={cn(
                "group relative flex h-full flex-col gap-4 overflow-hidden rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm hover-lift",
                connected && "border-gradient",
            )}
        >
            {connected && (
                <div className="pointer-events-none absolute -top-12 -right-12 size-32 rounded-full bg-brand-gradient opacity-15 blur-2xl" />
            )}
            <div className="flex items-start gap-3">
                <div className="relative">
                    <Avatar className="size-12 rounded-2xl">
                        {number.avatar_url && (
                            <AvatarImage
                                src={number.avatar_url}
                                alt=""
                                className="object-cover"
                            />
                        )}
                        <AvatarFallback
                            className={cn(
                                "rounded-2xl text-sm font-semibold",
                                connected
                                    ? "bg-brand-gradient text-primary-foreground"
                                    : "bg-muted text-muted-foreground",
                            )}
                        >
                            {initials}
                        </AvatarFallback>
                    </Avatar>
                </div>
                <Link
                    href={`/numbers/${number.id}`}
                    className="min-w-0 flex-1 after:absolute after:inset-0"
                >
                    <p className="truncate font-semibold">
                        {number.name || t("New number")}
                    </p>
                    <p className="truncate text-sm text-muted-foreground tabular">
                        {number.phone
                            ? formatPhone(number.phone)
                            : number.status !== "connected"
                              ? t("Not linked yet")
                              : t(
                                    number.connect_method === "qr"
                                        ? "Linked by QR code"
                                        : "Linked by pairing code",
                                )}
                    </p>
                    <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                        <NumberStatusBadge status={number.status} reason={number.last_error} />
                        <SafetyLevel safety={number.safety} withLimit />
                        {number.sending_paused && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-[color-mix(in_oklab,var(--tile-amber)_16%,transparent)] px-2 py-0.5 text-[11px] font-medium">
                                <PauseCircle className="size-3" />
                                {t("Sending paused")}
                            </span>
                        )}
                    </div>
                    <SafetyRecommendation safety={number.safety} className="mt-1" />
                </Link>
                <div className="relative z-10 flex items-start gap-1">
                    <ProgressRing
                        value={number.unlinked ? 0 : health / 100}
                        size={46}
                        stroke={4}
                        label={number.unlinked ? "—" : String(health)}
                        className="text-xs"
                    />
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-8"
                                aria-label={t("Actions")}
                            >
                                <MoreHorizontal className="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem asChild>
                                <Link href={`/numbers/${number.id}`}>
                                    <ExternalLink className="mr-2" />
                                    {t("Open")}
                                </Link>
                            </DropdownMenuItem>
                            {number.phone && (
                                <DropdownMenuItem
                                    onSelect={() => copy("+" + number.phone)}
                                >
                                    <Copy className="mr-2" />
                                    {t("Copy number")}
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuItem asChild>
                                <Link href={`/live-chat?number=${number.id}`}>
                                    <MessagesSquare className="mr-2" />
                                    {t("Chats")}
                                </Link>
                            </DropdownMenuItem>
                            {canManage && (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        router.post(
                                            `/numbers/${number.id}/pause`,
                                            { paused: !number.sending_paused },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {number.sending_paused ? (
                                        <PlayCircle className="mr-2" />
                                    ) : (
                                        <PauseCircle className="mr-2" />
                                    )}
                                    {number.sending_paused
                                        ? t("Resume sending")
                                        : t("Pause sending")}
                                </DropdownMenuItem>
                            )}
                            {canManage &&
                                (number.status === "disconnected" ||
                                    number.status === "connecting") && (
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            router.post(
                                                `/numbers/${number.id}/reconnect`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <RefreshCw className="mr-2" />
                                        {t("Reconnect")}
                                    </DropdownMenuItem>
                                )}
                            {canManage && connected && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        asChild
                                        className="text-destructive-foreground"
                                    >
                                        <Link href={`/numbers/${number.id}`}>
                                            <LogOut className="mr-2" />
                                            {t("Log out…")}
                                        </Link>
                                    </DropdownMenuItem>
                                </>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
            {number.safety?.paused && (
                <Dismissible id={`numsafety:${number.id}:${number.safety?.paused_at ?? ""}`}>
<SafetyPausedBanner
                    reason={number.safety.why}
                    resumeUrl={
                        canManage ? `/numbers/${number.id}/safety-resume` : null
                    }
                />
</Dismissible>
            )}
            {number.status === "waiting_qr" && (
                <Dismissible id={`qr:${number.id}`}>
<QrExpiredBanner
                    href={
                        canManage ? `/numbers/${number.id}?relink=1` : undefined
                    }
                />
</Dismissible>
            )}
            {(number.uptime_7d !== undefined || number.daily_cap) && (
                <div className="grid gap-2 text-xs">
                    <div className="flex items-center justify-between gap-2 text-muted-foreground">
                        <span>
                            {t("Uptime 7d")}:{" "}
                            <span className="font-semibold text-foreground tabular">
                                {number.uptime_7d != null
                                    ? `${number.uptime_7d}%`
                                    : "—"}
                            </span>
                        </span>
                        <span>
                            {t("Drops this week")}:{" "}
                            <span
                                className={cn(
                                    "font-semibold tabular",
                                    (number.disconnects_week ?? 0) >= 2
                                        ? "text-destructive-foreground"
                                        : "text-foreground",
                                )}
                            >
                                {number.disconnects_week ?? 0}
                            </span>
                        </span>
                    </div>
                    {number.daily_cap ? (
                        <div className="grid gap-1">
                            <div className="flex justify-between text-muted-foreground">
                                <span>{t("Daily cap")}</span>
                                <span className="tabular">
                                    {number.sent_today ?? 0} /{" "}
                                    {number.daily_cap}
                                </span>
                            </div>
                            <div
                                className="h-1 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-label={t("Daily cap")}
                                aria-valuenow={number.sent_today ?? 0}
                                aria-valuemax={number.daily_cap}
                            >
                                <div
                                    className={cn(
                                        "h-full rounded-full",
                                        (number.sent_today ?? 0) >=
                                            number.daily_cap
                                            ? "bg-destructive"
                                            : "bg-brand-gradient",
                                    )}
                                    style={{
                                        width: `${Math.min(100, ((number.sent_today ?? 0) / number.daily_cap) * 100)}%`,
                                    }}
                                />
                            </div>
                        </div>
                    ) : null}
                </div>
            )}
            <dl className="mt-auto grid grid-cols-3 gap-2 border-t pt-4 text-xs">
                <div className="grid gap-0.5">
                    <dt className="flex items-center gap-1 text-muted-foreground">
                        <ArrowUpRight className="size-3" />
                        {t("Sent today")}
                    </dt>
                    <dd className="text-base font-semibold tabular">
                        {number.sent_today ?? 0}
                    </dd>
                </div>
                <div className="grid gap-0.5">
                    <dt className="flex items-center gap-1 text-muted-foreground">
                        <ArrowDownLeft className="size-3" />
                        {t("Received today")}
                    </dt>
                    <dd className="text-base font-semibold tabular">
                        {number.received_today ?? 0}
                    </dd>
                </div>
                <div className="grid gap-0.5">
                    <dt className="flex items-center gap-1 text-muted-foreground">
                        <Clock className="size-3" />
                        {t("Last seen")}
                    </dt>
                    <dd className="truncate font-medium">
                        {relativeTime(number.last_seen_at, locale) ?? "—"}
                    </dd>
                </div>
            </dl>
        </div>
    );
}
