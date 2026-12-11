import { Dismissible } from "@/components/dismiss-button";
import { RoutingSettings } from '@/components/numbers/routing-settings';
import type { RoutingProps } from '@/components/numbers/routing-settings';
import { Form, Head, Link, router, usePage } from "@inertiajs/react";
import { QrExpiredBanner } from "@/components/numbers/qr-expired-banner";
import {
    SafetyLevel,
    SafetyPausedBanner,
} from "@/components/numbers/safety-shield";
import { SendingSafetyForm } from "@/components/numbers/sending-safety-form";
import type { SafetyValues } from "@/components/numbers/sending-safety-form";
import type { InteractiveData } from "@/components/inbox/interactive-card";
import {
    InteractiveCard,
    sentAsText,
} from "@/components/inbox/interactive-card";
import {
    Activity,
    AlertTriangle,
    ArrowDownLeft,
    ArrowLeft,
    ArrowUpRight,
    BadgeCheck,
    Ban,
    Briefcase,
    CalendarClock,
    CircleSlash,
    Clock,
    Flame,
    Gauge,
    HeartPulse,
    LogOut,
    Megaphone,
    MessagesSquare,
    PauseCircle,
    PlayCircle,
    Plug,
    QrCode,
    Radio,
    RefreshCw,
    ScrollText,
    Send,
    ShieldAlert,
    Trash2,
    TrendingUp,
    User,
    Users,
    Workflow,
    Wrench,
} from "lucide-react";
import QRCode from "qrcode";
import { useEffect, useMemo, useState } from "react";
import { EmptyState } from "@/components/empty-state";
import InputError from "@/components/input-error";
import { ConnectDialog } from "@/components/numbers/connect-dialog";
import { MiniBars } from "@/components/numbers/mini-bars";
import { relativeTime } from "@/components/numbers/number-card";
import { NumberStatusBadge } from "@/components/numbers/number-status";
import { PageBody, PageHeader } from "@/components/page-header";
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from "@/components/ui/dialog";
import {
    Drawer,
    DrawerContent,
    DrawerDescription,
    DrawerHeader,
    DrawerTitle,
} from "@/components/ui/drawer";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Meter } from "@/components/ui/meter";
import { ProgressRing } from "@/components/ui/progress-ring";
import { Spinner } from "@/components/ui/spinner";
import { Textarea } from "@/components/ui/textarea";
import type { TimelineItem } from "@/components/ui/timeline";
import { Timeline } from "@/components/ui/timeline";
import { useNumbersLive } from "@/hooks/use-numbers-live";
import { useTrans } from "@/hooks/use-trans";
import { formatPhone } from "@/lib/phone";
import { cn } from "@/lib/utils";
import { NUMBER_DOT } from "@/components/inbox/number-badge";
import type { Linking, WaNumberCard } from "@/types";

type Msg = {
    id: number;
    direction: "in" | "out";
    type: string;
    body: string | null;
    interactive?: InteractiveData | null;
    remote_phone: string | null;
    remote_name: string | null;
    status: string;
    created_at: string;
};
type Uptime = { pct: number; tracked_from: string; partial: boolean } | null;
type Insights = {
    identity: {
        profile_name: string | null;
        about: string | null;
        business: boolean | null;
        category: string | null;
        profile_fetched_at: string | null;
        linked_since: string | null;
        added_at: string | null;
    };
    connection: {
        timeline: { type: string; reason: string | null; at: string }[];
        uptime_24h: Uptime;
        uptime_7d: Uptime;
        disconnects_week: number;
        lost_week: number;
        last_disconnect: {
            reason: string | null;
            at: string;
            type: string;
        } | null;
        session_started_at: string | null;
        last_seen_at: string | null;
    };
    health: {
        score: number;
        factors: {
            key: string;
            points: number;
            value: number;
            tip: string | null;
        }[];
    };
    capacity: {
        hour: { used: number; cap: number | null };
        day: { used: number; cap: number | null };
        queued: number;
        next_slot: string | null;
        next_reason: string | null;
        paused_at: string | null;
        warmup: {
            id: number;
            status: string;
            day: number;
            days: number;
            target: number;
            sent_today: number;
            sent_total: number;
        } | null;
    };
    daily: {
        date: string;
        sent: number;
        delivered_pct: number | null;
        read_pct: number | null;
        replies: number;
        failed: number;
    }[];
    bestHours: { hours: number[]; top: number[]; total: number };
    activity: {
        campaigns: {
            id: number;
            name: string;
            status: string;
            sent: number;
            total: number;
        }[];
        campaigns_active: number;
        open_chats: number;
        unread_chats: number;
        groups: number;
        groups_admin: number;
        channels: number;
        flows: number;
    };
    risks: {
        key: string;
        level: "low" | "medium" | "high";
        value: number;
        detail: Record<string, number>;
    }[];
};
type Log = { id: number; action: string; actor: string | null; at: string };

type Props = {
    number: WaNumberCard;
    linking: Linking | null;
    stats: { received_today: number; sent_today: number };
    insights: Insights;
    logs?: Log[];
    recent: Msg[];
    timezone: string;
    canManage: boolean;
    workspaceId: number;
    routing?: RoutingProps;
    sendingSafety: { recommended: SafetyValues; values: SafetyValues; own: boolean };
};

type T = (k: string, r?: Record<string, string | number>) => string;

function Section({
    title,
    description,
    icon: Icon,
    children,
    className,
    action,
}: {
    title: string;
    description?: string;
    icon?: typeof Activity;
    children: React.ReactNode;
    className?: string;
    action?: React.ReactNode;
}) {
    return (
        <section
            className={cn(
                "min-w-0 rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm",
                className,
            )}
        >
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <h2 className="flex items-center gap-2 text-sm font-semibold">
                        {Icon && <Icon className="size-4 text-brand" />}
                        {title}
                    </h2>
                    {description && (
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </div>
            <div className="mt-4">{children}</div>
        </section>
    );
}

function Confirm({
    trigger,
    title,
    description,
    action,
    onConfirm,
    destructive = true,
}: {
    trigger: React.ReactNode;
    title: string;
    description: string;
    action: string;
    onConfirm: () => void;
    destructive?: boolean;
}) {
    const { t } = useTrans();

    return (
        <Dialog>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="rounded-2xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">{t("Cancel")}</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button
                            variant={destructive ? "destructive" : "gradient"}
                            onClick={onConfirm}
                        >
                            {action}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function Fact({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid min-w-0 gap-0.5">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="truncate text-sm font-medium">{children}</dd>
        </div>
    );
}

function duration(fromIso: string | null, t: T): string {
    if (!fromIso) {
        return "—";
    }
    const s = Math.max(0, (Date.now() - new Date(fromIso).getTime()) / 1000);
    const d = Math.floor(s / 86400);
    const h = Math.floor((s % 86400) / 3600);
    const m = Math.floor((s % 3600) / 60);

    return d > 0
        ? t(":d d :h h", { d, h })
        : h > 0
          ? t(":h h :m min", { h, m })
          : t(":m min", { m });
}

function errorLabel(t: T, reason: string | null): string {
    if (!reason) {
        return t("Unknown");
    }
    const key = `error.${reason}`;

    return t(key) !== key ? t(key) : reason;
}

function UptimeStat({ label, u }: { label: string; u: Uptime }) {
    const { t, locale } = useTrans();

    return (
        <div className="flex items-center gap-3">
            <ProgressRing
                value={u ? u.pct / 100 : 0}
                size={56}
                stroke={5}
                label={u ? `${Math.round(u.pct)}%` : "—"}
                className="text-xs"
            />
            <div className="grid min-w-0 gap-0.5 text-xs">
                <span className="font-medium text-foreground">{label}</span>
                {u ? (
                    <span className="text-muted-foreground">
                        {u.partial
                            ? t("tracked since :when", {
                                  when: new Date(u.tracked_from).toLocaleString(
                                      locale === "hi" ? "hi-IN" : "en-IN",
                                      {
                                          dateStyle: "medium",
                                          timeStyle: "short",
                                      },
                                  ),
                              })
                            : t("whole period tracked")}
                    </span>
                ) : (
                    <span className="text-muted-foreground">
                        {t("No connection data yet")}
                    </span>
                )}
            </div>
        </div>
    );
}

function ClickToChat({ phone }: { phone: string }) {
    const { t } = useTrans();
    const [svg, setSvg] = useState("");
    const url = `https://wa.me/${phone}`;

    useEffect(() => {
        QRCode.toString(url, {
            type: "svg",
            margin: 2,
            errorCorrectionLevel: "M",
        }).then(setSvg);
    }, [url]);

    return (
        <div className="grid justify-items-center gap-3">
            <div
                className="size-52 rounded-xl bg-white p-2 [&_svg]:size-full"
                dangerouslySetInnerHTML={{ __html: svg }}
            />
            <code className="rounded-md bg-muted px-2 py-1 text-xs">{url}</code>
            <div className="flex flex-wrap justify-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => navigator.clipboard.writeText(url)}
                >
                    {t("Copy link")}
                </Button>
                <Button variant="outline" size="sm" asChild>
                    <a
                        href={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`}
                        download={`whatsapp-${phone}.svg`}
                    >
                        {t("Download QR")}
                    </a>
                </Button>
                <Button variant="outline" size="sm" asChild>
                    <Link href="/links">{t("Tracked links & QR")}</Link>
                </Button>
            </div>
        </div>
    );
}

const eventTone: Record<string, TimelineItem["tone"]> = {
    connected: "emerald",
    reconnecting: "amber",
    disconnected: "rose",
    logged_out: "rose",
    paused: "amber",
    resumed: "sky",
};
const eventIcon: Record<string, TimelineItem["icon"]> = {
    connected: Plug,
    reconnecting: RefreshCw,
    disconnected: CircleSlash,
    logged_out: LogOut,
    paused: PauseCircle,
    resumed: PlayCircle,
};

export default function NumberShow({
    sendingSafety,
    number: initial,
    linking: initialLinking,
    stats,
    insights,
    logs,
    recent,
    timezone,
    canManage,
    workspaceId,
    routing,
}: Props) {
    const appName =
        (usePage().props as { brand?: { app_name?: string } }).brand
            ?.app_name ?? "";
    const { t, locale } = useTrans();
    const initialList = useMemo(() => [initial], [initial]);
    const { numbers, linking } = useNumbersLive(
        workspaceId,
        initialList,
        initialLinking,
    );
    const number = numbers.find((n) => n.id === initial.id) ?? initial;
    const [relink, setRelink] = useState(
        !!initialLinking ||
            (typeof window !== "undefined" &&
                new URLSearchParams(window.location.search).has("relink")),
    );
    const [logsOpen, setLogsOpen] = useState(false);
    const [showTable, setShowTable] = useState(false);
    const linkingNow = linking[number.id] ?? null;
    const connected = number.status === "connected";
    const paused = !!number.sending_paused;
    const {
        identity,
        connection,
        health,
        capacity,
        daily,
        bestHours,
        activity,
        risks,
    } = insights;
    const loc = locale === "hi" ? "hi-IN" : "en-IN";
    const fmtDate = (iso: string | null, withTime = false) =>
        iso
            ? new Date(iso).toLocaleString(
                  loc,
                  withTime
                      ? {
                            dateStyle: "medium",
                            timeStyle: "short",
                            timeZone: timezone,
                        }
                      : { dateStyle: "medium", timeZone: timezone },
              )
            : "—";
    const dayLabel = (d: string) =>
        new Date(d + "T12:00:00").toLocaleDateString(loc, {
            weekday: "short",
            day: "numeric",
        });
    const initials = (number.name || number.phone || "#")
        .replace(/[^\p{L}\d]/gu, "")
        .slice(0, 2)
        .toUpperCase();
    const togglePause = () =>
        router.post(
            `/numbers/${number.id}/pause`,
            { paused: !paused },
            { preserveScroll: true },
        );
    const openLogs = () => {
        setLogsOpen(true);
        if (!logs) {
            router.reload({ only: ["logs"] });
        }
    };

    const totals = daily.reduce(
        (a, d) => ({
            sent: a.sent + d.sent,
            replies: a.replies + d.replies,
            failed: a.failed + d.failed,
        }),
        { sent: 0, replies: 0, failed: 0 },
    );
    const avgPct = (k: "delivered_pct" | "read_pct") => {
        const v = daily.map((d) => d[k]).filter((x): x is number => x !== null);

        return v.length
            ? `${Math.round(v.reduce((a, b) => a + b, 0) / v.length)}%`
            : "—";
    };
    const series: {
        key: string;
        title: string;
        total: string;
        values: (number | null)[];
        pct?: boolean;
    }[] = [
        {
            key: "sent",
            title: t("Sent"),
            total: totals.sent.toLocaleString(),
            values: daily.map((d) => d.sent),
        },
        {
            key: "delivered",
            title: t("Delivered %"),
            total: avgPct("delivered_pct"),
            values: daily.map((d) => d.delivered_pct),
            pct: true,
        },
        {
            key: "read",
            title: t("Read %"),
            total: avgPct("read_pct"),
            values: daily.map((d) => d.read_pct),
            pct: true,
        },
        {
            key: "replies",
            title: t("Replies"),
            total: totals.replies.toLocaleString(),
            values: daily.map((d) => d.replies),
        },
        {
            key: "failed",
            title: t("Failed"),
            total: totals.failed.toLocaleString(),
            values: daily.map((d) => d.failed),
        },
    ];
    const cell = (v: number | null, pct?: boolean) =>
        v === null ? "—" : pct ? `${v}%` : String(v);

    const factorLabel: Record<string, string> = {
        disconnects: t("Disconnects (7 days)"),
        failures: t("Failed sends"),
        replies: t("Reply rate"),
        connection: t("Connection now"),
    };
    const factorValue = (f: Insights["health"]["factors"][number]) =>
        f.key === "disconnects"
            ? String(f.value)
            : f.key === "connection"
              ? f.value
                  ? t("Connected")
                  : t("Not connected")
              : `${f.value}%`;
    const tips: Record<string, string> = {
        "tip.disconnects": t(
            "Keep the phone online with battery saver off, and avoid opening WhatsApp Web elsewhere.",
        ),
        "tip.failures": t(
            "Check numbers with the WhatsApp checker before sending and clean the list.",
        ),
        "tip.replies": t(
            "Few replies look like spam to WhatsApp. Send to people who expect you, and ask a question.",
        ),
        "tip.connection": t(
            "Reconnect the number, or link it again if the phone logged out.",
        ),
    };
    const riskText: Record<string, (r: Insights["risks"][number]) => string> = {
        volume_spike: (r) =>
            t(":today sent today vs :avg a day last week", {
                today: r.detail.today,
                avg: r.detail.avg,
            }),
        opt_outs: (r) =>
            t(":count people opted out this week", { count: r.value }),
        blocks: (r) =>
            t(":count contacts blocked from this number this week", {
                count: r.value,
            }),
        cap_reached: (r) =>
            r.detail.daily
                ? t("Daily cap reached (:count sent today)", { count: r.value })
                : t("Hourly cap reached (:count in the last hour)", {
                      count: r.value,
                  }),
        failures: (r) => t(":pct% of sends failed this week", { pct: r.value }),
        disconnects: (r) =>
            t("Lost connection :count times this week", { count: r.value }),
    };
    const riskTitle: Record<string, string> = {
        volume_spike: t("Volume spike"),
        opt_outs: t("Opt-outs"),
        blocks: t("Blocks"),
        cap_reached: t("Cap reached"),
        failures: t("Failed sends"),
        disconnects: t("Unstable connection"),
    };
    const nextSlotText = () => {
        switch (capacity.next_reason) {
            case "paused":
                return t("Paused");
            case "not_connected":
                return t("Not connected");
            case "ready":
                return t("Now");
            default:
                return capacity.next_slot
                    ? `${relativeTime(capacity.next_slot, locale)}${capacity.next_reason === "daily_cap" ? " · " + t("daily cap") : capacity.next_reason === "hourly_cap" ? " · " + t("hourly cap") : ""}`
                    : "—";
        }
    };
    const auditLabel: Record<string, string> = {
        "number.created": t("Number added"),
        "number.connected": t("Connected"),
        "number.disconnected": t("Disconnected"),
        "number.logged_out": t("Logged out"),
        "number.logout": t("Logged out"),
        "number.updated": t("Settings changed"),
        "number.sending_paused": t("Sending paused"),
        "number.sending_resumed": t("Sending resumed"),
        "number.profile_updated": t("Profile updated"),
        "number.blocked": t("Contact blocked"),
        "number.unblocked": t("Contact unblocked"),
        "number.chats_exported": t("Chats exported"),
        "number.status_scheduled": t("Status post scheduled"),
    };
    const activityTiles = [
        {
            icon: Megaphone,
            label: t("Campaigns"),
            value: activity.campaigns_active,
            hint: t("active"),
            href: "/campaigns",
        },
        {
            icon: MessagesSquare,
            label: t("Open chats"),
            value: activity.open_chats,
            hint: t(":count unread", { count: activity.unread_chats }),
            href: `/live-chat?number=${number.id}`,
        },
        {
            icon: Users,
            label: t("Groups"),
            value: activity.groups,
            hint: t(":count as admin", { count: activity.groups_admin }),
            href: "/groups",
        },
        {
            icon: Radio,
            label: t("Channels"),
            value: activity.channels,
            hint: "",
            href: "/channels",
        },
        {
            icon: Workflow,
            label: t("Flows"),
            value: activity.flows,
            hint: t("active"),
            href: "/flows",
        },
    ];

    return (
        <>
            <Head
                title={number.name || formatPhone(number.phone) || t("Number")}
            />
            <PageBody>
                <Link
                    href="/numbers"
                    className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    {t("Numbers")}
                </Link>
                <PageHeader
                    title={
                        <span className="flex min-w-0 items-center gap-3">
                            <Avatar className="size-12 shrink-0 rounded-2xl">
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
                            <span className="min-w-0 truncate">
                                {number.name || t("New number")}
                            </span>
                        </span>
                    }
                    description={
                        <span className="flex flex-wrap items-center gap-2">
                            <NumberStatusBadge status={number.status} reason={number.last_error} />
                            {paused && (
                                <Badge variant="muted" className="gap-1">
                                    <PauseCircle className="size-3" />
                                    {t("Sending paused")}
                                </Badge>
                            )}
                            {number.phone && (
                                <span className="tabular">
                                    {formatPhone(number.phone)}
                                </span>
                            )}
                            {connected && number.connected_at && (
                                <span>
                                    ·{" "}
                                    {t("connected :when", {
                                        when:
                                            relativeTime(
                                                number.connected_at,
                                                locale,
                                            ) ?? "",
                                    })}
                                </span>
                            )}
                            {!connected && number.last_error && (
                                <Badge variant="muted">
                                    {errorLabel(t, number.last_error)}
                                </Badge>
                            )}
                        </span>
                    }
                    stats={[
                        { label: t("Health"), value: number.unlinked ? "—" : health.score },
                        {
                            label: t("Uptime 7d"),
                            value: connection.uptime_7d
                                ? `${connection.uptime_7d.pct}%`
                                : "—",
                        },
                        { label: t("Sent today"), value: stats.sent_today },
                        {
                            label: t("Received today"),
                            value: stats.received_today,
                        },
                    ]}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={`/live-chat?number=${number.id}`}>
                                    <MessagesSquare />
                                    {t("Chats")}
                                </Link>
                            </Button>
                            <Button variant="outline" onClick={openLogs}>
                                <ScrollText />
                                {t("Logs")}
                            </Button>
                            {number.phone && (
                                <Dialog>
                                    <DialogTrigger asChild>
                                        <Button variant="outline">
                                            <QrCode />
                                            {t("Click-to-chat")}
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent className="rounded-2xl sm:max-w-sm">
                                        <DialogHeader>
                                            <DialogTitle>
                                                {t("Click-to-chat")}
                                            </DialogTitle>
                                            <DialogDescription>
                                                {t(
                                                    "People who scan this open a WhatsApp chat with this number.",
                                                )}
                                            </DialogDescription>
                                        </DialogHeader>
                                        <ClickToChat phone={number.phone} />
                                    </DialogContent>
                                </Dialog>
                            )}
                            {canManage && (
                                <>
                                    {paused ? (
                                        <Button
                                            variant="gradient"
                                            onClick={togglePause}
                                        >
                                            <PlayCircle />
                                            {t("Resume sending")}
                                        </Button>
                                    ) : (
                                        <Confirm
                                            trigger={
                                                <Button variant="outline">
                                                    <PauseCircle />
                                                    {t("Pause sending")}
                                                </Button>
                                            }
                                            title={t(
                                                "Pause sending from this number?",
                                            )}
                                            description={t(
                                                "Campaigns move to your other numbers or wait, and Quick Send, API, automations, group and Status posts stop from this number. Replies typed in Live Chat still go out. The number stays connected.",
                                            )}
                                            action={t("Pause sending")}
                                            destructive={false}
                                            onConfirm={togglePause}
                                        />
                                    )}
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={`/numbers/${number.id}/tools`}
                                        >
                                            <Wrench />
                                            {t("Profile & tools")}
                                        </Link>
                                    </Button>
                                    {(number.status === "disconnected" ||
                                        number.status === "connecting") && (
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    `/numbers/${number.id}/reconnect`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <RefreshCw />
                                            {t("Reconnect")}
                                        </Button>
                                    )}
                                    {!connected && (
                                        <Button
                                            variant="gradient"
                                            onClick={() => setRelink(true)}
                                        >
                                            <QrCode />
                                            {t("Link again")}
                                        </Button>
                                    )}
                                </>
                            )}
                        </>
                    }
                />

                {initial.safety?.paused && (
                    <Dismissible id={`numsafety:${number.id}:${initial.safety?.paused_at ?? ""}`}>
<SafetyPausedBanner
                        reason={initial.safety.why}
                        resumeUrl={
                            canManage
                                ? `/numbers/${number.id}/safety-resume`
                                : null
                        }
                    />
</Dismissible>
                )}
                {initial.safety && !initial.safety.paused && (
                    <div className="flex flex-wrap items-center gap-2 rounded-xl border bg-card/60 px-4 py-2.5 text-sm">
                        <span className="text-muted-foreground">
                            {t("Safety Shield")}
                        </span>
                        <SafetyLevel safety={initial.safety} withLimit />
                        <span className="text-xs text-muted-foreground">
                            {initial.safety.why}
                        </span>
                    </div>
                )}
                {number.status !== "waiting_qr" && (
                    <details id="sending-safety" open={typeof window !== "undefined" && window.location.hash === "#sending-safety"} className="rounded-xl border bg-card/60 px-4 py-3 text-sm" data-test="number-sending-safety">
                        <summary className="cursor-pointer font-medium">
                            {t("Sending safety for this number")}{" "}
                            <span className="font-normal text-muted-foreground">
                                {sendingSafety.own ? t("(own settings)") : t("(uses the workspace settings)")}
                            </span>
                        </summary>
                        <div className="mt-3">
                            <SendingSafetyForm
                                url={`/numbers/${number.id}/sending-safety`}
                                recommended={sendingSafety.recommended}
                                values={sendingSafety.values}
                                canUpdate={canManage}
                                onReset={sendingSafety.own ? () => router.put(`/numbers/${number.id}/sending-safety`, { reset: true }, { preserveScroll: true }) : undefined}
                            />
                        </div>
                    </details>
                )}
                {number.status === "waiting_qr" && (
                    <Dismissible id={`qr:${number.id}`}>
<QrExpiredBanner
                        onConnect={
                            canManage ? () => setRelink(true) : undefined
                        }
                    />
</Dismissible>
                )}

                {risks.length > 0 && (
                    <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        {risks.map((r) => (
                            <div
                                key={r.key}
                                className={cn(
                                    "flex items-start gap-3 rounded-xl border px-4 py-3",
                                    r.level === "high"
                                        ? "border-[color-mix(in_oklab,var(--destructive)_40%,transparent)] bg-[color-mix(in_oklab,var(--destructive)_8%,transparent)]"
                                        : "bg-[color-mix(in_oklab,var(--tile-amber)_10%,transparent)]",
                                )}
                            >
                                {r.level === "high" ? (
                                    <ShieldAlert className="mt-0.5 size-4 shrink-0 text-destructive-foreground" />
                                ) : (
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                )}
                                <div className="grid gap-0.5 text-sm">
                                    <span className="font-medium">
                                        {riskTitle[r.key] ?? r.key}{" "}
                                        <span className="text-xs font-normal text-muted-foreground">
                                            ·{" "}
                                            {r.level === "high"
                                                ? t("High")
                                                : r.level === "medium"
                                                  ? t("Medium")
                                                  : t("Low")}
                                        </span>
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {riskText[r.key]?.(r)}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-3">
                    <Section
                        title={t("WhatsApp profile")}
                        icon={User}
                        description={
                            identity.profile_fetched_at
                                ? t("Read from WhatsApp :when", {
                                      when:
                                          relativeTime(
                                              identity.profile_fetched_at,
                                              locale,
                                          ) ?? "",
                                  })
                                : t("Shown once the number is connected.")
                        }
                    >
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-3">
                            <Fact label={t("Profile name")}>
                                {identity.profile_name || "—"}
                            </Fact>
                            <Fact label={t("Account type")}>
                                {identity.business === null ? (
                                    "—"
                                ) : identity.business ? (
                                    <span className="inline-flex items-center gap-1">
                                        <Briefcase className="size-3.5" />
                                        {t("Business")}
                                        {identity.category
                                            ? ` · ${identity.category}`
                                            : ""}
                                    </span>
                                ) : (
                                    <span className="inline-flex items-center gap-1">
                                        <User className="size-3.5" />
                                        {t("Personal")}
                                    </span>
                                )}
                            </Fact>
                            <div className="col-span-2">
                                <Fact label={t("About")}>
                                    <span className="whitespace-normal">
                                        {identity.about || "—"}
                                    </span>
                                </Fact>
                            </div>
                            <Fact label={t("Linked since")}>
                                {fmtDate(identity.linked_since)}
                            </Fact>
                            <Fact label={t("Added to workspace")}>
                                {fmtDate(identity.added_at)}
                            </Fact>
                        </dl>
                    </Section>

                    <Section
                        title={t("Connection")}
                        icon={Plug}
                        description={t(
                            "From the connection events we recorded.",
                        )}
                    >
                        <div className="grid gap-4">
                            <div className="grid grid-cols-2 gap-3">
                                <UptimeStat
                                    label={t("Uptime 24h")}
                                    u={connection.uptime_24h}
                                />
                                <UptimeStat
                                    label={t("Uptime 7d")}
                                    u={connection.uptime_7d}
                                />
                            </div>
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-3 border-t pt-4">
                                <Fact label={t("Drops this week")}>
                                    <span
                                        className={cn(
                                            "tabular",
                                            connection.disconnects_week >= 2 &&
                                                "text-destructive-foreground",
                                        )}
                                    >
                                        {connection.disconnects_week}
                                    </span>
                                    {connection.lost_week > 0 && (
                                        <span className="text-xs text-muted-foreground">
                                            {" "}
                                            ·{" "}
                                            {t(":count needed action", {
                                                count: connection.lost_week,
                                            })}
                                        </span>
                                    )}
                                </Fact>
                                <Fact label={t("Session age")}>
                                    {connected
                                        ? duration(
                                              connection.session_started_at,
                                              t,
                                          )
                                        : "—"}
                                </Fact>
                                <Fact label={t("Last disconnect")}>
                                    {connection.last_disconnect ? (
                                        <span
                                            title={fmtDate(
                                                connection.last_disconnect.at,
                                                true,
                                            )}
                                        >
                                            {errorLabel(
                                                t,
                                                connection.last_disconnect
                                                    .reason,
                                            )}{" "}
                                            ·{" "}
                                            {relativeTime(
                                                connection.last_disconnect.at,
                                                locale,
                                            )}
                                        </span>
                                    ) : (
                                        t("None recorded")
                                    )}
                                </Fact>
                                <Fact label={t("Last seen")}>
                                    {relativeTime(
                                        connection.last_seen_at,
                                        locale,
                                    ) ?? "—"}
                                </Fact>
                            </dl>
                        </div>
                    </Section>

                    <Section
                        title={t("Health score")}
                        icon={HeartPulse}
                        description={t(
                            "Last 7 days. Starts at 100; each factor adds or removes points (0–100).",
                        )}
                    >
                        <div className="flex items-center gap-4">
                            <ProgressRing
                                value={number.unlinked ? 0 : health.score / 100}
                                size={72}
                                stroke={6}
                                label={number.unlinked ? "—" : String(health.score)}
                            />
                            <ul className="grid min-w-0 flex-1 gap-1.5 text-xs">
                                {health.factors.map((f) => (
                                    <li
                                        key={f.key}
                                        className="flex items-center justify-between gap-2"
                                    >
                                        <span className="truncate text-muted-foreground">
                                            {factorLabel[f.key] ?? f.key}{" "}
                                            <span className="text-foreground">
                                                ({factorValue(f)})
                                            </span>
                                        </span>
                                        <span
                                            className={cn(
                                                "font-semibold tabular",
                                                f.points < 0
                                                    ? "text-destructive-foreground"
                                                    : f.points > 0
                                                      ? "text-brand"
                                                      : "text-muted-foreground",
                                            )}
                                        >
                                            {f.points > 0 ? "+" : ""}
                                            {f.points}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                        {health.factors.some((f) => f.tip) && (
                            <ul className="mt-4 grid gap-2 border-t pt-3">
                                {health.factors
                                    .filter((f) => f.tip)
                                    .map((f) => (
                                        <li
                                            key={f.key}
                                            className="flex gap-2 text-xs text-muted-foreground"
                                        >
                                            <BadgeCheck className="mt-0.5 size-3.5 shrink-0 text-brand" />
                                            {tips[f.tip!]}
                                        </li>
                                    ))}
                            </ul>
                        )}
                    </Section>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Section
                        title={t("Capacity")}
                        icon={Gauge}
                        description={t(
                            "Caps protect the number from being flagged.",
                        )}
                    >
                        {paused && (
                            <p className="mb-3 rounded-lg bg-[color-mix(in_oklab,var(--tile-amber)_12%,transparent)] px-3 py-2 text-xs">
                                {t(
                                    "Sending paused :when. Live Chat replies still go out.",
                                    {
                                        when:
                                            relativeTime(
                                                capacity.paused_at,
                                                locale,
                                            ) ?? "",
                                    },
                                )}
                            </p>
                        )}
                        <div className="grid gap-3">
                            <Meter
                                label={t("This hour")}
                                used={capacity.hour.used}
                                limit={capacity.hour.cap}
                                unlimitedLabel={t("No cap")}
                            />
                            <Meter
                                label={t("Today")}
                                used={capacity.day.used}
                                limit={capacity.day.cap}
                                unlimitedLabel={t("No cap")}
                            />
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-3 border-t pt-3">
                                <Fact label={t("Queued in campaigns")}>
                                    <span className="tabular">
                                        {capacity.queued.toLocaleString()}
                                    </span>
                                </Fact>
                                <Fact label={t("Next send slot")}>
                                    {nextSlotText()}
                                </Fact>
                            </dl>
                            {capacity.warmup && (
                                <div className="grid gap-1.5 rounded-xl border bg-surface/50 p-3">
                                    <span className="flex items-center gap-1.5 text-xs font-medium">
                                        <Flame className="size-3.5 text-brand" />
                                        {t("Warm-up day :day of :days", {
                                            day: Math.min(
                                                capacity.warmup.day,
                                                capacity.warmup.days,
                                            ),
                                            days: capacity.warmup.days,
                                        })}
                                        {capacity.warmup.status ===
                                            "paused" && (
                                            <Badge variant="muted">
                                                {t("Paused")}
                                            </Badge>
                                        )}
                                    </span>
                                    <Meter
                                        label={t(
                                            "Warm-up messages today (all numbers)",
                                        )}
                                        used={capacity.warmup.sent_today}
                                        limit={Math.max(
                                            1,
                                            capacity.warmup.target,
                                        )}
                                    />
                                </div>
                            )}
                        </div>
                    </Section>

                    <Section
                        title={t("Last 7 days")}
                        icon={TrendingUp}
                        className="lg:col-span-2"
                        description={t(
                            "Warm-up messages are not counted. Delivered and read are shares of messages that did not fail.",
                        )}
                        action={
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => setShowTable((v) => !v)}
                            >
                                {showTable ? t("Charts") : t("Table")}
                            </Button>
                        }
                    >
                        {showTable ? (
                            <div className="overflow-x-auto">
                                <table className="w-full text-xs tabular">
                                    <thead className="text-muted-foreground">
                                        <tr className="border-b">
                                            <th className="py-1.5 text-left font-medium">
                                                {t("Day")}
                                            </th>
                                            {series.map((s) => (
                                                <th
                                                    key={s.key}
                                                    className="py-1.5 text-right font-medium"
                                                >
                                                    {s.title}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {daily.map((d, i) => (
                                            <tr
                                                key={d.date}
                                                className="border-b last:border-0"
                                            >
                                                <td className="py-1.5">
                                                    {dayLabel(d.date)}
                                                </td>
                                                {series.map((s) => (
                                                    <td
                                                        key={s.key}
                                                        className="py-1.5 text-right"
                                                    >
                                                        {cell(
                                                            s.values[i],
                                                            s.pct,
                                                        )}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <div className="grid grid-cols-2 gap-x-4 gap-y-5 sm:grid-cols-3 xl:grid-cols-5">
                                {series.map((s) => (
                                    <div key={s.key} className="grid gap-1.5">
                                        <div className="flex items-baseline justify-between gap-1">
                                            <span className="text-xs text-muted-foreground">
                                                {s.title}
                                            </span>
                                            <span className="text-sm font-semibold tabular">
                                                {s.total}
                                            </span>
                                        </div>
                                        <MiniBars
                                            ariaLabel={s.title}
                                            max={s.pct ? 100 : undefined}
                                            points={daily.map((d, i) => ({
                                                label: dayLabel(d.date),
                                                value: s.values[i],
                                                display: cell(
                                                    s.values[i],
                                                    s.pct,
                                                ),
                                            }))}
                                        />
                                    </div>
                                ))}
                            </div>
                        )}
                        <div className="mt-5 grid gap-1.5 border-t pt-4">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <span className="flex items-center gap-1.5 text-xs font-medium">
                                    <Clock className="size-3.5 text-brand" />
                                    {t("Best reply hours (30 days)")}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {bestHours.top.length
                                        ? bestHours.top
                                              .map(
                                                  (h) =>
                                                      `${String(h).padStart(2, "0")}:00`,
                                              )
                                              .join(", ")
                                        : t("Not enough replies yet")}
                                </span>
                            </div>
                            <MiniBars
                                ariaLabel={t("Best reply hours (30 days)")}
                                highlight={(i) =>
                                    bestHours.top.length === 0 ||
                                    bestHours.top.includes(i)
                                }
                                points={bestHours.hours.map((c, h) => ({
                                    label: `${String(h).padStart(2, "0")}:00`,
                                    value: c,
                                    display: t(":count replies", { count: c }),
                                }))}
                            />
                            <div className="flex justify-between text-[10px] text-muted-foreground tabular">
                                <span>00</span>
                                <span>06</span>
                                <span>12</span>
                                <span>18</span>
                                <span>23</span>
                            </div>
                        </div>
                    </Section>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Section
                        title={t("Activity")}
                        icon={Activity}
                        className="lg:col-span-2"
                    >
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                            {activityTiles.map((a) => (
                                <Link
                                    key={a.label}
                                    href={a.href}
                                    className="grid min-w-0 gap-1 rounded-xl border bg-surface/50 p-3 transition-colors hover:bg-accent"
                                >
                                    <span className="flex items-center gap-1.5 truncate text-xs text-muted-foreground">
                                        <a.icon className="size-3.5 shrink-0" />
                                        {a.label}
                                    </span>
                                    <span className="text-xl font-semibold tabular">
                                        {a.value}
                                    </span>
                                    {a.hint && (
                                        <span className="truncate text-[11px] text-muted-foreground">
                                            {a.hint}
                                        </span>
                                    )}
                                </Link>
                            ))}
                        </div>
                        {activity.campaigns.length > 0 && (
                            <ul className="mt-4 grid gap-1.5 border-t pt-3">
                                {activity.campaigns.map((c) => (
                                    <li key={c.id}>
                                        <Link
                                            href={`/campaigns/${c.id}`}
                                            className="flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-accent"
                                        >
                                            <span className="truncate">
                                                {c.name}
                                            </span>
                                            <span className="flex shrink-0 items-center gap-2 text-xs text-muted-foreground">
                                                <span className="tabular">
                                                    {c.sent}/{c.total}
                                                </span>
                                                <Badge variant="muted">
                                                    {(
                                                        {
                                                            running:
                                                                t("Running"),
                                                            scheduled:
                                                                t("Scheduled"),
                                                            paused: t("Paused"),
                                                        } as Record<
                                                            string,
                                                            string
                                                        >
                                                    )[c.status] ?? c.status}
                                                </Badge>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>

                    <Section
                        title={t("Connection timeline")}
                        icon={CalendarClock}
                        description={t("Latest connection changes.")}
                    >
                        {connection.timeline.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t("No connection events recorded yet.")}
                            </p>
                        ) : (
                            <div className="max-h-80 overflow-y-auto pr-1">
                                <Timeline
                                    items={connection.timeline
                                        .slice(0, 15)
                                        .map((e, i) => ({
                                            id: i,
                                            icon: eventIcon[e.type] ?? Plug,
                                            tone: eventTone[e.type] ?? "sky",
                                            title: t(`numev.${e.type}`),
                                            body:
                                                e.reason &&
                                                e.type !== "connected"
                                                    ? errorLabel(t, e.reason)
                                                    : undefined,
                                            time: (
                                                <span
                                                    title={fmtDate(e.at, true)}
                                                >
                                                    {relativeTime(e.at, locale)}
                                                </span>
                                            ),
                                        }))}
                                />
                            </div>
                        )}
                    </Section>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <div className="grid gap-4 lg:col-span-2">
                        <Section
                            title={t("Recent messages")}
                            description={t(":in received and :out sent today", {
                                in: stats.received_today,
                                out: stats.sent_today,
                            })}
                        >
                            {recent.length === 0 ? (
                                <EmptyState
                                    illustration="chat"
                                    title={t("No messages yet")}
                                    description={t(
                                        "Messages to and from this number will show here.",
                                    )}
                                    className="border-0 bg-transparent py-6"
                                />
                            ) : (
                                <ul className="grid gap-2">
                                    {recent.map((m) => (
                                        <li
                                            key={m.id}
                                            className="flex gap-3 rounded-xl border bg-surface/50 p-3"
                                        >
                                            <span
                                                className={cn(
                                                    "mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full",
                                                    m.direction === "in"
                                                        ? "bg-[color-mix(in_oklab,var(--ai-from)_14%,transparent)] text-ai"
                                                        : "bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] text-brand",
                                                )}
                                            >
                                                {m.direction === "in" ? (
                                                    <ArrowDownLeft className="size-4" />
                                                ) : (
                                                    <ArrowUpRight className="size-4" />
                                                )}
                                            </span>
                                            <div className="grid min-w-0 flex-1 gap-0.5">
                                                <span className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                                    <span className="truncate">
                                                        {m.remote_name
                                                            ? `${m.remote_name} · `
                                                            : ""}
                                                        <span className="tabular">
                                                            {formatPhone(
                                                                m.remote_phone,
                                                            )}
                                                        </span>
                                                    </span>
                                                    <span className="shrink-0">
                                                        {relativeTime(
                                                            m.created_at,
                                                            locale,
                                                        )}
                                                    </span>
                                                </span>
                                                {m.interactive &&
                                                !sentAsText(m.interactive) ? (
                                                    <div className="max-w-sm rounded-xl bg-card px-2.5 py-1.5 text-sm shadow-sm">
                                                        <InteractiveCard
                                                            i={m.interactive}
                                                            compact
                                                        />
                                                    </div>
                                                ) : (
                                                    <span className="text-sm break-words">
                                                        {m.body ?? (
                                                            <em className="text-muted-foreground">
                                                                [{m.type}]
                                                            </em>
                                                        )}
                                                    </span>
                                                )}
                                                {m.direction === "out" && (
                                                    <span className="text-[11px] text-muted-foreground">
                                                        {t(`msg.${m.status}`)}
                                                    </span>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>
                    </div>

                    <div className="grid content-start gap-4">
                        {canManage && (
                            <Section
                                title={t("Settings")}
                                icon={Gauge}
                                description={t(
                                    "Name, Live Chat nickname and colour, sending caps.",
                                )}
                            >
                                <Form
                                    action={`/numbers/${number.id}`}
                                    method="patch"
                                    options={{ preserveScroll: true }}
                                    className="grid gap-4"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="name">
                                                    {t("Name")}
                                                </Label>
                                                <Input
                                                    id="name"
                                                    name="name"
                                                    defaultValue={
                                                        number.name ?? ""
                                                    }
                                                    maxLength={100}
                                                />
                                                <InputError
                                                    message={errors.name}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="nickname">
                                                    {t("Nickname in Live Chat")}
                                                </Label>
                                                <Input
                                                    id="nickname"
                                                    name="nickname"
                                                    defaultValue={
                                                        number.nickname ??
                                                        number.name ??
                                                        ""
                                                    }
                                                    maxLength={40}
                                                    placeholder={t(
                                                        "e.g. Sales",
                                                    )}
                                                />
                                                <InputError
                                                    message={errors.nickname}
                                                />
                                            </div>
                                            <fieldset className="grid gap-2">
                                                <legend className="mb-2 text-sm font-medium">
                                                    {t("Colour")}
                                                </legend>
                                                <div
                                                    className="flex flex-wrap gap-2"
                                                    data-test="number-colours"
                                                >
                                                    {(number.colors ?? []).map(
                                                        (c) => (
                                                            <label
                                                                key={c}
                                                                className="cursor-pointer"
                                                                title={c}
                                                            >
                                                                <input
                                                                    type="radio"
                                                                    name="color"
                                                                    value={c}
                                                                    defaultChecked={
                                                                        number.color ===
                                                                        c
                                                                    }
                                                                    className="peer sr-only"
                                                                />
                                                                <span
                                                                    className={cn(
                                                                        "block size-7 rounded-full ring-offset-2 ring-offset-background peer-checked:ring-2 peer-checked:ring-foreground peer-focus-visible:ring-2",
                                                                        NUMBER_DOT[
                                                                            c
                                                                        ],
                                                                    )}
                                                                />
                                                            </label>
                                                        ),
                                                    )}
                                                </div>
                                                <InputError
                                                    message={errors.color}
                                                />
                                            </fieldset>
                                            <div className="grid grid-cols-2 gap-3">
                                                <div className="grid gap-2">
                                                    <Label htmlFor="hourly_cap">
                                                        {t("Per hour")}
                                                    </Label>
                                                    <Input
                                                        id="hourly_cap"
                                                        name="hourly_cap"
                                                        type="number"
                                                        min={1}
                                                        defaultValue={
                                                            number.hourly_cap ??
                                                            ""
                                                        }
                                                        placeholder="—"
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.hourly_cap
                                                        }
                                                    />
                                                </div>
                                                <div className="grid gap-2">
                                                    <Label htmlFor="daily_cap">
                                                        {t("Per day")}
                                                    </Label>
                                                    <Input
                                                        id="daily_cap"
                                                        name="daily_cap"
                                                        type="number"
                                                        min={1}
                                                        defaultValue={
                                                            number.daily_cap ??
                                                            ""
                                                        }
                                                        placeholder="—"
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.daily_cap
                                                        }
                                                    />
                                                </div>
                                            </div>
                                            <Button
                                                disabled={processing}
                                                className="w-fit"
                                            >
                                                {processing && <Spinner />}
                                                {t("Save")}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </Section>
                        )}

                        {canManage && routing && (
                            <Section
                                title={t("Team & routing")}
                                icon={Users}
                                description={t(
                                    "Who works this number's chats, auto-assign, business hours.",
                                )}
                            >
                                <RoutingSettings numberId={number.id} routing={routing} />
                            </Section>
                        )}

                        {canManage && (
                            <Section
                                title={t("Send test message")}
                                icon={Send}
                                description={t("Check the number works.")}
                            >
                                <Form
                                    action={`/numbers/${number.id}/test-message`}
                                    method="post"
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess={["text"]}
                                    className="grid gap-3"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="to">
                                                    {t(
                                                        "To (with country code)",
                                                    )}
                                                </Label>
                                                <Input
                                                    id="to"
                                                    name="to"
                                                    inputMode="tel"
                                                    placeholder="+91 98765 43210"
                                                    required
                                                />
                                                <InputError
                                                    message={errors.to}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="text">
                                                    {t("Message")}
                                                </Label>
                                                <Textarea
                                                    id="text"
                                                    name="text"
                                                    rows={3}
                                                    maxLength={1000}
                                                    defaultValue={t(
                                                        "Hello from :app 👋",
                                                        { app: appName },
                                                    )}
                                                    required
                                                />
                                                <InputError
                                                    message={errors.text}
                                                />
                                            </div>
                                            <Button
                                                variant="gradient"
                                                disabled={
                                                    processing || !connected
                                                }
                                                className="w-fit"
                                            >
                                                {processing ? (
                                                    <Spinner />
                                                ) : (
                                                    <Send />
                                                )}
                                                {t("Send")}
                                            </Button>
                                            {!connected && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        "Connect the number first.",
                                                    )}
                                                </p>
                                            )}
                                        </>
                                    )}
                                </Form>
                            </Section>
                        )}

                        {canManage && (
                            <Section
                                title={t("Danger zone")}
                                icon={Ban}
                                className="border-[color-mix(in_oklab,var(--destructive)_30%,transparent)]"
                            >
                                <div className="flex flex-wrap gap-2">
                                    {connected && (
                                        <Confirm
                                            trigger={
                                                <Button variant="outline">
                                                    <LogOut />
                                                    {t("Log out")}
                                                </Button>
                                            }
                                            title={t("Log out this number?")}
                                            description={t(
                                                "The device is unlinked from WhatsApp. Its session is archived (not deleted) and you can link it again any time.",
                                            )}
                                            action={t("Log out")}
                                            onConfirm={() =>
                                                router.post(
                                                    `/numbers/${number.id}/logout`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        />
                                    )}
                                    <Confirm
                                        trigger={
                                            <Button
                                                variant="outline"
                                                className="text-destructive-foreground"
                                            >
                                                <Trash2 />
                                                {t("Remove")}
                                            </Button>
                                        }
                                        title={t("Remove this number?")}
                                        description={t(
                                            "It frees a slot on your plan. The WhatsApp session is archived, not deleted.",
                                        )}
                                        action={t("Remove")}
                                        onConfirm={() =>
                                            router.delete(
                                                `/numbers/${number.id}`,
                                            )
                                        }
                                    />
                                </div>
                            </Section>
                        )}
                    </div>
                </div>
            </PageBody>

            <Drawer open={logsOpen} onOpenChange={setLogsOpen}>
                <DrawerContent className="w-full overflow-y-auto sm:max-w-md">
                    <DrawerHeader>
                        <DrawerTitle>{t("Number logs")}</DrawerTitle>
                        <DrawerDescription>
                            {t("Connection events and actions on this number.")}
                        </DrawerDescription>
                    </DrawerHeader>
                    <div className="grid gap-6 px-4 pb-6">
                        {!logs ? (
                            <Spinner />
                        ) : logs.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t("Nothing logged yet.")}
                            </p>
                        ) : (
                            <ul className="grid gap-2 text-sm">
                                {logs.map((l) => (
                                    <li
                                        key={l.id}
                                        className="flex items-start justify-between gap-3 border-b pb-2 last:border-0"
                                    >
                                        <span className="grid gap-0.5">
                                            <span className="font-medium">
                                                {auditLabel[l.action] ??
                                                    l.action
                                                        .replace(
                                                            /^number\./,
                                                            "",
                                                        )
                                                        .replaceAll("_", " ")}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {l.actor ?? t("System")}
                                            </span>
                                        </span>
                                        <span
                                            className="shrink-0 text-xs text-muted-foreground"
                                            title={fmtDate(l.at, true)}
                                        >
                                            {relativeTime(l.at, locale)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </DrawerContent>
            </Drawer>

            {canManage && (
                <ConnectDialog
                    open={relink}
                    onOpenChange={setRelink}
                    linking={relink ? linkingNow : null}
                    relinkId={number.id}
                />
            )}
        </>
    );
}

const numberLabel = (n: { name?: string | null; phone?: string | null }) =>
    n.name || (n.phone ? `+${n.phone}` : "Number");

NumberShow.layout = ({ number }: Props) => ({
    breadcrumbs: [
        { title: "Numbers", href: "/numbers" },
        {
            title: numberLabel(number),
            href: `/numbers/${number.id}`,
            raw: true,
        },
    ],
});
