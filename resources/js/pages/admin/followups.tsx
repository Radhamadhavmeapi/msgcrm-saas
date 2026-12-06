import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import {
    BarChart3,
    BellRing,
    CalendarClock,
    CheckCircle2,
    Clock,
    ExternalLink,
    FileText,
    Gift,
    History,
    Mail,
    MessageCircle,
    MoreHorizontal,
    Plus,
    RefreshCw,
    RotateCcw,
    Route,
    Send,
    Settings2,
    Trash2,
    UserRound,
    Users,
    Workflow,
} from "lucide-react";
import type {
    FormEvent,
    MouseEvent as ReactMouseEvent,
    ReactNode,
} from "react";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import { useAsk } from "@/components/admin/confirm-dialog";
import { DetailDrawer } from "@/components/admin/detail-drawer";
import type { FollowupAttention } from "@/components/admin/followup-attention";
import { attentionLines } from "@/components/admin/followup-attention";
import { KpiTile } from "@/components/admin/kpi-tile";
import {
    useContactDrawer,
    withContactDrawer,
} from "@/components/contacts/contact-drawer";
import { AddToPipelineDialog } from "@/components/crm/add-to-pipeline";
import { EmptyState } from "@/components/empty-state";
import InputError from "@/components/input-error";
import { relativeTime } from "@/components/numbers/number-card";
import { PageBody, PageHeader } from "@/components/page-header";
import { Pagination } from "@/components/pagination";
import { SearchInput } from "@/components/search-input";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from "@/components/ui/popover";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { Switch } from "@/components/ui/switch";
import { Textarea } from "@/components/ui/textarea";
import { useTrans } from "@/hooks/use-trans";
import { postJson } from "@/lib/http";
import { cn } from "@/lib/utils";
import type { Paginated } from "@/types";

/* ------------------------------------------------------------------ types */

type Tab =
    "people" | "journey" | "templates" | "automation" | "tracker" | "settings";
type Channel = "whatsapp" | "email";
type Optin = "in" | "email" | "out";
type Tone = "info" | "warning" | "success" | "danger" | "muted";
type Person = {
    id: number;
    kind: "user" | "lead";
    name: string | null;
    business: string | null;
    email: string | null;
    phone: string | null;
    phone_pretty: string | null;
    source: "ad" | "organic" | "direct" | null;
    source_detail: string | null;
    trial_days_left: number | null;
    optin: Optin;
    optin_manual: "in" | "out" | null;
    sent_count: number;
    done_reason: "done" | "not_interested" | null;
    auto_stop_reason: string | null;
    had_demo: boolean;
    user_id: number | null;
    marketing_lead_id: number | null;
    workspace_id: number | null;
    stages: string[];
    suggested: string | null;
    signed_up_at: string | null;
    first_seen_at: string | null;
    last_contacted_at: string | null;
    snoozed_until: string | null;
    done_at: string | null;
    replied_at: string | null;
    auto_stopped_at: string | null;
    contact_id: number | null;
    /** A follow-up is waiting in the queue: the Follow up button stays off until it goes. */
    queued: boolean;
    admin_url: string;
};
type Stage = {
    key: string;
    label: string;
    tone: Tone;
    hint: string;
    count: number;
    templated: boolean;
};
type Template = {
    enabled: boolean;
    whatsapp: string;
    subject: string;
    email: string;
    guide: string | null;
    label: string;
    /** The stages it is for (a stage's main template has just that stage). */
    stages: string[];
    /** Extra condition, e.g. { trial_days_left: 1 }. */
    when: Record<string, number> | null;
    builtin: boolean;
    custom: boolean;
    /** Uses {{offer_text}}, {{coupon_code}} or {{offer_ends}}. */
    needs_offer: boolean;
    /** Why it cannot be sent right now (the Current offer is off or expired), else null. */
    blocked: string | null;
};
type Offer = {
    enabled: boolean;
    text: string;
    coupon: string;
    ends_at: string | null;
    problem: string | null;
};
type Rendered = { subject: string; whatsapp: string; email: string };
type Rule = {
    id: string;
    stage: string;
    /** A template picked for this stage; null = the stage's own template. */
    template?: string | null;
    wait_hours: number;
    channel: Channel;
    repeats: number;
    every_days: number;
    enabled: boolean;
};
type Filters = {
    signed: "any" | "today" | "7d" | "30d" | "custom";
    from: string | null;
    to: string | null;
    stages: string[];
    optin: "any" | Optin;
    contacted: "any" | "never" | "3d" | "7d";
    show: "now" | "all" | "snoozed" | "done";
    source: "any" | "ad" | "organic" | "direct";
    q: string;
};
type Tracker = {
    from: string;
    to: string;
    source: "all" | "ad" | "organic" | "direct";
    funnel: { key: string; label: string; value: number }[];
    partner_referred: number;
    sent: { whatsapp: number; email: number };
    replies: number;
    followed_up: number;
    converted: number;
    conversion_pct: number | null;
    revenue: number;
};
type Settings = {
    mail_from_name: string | null;
    mail_from_address: string | null;
    daily_cap: number | string | null;
    gap_min: number | string | null;
    gap_max: number | string | null;
    window_start: string | null;
    window_end: string | null;
    lead_optin: "consent" | "form" | null;
    winback_coupon: string | null;
};
type JourneyField =
    | "whatsapp"
    | "whatsapp_hi"
    | "subject"
    | "subject_hi"
    | "email"
    | "email_hi"
    | "button"
    | "button_hi";
type JourneyStep = {
    key: string;
    label: string;
    trigger: string;
    condition: string;
    timing: {
        mode: "instant" | "after" | "at";
        minutes?: number;
        days?: number;
        time?: string;
    };
    anchor: string;
    button_link: string;
    enabled: boolean;
    instant: boolean;
    custom: boolean;
    templates: Record<JourneyField, string>;
};
type JourneyCounts = {
    whatsapp: number;
    email: number;
    queued: number;
    skipped: number;
    failed: number;
};
type Journey = {
    steps: JourneyStep[];
    defaults: Record<string, Record<JourneyField, string>>;
    vars: string[];
    sample: Record<string, string>;
    sampleHi: Record<string, string>;
    funnel: {
        since: string | null;
        signups: number;
        welcomed: number;
        connected: number;
        paid: number;
        leads: number;
        wa_off: number;
        email_unsub: number;
        steps: Record<string, JourneyCounts>;
    };
    window: [string, string];
    mail: { address: string; name: string; reply_to: string };
    offer_problem: string | null;
    recent: {
        id: number;
        channel: Channel;
        journey_step: string;
        status: HistoryItem["status"];
        error: string | null;
        to: string | null;
        name: string | null;
        test: boolean;
        person_id: number;
        created_at: string | null;
        sent_at: string | null;
    }[];
};
type Props = {
    tab: Tab;
    journey: Journey | null;
    filters: Filters;
    people: Paginated<Person>;
    bulkCount: number;
    stages: Stage[];
    totals: {
        all: number;
        open: number;
        snoozed: number;
        done: number;
        optin: Partial<Record<Optin, number>>;
    };
    attention: FollowupAttention;
    templates: Record<string, Template>;
    defaults: Record<
        string,
        Omit<Template, "custom" | "builtin" | "needs_offer" | "blocked">
    >;
    vars: string[];
    samples: Record<string, Rendered>;
    /** Every variable's value for the sample person (offer placeholders while the offer is off). */
    sampleVars: Record<string, string>;
    offer: Offer;
    rules: Rule[];
    automation: boolean;
    queue: {
        sent_today: number;
        cap: number;
        queued: number;
        in_window: boolean;
        sender: {
            id: number;
            name: string | null;
            phone: string | null;
            label: string;
            status: string;
            is_fallback: boolean;
        } | null;
    };
    settings: Settings;
    pipelineWorkspace: { ready: boolean };
    fromChoices: string[];
    coupons: string[];
    tracker: Tracker | null;
    person: Person | null;
};
type HistoryItem = {
    id: number;
    channel: Channel;
    stage: string | null;
    rule_id: string | null;
    bulk: boolean;
    subject: string | null;
    body: string;
    to: string | null;
    status: "queued" | "sent" | "delivered" | "read" | "failed" | "cancelled";
    error: string | null;
    by: string | null;
    created_at: string | null;
    sent_at: string | null;
};
type PreviewResult = Rendered & {
    whatsapp_ok: boolean;
    opted_in: boolean;
    email_ok: boolean;
};
type TplField = "whatsapp" | "subject" | "email";

const URL_BASE = "/admin/followups";
const TONE: Record<Tone, "brand" | "warning" | "success" | "danger" | "muted"> =
    {
        info: "brand",
        warning: "warning",
        success: "success",
        danger: "danger",
        muted: "muted",
    };
const inr = (n: number) =>
    `₹${n.toLocaleString("en-IN", { maximumFractionDigits: 0 })}`;
const num = (v: number | string | null | undefined, d: number) =>
    v === null || v === undefined || v === "" || Number.isNaN(Number(v))
        ? d
        : Number(v);
const personUrl = (p: { id: number }, action: string) =>
    `${URL_BASE}/people/${p.id}/${action}`;

/** People-tab filters as a query object (defaults left out; stages as an array → stages[]=…). */
function filterQuery(f: Filters): Record<string, string | string[]> {
    const q: Record<string, string | string[]> = {};
    if (f.signed !== "any") q.signed = f.signed;
    if (f.signed === "custom" && f.from) q.from = f.from;
    if (f.signed === "custom" && f.to) q.to = f.to;
    if (f.stages.length) q.stages = f.stages;
    if (f.optin !== "any") q.optin = f.optin;
    if (f.contacted !== "any") q.contacted = f.contacted;
    if (f.show !== "now") q.show = f.show;
    if (f.source !== "any") q.source = f.source;
    if (f.q) q.q = f.q;

    return q;
}

function queryString(q: Record<string, string | string[]>): string {
    const s = new URLSearchParams();
    for (const [k, v] of Object.entries(q)) {
        for (const item of Array.isArray(v) ? v : [v]) {
            s.append(Array.isArray(v) ? `${k}[]` : k, item);
        }
    }

    return s.toString();
}

/** Templates that can be picked for sending: switched on and not disabled by the Current offer. */
function sendable(templates: Record<string, Template>): [string, string][] {
    return Object.entries(templates)
        .filter(([, x]) => x.enabled && !x.blocked)
        .map(([k, x]) => [k, x.label]);
}

function fillVars(text: string, vars: Record<string, string>): string {
    return text
        .replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (_, n: string) =>
            n in vars ? vars[n] : `[${n}]`,
        )
        .replace(/[ \t]+\n/g, "\n")
        .trim();
}

/* ------------------------------------------------------------------ building blocks */

function Card({
    title,
    description,
    icon: Icon,
    children,
    footer,
    onSubmit,
    testId,
}: {
    title: ReactNode;
    description?: ReactNode;
    icon?: typeof Mail;
    children: ReactNode;
    footer?: ReactNode;
    onSubmit?: (e: FormEvent) => void;
    testId?: string;
}) {
    const Tag = onSubmit ? "form" : "section";

    return (
        <Tag
            onSubmit={onSubmit}
            className="rounded-2xl border bg-card/80 shadow-soft backdrop-blur-sm"
            data-test={testId}
        >
            <div className="flex items-start gap-3 border-b px-5 py-4">
                {Icon && (
                    <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                        <Icon className="size-4" />
                    </div>
                )}
                <div className="min-w-0 flex-1">
                    <h2 className="font-semibold">{title}</h2>
                    {description && (
                        <div className="mt-0.5 text-sm text-muted-foreground">
                            {description}
                        </div>
                    )}
                </div>
            </div>
            <div className="grid gap-5 p-5">{children}</div>
            {footer && (
                <div className="flex flex-wrap items-center justify-end gap-2 border-t px-5 py-3">
                    {footer}
                </div>
            )}
        </Tag>
    );
}

function Field({
    label,
    hint,
    error,
    children,
    htmlFor,
}: {
    label: ReactNode;
    hint?: ReactNode;
    error?: string;
    children: ReactNode;
    htmlFor?: string;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function Pick({
    value,
    onChange,
    items,
    label,
    className,
}: {
    value: string;
    onChange: (v: string) => void;
    items: [string, string][];
    label: string;
    className?: string;
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger
                className={cn("w-full sm:w-48", className)}
                aria-label={label}
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent className="max-h-72">
                {items.map(([v, l]) => (
                    <SelectItem key={v} value={v}>
                        {l}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** WhatsApp-style *bold* in preview bubbles. */
function WaText({ text }: { text: string }) {
    return (
        <>
            {text
                .split(/(\*[^*\n]+\*)/g)
                .map((part, i) =>
                    /^\*[^*\n]+\*$/.test(part) ? (
                        <strong key={i}>{part.slice(1, -1)}</strong>
                    ) : (
                        <span key={i}>{part}</span>
                    ),
                )}
        </>
    );
}

function useLabels() {
    const { t, locale } = useTrans();
    const intl = locale === "hi" ? "hi-IN" : "en-IN";
    const fmt = (iso: string) =>
        new Intl.DateTimeFormat(intl, {
            dateStyle: "medium",
            timeStyle: "short",
        }).format(new Date(iso));
    const date = (iso: string) =>
        new Intl.DateTimeFormat(intl, { dateStyle: "medium" }).format(
            new Date(iso),
        );
    const ago = (iso: string | null) => relativeTime(iso, locale) ?? "—";
    const channel: Record<Channel, string> = {
        whatsapp: t("WhatsApp"),
        email: t("E-mail"),
    };
    const source: Record<string, string> = {
        ad: t("Ad"),
        organic: t("Organic"),
        direct: t("Direct"),
    };
    const status: Record<HistoryItem["status"], string> = {
        queued: t("Queued"),
        sent: t("Sent"),
        delivered: t("Delivered"),
        read: t("Read"),
        failed: t("Failed"),
        cancelled: t("Cancelled"),
    };

    return { t, locale, fmt, date, ago, channel, source, status };
}

function StageChip({
    stage,
    person,
}: {
    stage: Stage | undefined;
    person?: Person;
}) {
    const { t } = useTrans();
    if (!stage) return null;
    const days = person?.trial_days_left;
    const text =
        stage.key === "trial_active" && days !== null && days !== undefined
            ? t("Trial active · :n days left", { n: days })
            : t(stage.label);

    return (
        <Badge variant={TONE[stage.tone] ?? "muted"} title={t(stage.hint)}>
            {text}
        </Badge>
    );
}

/* ------------------------------------------------------------------ page */

function Followups(props: Props) {
    const { t } = useTrans();
    const { tab, automation, attention, queue } = props;
    const tabs = [
        { key: "people", name: t("People"), icon: Users },
        { key: "journey", name: t("Journey"), icon: Route },
        { key: "templates", name: t("Templates"), icon: FileText },
        { key: "automation", name: t("Automation"), icon: Workflow },
        { key: "tracker", name: t("Tracker"), icon: BarChart3 },
        { key: "settings", name: t("Settings"), icon: Settings2 },
    ] as const;
    const [syncing, setSyncing] = useState(false);
    const lines = attentionLines(attention, t);

    return (
        <>
            <Head title={t("Follow-ups")} />
            <PageBody>
                <div className="grid gap-6" data-test="followups-page">
                    <PageHeader
                        icon={BellRing}
                        tone="emerald"
                        title={t("Follow-ups")}
                        description={t(
                            "Everyone who signed up or asked for a demo, where they are stuck, and a nudge on WhatsApp or e-mail to move them along.",
                        )}
                        actions={
                            <>
                                <Link
                                    href={`${URL_BASE}?tab=automation`}
                                    preserveScroll
                                    className="inline-flex"
                                    data-test="followups-automation-badge"
                                >
                                    <Badge
                                        variant={
                                            automation ? "success" : "muted"
                                        }
                                        className="h-9 px-3 text-sm"
                                    >
                                        <Workflow />
                                        {automation
                                            ? t("Automation: On")
                                            : t("Automation: Off")}
                                    </Badge>
                                </Link>
                                <Button
                                    variant="outline"
                                    disabled={syncing}
                                    onClick={() =>
                                        router.post(
                                            `${URL_BASE}/sync`,
                                            {},
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                onStart: () => setSyncing(true),
                                                onFinish: () =>
                                                    setSyncing(false),
                                            },
                                        )
                                    }
                                >
                                    {syncing ? <Spinner /> : <RefreshCw />}
                                    {t("Refresh")}
                                </Button>
                            </>
                        }
                    />

                    <div className="grid gap-3 lg:grid-cols-[minmax(0,1fr)_auto]">
                        <div
                            className="rounded-2xl border bg-card/80 p-4 shadow-soft"
                            data-test="followups-attention"
                        >
                            <p className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                {t("Needs attention")}
                            </p>
                            {lines.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t("Nothing waiting")}
                                </p>
                            ) : (
                                <div className="flex flex-wrap gap-2">
                                    {lines.map((l) => (
                                        <button
                                            key={l.key}
                                            type="button"
                                            className="rounded-full border bg-surface/60 px-3 py-1 text-sm hover:bg-accent"
                                            onClick={() =>
                                                router.get(
                                                    URL_BASE,
                                                    {
                                                        tab: "people",
                                                        ...l.query,
                                                    },
                                                    {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                        replace: true,
                                                    },
                                                )
                                            }
                                        >
                                            {l.text}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                        <div
                            className="grid content-start gap-1.5 rounded-2xl border bg-card/80 p-4 text-sm shadow-soft"
                            data-test="followups-queue"
                        >
                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                {t("WhatsApp queue")}
                            </p>
                            <p>
                                {t(":sent/:cap sent today · :queued queued", {
                                    sent: queue.sent_today,
                                    cap: queue.cap,
                                    queued: queue.queued,
                                })}
                            </p>
                            <div className="flex flex-wrap items-center gap-1.5">
                                {queue.sender ? (
                                    <Badge
                                        data-test="followups-sending-from"
                                        variant={
                                            queue.sender.status !== "connected"
                                                ? "danger"
                                                : queue.sender.is_fallback
                                                  ? "warning"
                                                  : "success"
                                        }
                                    >
                                        {t("Sending from :n", {
                                            n: queue.sender.label || "—",
                                        })}
                                        {queue.sender.is_fallback
                                            ? ` · ${t("fallback")}`
                                            : ""}
                                        {queue.sender.status !== "connected"
                                            ? ` · ${t("Not connected")}`
                                            : ""}
                                    </Badge>
                                ) : (
                                    <Badge variant="danger">
                                        {t("No WhatsApp sender")}
                                    </Badge>
                                )}
                                {!queue.in_window && (
                                    <Badge variant="warning">
                                        <Clock />
                                        {t("Outside sending window")}
                                    </Badge>
                                )}
                            </div>
                        </div>
                    </div>

                    <nav
                        aria-label={t("Follow-ups sections")}
                        className="flex gap-1 overflow-x-auto rounded-xl border bg-card/60 p-1 sm:w-fit"
                    >
                        {tabs.map((item) => (
                            <button
                                key={item.key}
                                type="button"
                                aria-current={
                                    tab === item.key ? "page" : undefined
                                }
                                data-active={tab === item.key}
                                data-test={`followups-tab-${item.key}`}
                                onClick={() =>
                                    router.get(
                                        URL_BASE,
                                        { tab: item.key },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    )
                                }
                                className={cn(
                                    "nav-item flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm whitespace-nowrap text-muted-foreground",
                                    tab === item.key &&
                                        "bg-background text-foreground shadow-sm",
                                )}
                            >
                                <item.icon className="size-4" />
                                {item.name}
                            </button>
                        ))}
                    </nav>

                    {tab === "people" && <PeopleTab {...props} />}
                    {tab === "journey" && props.journey && (
                        <JourneyTab journey={props.journey} />
                    )}
                    {tab === "templates" && <TemplatesTab {...props} />}
                    {tab === "automation" && <AutomationTab {...props} />}
                    {tab === "tracker" && <TrackerTab {...props} />}
                    {tab === "settings" && <SettingsTab {...props} />}
                </div>
            </PageBody>
        </>
    );
}

/* ------------------------------------------------------------------ People */

function PeopleTab({
    filters,
    people,
    bulkCount,
    stages,
    templates,
    totals,
    queue,
    person,
    pipelineWorkspace,
}: Props) {
    const { t, ago, date, source: sourceLabel } = useLabels();
    const drawer = useContactDrawer();
    const stageBy = useMemo(
        () => Object.fromEntries(stages.map((s) => [s.key, s])),
        [stages],
    );
    const [followup, setFollowup] = useState<Person | null>(null);
    const [history, setHistory] = useState<Person | null>(null);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [picked, setPicked] = useState<number[]>([]);
    const [toPipeline, setToPipeline] = useState(false);
    const opened = useRef<number | null>(null);

    // ?person= (the reply alert links here): open that person's history if they replied, else the follow-up dialog.
    useEffect(() => {
        if (!person || opened.current === person.id) return;
        opened.current = person.id;
        if (person.replied_at) setHistory(person);
        else setFollowup(person);
    }, [person]);

    const go = (next: Partial<Filters>) =>
        router.get(
            URL_BASE,
            { tab: "people", ...filterQuery({ ...filters, ...next }) },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const toggleStage = (key: string) =>
        go({
            stages: filters.stages.includes(key)
                ? filters.stages.filter((s) => s !== key)
                : [...filters.stages, key],
        });
    const act = (
        p: Person,
        action: string,
        data: Record<string, string | boolean> = {},
    ) =>
        router.post(personUrl(p, action), data, {
            preserveScroll: true,
            preserveState: true,
        });

    return (
        <div className="grid gap-4">
            <div
                className="grid gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft"
                data-test="followups-filters"
            >
                <div className="flex flex-col flex-wrap gap-2 sm:flex-row">
                    <SearchInput
                        value={filters.q}
                        placeholder={t("Name, business, e-mail or phone")}
                        onSearch={(q) => go({ q })}
                        className="sm:w-64"
                    />
                    <Pick
                        label={t("Signed up")}
                        value={filters.signed}
                        onChange={(v) => go({ signed: v as Filters["signed"] })}
                        items={[
                            ["any", t("Signed up: any time")],
                            ["today", t("Today")],
                            ["7d", t("Last 7 days")],
                            ["30d", t("Last 30 days")],
                            ["custom", t("Custom dates")],
                        ]}
                    />
                    {filters.signed === "custom" && (
                        <>
                            <Input
                                type="date"
                                value={filters.from ?? ""}
                                onChange={(e) =>
                                    go({ from: e.target.value || null })
                                }
                                className="w-full sm:w-40"
                                aria-label={t("From")}
                            />
                            <Input
                                type="date"
                                value={filters.to ?? ""}
                                onChange={(e) =>
                                    go({ to: e.target.value || null })
                                }
                                className="w-full sm:w-40"
                                aria-label={t("To")}
                            />
                        </>
                    )}
                    <Pick
                        label={t("WhatsApp opt-in")}
                        value={filters.optin}
                        onChange={(v) => go({ optin: v as Filters["optin"] })}
                        items={[
                            ["any", t("WhatsApp: any")],
                            ["in", t("Opted in")],
                            ["email", t("Not opted in (e-mail only)")],
                            ["out", t("Opted out")],
                        ]}
                    />
                    <Pick
                        label={t("Last contacted")}
                        value={filters.contacted}
                        onChange={(v) =>
                            go({ contacted: v as Filters["contacted"] })
                        }
                        items={[
                            ["any", t("Contacted: any")],
                            ["never", t("Never")],
                            ["3d", t("Not in 3 days")],
                            ["7d", t("Not in 7 days")],
                        ]}
                    />
                    <Pick
                        label={t("Show")}
                        value={filters.show}
                        onChange={(v) => go({ show: v as Filters["show"] })}
                        items={[
                            ["now", t("Can be contacted now")],
                            ["all", t("All")],
                            ["snoozed", t("Snoozed")],
                            ["done", t("Done")],
                        ]}
                    />
                    <Pick
                        label={t("Source")}
                        value={filters.source}
                        onChange={(v) => go({ source: v as Filters["source"] })}
                        items={[
                            ["any", t("Source: any")],
                            ["ad", t("Ad")],
                            ["organic", t("Organic")],
                            ["direct", t("Direct")],
                        ]}
                    />
                </div>
                <div
                    className="flex flex-wrap gap-1.5"
                    role="group"
                    aria-label={t("Stages")}
                >
                    {stages.map((s) => {
                        const on = filters.stages.includes(s.key);

                        return (
                            <button
                                key={s.key}
                                type="button"
                                aria-pressed={on}
                                title={t(s.hint)}
                                onClick={() => toggleStage(s.key)}
                                className={cn(
                                    "rounded-full border px-2.5 py-0.5 text-xs transition-colors",
                                    on
                                        ? "border-[color-mix(in_oklab,var(--primary)_45%,transparent)] bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] font-medium text-brand"
                                        : "bg-surface/60 text-muted-foreground hover:bg-accent hover:text-foreground",
                                )}
                            >
                                {t(s.label)}{" "}
                                <span className="tabular-nums opacity-70">
                                    {s.count}
                                </span>
                            </button>
                        );
                    })}
                    {filters.stages.length > 0 && (
                        <button
                            type="button"
                            className="px-2 text-xs text-brand hover:underline"
                            onClick={() => go({ stages: [] })}
                        >
                            {t("Clear stages")}
                        </button>
                    )}
                </div>
                <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                    <p className="text-xs text-muted-foreground">
                        {t(":open open · :snoozed snoozed · :done done", {
                            open: totals.open,
                            snoozed: totals.snoozed,
                            done: totals.done,
                        })}
                    </p>
                    {picked.length > 0 && (
                        <Button
                            variant="outline"
                            disabled={!pipelineWorkspace.ready}
                            title={
                                pipelineWorkspace.ready
                                    ? undefined
                                    : t(
                                          "Switch to the marketing workspace to add leads to a pipeline.",
                                      )
                            }
                            onClick={() => setToPipeline(true)}
                            data-test="bulk-add-to-pipeline"
                        >
                            <Plus />
                            {t("Add to pipeline… (:n)", { n: picked.length })}
                        </Button>
                    )}
                    <Button
                        variant="gradient"
                        disabled={bulkCount === 0}
                        onClick={() => setBulkOpen(true)}
                        data-test="followups-bulk-btn"
                    >
                        <Send />
                        {t("Send to all :n", { n: bulkCount })}
                    </Button>
                </div>
            </div>

            {people.data.length === 0 ? (
                <EmptyState
                    icon={Users}
                    title={t("No one matches")}
                    description={t(
                        "Change the filters, or press Refresh to pick up new sign-ups and leads.",
                    )}
                />
            ) : (
                <>
                    <div className="overflow-x-auto rounded-2xl border bg-card">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="w-8 px-3 py-2">
                                        <Checkbox
                                            aria-label={t(
                                                "Select all on this page",
                                            )}
                                            checked={
                                                picked.length > 0 &&
                                                picked.length ===
                                                    people.data.filter(
                                                        (x) => x.contact_id,
                                                    ).length
                                            }
                                            onCheckedChange={(c) =>
                                                setPicked(
                                                    c
                                                        ? people.data
                                                              .filter(
                                                                  (x) =>
                                                                      x.contact_id,
                                                              )
                                                              .map(
                                                                  (x) =>
                                                                      x.contact_id!,
                                                              )
                                                        : [],
                                                )
                                            }
                                        />
                                    </th>
                                    {[
                                        t("Person"),
                                        t("Source"),
                                        t("Signed up"),
                                        t("Stage"),
                                        t("WhatsApp"),
                                        t("Last contacted"),
                                        t("Sent"),
                                        "",
                                    ].map((h, i) => (
                                        <th
                                            key={i}
                                            className="px-3 py-2 font-medium"
                                        >
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {people.data.map((p) => (
                                    <tr
                                        key={p.id}
                                        className="border-t align-top"
                                        data-test="followups-row"
                                    >
                                        <td className="px-3 py-2">
                                            {p.contact_id && (
                                                <Checkbox
                                                    aria-label={t(
                                                        "Select :name",
                                                        {
                                                            name:
                                                                p.name ||
                                                                p.phone_pretty ||
                                                                "",
                                                        },
                                                    )}
                                                    checked={picked.includes(
                                                        p.contact_id,
                                                    )}
                                                    onCheckedChange={() =>
                                                        setPicked((s) =>
                                                            s.includes(
                                                                p.contact_id!,
                                                            )
                                                                ? s.filter(
                                                                      (x) =>
                                                                          x !==
                                                                          p.contact_id,
                                                                  )
                                                                : [
                                                                      ...s,
                                                                      p.contact_id!,
                                                                  ],
                                                        )
                                                    }
                                                    data-test="followups-select"
                                                />
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            <p className="font-medium">
                                                {p.name || "—"}
                                            </p>
                                            {p.business && (
                                                <p className="text-xs">
                                                    {p.business}
                                                </p>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                {[p.email, p.phone_pretty]
                                                    .filter(Boolean)
                                                    .join(" · ")}
                                            </p>
                                            {p.contact_id ? (
                                                <ContactLink
                                                    {...drawer.link(
                                                        p.contact_id,
                                                    )}
                                                />
                                            ) : (
                                                <a
                                                    href={p.admin_url}
                                                    className="mt-0.5 inline-flex items-center gap-1 text-xs text-brand hover:underline"
                                                >
                                                    <ExternalLink className="size-3" />
                                                    {t("Open in admin")}
                                                </a>
                                            )}
                                        </td>
                                        <td className="max-w-48 px-3 py-2">
                                            {p.source && (
                                                <Badge
                                                    variant={
                                                        p.source === "ad"
                                                            ? "brand"
                                                            : p.source ===
                                                                "organic"
                                                              ? "success"
                                                              : "muted"
                                                    }
                                                >
                                                    {sourceLabel[p.source]}
                                                </Badge>
                                            )}
                                            {p.source_detail && (
                                                <p
                                                    className="mt-0.5 line-clamp-2 text-xs text-muted-foreground"
                                                    title={p.source_detail}
                                                >
                                                    {p.source_detail}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-3 py-2 whitespace-nowrap">
                                            {p.signed_up_at ? (
                                                date(p.signed_up_at)
                                            ) : (
                                                <>
                                                    <Badge variant="outline">
                                                        {t("Lead")}
                                                    </Badge>
                                                    {p.first_seen_at && (
                                                        <p className="text-xs text-muted-foreground">
                                                            {date(
                                                                p.first_seen_at,
                                                            )}
                                                        </p>
                                                    )}
                                                </>
                                            )}
                                        </td>
                                        <td className="max-w-64 px-3 py-2">
                                            <div className="flex flex-wrap gap-1">
                                                {p.stages.map((s) => (
                                                    <StageChip
                                                        key={s}
                                                        stage={stageBy[s]}
                                                        person={p}
                                                    />
                                                ))}
                                                {p.stages.length === 0 && (
                                                    <span className="text-xs text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </div>
                                            {p.done_at && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {p.done_reason ===
                                                    "not_interested"
                                                        ? t("Not interested")
                                                        : t("Done")}{" "}
                                                    · {date(p.done_at)}
                                                </p>
                                            )}
                                            {!p.done_at &&
                                                p.snoozed_until &&
                                                new Date(p.snoozed_until) >
                                                    new Date() && (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {t("Snoozed until :d", {
                                                            d: date(
                                                                p.snoozed_until,
                                                            ),
                                                        })}
                                                    </p>
                                                )}
                                        </td>
                                        <td className="px-3 py-2 whitespace-nowrap">
                                            <OptinBadge optin={p.optin} />
                                            {p.optin_manual && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t("set by admin")}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            <span className="whitespace-nowrap">
                                                {p.last_contacted_at
                                                    ? ago(p.last_contacted_at)
                                                    : t("Never")}
                                            </span>
                                            {p.replied_at && (
                                                <div>
                                                    <Badge
                                                        variant="success"
                                                        title={ago(
                                                            p.replied_at,
                                                        )}
                                                    >
                                                        {t("replied")}
                                                    </Badge>
                                                </div>
                                            )}
                                            {p.auto_stopped_at && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        "automation stopped: :reason",
                                                        {
                                                            reason:
                                                                p.auto_stop_reason ??
                                                                "—",
                                                        },
                                                    )}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-3 py-2 tabular-nums">
                                            {p.sent_count}
                                        </td>
                                        <td className="px-3 py-2">
                                            <RowActions
                                                person={p}
                                                onFollowup={() =>
                                                    setFollowup(p)
                                                }
                                                onHistory={() => setHistory(p)}
                                                act={act}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <Pagination page={people} />
                </>
            )}

            <FollowupDialog
                person={followup}
                templates={templates}
                cap={queue.cap}
                onClose={() => setFollowup(null)}
            />
            <HistoryDrawer
                person={history}
                stageBy={stageBy}
                onClose={() => setHistory(null)}
                onFollowup={(p) => {
                    setHistory(null);
                    setFollowup(p);
                }}
            />
            <AddToPipelineDialog
                ids={picked}
                open={toPipeline}
                onClose={() => setToPipeline(false)}
                onDone={() => setPicked([])}
            />
            <BulkDialog
                open={bulkOpen}
                count={bulkCount}
                filters={filters}
                templates={templates}
                cap={queue.cap}
                onClose={() => setBulkOpen(false)}
            />
        </div>
    );
}

function OptinBadge({ optin }: { optin: Optin }) {
    const { t } = useTrans();
    if (optin === "in") return <Badge variant="success">{t("Opted in")}</Badge>;
    if (optin === "out")
        return <Badge variant="danger">{t("Opted out")}</Badge>;

    return <Badge variant="muted">{t("E-mail only")}</Badge>;
}

/** "Open contact": opens the contact drawer (the contact lives in the follow-up number's workspace). */
function ContactLink({
    href,
    onClick,
}: {
    href: string;
    onClick: (e: ReactMouseEvent) => void;
}) {
    const { t } = useTrans();

    return (
        <a
            href={href}
            onClick={onClick}
            className="mt-0.5 inline-flex items-center gap-1 text-xs text-brand hover:underline"
            data-test="followups-contact"
        >
            <UserRound className="size-3" />
            {t("Open contact")}
        </a>
    );
}

function RowActions({
    person: p,
    onFollowup,
    onHistory,
    act,
}: {
    person: Person;
    onFollowup: () => void;
    onHistory: () => void;
    act: (
        p: Person,
        action: string,
        data?: Record<string, string | boolean>,
    ) => void;
}) {
    const { t } = useTrans();
    const [snoozeOpen, setSnoozeOpen] = useState(false);
    const [day, setDay] = useState("");
    const snooze = (until: Date) => {
        act(p, "snooze", { until: until.toISOString() });
        setSnoozeOpen(false);
    };
    const inDays = (n: number) => {
        const d = new Date();
        d.setDate(d.getDate() + n);
        d.setHours(10, 0, 0, 0);

        return d;
    };
    const tomorrow = inDays(1).toISOString().slice(0, 10);

    return (
        <div className="flex items-center justify-end gap-1">
            <Button
                size="sm"
                variant="outline"
                onClick={onFollowup}
                disabled={!!p.done_at || p.queued}
                title={
                    p.queued
                        ? t(
                              "A follow-up is queued for them and goes out shortly.",
                          )
                        : undefined
                }
                data-test="followups-followup-btn"
            >
                {p.queued ? <Spinner /> : <Send />}
                {p.queued ? t("Queued") : t("Follow up")}
            </Button>
            <Button
                size="icon"
                variant="ghost"
                className="size-8"
                onClick={onHistory}
                aria-label={t("History")}
                title={t("History")}
            >
                <History />
            </Button>
            <Popover open={snoozeOpen} onOpenChange={setSnoozeOpen}>
                <PopoverTrigger asChild>
                    <Button
                        size="icon"
                        variant="ghost"
                        className="size-8"
                        aria-label={t("Snooze")}
                        title={t("Snooze")}
                        disabled={!!p.done_at}
                    >
                        <CalendarClock />
                    </Button>
                </PopoverTrigger>
                <PopoverContent align="end" className="grid w-64 gap-2">
                    <p className="text-sm font-medium">{t("Snooze until")}</p>
                    <div className="flex gap-1.5">
                        {[1, 3, 7].map((n) => (
                            <Button
                                key={n}
                                size="sm"
                                variant="outline"
                                onClick={() => snooze(inDays(n))}
                            >
                                {n === 1 ? t("1 day") : t(":n days", { n })}
                            </Button>
                        ))}
                    </div>
                    <div className="flex gap-1.5">
                        <Input
                            type="date"
                            value={day}
                            min={tomorrow}
                            onChange={(e) => setDay(e.target.value)}
                            aria-label={t("Date")}
                        />
                        <Button
                            size="sm"
                            disabled={!day}
                            onClick={() => snooze(new Date(`${day}T10:00:00`))}
                        >
                            {t("Snooze")}
                        </Button>
                    </div>
                </PopoverContent>
            </Popover>
            {p.done_at ? (
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => act(p, "reopen")}
                >
                    <RotateCcw />
                    {t("Reopen")}
                </Button>
            ) : (
                <Button
                    size="icon"
                    variant="ghost"
                    className="size-8"
                    onClick={() => act(p, "done", { reason: "done" })}
                    aria-label={t("Mark done")}
                    title={t("Mark done")}
                >
                    <CheckCircle2 />
                </Button>
            )}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        size="icon"
                        variant="ghost"
                        className="size-8"
                        aria-label={t("More")}
                    >
                        <MoreHorizontal />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    {!p.done_at && (
                        <>
                            <DropdownMenuItem
                                onSelect={() =>
                                    act(p, "done", { reason: "done" })
                                }
                            >
                                {t("Mark done")}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={() =>
                                    act(p, "done", { reason: "not_interested" })
                                }
                            >
                                {t("Not interested")}
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                        </>
                    )}
                    <DropdownMenuSub>
                        <DropdownMenuSubTrigger>
                            {t("WhatsApp opt-in")}
                        </DropdownMenuSubTrigger>
                        <DropdownMenuSubContent>
                            <DropdownMenuItem
                                onSelect={() =>
                                    act(p, "optin", { optin: "in" })
                                }
                            >
                                {t("Mark opted in")}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={() =>
                                    act(p, "optin", { optin: "out" })
                                }
                            >
                                {t("Mark opted out")}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                disabled={!p.optin_manual}
                                onSelect={() =>
                                    act(p, "optin", { optin: "auto" })
                                }
                            >
                                {t("Use automatic")}
                            </DropdownMenuItem>
                        </DropdownMenuSubContent>
                    </DropdownMenuSub>
                    <DropdownMenuItem
                        onSelect={() =>
                            act(p, "demo", { had_demo: !p.had_demo })
                        }
                    >
                        {p.had_demo ? t("Had a demo: undo") : t("Had a demo")}
                    </DropdownMenuItem>
                    {p.auto_stopped_at && (
                        <DropdownMenuItem onSelect={() => act(p, "resume")}>
                            {t("Resume automation")}
                        </DropdownMenuItem>
                    )}
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild>
                        <a href={p.admin_url}>
                            <ExternalLink />
                            {t("Open in admin")}
                        </a>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

function FollowupDialog({
    person,
    templates,
    cap,
    onClose,
}: {
    person: Person | null;
    templates: Record<string, Template>;
    cap: number;
    onClose: () => void;
}) {
    const { t, channel: channelLabel } = useLabels();
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const options = sendable(templates);
    // "stage" holds the picked template key.
    const [stage, setStage] = useState("");
    const [preview, setPreview] = useState<PreviewResult | null>(null);
    const [loading, setLoading] = useState(false);
    const [channel, setChannel] = useState<Channel>("whatsapp");
    const [bodies, setBodies] = useState<Record<Channel, string>>({
        whatsapp: "",
        email: "",
    });
    const [subject, setSubject] = useState("");
    const [agreed, setAgreed] = useState(false);
    const [again, setAgain] = useState(false);
    const [sending, setSending] = useState(false);
    const personId = person?.id ?? null;
    const firstStage = options[0]?.[0] ?? "";
    const pickChannel = useRef(true);

    // A new person: start from their suggested template.
    useEffect(() => {
        if (!person) return;
        setStage(
            person.suggested && options.some(([k]) => k === person.suggested)
                ? person.suggested
                : firstStage,
        );
        setAgreed(false);
        setAgain(false);
        setPreview(null);
        pickChannel.current = true;
    }, [personId]); // eslint-disable-line react-hooks/exhaustive-deps

    // Render the chosen template for this person (also tells which channels can reach them).
    useEffect(() => {
        if (!personId || !stage) return;
        let live = true;
        setLoading(true);
        void postJson<PreviewResult>(personUrl({ id: personId }, "preview"), {
            template: stage,
        })
            .then(({ ok, data }) => {
                if (!live) return;
                if (!ok) {
                    toast.error(
                        data.message ?? t("Could not load the template."),
                    );

                    return;
                }
                // First load for this person: pick the channel that reaches them (WhatsApp if opted in, else e-mail).
                if (pickChannel.current) {
                    pickChannel.current = false;
                    setChannel(
                        data.whatsapp_ok && (data.opted_in || !data.email_ok)
                            ? "whatsapp"
                            : data.email_ok
                              ? "email"
                              : "whatsapp",
                    );
                }
                setPreview(data);
                setBodies({ whatsapp: data.whatsapp, email: data.email });
                setSubject(data.subject);
            })
            .catch(() => {
                if (live) toast.error(t("Could not load the template."));
            })
            .finally(() => {
                if (live) setLoading(false);
            });

        return () => {
            live = false;
        };
    }, [personId, stage]); // eslint-disable-line react-hooks/exhaustive-deps

    const waBlocked = !preview?.whatsapp_ok;
    const mailBlocked = !preview?.email_ok;
    const needsAgree = channel === "whatsapp" && !!preview && !preview.opted_in;
    const canSend =
        !!preview &&
        !loading &&
        !sending &&
        bodies[channel].trim() !== "" &&
        (channel === "whatsapp"
            ? !waBlocked && (!needsAgree || agreed)
            : !mailBlocked && subject.trim() !== "");

    const send = () => {
        if (!person || sending) return;
        setSending(true); // before the request starts: a second click can never queue it twice
        router.post(
            personUrl(person, "send"),
            {
                template: stage,
                channel,
                body: bodies[channel],
                subject: channel === "email" ? subject : null,
                agreed: needsAgree ? agreed : false,
                again,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onSuccess: () => onClose(),
            },
        );
    };

    return (
        <Dialog open={!!person} onOpenChange={(o) => !o && onClose()}>
            {person && (
                <DialogContent
                    className="rounded-2xl sm:max-w-xl"
                    data-test="followups-dialog"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {t("Follow up with :name", {
                                name:
                                    person.name ||
                                    person.email ||
                                    person.phone_pretty ||
                                    `#${person.id}`,
                            })}
                        </DialogTitle>
                        <DialogDescription>
                            {[
                                person.business,
                                person.email,
                                person.phone_pretty,
                            ]
                                .filter(Boolean)
                                .join(" · ") || " "}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4">
                        <Field
                            label={t("Template")}
                            error={errors.template ?? errors.stage}
                        >
                            <Pick
                                label={t("Template")}
                                className="sm:w-full"
                                value={stage}
                                onChange={setStage}
                                items={options.map(
                                    ([k, l]) => [k, t(l)] as [string, string],
                                )}
                            />
                        </Field>
                        <div
                            className="flex flex-wrap items-center gap-2"
                            role="radiogroup"
                            aria-label={t("Channel")}
                        >
                            {(["whatsapp", "email"] as const).map((c) => (
                                <Button
                                    key={c}
                                    type="button"
                                    role="radio"
                                    aria-checked={channel === c}
                                    variant={
                                        channel === c ? "default" : "outline"
                                    }
                                    size="sm"
                                    disabled={
                                        !preview ||
                                        (c === "whatsapp"
                                            ? waBlocked
                                            : mailBlocked)
                                    }
                                    onClick={() => setChannel(c)}
                                >
                                    {c === "whatsapp" ? (
                                        <MessageCircle />
                                    ) : (
                                        <Mail />
                                    )}
                                    {channelLabel[c]}
                                </Button>
                            ))}
                            {loading && <Spinner />}
                        </div>
                        {preview && waBlocked && (
                            <p className="text-xs text-muted-foreground">
                                {t(
                                    "WhatsApp is not possible: no phone number, or they opted out.",
                                )}
                            </p>
                        )}
                        {preview && mailBlocked && (
                            <p className="text-xs text-muted-foreground">
                                {t(
                                    "E-mail is not possible: no e-mail address.",
                                )}
                            </p>
                        )}
                        {channel === "email" && (
                            <Field
                                label={t("Subject")}
                                htmlFor="fu-subject"
                                error={errors.subject}
                            >
                                <Input
                                    id="fu-subject"
                                    value={subject}
                                    maxLength={190}
                                    onChange={(e) => setSubject(e.target.value)}
                                />
                            </Field>
                        )}
                        <Field
                            label={t("Message")}
                            htmlFor="fu-body"
                            error={errors.body ?? errors.channel}
                        >
                            <Textarea
                                id="fu-body"
                                rows={channel === "email" ? 9 : 6}
                                maxLength={4000}
                                value={bodies[channel]}
                                onChange={(e) =>
                                    setBodies((b) => ({
                                        ...b,
                                        [channel]: e.target.value,
                                    }))
                                }
                            />
                        </Field>
                        {needsAgree && (
                            <div className="grid gap-1">
                                <label className="flex items-start gap-2 text-sm">
                                    <Checkbox
                                        checked={agreed}
                                        onCheckedChange={(v) =>
                                            setAgreed(v === true)
                                        }
                                        className="mt-0.5"
                                        data-test="followups-agreed"
                                    />
                                    <span>
                                        {t(
                                            "They agreed to hear from us on WhatsApp",
                                        )}
                                    </span>
                                </label>
                                <InputError message={errors.agreed} />
                            </div>
                        )}
                        {errors.again && (
                            <div className="grid gap-1 rounded-xl border border-[color-mix(in_oklab,var(--warning)_40%,transparent)] p-3">
                                <InputError message={errors.again} />
                                <label className="flex items-start gap-2 text-sm">
                                    <Checkbox
                                        checked={again}
                                        onCheckedChange={(v) =>
                                            setAgain(v === true)
                                        }
                                        className="mt-0.5"
                                        data-test="followups-again"
                                    />
                                    <span>{t("Send again anyway")}</span>
                                </label>
                            </div>
                        )}
                        {channel === "whatsapp" && (
                            <p className="text-xs text-muted-foreground">
                                {t(
                                    "WhatsApp follow-ups go out one at a time, 60–90 s apart, max :cap/day",
                                    { cap },
                                )}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            variant="ghost"
                            onClick={onClose}
                            data-test="followups-dialog-cancel"
                        >
                            {t("Cancel")}
                        </Button>
                        <Button
                            variant="gradient"
                            disabled={!canSend}
                            onClick={send}
                            data-test="followups-send"
                        >
                            {sending ? <Spinner /> : <Send />}
                            {t("Send")}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            )}
        </Dialog>
    );
}

function HistoryDrawer({
    person,
    stageBy,
    onClose,
    onFollowup,
}: {
    person: Person | null;
    stageBy: Record<string, Stage>;
    onClose: () => void;
    onFollowup: (p: Person) => void;
}) {
    const { t, fmt, channel: channelLabel, status: statusLabel } = useLabels();
    const [items, setItems] = useState<HistoryItem[] | null>(null);
    const personId = person?.id ?? null;

    useEffect(() => {
        if (!personId) return;
        let live = true;
        setItems(null);
        fetch(personUrl({ id: personId }, "history"), {
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
            },
        })
            .then((r) =>
                r.ok ? r.json() : Promise.reject(new Error(String(r.status))),
            )
            .then((d: { messages: HistoryItem[] }) => {
                if (live) setItems(d.messages);
            })
            .catch(() => {
                if (!live) return;
                setItems([]);
                toast.error(t("Could not load the history."));
            });

        return () => {
            live = false;
        };
    }, [personId]); // eslint-disable-line react-hooks/exhaustive-deps

    const variant = (s: HistoryItem["status"]) =>
        s === "delivered" || s === "read" || s === "sent"
            ? "success"
            : s === "queued"
              ? "brand"
              : s === "failed"
                ? "danger"
                : "muted";

    return (
        <DetailDrawer
            open={!!person}
            onClose={onClose}
            title={
                person
                    ? t("History · :name", {
                          name: person.name || person.email || `#${person.id}`,
                      })
                    : ""
            }
            description={
                person
                    ? [person.business, person.email, person.phone_pretty]
                          .filter(Boolean)
                          .join(" · ")
                    : ""
            }
            actions={
                person && !person.done_at ? (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => onFollowup(person)}
                    >
                        <Send />
                        {t("Follow up")}
                    </Button>
                ) : undefined
            }
        >
            {person?.replied_at && (
                <p className="rounded-xl border border-[color-mix(in_oklab,var(--success)_35%,transparent)] bg-[color-mix(in_oklab,var(--success)_10%,transparent)] p-3 text-sm">
                    {t(
                        "Replied :when. Answer them in the Live Chat of the follow-up number.",
                        { when: fmt(person.replied_at) },
                    )}
                </p>
            )}
            {items === null ? (
                <div className="flex justify-center py-8">
                    <Spinner />
                </div>
            ) : items.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t("No follow-ups sent yet.")}
                </p>
            ) : (
                <ol className="grid gap-3" data-test="followups-history">
                    {items.map((m) => (
                        <li
                            key={m.id}
                            className="grid gap-1.5 rounded-xl border bg-surface/50 p-3 text-sm"
                        >
                            <div className="flex flex-wrap items-center gap-1.5">
                                <Badge variant="outline">
                                    {m.channel === "whatsapp" ? (
                                        <MessageCircle />
                                    ) : (
                                        <Mail />
                                    )}
                                    {channelLabel[m.channel]}
                                </Badge>
                                {m.stage && (
                                    <StageChip stage={stageBy[m.stage]} />
                                )}
                                <Badge variant={variant(m.status)}>
                                    {statusLabel[m.status] ?? m.status}
                                </Badge>
                                {m.bulk && (
                                    <Badge variant="muted">{t("Bulk")}</Badge>
                                )}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {[
                                    m.by ?? t("Admin"),
                                    m.sent_at
                                        ? fmt(m.sent_at)
                                        : m.created_at
                                          ? fmt(m.created_at)
                                          : null,
                                    m.to,
                                ]
                                    .filter(Boolean)
                                    .join(" · ")}
                            </p>
                            {m.error && (
                                <p className="text-xs text-destructive">
                                    {m.error}
                                </p>
                            )}
                            {m.subject && m.channel === "email" && (
                                <p className="font-medium">{m.subject}</p>
                            )}
                            <p className="text-sm whitespace-pre-wrap">
                                {m.body}
                            </p>
                        </li>
                    ))}
                </ol>
            )}
        </DetailDrawer>
    );
}

function BulkDialog({
    open,
    count,
    filters,
    templates,
    cap,
    onClose,
}: {
    open: boolean;
    count: number;
    filters: Filters;
    templates: Record<string, Template>;
    cap: number;
    onClose: () => void;
}) {
    const { t } = useTrans();
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [stage, setStage] = useState("own");
    const [sending, setSending] = useState(false);

    const confirm = () =>
        router.post(
            `${URL_BASE}/bulk?${queryString(filterQuery(filters))}`,
            { confirm: count, template: stage === "own" ? null : stage },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onSuccess: () => onClose(),
            },
        );

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent
                className="rounded-2xl sm:max-w-lg"
                data-test="followups-bulk-dialog"
            >
                <DialogHeader>
                    <DialogTitle>
                        {t("Send a follow-up to :n people?", { n: count })}
                    </DialogTitle>
                    <DialogDescription>
                        {t(
                            "Each person gets the template for their stage (or pick one template for all). WhatsApp goes only to people who opted in, through the same throttled queue (daily cap :cap, 10:00–19:00 IST); everyone else gets e-mail. People with neither are skipped.",
                            { cap },
                        )}
                    </DialogDescription>
                </DialogHeader>
                <Field
                    label={t("Template")}
                    error={errors.confirm ?? errors.template}
                    hint={
                        stage === "own"
                            ? undefined
                            : t(
                                  "A picked template only goes to the people it fits (its stages and condition).",
                              )
                    }
                >
                    <Pick
                        label={t("Template")}
                        className="sm:w-full"
                        value={stage}
                        onChange={setStage}
                        items={[
                            ["own", t("Each person's own stage")],
                            ...sendable(templates).map(
                                ([k, l]) => [k, t(l)] as [string, string],
                            ),
                        ]}
                    />
                </Field>
                <DialogFooter>
                    <Button
                        variant="ghost"
                        onClick={onClose}
                        data-test="followups-bulk-cancel"
                    >
                        {t("Cancel")}
                    </Button>
                    <Button
                        variant="gradient"
                        disabled={sending || count === 0}
                        onClick={confirm}
                        data-test="followups-bulk-confirm"
                    >
                        {sending ? <Spinner /> : <Send />}
                        {t("Send to :n people", { n: count })}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ------------------------------------------------------------------ Templates */

function TemplatesTab({ templates, sampleVars, vars, stages }: Props) {
    const labels = Object.fromEntries(stages.map((s) => [s.key, s.label]));

    return (
        <div className="grid gap-6">
            {Object.keys(templates).map((key) => (
                <TemplateCard
                    key={key}
                    stage={key}
                    name={templates[key].label ?? labels[key] ?? key}
                    stageNames={templates[key].stages.map(
                        (s) => labels[s] ?? s,
                    )}
                    template={templates[key]}
                    vars={vars}
                    sample={sampleVars}
                />
            ))}
        </div>
    );
}

function TemplateCard({
    stage,
    name,
    stageNames,
    template,
    vars,
    sample,
}: {
    stage: string;
    name: string;
    stageNames: string[];
    template: Template;
    vars: string[];
    sample: Record<string, string>;
}) {
    const { t } = useTrans();
    const ask = useAsk();
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const saved = {
        enabled: template.enabled,
        whatsapp: template.whatsapp,
        subject: template.subject,
        email: template.email,
    };
    const [values, setValues] = useState(saved);
    const [focused, setFocused] = useState<TplField>("whatsapp");
    const [saving, setSaving] = useState(false);
    const refs = useRef<
        Partial<Record<TplField, HTMLInputElement | HTMLTextAreaElement | null>>
    >({});

    // Pick up the server's version after a save or a reset.
    useEffect(() => {
        setValues({
            enabled: template.enabled,
            whatsapp: template.whatsapp,
            subject: template.subject,
            email: template.email,
        });
    }, [template.enabled, template.whatsapp, template.subject, template.email]);

    const dirty = (Object.keys(saved) as (keyof typeof saved)[]).some(
        (k) => values[k] !== saved[k],
    );
    const insertVar = (v: string) => {
        const el = refs.current[focused];
        const token = `{{${v}}}`;
        const cur = values[focused];
        const start = el?.selectionStart ?? cur.length;
        const end = el?.selectionEnd ?? cur.length;
        setValues((s) => ({
            ...s,
            [focused]: cur.slice(0, start) + token + cur.slice(end),
        }));
        requestAnimationFrame(() => {
            el?.focus();
            el?.setSelectionRange(start + token.length, start + token.length);
        });
    };
    const save = () =>
        router.put(`${URL_BASE}/templates/${stage}`, values, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
        });
    const reset = () =>
        ask(
            t("Reset this template to the default?"),
            () =>
                router.delete(`${URL_BASE}/templates/${stage}`, {
                    preserveScroll: true,
                    preserveState: true,
                }),
            {
                description: t("Your changes to this template are removed."),
                confirmLabel: t("Reset to default"),
            },
        );
    const setField = (k: TplField) => ({
        value: values[k],
        onFocus: () => setFocused(k),
        onChange: (e: { target: { value: string } }) =>
            setValues((s) => ({ ...s, [k]: e.target.value })),
    });

    return (
        <Card
            title={
                <span className="flex flex-wrap items-center gap-2">
                    {t(name)}
                    {template.builtin && (
                        <Badge variant="muted">{t("Built-in")}</Badge>
                    )}
                    {template.custom && (
                        <Badge variant="warning">{t("Edited")}</Badge>
                    )}
                    {!values.enabled && (
                        <Badge variant="muted">{t("Off")}</Badge>
                    )}
                    {template.blocked && (
                        <Badge variant="danger">{t("Disabled: offer")}</Badge>
                    )}
                </span>
            }
            description={
                <>
                    {t("For: :stages", {
                        stages: stageNames.map((n) => t(n)).join(", "),
                    })}
                    {template.when?.trial_days_left !== undefined &&
                        ` · ${t("only when :n trial day(s) are left", { n: template.when.trial_days_left })}`}
                    {" · "}
                    {t("Click a variable to insert it where the cursor is.")}
                </>
            }
            icon={FileText}
            testId={`followups-template-${stage}`}
            footer={
                <>
                    {dirty && (
                        <span className="mr-auto text-xs text-muted-foreground">
                            {t("Unsaved changes")}
                        </span>
                    )}
                    {template.custom && (
                        <Button type="button" variant="ghost" onClick={reset}>
                            <RotateCcw />
                            {t("Reset to default")}
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="gradient"
                        disabled={saving || !dirty}
                        onClick={save}
                    >
                        {saving && <Spinner />}
                        {t("Save template")}
                    </Button>
                </>
            }
        >
            {template.blocked ? (
                <p className="rounded-xl bg-destructive/15 px-3 py-2 text-sm">
                    {t(
                        "Disabled automatically, nothing is sent with it: :why Set the offer in Settings → Current offer.",
                        { why: template.blocked },
                    )}
                </p>
            ) : (
                template.needs_offer && (
                    <p className="text-xs text-muted-foreground">
                        {t(
                            "Uses the current offer (Settings → Current offer). It is disabled automatically when the offer is off or expired.",
                        )}
                    </p>
                )
            )}
            <label className="flex cursor-pointer items-center justify-between gap-4 rounded-xl border bg-surface/50 p-3">
                <span className="text-sm font-medium">
                    {t("Use this template")}
                </span>
                <Switch
                    checked={values.enabled}
                    onCheckedChange={(v) =>
                        setValues((s) => ({ ...s, enabled: v }))
                    }
                />
            </label>
            <div className="flex flex-wrap gap-1.5">
                {vars.map((v) => (
                    <button
                        key={v}
                        type="button"
                        onClick={() => insertVar(v)}
                        className="rounded-full border bg-surface/60 px-2 py-0.5 font-mono text-xs hover:bg-accent"
                    >
                        {`{{${v}}}`}
                    </button>
                ))}
            </div>
            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="grid gap-4">
                    <Field
                        label={t("WhatsApp message")}
                        htmlFor={`tpl-${stage}-wa`}
                        error={errors.whatsapp}
                    >
                        <Textarea
                            id={`tpl-${stage}-wa`}
                            rows={4}
                            maxLength={1500}
                            {...setField("whatsapp")}
                            ref={(el) => void (refs.current.whatsapp = el)}
                        />
                    </Field>
                    <Field
                        label={t("E-mail subject")}
                        htmlFor={`tpl-${stage}-subject`}
                        error={errors.subject}
                    >
                        <Input
                            id={`tpl-${stage}-subject`}
                            maxLength={190}
                            {...setField("subject")}
                            ref={(el) => void (refs.current.subject = el)}
                        />
                    </Field>
                    <Field
                        label={t("E-mail body")}
                        htmlFor={`tpl-${stage}-email`}
                        error={errors.email}
                    >
                        <Textarea
                            id={`tpl-${stage}-email`}
                            rows={8}
                            maxLength={4000}
                            {...setField("email")}
                            ref={(el) => void (refs.current.email = el)}
                        />
                    </Field>
                </div>
                <div className="grid content-start gap-3">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        {t("Preview (sample person)")}
                    </p>
                    <div className="rounded-2xl bg-[#e7f8ee] p-3 text-sm text-[#111b21] dark:bg-[#123528] dark:text-[#e9edef]">
                        <p className="rounded-xl rounded-tl-none bg-white p-2.5 break-words whitespace-pre-wrap shadow-sm dark:bg-[#1f2c33]">
                            <WaText text={fillVars(values.whatsapp, sample)} />
                        </p>
                    </div>
                    <div className="rounded-2xl border bg-surface/50 p-3 text-sm">
                        <p className="font-medium">
                            {fillVars(values.subject, sample)}
                        </p>
                        <p className="mt-2 break-words whitespace-pre-wrap text-muted-foreground">
                            {fillVars(values.email, sample)}
                        </p>
                    </div>
                </div>
            </div>
        </Card>
    );
}

/* ------------------------------------------------------------------ Journey */

function JourneyTab({ journey }: { journey: Journey }) {
    const { t, fmt, channel, status } = useLabels();
    const f = journey.funnel;
    const funnel = [
        { key: "signups", label: t("Sign-ups"), value: f.signups },
        { key: "welcomed", label: t("Welcomed"), value: f.welcomed },
        { key: "connected", label: t("Connected"), value: f.connected },
        { key: "paid", label: t("Paid"), value: f.paid },
    ];
    const max = Math.max(1, ...funnel.map((x) => x.value));

    return (
        <div className="grid gap-6" data-test="followups-journey">
            <Card
                title={t("Customer journey")}
                description={t(
                    "Automatic onboarding messages from the Platform WhatsApp number and e-mail. Separate from manual follow-ups and stage automation. WhatsApp only :a–:b IST, at most one journey message a day (instant steps excepted, never more than two). E-mail from :name, replies to :reply.",
                    {
                        a: journey.window[0],
                        b: journey.window[1],
                        name: journey.mail.name,
                        reply: journey.mail.reply_to,
                    },
                )}
                icon={Route}
            >
                <div className="grid gap-3 sm:grid-cols-4">
                    {funnel.map((x, i) => (
                        <div
                            key={x.key}
                            className="rounded-xl border bg-surface/50 p-3"
                            data-test={`journey-funnel-${x.key}`}
                        >
                            <div className="text-xs text-muted-foreground">
                                {x.label}
                            </div>
                            <div className="text-2xl font-semibold tabular">
                                {x.value}
                            </div>
                            <div className="mt-2 h-1.5 rounded-full bg-muted">
                                <div
                                    className="h-1.5 rounded-full bg-primary"
                                    style={{
                                        width: `${Math.round((x.value / max) * 100)}%`,
                                    }}
                                />
                            </div>
                            {i > 0 && funnel[0].value > 0 && (
                                <div className="mt-1 text-xs text-muted-foreground">
                                    {Math.round(
                                        (x.value / funnel[0].value) * 100,
                                    )}
                                    % {t("of sign-ups")}
                                </div>
                            )}
                        </div>
                    ))}
                </div>
                <p className="text-xs text-muted-foreground">
                    {f.since
                        ? t(
                              "Counts people who entered the journey since :d (no backfill). :l leads · :w turned off WhatsApp (STOP) · :e unsubscribed from e-mail.",
                              {
                                  d: fmt(f.since),
                                  l: f.leads,
                                  w: f.wa_off,
                                  e: f.email_unsub,
                              },
                          )
                        : t("The journey starts with the next sign-up.")}
                </p>
            </Card>

            {journey.steps.map((step) => (
                <JourneyStepCard
                    key={step.key}
                    step={step}
                    defaults={journey.defaults[step.key]}
                    vars={journey.vars}
                    sample={journey.sample}
                    sampleHi={journey.sampleHi}
                    counts={f.steps[step.key]}
                    offerProblem={
                        step.key === "J8" ? journey.offer_problem : null
                    }
                />
            ))}

            <Card title={t("Latest journey messages")} icon={History}>
                {journey.recent.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t("Nothing sent yet.")}
                    </p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="py-1.5 pr-3">{t("Step")}</th>
                                    <th className="py-1.5 pr-3">
                                        {t("Person")}
                                    </th>
                                    <th className="py-1.5 pr-3">
                                        {t("Channel")}
                                    </th>
                                    <th className="py-1.5 pr-3">
                                        {t("Status")}
                                    </th>
                                    <th className="py-1.5">{t("When")}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {journey.recent.map((m) => (
                                    <tr key={m.id} className="border-t">
                                        <td className="py-1.5 pr-3 font-mono text-xs">
                                            {m.journey_step}
                                        </td>
                                        <td className="py-1.5 pr-3">
                                            <Link
                                                href={`${URL_BASE}?person=${m.person_id}`}
                                                className="hover:underline"
                                            >
                                                {m.name ?? m.to}
                                            </Link>
                                            {m.test && (
                                                <Badge
                                                    variant="muted"
                                                    className="ml-1.5"
                                                >
                                                    {t("Test")}
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="py-1.5 pr-3">
                                            {channel[m.channel]}
                                        </td>
                                        <td
                                            className="py-1.5 pr-3"
                                            title={m.error ?? undefined}
                                        >
                                            {status[m.status]}
                                            {m.error && (
                                                <span className="ml-1 text-xs text-muted-foreground">
                                                    · {m.error}
                                                </span>
                                            )}
                                        </td>
                                        <td className="py-1.5 text-xs text-muted-foreground">
                                            {fmt(
                                                m.sent_at ?? m.created_at ?? "",
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </div>
    );
}

function JourneyStepCard({
    step,
    defaults,
    vars,
    sample,
    sampleHi,
    counts,
    offerProblem,
}: {
    step: JourneyStep;
    defaults: Record<JourneyField, string>;
    vars: string[];
    sample: Record<string, string>;
    sampleHi: Record<string, string>;
    counts: JourneyCounts | undefined;
    offerProblem: string | null;
}) {
    const { t } = useTrans();
    const ask = useAsk();
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const initial = () => ({
        enabled: step.enabled,
        minutes: String(step.timing.minutes ?? ""),
        days: String(step.timing.days ?? ""),
        time: step.timing.time ?? "",
        templates: { ...step.templates },
    });
    const [values, setValues] = useState(initial);
    const [lang, setLang] = useState<"en" | "hi">("en");
    const [open, setOpen] = useState(false);
    const [saving, setSaving] = useState(false);
    const [focused, setFocused] = useState<JourneyField>("whatsapp");
    const refs = useRef<
        Partial<
            Record<JourneyField, HTMLInputElement | HTMLTextAreaElement | null>
        >
    >({});

    // Pick up the server's version after a save or a reset.
    useEffect(() => {
        setValues(initial());
    }, [step]);

    const sfx = lang === "hi" ? "_hi" : "";
    const fieldKey = (k: "whatsapp" | "subject" | "email" | "button") =>
        `${k}${sfx}` as JourneyField;
    const vals = lang === "hi" ? sampleHi : sample;
    const pick = (k: "whatsapp" | "subject" | "email" | "button") =>
        values.templates[fieldKey(k)]?.trim()
            ? values.templates[fieldKey(k)]
            : values.templates[k];
    const dirty = JSON.stringify(values) !== JSON.stringify(initial());
    const timingText =
        step.timing.mode === "instant"
            ? t("Instant")
            : step.timing.mode === "after"
              ? t(":m min after :a", {
                    m: step.timing.minutes ?? 0,
                    a: t(step.anchor === "payment" ? "the payment" : "sign-up"),
                })
              : t("Day +:d at :time IST (from :a)", {
                    d: step.timing.days ?? 0,
                    time: step.timing.time ?? "",
                    a: t(step.anchor === "trial_end" ? "trial end" : "sign-up"),
                });

    const payload = (enabled = values.enabled) => ({
        enabled,
        timing: {
            minutes:
                step.timing.mode === "after" ? Number(values.minutes) : null,
            days: step.timing.mode === "at" ? Number(values.days) : null,
            time: step.timing.mode === "at" ? values.time : null,
        },
        templates: values.templates,
    });
    const save = (enabled?: boolean) =>
        router.put(`${URL_BASE}/journey/${step.key}`, payload(enabled), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
        });
    const reset = () =>
        ask(
            t("Reset this step to the default timing and copy?"),
            () =>
                router.delete(`${URL_BASE}/journey/${step.key}`, {
                    preserveScroll: true,
                    preserveState: true,
                }),
            { confirmLabel: t("Reset to default") },
        );
    const insertVar = (v: string) => {
        const el = refs.current[focused];
        const token = `{{${v}}}`;
        const cur = values.templates[focused] ?? "";
        const start = el?.selectionStart ?? cur.length;
        const end = el?.selectionEnd ?? cur.length;
        setValues((s) => ({
            ...s,
            templates: {
                ...s.templates,
                [focused]: cur.slice(0, start) + token + cur.slice(end),
            },
        }));
    };
    const bind = (k: JourneyField) => ({
        value: values.templates[k] ?? "",
        onFocus: () => setFocused(k),
        onChange: (e: { target: { value: string } }) =>
            setValues((s) => ({
                ...s,
                templates: { ...s.templates, [k]: e.target.value },
            })),
    });
    const edited = (Object.keys(defaults) as JourneyField[]).some(
        (k) => (values.templates[k] ?? "") !== (defaults[k] ?? ""),
    );

    return (
        <section
            className="rounded-2xl border bg-card/80 shadow-soft"
            data-test={`journey-step-${step.key}`}
        >
            <div className="flex flex-wrap items-center gap-3 px-5 py-4">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] font-mono text-xs font-semibold text-brand">
                    {step.key}
                </span>
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2 font-semibold">
                        {t(step.label)}
                        {step.instant && (
                            <Badge variant="muted">{t("Instant")}</Badge>
                        )}
                        {step.custom && (
                            <Badge variant="warning">{t("Edited")}</Badge>
                        )}
                        {offerProblem && (
                            <Badge variant="danger">{t("Offer off")}</Badge>
                        )}
                    </div>
                    <div className="text-sm text-muted-foreground">
                        {t(step.trigger)} · {timingText}
                        {step.condition !== "–" &&
                            ` · ${t("Only if: :c", { c: t(step.condition) })}`}
                    </div>
                    {counts && (
                        <div className="mt-1 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                            <span>
                                {t("WhatsApp :n", { n: counts.whatsapp })}
                            </span>
                            <span>{t("E-mail :n", { n: counts.email })}</span>
                            <span>{t("Queued :n", { n: counts.queued })}</span>
                            <span>
                                {t("Skipped :n", { n: counts.skipped })}
                            </span>
                            {counts.failed > 0 && (
                                <span className="text-destructive-foreground">
                                    {t("Failed :n", { n: counts.failed })}
                                </span>
                            )}
                        </div>
                    )}
                </div>
                <Switch
                    checked={values.enabled}
                    aria-label={t("Step on")}
                    data-test={`journey-toggle-${step.key}`}
                    onCheckedChange={(v) => {
                        setValues((s) => ({ ...s, enabled: v }));
                        save(v);
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setOpen((o) => !o)}
                >
                    {open ? t("Close") : t("Edit")}
                </Button>
            </div>
            {open && (
                <div className="grid gap-5 border-t p-5">
                    {offerProblem && (
                        <p className="rounded-xl bg-destructive/15 px-3 py-2 text-sm">
                            {t("Skipped while the Current offer is off: :why", {
                                why: offerProblem,
                            })}
                        </p>
                    )}
                    {step.timing.mode !== "instant" && (
                        <div className="flex flex-wrap gap-4">
                            {step.timing.mode === "after" ? (
                                <Field
                                    label={t("Wait (minutes)")}
                                    error={errors["timing.minutes"]}
                                >
                                    <Input
                                        type="number"
                                        min={1}
                                        className="w-32"
                                        value={values.minutes}
                                        onChange={(e) =>
                                            setValues((s) => ({
                                                ...s,
                                                minutes: e.target.value,
                                            }))
                                        }
                                    />
                                </Field>
                            ) : (
                                <>
                                    <Field
                                        label={t("Days after")}
                                        error={errors["timing.days"]}
                                    >
                                        <Input
                                            type="number"
                                            min={0}
                                            className="w-24"
                                            value={values.days}
                                            onChange={(e) =>
                                                setValues((s) => ({
                                                    ...s,
                                                    days: e.target.value,
                                                }))
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label={t("Time (IST)")}
                                        error={errors["timing.time"]}
                                    >
                                        <Input
                                            type="time"
                                            className="w-32"
                                            value={values.time}
                                            onChange={(e) =>
                                                setValues((s) => ({
                                                    ...s,
                                                    time: e.target.value,
                                                }))
                                            }
                                        />
                                    </Field>
                                </>
                            )}
                        </div>
                    )}
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex rounded-lg border p-0.5">
                            {(
                                [
                                    ["en", t("English")],
                                    ["hi", t("Hinglish")],
                                ] as const
                            ).map(([k, l]) => (
                                <button
                                    key={k}
                                    type="button"
                                    onClick={() => {
                                        setLang(k);
                                        setFocused(
                                            k === "hi"
                                                ? "whatsapp_hi"
                                                : "whatsapp",
                                        );
                                    }}
                                    className={cn(
                                        "rounded-md px-2.5 py-1 text-xs",
                                        lang === k &&
                                            "bg-primary text-primary-foreground",
                                    )}
                                >
                                    {l}
                                </button>
                            ))}
                        </div>
                        <span className="text-xs text-muted-foreground">
                            {t(
                                "Hinglish goes to people whose language is Hindi; an empty Hinglish field falls back to English.",
                            )}
                        </span>
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                        {vars.map((v) => (
                            <button
                                key={v}
                                type="button"
                                onClick={() => insertVar(v)}
                                className="rounded-full border bg-surface/60 px-2 py-0.5 font-mono text-xs hover:bg-accent"
                            >
                                {`{{${v}}}`}
                            </button>
                        ))}
                    </div>
                    <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                        <div className="grid gap-4">
                            <Field
                                label={t("WhatsApp message")}
                                error={
                                    errors[`templates.${fieldKey("whatsapp")}`]
                                }
                            >
                                <Textarea
                                    rows={7}
                                    maxLength={1500}
                                    {...bind(fieldKey("whatsapp"))}
                                    ref={(el) =>
                                        void (refs.current[
                                            fieldKey("whatsapp")
                                        ] = el)
                                    }
                                />
                            </Field>
                            <Field
                                label={t("E-mail subject")}
                                error={
                                    errors[`templates.${fieldKey("subject")}`]
                                }
                            >
                                <Input
                                    maxLength={190}
                                    {...bind(fieldKey("subject"))}
                                    ref={(el) =>
                                        void (refs.current[
                                            fieldKey("subject")
                                        ] = el)
                                    }
                                />
                            </Field>
                            <Field
                                label={t("E-mail body")}
                                error={errors[`templates.${fieldKey("email")}`]}
                            >
                                <Textarea
                                    rows={8}
                                    maxLength={4000}
                                    {...bind(fieldKey("email"))}
                                    ref={(el) =>
                                        void (refs.current[fieldKey("email")] =
                                            el)
                                    }
                                />
                            </Field>
                            <Field
                                label={t("E-mail button")}
                                hint={t("Links to {{:v}}.", {
                                    v: step.button_link,
                                })}
                                error={
                                    errors[`templates.${fieldKey("button")}`]
                                }
                            >
                                <Input
                                    maxLength={60}
                                    {...bind(fieldKey("button"))}
                                    ref={(el) =>
                                        void (refs.current[fieldKey("button")] =
                                            el)
                                    }
                                />
                            </Field>
                        </div>
                        <div className="grid content-start gap-3">
                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                {t("Preview (sample person)")}
                            </p>
                            <div className="rounded-2xl bg-[#e7f8ee] p-3 text-sm text-[#111b21] dark:bg-[#123528] dark:text-[#e9edef]">
                                <p className="rounded-xl rounded-tl-none bg-white p-2.5 break-words whitespace-pre-wrap shadow-sm dark:bg-[#1f2c33]">
                                    <WaText
                                        text={fillVars(pick("whatsapp"), vals)}
                                    />
                                </p>
                            </div>
                            <div className="rounded-2xl border bg-white p-3 text-sm text-[#1f2937]">
                                <img
                                    src="/brand/msgcrm-logo.svg"
                                    alt="MsgCRM"
                                    className="mb-2 h-5"
                                />
                                <p className="font-medium">
                                    {fillVars(pick("subject"), vals)}
                                </p>
                                <p className="mt-2 break-words whitespace-pre-wrap text-[#475569]">
                                    {fillVars(pick("email"), vals)}
                                </p>
                                <span className="mt-3 inline-block rounded-md bg-[#16a34a] px-3 py-1.5 text-xs font-semibold text-white">
                                    {fillVars(pick("button"), vals)}
                                </span>
                                <p className="mt-3 border-t pt-2 text-[11px] text-[#64748b]">
                                    {t("Footer: company address · Unsubscribe")}
                                </p>
                            </div>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        {dirty && (
                            <span className="mr-auto text-xs text-muted-foreground">
                                {t("Unsaved changes")}
                            </span>
                        )}
                        {(step.custom || edited) && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={reset}
                            >
                                <RotateCcw />
                                {t("Reset to default")}
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="gradient"
                            disabled={saving || !dirty}
                            onClick={() => save()}
                            data-test={`journey-save-${step.key}`}
                        >
                            {saving && <Spinner />}
                            {t("Save step")}
                        </Button>
                    </div>
                </div>
            )}
        </section>
    );
}

/* ------------------------------------------------------------------ Automation */

function AutomationTab({
    automation,
    rules: savedRules,
    stages,
    templates,
    queue,
}: Props) {
    const { t, channel: channelLabel } = useLabels();
    const ask = useAsk();
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [rules, setRules] = useState<Rule[]>(savedRules);
    const [saving, setSaving] = useState(false);
    const templated = stages.filter((s) => s.templated);
    const dirty = JSON.stringify(rules) !== JSON.stringify(savedRules);

    useEffect(() => setRules(savedRules), [savedRules]);

    const put = (on: boolean) =>
        router.put(
            `${URL_BASE}/rules`,
            { automation: on, rules },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );
    const toggle = (on: boolean) => {
        if (!on) {
            put(false);

            return;
        }
        ask(t("Turn follow-up automation on?"), () => put(true), {
            description: t(
                "Enabled rules start sending follow-ups by themselves, within the daily cap and the sending window. Your rule changes are saved too.",
            ),
            destructive: false,
            confirmLabel: t("Turn on"),
        });
    };
    const set = (i: number, patch: Partial<Rule>) =>
        setRules((rs) => rs.map((r, j) => (j === i ? { ...r, ...patch } : r)));
    const add = () => {
        const stage = templated[0]?.key ?? "lead_new";
        setRules((rs) => [
            ...rs,
            {
                id: `${stage}-${Date.now().toString(36)}`.toLowerCase(),
                stage,
                wait_hours: 24,
                channel: "whatsapp",
                repeats: 0,
                every_days: 3,
                enabled: true,
            },
        ]);
    };
    const ruleErrors = Object.entries(errors).filter(
        ([k]) => k === "rules" || k.startsWith("rules."),
    );
    const intField = (
        i: number,
        key: "wait_hours" | "repeats" | "every_days",
        min: number,
        max: number,
        aria: string,
    ) => (
        <Input
            type="number"
            min={min}
            max={max}
            value={rules[i][key]}
            onChange={(e) =>
                set(i, {
                    [key]: Math.max(
                        min,
                        Math.min(max, Math.round(Number(e.target.value) || 0)),
                    ),
                })
            }
            className="h-8 w-20"
            aria-label={aria}
        />
    );

    return (
        <div className="grid gap-6">
            <Card
                title={
                    automation ? t("Automation is ON") : t("Automation is OFF")
                }
                icon={Workflow}
                description={t(
                    "When it is on, the rules below send follow-ups by themselves. When it is off, nothing goes out unless you send it.",
                )}
            >
                <label className="flex cursor-pointer items-center justify-between gap-4 rounded-xl border bg-surface/50 p-4">
                    <span className="grid gap-0.5">
                        <span className="text-base font-semibold">
                            {automation
                                ? t("Automation is ON")
                                : t("Automation is OFF")}
                        </span>
                        <span className="text-xs text-muted-foreground">
                            {t(
                                "Off by default. Switch it on once the templates and rules look right.",
                            )}
                        </span>
                    </span>
                    <Switch
                        checked={automation}
                        disabled={saving}
                        onCheckedChange={toggle}
                        data-test="followups-automation-switch"
                    />
                </label>
                <div className="grid gap-1.5 text-sm">
                    <p className="font-medium">
                        {t("How the sending number is protected")}
                    </p>
                    <ul className="grid list-disc gap-1 pl-5 text-muted-foreground">
                        <li>
                            {t(
                                "WhatsApp goes only to people who opted in; everyone else gets e-mail.",
                            )}
                        </li>
                        <li>
                            {t("At most :cap WhatsApp follow-ups a day.", {
                                cap: queue.cap,
                            })}
                        </li>
                        <li>
                            {t(
                                "Messages go out one at a time, 60–90 seconds apart at random.",
                            )}
                        </li>
                        <li>{t("Only between 10:00 and 19:00 IST.")}</li>
                        <li>{t("Never to people who opted out.")}</li>
                        <li>
                            {t(
                                "It stops for a person when they pay, reply or are marked done.",
                            )}
                        </li>
                        <li>
                            {t(
                                "A reply raises an Admin alert so someone can answer in the chat.",
                            )}
                        </li>
                    </ul>
                </div>
            </Card>

            <Card
                title={t("Rules")}
                icon={Clock}
                description={t(
                    "Each rule waits after someone enters a stage, then sends that stage's template.",
                )}
                footer={
                    <>
                        {dirty && (
                            <span className="mr-auto text-xs text-muted-foreground">
                                {t("Unsaved changes")}
                            </span>
                        )}
                        <Button type="button" variant="outline" onClick={add}>
                            <Plus />
                            {t("Add rule")}
                        </Button>
                        <Button
                            type="button"
                            variant="gradient"
                            disabled={saving || !dirty}
                            onClick={() => put(automation)}
                            data-test="followups-rules-save"
                        >
                            {saving && <Spinner />}
                            {t("Save rules")}
                        </Button>
                    </>
                }
            >
                {rules.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t("No rules yet.")}
                    </p>
                )}
                <ol className="grid gap-2">
                    {rules.map((r, i) => (
                        <li
                            key={r.id}
                            className={cn(
                                "flex flex-wrap items-center gap-2 rounded-xl border p-3 text-sm",
                                !r.enabled && "opacity-60",
                            )}
                            data-test="followups-rule"
                        >
                            <span>{t("When someone enters")}</span>
                            <Pick
                                label={t("Stage")}
                                className="h-8 sm:w-56"
                                value={r.stage}
                                onChange={(v) =>
                                    set(i, { stage: v, template: null })
                                }
                                items={templated.map(
                                    (s) =>
                                        [s.key, t(s.label)] as [string, string],
                                )}
                            />
                            <span>→ {t("wait")}</span>
                            {intField(
                                i,
                                "wait_hours",
                                0,
                                720,
                                t("Hours to wait"),
                            )}
                            <span>
                                {t("h")} → {t("send that stage's template by")}
                            </span>
                            {Object.entries(templates).some(
                                ([k, x]) =>
                                    k !== r.stage && x.stages.includes(r.stage),
                            ) && (
                                <Pick
                                    label={t("Template")}
                                    className="h-8 sm:w-52"
                                    value={r.template ?? "own"}
                                    onChange={(v) =>
                                        set(i, {
                                            template: v === "own" ? null : v,
                                        })
                                    }
                                    items={[
                                        ["own", t("Stage's own template")],
                                        ...Object.entries(templates)
                                            .filter(
                                                ([k, x]) =>
                                                    k !== r.stage &&
                                                    x.stages.includes(r.stage),
                                            )
                                            .map(
                                                ([k, x]) =>
                                                    [k, t(x.label)] as [
                                                        string,
                                                        string,
                                                    ],
                                            ),
                                    ]}
                                />
                            )}
                            <Pick
                                label={t("Channel")}
                                className="h-8 sm:w-32"
                                value={r.channel}
                                onChange={(v) =>
                                    set(i, { channel: v as Channel })
                                }
                                items={[
                                    ["whatsapp", channelLabel.whatsapp],
                                    ["email", channelLabel.email],
                                ]}
                            />
                            <span>→ {t("repeat up to")}</span>
                            {intField(i, "repeats", 0, 5, t("Repeats"))}
                            <span>{t("times,")}</span>
                            {intField(i, "every_days", 1, 60, t("Days apart"))}
                            <span>{t("days apart")}</span>
                            <span className="ml-auto flex items-center gap-2">
                                <Switch
                                    checked={r.enabled}
                                    onCheckedChange={(v) =>
                                        set(i, { enabled: v })
                                    }
                                    aria-label={t("Enabled")}
                                />
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="size-8"
                                    aria-label={t("Remove rule")}
                                    onClick={() =>
                                        setRules((rs) =>
                                            rs.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </span>
                        </li>
                    ))}
                </ol>
                {ruleErrors.length > 0 && (
                    <div className="grid gap-1">
                        {ruleErrors.map(([k, v]) => (
                            <InputError key={k} message={v} />
                        ))}
                    </div>
                )}
                <p className="text-xs text-muted-foreground">
                    {t(
                        "WhatsApp rules fall back to e-mail for people who have not opted in.",
                    )}
                </p>
            </Card>
        </div>
    );
}

/* ------------------------------------------------------------------ Tracker */

function TrackerTab({ tracker, stages }: Props) {
    const { t, locale } = useTrans();
    const nf = new Intl.NumberFormat(locale === "hi" ? "hi-IN" : "en-IN");
    if (!tracker)
        return (
            <EmptyState
                icon={BarChart3}
                title={t("No numbers yet")}
                description={t(
                    "Open the Tracker tab again to load the numbers.",
                )}
            />
        );

    const go = (next: Partial<Pick<Tracker, "from" | "to" | "source">>) => {
        const q = {
            from: tracker.from,
            to: tracker.to,
            source: tracker.source,
            ...next,
        };
        router.get(
            URL_BASE,
            {
                tab: "tracker",
                from: q.from,
                to: q.to,
                ...(q.source !== "all" ? { source: q.source } : {}),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const max = Math.max(1, ...tracker.funnel.map((f) => f.value));
    const stageMax = Math.max(1, ...stages.map((s) => s.count));
    const funnelLabel: Record<string, string> = {
        leads: t("Leads"),
        signups: t("Sign-ups"),
        connected: t("Connected WhatsApp"),
        trial: t("Started trial"),
        paid: t("Paid"),
    };

    return (
        <div className="grid gap-6">
            <div
                className="flex flex-col flex-wrap gap-2 sm:flex-row"
                data-test="followups-tracker-filters"
            >
                <Input
                    type="date"
                    value={tracker.from}
                    onChange={(e) =>
                        e.target.value && go({ from: e.target.value })
                    }
                    className="w-full sm:w-40"
                    aria-label={t("From")}
                />
                <Input
                    type="date"
                    value={tracker.to}
                    onChange={(e) =>
                        e.target.value && go({ to: e.target.value })
                    }
                    className="w-full sm:w-40"
                    aria-label={t("To")}
                />
                <Pick
                    label={t("Source")}
                    value={tracker.source}
                    onChange={(v) => go({ source: v as Tracker["source"] })}
                    items={[
                        ["all", t("All sources")],
                        ["ad", t("Ad")],
                        ["organic", t("Organic")],
                        ["direct", t("Direct")],
                    ]}
                />
            </div>

            <Card
                title={t("Funnel")}
                icon={BarChart3}
                description={t(
                    "Leads → sign-ups → connected → trial → paid, for people who arrived in this range.",
                )}
            >
                <ol className="grid gap-3" data-test="followups-funnel">
                    {tracker.funnel.map((f, i) => {
                        const prev = i > 0 ? tracker.funnel[i - 1].value : null;

                        return (
                            <li key={f.key} className="grid gap-1">
                                <div className="flex items-baseline justify-between gap-2 text-sm">
                                    <span className="font-medium">
                                        {funnelLabel[f.key] ?? f.label}
                                    </span>
                                    <span className="tabular-nums">
                                        {nf.format(f.value)}
                                        {prev !== null && (
                                            <span className="ml-2 text-xs text-muted-foreground">
                                                {prev
                                                    ? t(
                                                          ":pct% of the step before",
                                                          {
                                                              pct: Math.round(
                                                                  (f.value /
                                                                      prev) *
                                                                      100,
                                                              ),
                                                          },
                                                      )
                                                    : "—"}
                                            </span>
                                        )}
                                    </span>
                                </div>
                                <div className="h-2.5 rounded-full bg-muted">
                                    <div
                                        className="h-full rounded-full bg-[var(--series-1)]"
                                        style={{
                                            width: `${(f.value / max) * 100}%`,
                                        }}
                                    />
                                </div>
                            </li>
                        );
                    })}
                </ol>
                <p className="text-xs text-muted-foreground">
                    {t("Partner-referred (not in this list): :n", {
                        n: nf.format(tracker.partner_referred),
                    })}
                </p>
            </Card>

            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                <KpiTile
                    label={t("Follow-ups sent")}
                    value={nf.format(
                        tracker.sent.whatsapp + tracker.sent.email,
                    )}
                    hint={t("WhatsApp :w · e-mail :e", {
                        w: nf.format(tracker.sent.whatsapp),
                        e: nf.format(tracker.sent.email),
                    })}
                />
                <KpiTile
                    label={t("Replies")}
                    value={nf.format(tracker.replies)}
                />
                <KpiTile
                    label={t("People followed up")}
                    value={nf.format(tracker.followed_up)}
                />
                <KpiTile
                    label={t("Converted")}
                    value={nf.format(tracker.converted)}
                    hint={t("paid after a follow-up")}
                />
                <KpiTile
                    label={t("Conversion")}
                    value={
                        tracker.conversion_pct === null
                            ? "—"
                            : `${tracker.conversion_pct}%`
                    }
                />
                <KpiTile
                    label={t("Revenue")}
                    value={inr(tracker.revenue)}
                    hint={t("from people followed up")}
                />
            </div>

            <Card
                title={t("People in each stage now")}
                icon={Users}
                description={t("Open people only (not done).")}
            >
                <ul className="grid gap-2">
                    {stages.map((s) => (
                        <li
                            key={s.key}
                            className="grid grid-cols-[minmax(0,12rem)_minmax(0,1fr)_3rem] items-center gap-3 text-sm"
                        >
                            <button
                                type="button"
                                className="truncate text-left hover:underline"
                                onClick={() =>
                                    router.get(URL_BASE, {
                                        tab: "people",
                                        show: "all",
                                        stages: [s.key],
                                    })
                                }
                            >
                                {t(s.label)}
                            </button>
                            <div className="h-2 rounded-full bg-muted">
                                <div
                                    className="h-full rounded-full bg-[var(--series-2)]"
                                    style={{
                                        width: `${(s.count / stageMax) * 100}%`,
                                    }}
                                />
                            </div>
                            <span className="text-right tabular-nums">
                                {nf.format(s.count)}
                            </span>
                        </li>
                    ))}
                </ul>
            </Card>
        </div>
    );
}

/* ------------------------------------------------------------------ Settings */

function SettingsTab(props: Props) {
    return (
        <div className="grid gap-6">
            <GeneralSettings {...props} />
            <OfferCard {...props} />
        </div>
    );
}

/** Settings → "Current offer": fills {{offer_text}}, {{coupon_code}}, {{offer_ends}}; offer templates only send while it is on and valid. */
function OfferCard({ offer, coupons }: Props) {
    const { t } = useTrans();
    const endsOn = offer.ends_at
        ? new Date(offer.ends_at).toLocaleDateString("en-CA", {
              timeZone: "Asia/Kolkata",
          })
        : "";
    const form = useForm({
        enabled: offer.enabled,
        text: offer.text ?? "",
        coupon: offer.coupon || "none",
        ends_on: endsOn,
    });
    const e = form.errors as Record<string, string | undefined>;
    const submit = (ev: FormEvent) => {
        ev.preventDefault();
        form.transform((d) => ({
            ...d,
            text: d.text.trim() || null,
            coupon: d.coupon === "none" ? null : d.coupon,
            ends_on: d.ends_on || null,
        }));
        form.put(`${URL_BASE}/offer`, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <Card
            title={t("Current offer")}
            icon={Gift}
            onSubmit={submit}
            testId="followups-offer"
            description={t(
                "Fills {{offer_text}}, {{coupon_code}} and {{offer_ends}} in the templates. Templates that use them are disabled automatically while the offer is off or expired, so a code is never sent empty.",
            )}
            footer={
                <Button
                    type="submit"
                    variant="gradient"
                    disabled={form.processing}
                    data-test="followups-offer-save"
                >
                    {form.processing && <Spinner />}
                    {t("Save offer")}
                </Button>
            }
        >
            <p
                className={cn(
                    "rounded-xl px-3 py-2 text-sm",
                    offer.problem
                        ? "bg-[color-mix(in_oklab,var(--warning)_15%,transparent)]"
                        : "bg-[color-mix(in_oklab,var(--success)_15%,transparent)]",
                )}
                data-test="followups-offer-status"
            >
                {offer.problem
                    ? t("Offer templates are disabled: :why", {
                          why: offer.problem,
                      })
                    : t("The offer is live: offer templates can be sent.")}
            </p>
            <label className="flex cursor-pointer items-center justify-between gap-4 rounded-xl border bg-surface/50 p-3">
                <span className="text-sm font-medium">{t("Offer is on")}</span>
                <Switch
                    checked={form.data.enabled}
                    onCheckedChange={(v) => form.setData("enabled", v)}
                />
            </label>
            <div className="grid gap-5 md:grid-cols-3">
                <Field
                    label={t("Offer text")}
                    htmlFor="offer-text"
                    error={e.text}
                    hint={t("For example: 20% off your first month")}
                >
                    <Input
                        id="offer-text"
                        maxLength={80}
                        value={form.data.text}
                        onChange={(ev) => form.setData("text", ev.target.value)}
                    />
                </Field>
                <Field
                    label={t("Coupon")}
                    error={e.coupon}
                    hint={t("Active coupons from Admin → Coupons.")}
                >
                    <Pick
                        label={t("Coupon")}
                        className="sm:w-full"
                        value={form.data.coupon}
                        onChange={(v) => form.setData("coupon", v)}
                        items={[
                            ["none", t("No coupon")],
                            ...coupons.map((c) => [c, c] as [string, string]),
                        ]}
                    />
                </Field>
                <Field
                    label={t("Ends on")}
                    htmlFor="offer-ends"
                    error={e.ends_on}
                    hint={t("The offer ends at 23:59 IST that day.")}
                >
                    <Input
                        id="offer-ends"
                        type="date"
                        value={form.data.ends_on}
                        onChange={(ev) =>
                            form.setData("ends_on", ev.target.value)
                        }
                    />
                </Field>
            </div>
        </Card>
    );
}

function GeneralSettings({ settings, fromChoices, coupons, queue }: Props) {
    const { t } = useTrans();
    const form = useForm({
        mail_from_name: settings.mail_from_name ?? "MsgCRM",
        mail_from_address: settings.mail_from_address || "default",
        daily_cap: num(settings.daily_cap, queue.cap),
        gap_min: num(settings.gap_min, 60),
        gap_max: num(settings.gap_max, 90),
        window_start: settings.window_start ?? "10:00",
        window_end: settings.window_end ?? "19:00",
        lead_optin: settings.lead_optin ?? "consent",
        winback_coupon: settings.winback_coupon || "none",
    });
    const e = form.errors as Record<string, string | undefined>;
    const submit = (ev: FormEvent) => {
        ev.preventDefault();
        form.transform((d) => ({
            ...d,
            mail_from_address:
                d.mail_from_address === "default" ? null : d.mail_from_address,
            winback_coupon:
                d.winback_coupon === "none" ? null : d.winback_coupon,
        }));
        form.put(`${URL_BASE}/settings`, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <Card
            title={t("Follow-up settings")}
            icon={Settings2}
            onSubmit={submit}
            description={t(
                "Which number and e-mail address follow-ups come from, and how fast WhatsApp may send.",
            )}
            footer={
                <Button
                    type="submit"
                    variant="gradient"
                    disabled={form.processing}
                    data-test="followups-settings-save"
                >
                    {form.processing && <Spinner />}
                    {t("Save changes")}
                </Button>
            }
        >
            <div className="grid gap-5 md:grid-cols-2">
                <Field
                    label={t("WhatsApp sender")}
                    hint={t(
                        "Set in Admin → System → Admin alerts → Senders (Platform WhatsApp number). People reply to it; replies show in its Live Chat and raise an Admin alert.",
                    )}
                >
                    <p className="text-sm" data-test="followups-sender-setting">
                        {queue.sender
                            ? t("Sending from :n", { n: queue.sender.label })
                            : t("No WhatsApp sender")}{" "}
                        <Link
                            href="/admin/admin-alerts"
                            className="text-primary underline-offset-4 hover:underline"
                        >
                            {t("Change")}
                        </Link>
                    </p>
                </Field>
                <Field
                    label={t("Daily cap (WhatsApp)")}
                    htmlFor="fu-cap"
                    error={e.daily_cap}
                    hint={t(
                        "Most WhatsApp follow-ups per day. 0 stops WhatsApp follow-ups.",
                    )}
                >
                    <Input
                        id="fu-cap"
                        type="number"
                        min={0}
                        max={200}
                        value={form.data.daily_cap}
                        onChange={(ev) =>
                            form.setData("daily_cap", Number(ev.target.value))
                        }
                    />
                </Field>
                <Field
                    label={t("E-mail sender name")}
                    htmlFor="fu-from-name"
                    error={e.mail_from_name}
                >
                    <Input
                        id="fu-from-name"
                        maxLength={80}
                        value={form.data.mail_from_name}
                        onChange={(ev) =>
                            form.setData("mail_from_name", ev.target.value)
                        }
                    />
                </Field>
                <Field
                    label={t("E-mail from address")}
                    error={e.mail_from_address}
                >
                    <Pick
                        label={t("E-mail from address")}
                        className="sm:w-full"
                        value={form.data.mail_from_address}
                        onChange={(v) => form.setData("mail_from_address", v)}
                        items={[
                            ["default", t("System default")],
                            ...fromChoices.map(
                                (c) => [c, c] as [string, string],
                            ),
                        ]}
                    />
                </Field>
                <Field
                    label={t("Gap between WhatsApp messages (seconds)")}
                    error={e.gap_min ?? e.gap_max}
                    hint={t("A random wait between the two numbers.")}
                >
                    <div className="flex items-center gap-2">
                        <Input
                            type="number"
                            min={30}
                            max={600}
                            value={form.data.gap_min}
                            onChange={(ev) =>
                                form.setData("gap_min", Number(ev.target.value))
                            }
                            aria-label={t("Shortest gap")}
                        />
                        <span className="text-muted-foreground">–</span>
                        <Input
                            type="number"
                            min={30}
                            max={900}
                            value={form.data.gap_max}
                            onChange={(ev) =>
                                form.setData("gap_max", Number(ev.target.value))
                            }
                            aria-label={t("Longest gap")}
                        />
                    </div>
                </Field>
                <Field
                    label={t("Sending window (IST)")}
                    error={e.window_start ?? e.window_end}
                >
                    <div className="flex items-center gap-2">
                        <Input
                            type="time"
                            value={form.data.window_start}
                            onChange={(ev) =>
                                form.setData("window_start", ev.target.value)
                            }
                            aria-label={t("Window start")}
                        />
                        <span className="text-muted-foreground">–</span>
                        <Input
                            type="time"
                            value={form.data.window_end}
                            onChange={(ev) =>
                                form.setData("window_end", ev.target.value)
                            }
                            aria-label={t("Window end")}
                        />
                    </div>
                </Field>
                <Field
                    label={t("Which leads count as opted in to WhatsApp")}
                    error={e.lead_optin}
                    hint={t(
                        "Today the website forms send no WhatsApp tick box, so with the first option website leads get e-mail until they message us or you mark them opted in.",
                    )}
                >
                    <Pick
                        label={t("Which leads count as opted in to WhatsApp")}
                        className="sm:w-full"
                        value={form.data.lead_optin}
                        onChange={(v) =>
                            form.setData("lead_optin", v as "consent" | "form")
                        }
                        items={[
                            [
                                "consent",
                                t(
                                    "Only leads who ticked the WhatsApp box on the form",
                                ),
                            ],
                            [
                                "form",
                                t(
                                    "Every demo-form lead (they gave a WhatsApp number and accepted 'agree to be contacted')",
                                ),
                            ],
                        ]}
                    />
                </Field>
                <Field
                    label={t("Win-back coupon")}
                    error={e.winback_coupon}
                    hint={t(
                        'Added to the "Expired / cancelled" template as {{coupon_line}}.',
                    )}
                >
                    <Pick
                        label={t("Win-back coupon")}
                        className="sm:w-full"
                        value={form.data.winback_coupon}
                        onChange={(v) => form.setData("winback_coupon", v)}
                        items={[
                            ["none", t("No coupon")],
                            ...coupons.map((c) => [c, c] as [string, string]),
                        ]}
                    />
                </Field>
            </div>
        </Card>
    );
}

Followups.layout = {
    breadcrumbs: [{ title: "Follow-ups", href: "/admin/followups" }],
};

export default withContactDrawer(Followups, (p, target) => {
    const list = p.people.data
        .filter((x) => x.contact_id)
        .map((x) => ({ kind: "contact" as const, id: x.contact_id! }));

    return list.some((x) => x.id === target.id) ? list : [];
});
