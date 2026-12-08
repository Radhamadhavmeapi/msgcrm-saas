import { Head, Link, useForm } from "@inertiajs/react";
import {
    ArrowLeft,
    ArrowRight,
    Clock,
    Gauge,
    Megaphone,
    Plus,
    Rocket,
    ShieldCheck,
    Trash2,
    Users,
} from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import type { MediaItem } from "@/components/messaging/media-picker";
import { WhatsAppPreview } from "@/components/messaging/whatsapp-preview";
import { TagPill } from "@/components/contacts/tag-pill";
import InputError from "@/components/input-error";
import { PageBody, PageHeader } from "@/components/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { Stepper } from "@/components/ui/stepper";
import { Switch } from "@/components/ui/switch";
import { Textarea } from "@/components/ui/textarea";
import { useTrans } from "@/hooks/use-trans";
import { formatPhone } from "@/lib/phone";
import {
    MessageEditor,
    useServerPreview,
} from "@/components/messaging/message-editor";
import { cn } from "@/lib/utils";
import { SafetyLevel } from "@/components/numbers/safety-shield";
import type { NumberSafety } from "@/components/numbers/safety-shield";
import { AlertTriangle } from "lucide-react";

type Num = {
    id: number;
    platform?: boolean;
    name: string | null;
    phone: string | null;
    status: string;
    hourly_cap: number | null;
    daily_cap: number | null;
    safety: NumberSafety;
};
type Pacing = {
    min_gap: number;
    max_gap: number;
    batch: number;
    break_min: number;
    break_max: number;
    window_start: string;
    window_end: string;
};
type Tpl = {
    id: number;
    name: string;
    type: string;
    body: string | null;
    payload: Record<string, any>;
    media: MediaItem | null;
};
type Props = {
    numbers: Num[];
    templates: Tpl[];
    segments: { id: number; name: string; type: string; count: number }[];
    tags: { id: number; name: string; color: string }[];
    counts: { all: number; opted_out: number };
    defaults: Record<string, any>;
    timezone: string;
    source: Record<string, any> | null;
    limit: { used: number; max: number } | null;
    business: string;
    pacing: Pacing;
};

const SHORT_LINK =
    /\b(bit\.ly|tinyurl\.com|goo\.gl|t\.co|ow\.ly|is\.gd|cutt\.ly|rb\.gy|shorturl\.at|tiny\.cc|rebrand\.ly|t\.ly|s\.id)\/\S/i;

/** Warnings only: short links, SHOUTING, no business name in the first message. */
function contentWarnings(
    text: string,
    business: string,
    t: (k: string, r?: Record<string, string | number>) => string,
): string[] {
    const out: string[] = [];
    if (!text.trim()) {
        return out;
    }
    if (SHORT_LINK.test(text)) {
        out.push(
            t(
                "Short links (bit.ly and similar) in the first message look like spam. Use your full website address.",
            ),
        );
    }
    const letters = text.replace(/\{\{[^}]*\}\}/g, "").match(/\p{L}/gu) ?? [];
    const upper = letters.filter(
        (ch) => ch !== ch.toLowerCase() && ch === ch.toUpperCase(),
    ).length;
    if (letters.length >= 20 && upper / letters.length > 0.6) {
        out.push(
            t(
                "Mostly capital letters reads as shouting and gets reported. Write in normal case.",
            ),
        );
    }
    const name = business
        .replace(/'s workspace$/i, "")
        .trim()
        .toLowerCase();
    if (
        !/\{\{\s*business_name/.test(text) &&
        (!name || !text.toLowerCase().includes(name))
    ) {
        out.push(
            t(
                "Say who you are: add your business name (or {{business_name}}) so people recognise you.",
            ),
        );
    }

    return out;
}

function xsrf(): string {
    return decodeURIComponent(
        document.cookie
            .split("; ")
            .find((c) => c.startsWith("XSRF-TOKEN="))
            ?.split("=")[1] ?? "",
    );
}

function Choice({
    on,
    onClick,
    title,
    desc,
    icon: Icon,
}: {
    on: boolean;
    onClick: () => void;
    title: string;
    desc?: string;
    icon?: typeof Users;
}) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={on}
            onClick={onClick}
            className={cn(
                "flex items-start gap-3 rounded-xl border p-4 text-left transition-colors",
                on
                    ? "border-[color-mix(in_oklab,var(--primary)_55%,transparent)] bg-[color-mix(in_oklab,var(--primary)_8%,transparent)]"
                    : "hover:bg-accent/50",
            )}
        >
            {Icon && (
                <Icon
                    className={cn(
                        "mt-0.5 size-5 shrink-0",
                        on ? "text-brand" : "text-muted-foreground",
                    )}
                />
            )}
            <span>
                <span className="block font-medium">{title}</span>
                {desc && (
                    <span className="text-xs text-muted-foreground">
                        {desc}
                    </span>
                )}
            </span>
        </button>
    );
}

type Breakdown = { selected?: number; opted_out: number; not_on_whatsapp?: number; will_receive?: number; total: number } | null;

/** "4 selected · 1 opted out · 1 not on WhatsApp · 2 will receive"; each count opens its list. */
function AudienceBreakdown({ estimate, open, setOpen }: { estimate: Breakdown; open: string | null; setOpen: (k: "opted_out" | "not_on_whatsapp" | "will_receive" | null) => void }) {
    const { t } = useTrans();
    if (!estimate) {
        return <p className="text-sm text-muted-foreground">…</p>;
    }
    const part = (k: "opted_out" | "not_on_whatsapp" | "will_receive", n: number, label: string) => (
        <button type="button" className={cn("tabular underline-offset-2 hover:underline", open === k && "font-semibold text-brand")} onClick={() => setOpen(open === k ? null : k)} disabled={n === 0}>
            {label.replace(":n", n.toLocaleString())}
        </button>
    );

    return (
        <p className="flex flex-wrap items-center gap-x-1.5 text-sm" data-test="audience-breakdown">
            <span className="tabular">{t(":n selected", { n: (estimate.selected ?? estimate.total).toLocaleString() })}</span>·
            {part("opted_out", estimate.opted_out, t(":n opted out", { n: ":n" }))}·
            {part("not_on_whatsapp", estimate.not_on_whatsapp ?? 0, t(":n not on WhatsApp", { n: ":n" }))}·
            <span className="font-semibold">{part("will_receive", estimate.will_receive ?? estimate.total, t(":n will receive", { n: ":n" }))}</span>
        </p>
    );
}

export default function CampaignCreate({
    numbers,
    templates,
    segments,
    tags,
    counts,
    defaults,
    timezone,
    source,
    limit,
    business,
    pacing,
}: Props) {
    const { t } = useTrans();
    const [step, setStep] = useState(0);
    const [estimate, setEstimate] = useState<{
        total: number;
        opted_out: number;
        never_chatted?: number;
        selected?: number;
        not_on_whatsapp?: number;
        will_receive?: number;
        invalid?: number;
        lists?: Record<"opted_out" | "not_on_whatsapp" | "will_receive", { phone: string; name: string | null }[]>;
    } | null>(null);
    const [listOpen, setListOpen] = useState<"opted_out" | "not_on_whatsapp" | "will_receive" | null>(null);
    const s = source ?? {};
    const variants =
        (s.variants as
            { key: string; template_id: number; weight: number }[] | null) ??
        null;
    const form = useForm({
        name: (s.name as string) ?? "",
        kind: (s.kind as string) ?? "bulk",
        audience: {
            type: (s.audience?.type as string) ?? "all",
            segment_id: String(s.audience?.segment_id ?? ""),
            tags: (s.audience?.filters?.tags as number[]) ?? [],
            phones: (s.audience?.phones?.[0] as string) ?? "",
        },
        template_id: String(s.template_id ?? ""),
        mode: (s.text && !s.template_id ? "text" : "template") as
            "text" | "template",
        text: (s.text as string) ?? "",
        ab: Boolean(variants),
        variant_template_id: String(variants?.[1]?.template_id ?? ""),
        variant_split: variants?.[1]?.weight ?? 50,
        steps: (
            (s.steps as {
                template_id: number | null;
                text?: string | null;
                delay_minutes: number;
            }[]) ?? []
        ).map((x) => ({
            template_id: x.template_id ? String(x.template_id) : "",
            text: x.text ?? "",
            delay:
                x.delay_minutes >= 1440
                    ? x.delay_minutes / 1440
                    : x.delay_minutes / 60,
            unit: x.delay_minutes >= 1440 ? "days" : "hours",
        })),
        number_ids: ((s.number_ids as number[]) ??
            numbers
                .filter((n) => n.status === "connected")
                .slice(0, 1)
                .map((n) => n.id)) as number[],
        settings: {
            ...defaults,
            ...(s.settings ?? {}),
            timezone: s.settings?.timezone ?? timezone,
        } as Record<string, any>,
        window: Boolean(s.settings?.window_start),
        later: false,
        schedule_at: "",
        consent: false,
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const tpl = templates.find((x) => String(x.id) === d.template_id);
    const setSetting = (k: string, v: unknown) =>
        form.setData("settings", { ...d.settings, [k]: v });

    useEffect(() => {
        const ctrl = new AbortController();
        const id = setTimeout(() => {
            fetch("/campaigns/estimate", {
                method: "POST",
                signal: ctrl.signal,
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-XSRF-TOKEN": xsrf(),
                },
                body: JSON.stringify({
                    ...d.audience,
                    number_ids: d.number_ids,
                }),
            })
                .then((r) => (r.ok ? r.json() : null))
                .then(setEstimate)
                .catch(() => undefined);
        }, 300);

        return () => {
            clearTimeout(id);
            ctrl.abort();
        };
    }, [d.audience, d.number_ids]);

    const recipients = estimate?.total ?? 0;
    const numbersChosen = numbers.filter((n) => d.number_ids.includes(n.id));
    // Never faster than the admin's floor (the server enforces the same).
    const minGap = Math.max(pacing.min_gap, Number(d.settings.min_delay));
    const maxGap = Math.max(
        minGap,
        pacing.max_gap,
        Number(d.settings.max_delay),
    );
    const avgGap = (minGap + maxGap) / 2;
    const perHour =
        numbersChosen.length * Math.floor(3600 / Math.max(1, avgGap));
    const etaHours = perHour ? recipients / perHour : 0;
    // Only customer-set limits hold anything back; no limit is the default.
    const limited = numbersChosen.filter((n) => n.safety.daily_limit != null);
    const leftToday = limited.reduce(
        (sum, n) =>
            sum + Math.max(0, (n.safety.daily_limit ?? 0) - n.safety.sent_today),
        0,
    );
    const neverPct =
        recipients > 0 && estimate?.never_chatted != null
            ? Math.round((100 * estimate.never_chatted) / recipients)
            : 0;
    const firstText = d.mode === "text" ? d.text : (tpl?.body ?? "");
    const warnings = contentWarnings(firstText, business, t);

    const valid = [
        d.name.trim() !== "" && recipients > 0,
        (d.mode === "text"
            ? d.text.trim() !== ""
            : d.template_id !== "" &&
              (!d.ab || d.variant_template_id !== "")) &&
            d.steps.every((x) => x.template_id || x.text.trim()),
        d.number_ids.length > 0,
        Number(d.settings.min_delay) >= 3 &&
            Number(d.settings.max_delay) >= Number(d.settings.min_delay),
        !d.later || d.schedule_at !== "",
        d.consent,
    ];

    const submit = () => {
        form.transform(
            (x) =>
                ({
                    name: x.name,
                    kind: x.kind,
                    audience: {
                        type: x.audience.type,
                        segment_id: x.audience.segment_id || null,
                        tags: x.audience.tags,
                        phones: x.audience.phones,
                    },
                    template_id: x.mode === "template" ? x.template_id : null,
                    text: x.mode === "text" ? x.text : null,
                    variant_template_id:
                        x.mode === "template" && x.ab
                            ? x.variant_template_id || null
                            : null,
                    variant_split:
                        x.mode === "template" && x.ab ? x.variant_split : null,
                    steps:
                        x.kind === "drip"
                            ? x.steps.map((st) => ({
                                  template_id: st.template_id || null,
                                  text: st.template_id ? null : st.text,
                                  delay_minutes: Math.round(
                                      Number(st.delay) *
                                          (st.unit === "days" ? 1440 : 60),
                                  ),
                              }))
                            : [],
                    number_ids: x.number_ids,
                    settings: {
                        ...x.settings,
                        window_start: x.window
                            ? x.settings.window_start || "09:00"
                            : null,
                        window_end: x.window
                            ? x.settings.window_end || "20:00"
                            : null,
                    },
                    schedule_at: x.later ? x.schedule_at : null,
                    consent: x.consent,
                }) as unknown as typeof x,
        );
        form.post("/campaigns");
    };

    const campaignVars = {
        coupon_code: d.settings.coupon_code || undefined,
        offer_end_date: d.settings.offer_end_date || undefined,
    };
    const rendered = useServerPreview(
        d.mode === "text" ? d.text : (tpl?.body ?? ""),
        { campaign: campaignVars },
    );
    const preview = useMemo(
        () =>
            d.mode === "text"
                ? { type: "text", text: rendered }
                : tpl
                  ? {
                        type: tpl.type,
                        text: rendered,
                        media: tpl.media,
                        location: tpl.payload,
                        contact: tpl.payload,
                        poll: {
                            question: tpl.payload.question,
                            options: tpl.payload.options,
                            selectable: tpl.payload.selectable,
                        },
                        interactive: tpl.payload,
                    }
                  : { type: "text", text: "" },
        [tpl, d.mode, rendered],
    );
    const steps = [
        t("Audience"),
        t("Message"),
        t("Numbers"),
        t("Speed"),
        t("Schedule"),
        t("Review"),
    ];
    const tplSelect = (
        value: string,
        onChange: (v: string) => void,
        label: string,
    ) => (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger aria-label={label}>
                <SelectValue placeholder={t("Choose a template")} />
            </SelectTrigger>
            <SelectContent>
                {templates.map((x) => (
                    <SelectItem key={x.id} value={String(x.id)}>
                        {x.name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <>
            <Head title={t("New campaign")} />
            <PageBody>
                <Link
                    href="/campaigns"
                    className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    {t("Campaigns")}
                </Link>
                <PageHeader
                    icon={Megaphone}
                    tone="rose"
                    title={t("New campaign")}
                    description={
                        limit
                            ? t(
                                  ":used of :max campaigns used this month.",
                                  limit,
                              )
                            : undefined
                    }
                />
                <div className="rounded-2xl border bg-card/80 p-4 shadow-soft">
                    <Stepper
                        steps={steps}
                        current={step}
                        onSelect={(i) => i < step && setStep(i)}
                    />
                </div>
                <div className="grid gap-8 lg:grid-cols-[1fr_340px]">
                    <div className="grid content-start gap-6">
                        {step === 0 && (
                            <section className="grid gap-5">
                                <div className="grid gap-2">
                                    <Label htmlFor="c-name">
                                        {t("Campaign name")}
                                    </Label>
                                    <Input
                                        id="c-name"
                                        value={d.name}
                                        onChange={(e) =>
                                            form.setData("name", e.target.value)
                                        }
                                        placeholder={t(
                                            "e.g. Diwali offer 2026",
                                        )}
                                        className="h-11 text-base"
                                        autoFocus
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div
                                    role="radiogroup"
                                    aria-label={t("Audience")}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <Choice
                                        icon={Users}
                                        on={d.audience.type === "all"}
                                        onClick={() =>
                                            form.setData("audience", {
                                                ...d.audience,
                                                type: "all",
                                            })
                                        }
                                        title={t("All contacts")}
                                        desc={t(":count subscribed contacts", {
                                            count: counts.all,
                                        })}
                                    />
                                    <Choice
                                        on={d.audience.type === "segment"}
                                        onClick={() =>
                                            form.setData("audience", {
                                                ...d.audience,
                                                type: "segment",
                                            })
                                        }
                                        title={t("A segment")}
                                        desc={t(
                                            "A saved list or dynamic segment",
                                        )}
                                    />
                                    <Choice
                                        on={d.audience.type === "tags"}
                                        onClick={() =>
                                            form.setData("audience", {
                                                ...d.audience,
                                                type: "tags",
                                            })
                                        }
                                        title={t("Contacts with tags")}
                                        desc={t(
                                            "Anyone with at least one of the tags",
                                        )}
                                    />
                                    <Choice
                                        on={d.audience.type === "paste"}
                                        onClick={() =>
                                            form.setData("audience", {
                                                ...d.audience,
                                                type: "paste",
                                            })
                                        }
                                        title={t("Paste numbers")}
                                        desc={t(
                                            "One per line or comma separated",
                                        )}
                                    />
                                </div>
                                {d.audience.type === "segment" && segments.length === 0 && (
                                    <p className="text-sm text-muted-foreground" data-test="no-segments">
                                        {t("No segments yet –")}{" "}
                                        <Link href="/contacts/segments" className="font-medium text-brand underline-offset-2 hover:underline">
                                            {t("create one")}
                                        </Link>
                                    </p>
                                )}
                                {d.audience.type === "segment" && segments.length > 0 && (
                                    <Select
                                        value={d.audience.segment_id}
                                        onValueChange={(v) =>
                                            form.setData("audience", {
                                                ...d.audience,
                                                segment_id: v,
                                            })
                                        }
                                    >
                                        <SelectTrigger
                                            aria-label={t("Segment")}
                                        >
                                            <SelectValue
                                                placeholder={t(
                                                    "Choose a segment",
                                                )}
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {segments.map((sg) => (
                                                <SelectItem
                                                    key={sg.id}
                                                    value={String(sg.id)}
                                                >
                                                    {sg.name} · {sg.count}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                )}
                                {d.audience.type === "tags" && (
                                    <div className="flex flex-wrap gap-1.5">
                                        {tags.length === 0 && (
                                            <p className="text-sm text-muted-foreground">
                                                {t("No tags yet.")}
                                            </p>
                                        )}
                                        {tags.map((tag) => {
                                            const on = d.audience.tags.includes(
                                                tag.id,
                                            );

                                            return (
                                                <button
                                                    key={tag.id}
                                                    type="button"
                                                    aria-pressed={on}
                                                    onClick={() =>
                                                        form.setData(
                                                            "audience",
                                                            {
                                                                ...d.audience,
                                                                tags: on
                                                                    ? d.audience.tags.filter(
                                                                          (x) =>
                                                                              x !==
                                                                              tag.id,
                                                                      )
                                                                    : [
                                                                          ...d
                                                                              .audience
                                                                              .tags,
                                                                          tag.id,
                                                                      ],
                                                            },
                                                        )
                                                    }
                                                    className={cn(
                                                        !on &&
                                                            "opacity-45 hover:opacity-80",
                                                    )}
                                                >
                                                    <TagPill
                                                        tag={tag}
                                                        className="h-7 px-3 text-xs"
                                                    />
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}
                                {d.audience.type === "paste" && (
                                    <Textarea
                                        rows={6}
                                        value={d.audience.phones}
                                        onChange={(e) =>
                                            form.setData("audience", {
                                                ...d.audience,
                                                phones: e.target.value,
                                            })
                                        }
                                        className="font-mono text-sm"
                                        placeholder={
                                            "98765 43210\n+91 91234 56789"
                                        }
                                        aria-label={t("Paste numbers")}
                                    />
                                )}
                                <div
                                    className="flex items-center gap-3 rounded-xl border bg-surface/50 p-4"
                                    aria-live="polite"
                                >
                                    <ShieldCheck className="size-5 text-brand" />
                                    <AudienceBreakdown estimate={estimate} open={listOpen} setOpen={setListOpen} />
                                </div>
                                {estimate?.lists && listOpen && (
                                    <ul className="max-h-48 overflow-y-auto rounded-xl border bg-surface/40 p-3 text-xs tabular" data-test="audience-list">
                                        {estimate.lists[listOpen].length === 0 && <li className="text-muted-foreground">{t("Nobody here.")}</li>}
                                        {estimate.lists[listOpen].map((r) => (
                                            <li key={r.phone}>
                                                {formatPhone(r.phone)}
                                                {r.name && <span className="text-muted-foreground"> · {r.name}</span>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <InputError message={errors.audience} />
                            </section>
                        )}

                        {step === 1 && (
                            <section className="grid gap-5">
                                <div
                                    role="radiogroup"
                                    aria-label={t("Campaign type")}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <Choice
                                        icon={Megaphone}
                                        on={d.kind === "bulk"}
                                        onClick={() =>
                                            form.setData("kind", "bulk")
                                        }
                                        title={t("One message")}
                                        desc={t(
                                            "Everyone gets one message (optionally A/B tested)",
                                        )}
                                    />
                                    <Choice
                                        icon={Clock}
                                        on={d.kind === "drip"}
                                        onClick={() =>
                                            form.setData("kind", "drip")
                                        }
                                        title={t("Drip sequence")}
                                        desc={t(
                                            "Follow-ups after a delay; stops when they reply",
                                        )}
                                    />
                                </div>
                                <div
                                    role="radiogroup"
                                    aria-label={t("Message")}
                                    className="inline-flex w-fit rounded-xl border p-1 text-sm"
                                >
                                    {(["template", "text"] as const).map(
                                        (m) => (
                                            <button
                                                key={m}
                                                type="button"
                                                role="radio"
                                                aria-checked={d.mode === m}
                                                onClick={() =>
                                                    form.setData("mode", m)
                                                }
                                                className={cn(
                                                    "rounded-lg px-3 py-1.5",
                                                    d.mode === m
                                                        ? "bg-accent font-medium"
                                                        : "text-muted-foreground",
                                                )}
                                            >
                                                {m === "template"
                                                    ? t("Use a template")
                                                    : t("Write a message")}
                                            </button>
                                        ),
                                    )}
                                </div>
                                {d.mode === "text" ? (
                                    <div className="grid gap-2">
                                        <Label>{t("Message")}</Label>
                                        <MessageEditor
                                            value={d.text}
                                            onChange={(v) =>
                                                form.setData("text", v)
                                            }
                                            rows={6}
                                            maxLength={4096}
                                            aria-label={t("Message")}
                                            preview
                                            campaign={{
                                                coupon_code:
                                                    d.settings.coupon_code ||
                                                    undefined,
                                                offer_end_date:
                                                    d.settings.offer_end_date ||
                                                    undefined,
                                            }}
                                            hint={t(
                                                "e.g. {Hi|Hello} {{first_name|there}}! Use code {{coupon_code}} before {{offer_end_date}} 🎉",
                                            )}
                                        />
                                        <InputError message={errors.text} />
                                    </div>
                                ) : (
                                    <div className="grid gap-2">
                                        <Label>
                                            {d.ab
                                                ? t("Variant A")
                                                : t("Template")}
                                        </Label>
                                        {tplSelect(
                                            d.template_id,
                                            (v) =>
                                                form.setData("template_id", v),
                                            t("Template"),
                                        )}
                                        {templates.length === 0 && (
                                            <Link
                                                href="/templates/create"
                                                className="text-sm text-brand underline"
                                            >
                                                {t("Create a template first")}
                                            </Link>
                                        )}
                                        <InputError
                                            message={errors.template_id}
                                        />
                                    </div>
                                )}
                                <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
                                    <p className="text-sm text-muted-foreground sm:col-span-2">
                                        {t(
                                            "Campaign fields: fill {{coupon_code}} and {{offer_end_date}} in this campaign's messages.",
                                        )}
                                    </p>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="c-coupon">
                                            {t("Coupon code")}
                                        </Label>
                                        <Input
                                            id="c-coupon"
                                            value={d.settings.coupon_code ?? ""}
                                            onChange={(e) =>
                                                setSetting(
                                                    "coupon_code",
                                                    e.target.value.toUpperCase(),
                                                )
                                            }
                                            placeholder="DIWALI20"
                                            maxLength={60}
                                        />
                                        <InputError
                                            message={
                                                errors["settings.coupon_code"]
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="c-offer-end">
                                            {t("Offer end date")}
                                        </Label>
                                        <Input
                                            id="c-offer-end"
                                            type="date"
                                            value={
                                                d.settings.offer_end_date ?? ""
                                            }
                                            onChange={(e) =>
                                                setSetting(
                                                    "offer_end_date",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    "settings.offer_end_date"
                                                ]
                                            }
                                        />
                                    </div>
                                </div>
                                {d.kind === "bulk" && d.mode === "template" && (
                                    <div className="grid gap-3 rounded-xl border p-4">
                                        <label className="flex items-center justify-between gap-2 text-sm font-medium">
                                            {t(
                                                "A/B test with a second template",
                                            )}
                                            <Switch
                                                checked={d.ab}
                                                onCheckedChange={(v) =>
                                                    form.setData("ab", v)
                                                }
                                            />
                                        </label>
                                        {d.ab && (
                                            <>
                                                {tplSelect(
                                                    d.variant_template_id,
                                                    (v) =>
                                                        form.setData(
                                                            "variant_template_id",
                                                            v,
                                                        ),
                                                    t("Variant B"),
                                                )}
                                                <div className="grid gap-1">
                                                    <Label
                                                        htmlFor="split"
                                                        className="text-xs text-muted-foreground"
                                                    >
                                                        {t(
                                                            "Split: :a% A / :b% B",
                                                            {
                                                                a:
                                                                    100 -
                                                                    d.variant_split,
                                                                b: d.variant_split,
                                                            },
                                                        )}
                                                    </Label>
                                                    <input
                                                        id="split"
                                                        type="range"
                                                        min={10}
                                                        max={90}
                                                        step={5}
                                                        value={d.variant_split}
                                                        onChange={(e) =>
                                                            form.setData(
                                                                "variant_split",
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ),
                                                            )
                                                        }
                                                        className="accent-[var(--primary)]"
                                                    />
                                                </div>
                                            </>
                                        )}
                                    </div>
                                )}
                                {d.kind === "drip" && (
                                    <div className="grid gap-3">
                                        {d.steps.map((st, i) => (
                                            <div
                                                key={i}
                                                className="grid gap-2 rounded-xl border p-3 sm:grid-cols-[auto_90px_110px_1fr_auto] sm:items-start"
                                            >
                                                <Badge variant="outline">
                                                    {t("Step :n", { n: i + 2 })}
                                                </Badge>
                                                <Input
                                                    type="number"
                                                    min={1}
                                                    value={st.delay}
                                                    onChange={(e) =>
                                                        form.setData(
                                                            "steps",
                                                            d.steps.map(
                                                                (x, j) =>
                                                                    j === i
                                                                        ? {
                                                                              ...x,
                                                                              delay: Number(
                                                                                  e
                                                                                      .target
                                                                                      .value,
                                                                              ),
                                                                          }
                                                                        : x,
                                                            ),
                                                        )
                                                    }
                                                    aria-label={t("Wait")}
                                                />
                                                <Select
                                                    value={st.unit}
                                                    onValueChange={(v) =>
                                                        form.setData(
                                                            "steps",
                                                            d.steps.map(
                                                                (x, j) =>
                                                                    j === i
                                                                        ? {
                                                                              ...x,
                                                                              unit: v,
                                                                          }
                                                                        : x,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger
                                                        aria-label={t("Unit")}
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="hours">
                                                            {t("hours later")}
                                                        </SelectItem>
                                                        <SelectItem value="days">
                                                            {t("days later")}
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                <div className="grid gap-2">
                                                    <Select
                                                        value={
                                                            st.template_id ||
                                                            "text"
                                                        }
                                                        onValueChange={(v) =>
                                                            form.setData(
                                                                "steps",
                                                                d.steps.map(
                                                                    (x, j) =>
                                                                        j === i
                                                                            ? {
                                                                                  ...x,
                                                                                  template_id:
                                                                                      v ===
                                                                                      "text"
                                                                                          ? ""
                                                                                          : v,
                                                                              }
                                                                            : x,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger
                                                            aria-label={t(
                                                                "Template",
                                                            )}
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="text">
                                                                {t(
                                                                    "Write a message",
                                                                )}
                                                            </SelectItem>
                                                            {templates.map(
                                                                (x) => (
                                                                    <SelectItem
                                                                        key={
                                                                            x.id
                                                                        }
                                                                        value={String(
                                                                            x.id,
                                                                        )}
                                                                    >
                                                                        {t(
                                                                            "Template: :name",
                                                                            {
                                                                                name: x.name,
                                                                            },
                                                                        )}
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                    {!st.template_id && (
                                                        <MessageEditor
                                                            value={st.text}
                                                            onChange={(v) =>
                                                                form.setData(
                                                                    "steps",
                                                                    d.steps.map(
                                                                        (
                                                                            x,
                                                                            j,
                                                                        ) =>
                                                                            j ===
                                                                            i
                                                                                ? {
                                                                                      ...x,
                                                                                      text: v,
                                                                                  }
                                                                                : x,
                                                                    ),
                                                                )
                                                            }
                                                            rows={3}
                                                            compact
                                                            aria-label={t(
                                                                "Follow-up message",
                                                            )}
                                                            campaign={{
                                                                coupon_code:
                                                                    d.settings
                                                                        .coupon_code ||
                                                                    undefined,
                                                                offer_end_date:
                                                                    d.settings
                                                                        .offer_end_date ||
                                                                    undefined,
                                                            }}
                                                            hint={t(
                                                                "e.g. Hi {{first_name|there}}, just checking in — any questions?",
                                                            )}
                                                        />
                                                    )}
                                                    <InputError
                                                        message={
                                                            errors[
                                                                `steps.${i}.text`
                                                            ] ??
                                                            errors[
                                                                `steps.${i}.template_id`
                                                            ]
                                                        }
                                                    />
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        form.setData(
                                                            "steps",
                                                            d.steps.filter(
                                                                (_, j) =>
                                                                    j !== i,
                                                            ),
                                                        )
                                                    }
                                                    aria-label={t("Remove")}
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        ))}
                                        {d.steps.length < 5 && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="w-fit"
                                                onClick={() =>
                                                    form.setData("steps", [
                                                        ...d.steps,
                                                        {
                                                            template_id: "",
                                                            text: "",
                                                            delay: 1,
                                                            unit: "days",
                                                        },
                                                    ])
                                                }
                                            >
                                                <Plus className="size-3.5" />
                                                {t("Add follow-up")}
                                            </Button>
                                        )}
                                        <label className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                checked={
                                                    d.settings.stop_on_reply !==
                                                    false
                                                }
                                                onCheckedChange={(v) =>
                                                    setSetting(
                                                        "stop_on_reply",
                                                        v === true,
                                                    )
                                                }
                                            />
                                            {t(
                                                "Stop the sequence for anyone who replies",
                                            )}
                                        </label>
                                    </div>
                                )}
                            </section>
                        )}

                        {step === 2 && (
                            <section className="grid gap-3">
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        "Each contact stays on ONE number: the one they last chatted with, otherwise spread evenly. Replies arrive in Live Chat under that number. If any number pauses or disconnects, the whole campaign pauses; its messages are never moved to the other numbers.",
                                    )}
                                </p>
                                {numbers.map((n) => {
                                    const on = d.number_ids.includes(n.id);

                                    return (
                                        <label
                                            key={n.id}
                                            className={cn(
                                                "flex cursor-pointer items-center gap-3 rounded-xl border p-4",
                                                on &&
                                                    "border-[color-mix(in_oklab,var(--primary)_55%,transparent)] bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]",
                                            )}
                                        >
                                            <Checkbox
                                                checked={on}
                                                onCheckedChange={(v) =>
                                                    form.setData(
                                                        "number_ids",
                                                        v
                                                            ? [
                                                                  ...d.number_ids,
                                                                  n.id,
                                                              ]
                                                            : d.number_ids.filter(
                                                                  (x) =>
                                                                      x !==
                                                                      n.id,
                                                              ),
                                                    )
                                                }
                                            />
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-medium">
                                                    {n.name || t("Number")}
                                                </span>
                                                <span className="text-xs text-muted-foreground tabular">
                                                    {n.phone
                                                        ? formatPhone(n.phone)
                                                        : "—"}
                                                </span>
                                                <SafetyLevel
                                                    safety={n.safety}
                                                    withLimit
                                                    className="mt-1"
                                                />
                                                {n.safety.recommended_today != null && (
                                                    <span className={cn("mt-0.5 block text-xs", n.safety.daily_limit != null && n.safety.daily_limit > n.safety.recommended_today ? "font-medium text-warning" : "text-muted-foreground")}>
                                                        {t("Recommended today: :x · Your setting: :y", { x: n.safety.recommended_today, y: n.safety.daily_limit ?? t("No limit") })}
                                                        {n.safety.daily_limit != null && n.safety.daily_limit > n.safety.recommended_today && ` — ${t("above the recommendation: a higher chance of a ban.")}`}
                                                    </span>
                                                )}
                                                {n.platform && on && (
                                                    <span className="mt-0.5 block text-xs font-medium text-warning" data-test="platform-number-warning">
                                                        {t("This is your platform number for customer onboarding and alerts. Use another number for campaigns.")}
                                                    </span>
                                                )}
                                            </span>
                                            {n.daily_cap && (
                                                <span className="text-xs text-muted-foreground">
                                                    {t(":n/day cap", {
                                                        n: n.daily_cap,
                                                    })}
                                                </span>
                                            )}
                                            <Badge
                                                variant={
                                                    n.status === "connected"
                                                        ? "brand"
                                                        : "outline"
                                                }
                                            >
                                                {n.status === "connected"
                                                    ? t("Connected")
                                                    : t("Not connected")}
                                            </Badge>
                                        </label>
                                    );
                                })}
                                {numbers.length === 0 && (
                                    <Link
                                        href="/numbers"
                                        className="text-sm text-brand underline"
                                    >
                                        {t("Connect a number first")}
                                    </Link>
                                )}
                                <InputError message={errors.number_ids} />
                            </section>
                        )}

                        {step === 3 && (
                            <section className="grid gap-5">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="min">
                                            {t("Minimum gap (seconds)")}
                                        </Label>
                                        <Input
                                            id="min"
                                            type="number"
                                            min={3}
                                            value={d.settings.min_delay}
                                            onChange={(e) =>
                                                setSetting(
                                                    "min_delay",
                                                    Number(e.target.value),
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors["settings.min_delay"]
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="max">
                                            {t("Maximum gap (seconds)")}
                                        </Label>
                                        <Input
                                            id="max"
                                            type="number"
                                            min={3}
                                            value={d.settings.max_delay}
                                            onChange={(e) =>
                                                setSetting(
                                                    "max_delay",
                                                    Number(e.target.value),
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors["settings.max_delay"]
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="ph">
                                            {t("Max per number per hour")}
                                        </Label>
                                        <Input
                                            id="ph"
                                            type="number"
                                            min={1}
                                            value={
                                                d.settings.per_number_hourly ??
                                                ""
                                            }
                                            placeholder={t("No limit")}
                                            onChange={(e) =>
                                                setSetting(
                                                    "per_number_hourly",
                                                    e.target.value
                                                        ? Number(e.target.value)
                                                        : null,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="pd">
                                            {t("Max per number per day")}
                                        </Label>
                                        <Input
                                            id="pd"
                                            type="number"
                                            min={1}
                                            value={
                                                d.settings.per_number_daily ??
                                                ""
                                            }
                                            placeholder={t("No limit")}
                                            onChange={(e) =>
                                                setSetting(
                                                    "per_number_daily",
                                                    e.target.value
                                                        ? Number(e.target.value)
                                                        : null,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="bs">
                                            {t("Pause after every")}
                                        </Label>
                                        <Input
                                            id="bs"
                                            type="number"
                                            min={0}
                                            value={d.settings.batch_size ?? 0}
                                            onChange={(e) =>
                                                setSetting(
                                                    "batch_size",
                                                    Number(e.target.value),
                                                )
                                            }
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            {t("messages (0 = never)")}
                                        </p>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="bp">
                                            {t("Pause length (minutes)")}
                                        </Label>
                                        <Input
                                            id="bp"
                                            type="number"
                                            min={0}
                                            value={d.settings.batch_pause ?? 0}
                                            onChange={(e) =>
                                                setSetting(
                                                    "batch_pause",
                                                    Number(e.target.value),
                                                )
                                            }
                                        />
                                    </div>
                                </div>
                                <div className="flex items-start gap-3 rounded-xl border bg-surface/50 p-4 text-sm">
                                    <Gauge className="mt-0.5 size-5 text-brand" />
                                    <p>
                                        {t(
                                            "About :n messages an hour across :numbers numbers.",
                                            {
                                                n: perHour.toLocaleString(),
                                                numbers: numbersChosen.length,
                                            },
                                        )}{" "}
                                        {recipients > 0 && (
                                            <span className="text-muted-foreground">
                                                {t(
                                                    "Estimated time: :h hours (plus pauses).",
                                                    {
                                                        h:
                                                            etaHours < 0.1
                                                                ? "<0.1"
                                                                : etaHours.toFixed(
                                                                      1,
                                                                  ),
                                                    },
                                                )}
                                            </span>
                                        )}
                                    </p>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        "Your sending safety: :min–:max s between messages, a :b0–:b1 min break every :batch messages, sending only :from–:to (workspace time). Change it in Settings → WhatsApp → Sending safety.",
                                        {
                                            min: pacing.min_gap,
                                            max: pacing.max_gap,
                                            b0: pacing.break_min,
                                            b1: pacing.break_max,
                                            batch: pacing.batch,
                                            from: pacing.window_start,
                                            to: pacing.window_end,
                                        },
                                    )}
                                </p>
                                {limited.length > 0 && limited.length === numbersChosen.length && (
                                    <p className="text-xs text-muted-foreground">
                                        {t(
                                            "Daily limits: these numbers can send :n more today; the rest continues the next day.",
                                            { n: leftToday.toLocaleString() },
                                        )}
                                    </p>
                                )}
                            </section>
                        )}

                        {step === 4 && (
                            <section className="grid gap-5">
                                <div
                                    role="radiogroup"
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <Choice
                                        on={!d.later}
                                        onClick={() =>
                                            form.setData("later", false)
                                        }
                                        title={t("Start now")}
                                    />
                                    <Choice
                                        on={d.later}
                                        onClick={() =>
                                            form.setData("later", true)
                                        }
                                        title={t("Schedule")}
                                    />
                                </div>
                                {d.later && (
                                    <div className="grid gap-2">
                                        <Label htmlFor="when">
                                            {t("Start at")}
                                        </Label>
                                        <Input
                                            id="when"
                                            type="datetime-local"
                                            value={d.schedule_at}
                                            onChange={(e) =>
                                                form.setData(
                                                    "schedule_at",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={errors.schedule_at}
                                        />
                                    </div>
                                )}
                                <div className="grid gap-2">
                                    <Label htmlFor="tz">{t("Time zone")}</Label>
                                    <Input
                                        id="tz"
                                        value={d.settings.timezone}
                                        onChange={(e) =>
                                            setSetting(
                                                "timezone",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={errors["settings.timezone"]}
                                    />
                                </div>
                                <div className="grid gap-3 rounded-xl border p-4">
                                    <label className="flex items-center justify-between gap-2 text-sm font-medium">
                                        {t("Only send during these hours")}
                                        <Switch
                                            checked={d.window}
                                            onCheckedChange={(v) =>
                                                form.setData("window", v)
                                            }
                                        />
                                    </label>
                                    {d.window && (
                                        <div className="flex items-center gap-2">
                                            <Input
                                                type="time"
                                                value={
                                                    d.settings.window_start ??
                                                    "09:00"
                                                }
                                                onChange={(e) =>
                                                    setSetting(
                                                        "window_start",
                                                        e.target.value,
                                                    )
                                                }
                                                aria-label={t("From")}
                                                className="w-32"
                                            />
                                            <span className="text-sm text-muted-foreground">
                                                {t("to")}
                                            </span>
                                            <Input
                                                type="time"
                                                value={
                                                    d.settings.window_end ??
                                                    "20:00"
                                                }
                                                onChange={(e) =>
                                                    setSetting(
                                                        "window_end",
                                                        e.target.value,
                                                    )
                                                }
                                                aria-label={t("Until")}
                                                className="w-32"
                                            />
                                        </div>
                                    )}
                                    <InputError
                                        message={
                                            errors["settings.window_start"]
                                        }
                                    />
                                </div>
                            </section>
                        )}

                        {step === 5 && (
                            <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft">
                                {[
                                    [t("Name"), d.name],
                                    [
                                        t("Audience"),
                                        t(":count people", {
                                            count: recipients,
                                        }),
                                    ],
                                    [
                                        t("Message"),
                                        `${d.mode === "text" ? t("Written message") : (tpl?.name ?? "—")}${d.mode === "template" && d.ab ? ` + ${templates.find((x) => String(x.id) === d.variant_template_id)?.name ?? "—"} (A/B ${100 - d.variant_split}/${d.variant_split})` : ""}${d.kind === "drip" ? ` + ${t(":n follow-ups", { n: d.steps.length })}` : ""}`,
                                    ],
                                    [
                                        t("Numbers"),
                                        numbersChosen
                                            .map((n) => n.name || n.phone)
                                            .join(", "),
                                    ],
                                    [
                                        t("Speed"),
                                        t(
                                            ":min–:max s gap, pause :pause min after every :batch",
                                            {
                                                min: d.settings.min_delay,
                                                max: d.settings.max_delay,
                                                pause:
                                                    d.settings.batch_pause ?? 0,
                                                batch:
                                                    d.settings.batch_size ?? 0,
                                            },
                                        ),
                                    ],
                                    [
                                        t("When"),
                                        d.later
                                            ? `${d.schedule_at.replace("T", " ")} (${d.settings.timezone})`
                                            : t("Now"),
                                    ],
                                    [
                                        t("Send window"),
                                        d.window
                                            ? `${d.settings.window_start ?? "09:00"}–${d.settings.window_end ?? "20:00"}`
                                            : t("Any time"),
                                    ],
                                ].map(([k, v]) => (
                                    <div
                                        key={k}
                                        className="flex justify-between gap-4 border-b pb-2 last:border-0"
                                    >
                                        <span className="text-muted-foreground">
                                            {k}
                                        </span>
                                        <span className="text-right font-medium">
                                            {v}
                                        </span>
                                    </div>
                                ))}
                                {[
                                    ...(neverPct > 50
                                        ? [
                                              t(
                                                  ":pct% of these people have never chatted with the selected numbers. Messaging strangers gets numbers blocked: start with people who know you.",
                                                  { pct: neverPct },
                                              ),
                                          ]
                                        : []),
                                    ...warnings,
                                ].map((w) => (
                                    <p
                                        key={w}
                                        className="flex items-start gap-2 rounded-lg bg-[color-mix(in_oklab,var(--warning)_12%,transparent)] p-2.5 text-xs"
                                    >
                                        <AlertTriangle className="size-4 shrink-0 text-warning" />
                                        {w}
                                    </p>
                                ))}
                                <label className="flex items-start gap-2 rounded-lg border p-3">
                                    <Checkbox
                                        checked={d.consent}
                                        onCheckedChange={(v) =>
                                            form.setData("consent", v === true)
                                        }
                                        className="mt-0.5"
                                        aria-required
                                    />
                                    <span>
                                        <span className="font-medium">
                                            {t(
                                                "These contacts agreed to receive messages from my business.",
                                            )}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {t("Required to launch.")}
                                        </span>
                                    </span>
                                </label>
                                <p className="flex items-start gap-2 text-xs text-muted-foreground">
                                    <ShieldCheck className="size-4 shrink-0 text-brand" />
                                    {t(
                                        'Opted-out contacts are skipped on every number, and anyone who replies STOP, UNSUBSCRIBE or "band karo" is opted out automatically.',
                                    )}
                                </p>
                                {Object.values(errors).filter(Boolean).length >
                                    0 && (
                                    <InputError
                                        message={
                                            Object.values(errors).filter(
                                                Boolean,
                                            )[0]
                                        }
                                    />
                                )}
                            </section>
                        )}

                        <div className="flex justify-between gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                disabled={step === 0}
                                onClick={() => setStep((x) => x - 1)}
                            >
                                <ArrowLeft />
                                {t("Back")}
                            </Button>
                            {step < 5 ? (
                                <Button
                                    type="button"
                                    variant="gradient"
                                    disabled={!valid[step]}
                                    onClick={() => setStep((x) => x + 1)}
                                >
                                    {t("Next")}
                                    <ArrowRight />
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    variant="gradient"
                                    size="lg"
                                    disabled={
                                        form.processing || !valid.every(Boolean)
                                    }
                                    onClick={submit}
                                >
                                    {form.processing ? <Spinner /> : <Rocket />}
                                    {d.later
                                        ? t("Schedule campaign")
                                        : t("Launch campaign")}
                                </Button>
                            )}
                        </div>
                    </div>
                    <aside className="grid h-fit gap-3 lg:sticky lg:top-6">
                        <h2 className="text-sm font-medium">{t("Preview")}</h2>
                        <WhatsAppPreview content={preview} />
                    </aside>
                </div>
            </PageBody>
        </>
    );
}

CampaignCreate.layout = {
    breadcrumbs: [
        { title: "Campaigns", href: "/campaigns" },
        { title: "New campaign", href: "/campaigns/create" },
    ],
};
