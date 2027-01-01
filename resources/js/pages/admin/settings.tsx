import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import {
    AlertTriangle,
    BellRing,
    Bot,
    Filter,
    Megaphone,
    CheckCircle2,
    CreditCard,
    Eye,
    Globe,
    HardDrive,
    ImageUp,
    KeyRound,
    Landmark,
    Lock,
    Mail,
    MessageSquare,
    RotateCcw,
    Send,
    Settings,
    ShieldCheck,
    Siren,
    Smartphone,
    Sparkles,
    UserPlus,
    Wrench,
    X,
    XCircle,
} from "lucide-react";
import type { FormEvent, ReactNode } from "react";
import { useRef, useState } from "react";
import InputError from "@/components/input-error";
import { PageBody, PageHeader } from "@/components/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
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
import { Switch } from "@/components/ui/switch";
import { Textarea } from "@/components/ui/textarea";
import { useAsk } from "@/components/admin/confirm-dialog";
import { useTrans } from "@/hooks/use-trans";
import { cn } from "@/lib/utils";

type Values = Record<string, string | number | boolean | null>;
type Template = {
    name: string;
    label: string;
    vars: string[];
    defaults: { subject: string; body: string; action: string | null };
};

type Props = {
    tab: string;
    sections: Record<string, string[]> | null;
    values: Values;
    secretsSet: Record<string, boolean>;
    templates: Template[];
    timezones: string[];
    plans: { id: number; name: string }[];
    locales: Record<string, string>;
    yourIp: string;
    mailUsesSettings: boolean;
    activeAlerts?: {
        id: number;
        key: string;
        level: string;
        title: string;
        status: string;
        first_seen_at: string;
        resolved_at: string | null;
    }[];
    marketingWorkspaces?: { id: number; name: string }[];
};

const TABS = [
    { key: "general", label: "General", icon: Globe },
    { key: "email", label: "Email (SMTP)", icon: Mail },
    { key: "templates", label: "Email templates", icon: MessageSquare },
    { key: "registration", label: "Registration", icon: UserPlus },
    { key: "whatsapp", label: "WhatsApp", icon: Smartphone },
    { key: "payments", label: "Payments", icon: CreditCard },
    { key: "push", label: "Push notifications", icon: BellRing },
    { key: "ai", label: "AI provider", icon: Sparkles },
    { key: "storage", label: "Storage", icon: HardDrive },
    { key: "alerts", label: "Alerts", icon: Siren },
    { key: "marketing", label: "Marketing leads", icon: Megaphone },
    { key: "security", label: "Security", icon: ShieldCheck },
    { key: "maintenance", label: "Maintenance", icon: Wrench },
];

/** Form field names use "__" for "." (e.g. mail__host -> mail.host). */
const f = (key: string) => key.replaceAll(".", "__");

function Card({
    title,
    description,
    icon: Icon,
    children,
    footer,
    tone,
    onSubmit,
}: {
    title: string;
    description?: string;
    icon?: typeof Globe;
    children: ReactNode;
    footer?: ReactNode;
    tone?: "ai";
    onSubmit?: (e: FormEvent) => void;
}) {
    // A card with onSubmit is its own <form>: Enter or "Save changes" saves just this card.
    const Tag = onSubmit ? "form" : "section";

    return (
        <Tag
            onSubmit={onSubmit}
            className={cn(
                "rounded-2xl border bg-card/80 shadow-soft backdrop-blur-sm",
                tone === "ai" && "border-gradient-ai",
            )}
        >
            <div className="flex items-start gap-3 border-b px-5 py-4">
                {Icon && (
                    <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                        <Icon className="size-4" />
                    </div>
                )}
                <div>
                    <h2 className="font-semibold">{title}</h2>
                    {description && (
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
            </div>
            <div className="grid gap-5 p-5">{children}</div>
            {footer && (
                <div className="flex items-center justify-end gap-2 border-t px-5 py-3">
                    {footer}
                </div>
            )}
        </Tag>
    );
}

/** Logo/favicon fields hold a File only when one was chosen; the saved image is shown from `values`. */
const FILE_KEYS = [
    "general.logo_light",
    "general.logo_dark",
    "general.favicon",
];
const LOGO_ACCEPT = "image/png,image/jpeg,image/webp,image/svg+xml,.svg";
const FAVICON_ACCEPT =
    "image/png,image/x-icon,image/vnd.microsoft.icon,.ico,image/svg+xml,.svg";

function Field({
    label,
    hint,
    error,
    children,
    htmlFor,
}: {
    label: string;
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

function Toggle({
    label,
    hint,
    checked,
    onChange,
}: {
    label: string;
    hint?: string;
    checked: boolean;
    onChange: (v: boolean) => void;
}) {
    return (
        <label className="flex cursor-pointer items-start justify-between gap-4 rounded-xl border bg-surface/50 p-4">
            <span className="grid gap-0.5">
                <span className="text-sm font-medium">{label}</span>
                {hint && (
                    <span className="text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </span>
            <Switch checked={checked} onCheckedChange={onChange} />
        </label>
    );
}

export default function AdminSettings(props: Props) {
    const { t } = useTrans();
    const { tab } = props;

    return (
        <>
            <Head title={t("Settings")} />
            <PageBody>
                <PageHeader
                    icon={Settings}
                    tone="indigo"
                    title={t("Platform settings")}
                    description={t(
                        "Stored in the database; secrets are encrypted. .env values are only used as a fallback.",
                    )}
                />
                <div className="flex flex-col gap-6 lg:flex-row">
                    <nav
                        aria-label={t("Settings sections")}
                        className="flex gap-1 overflow-x-auto pb-1 lg:w-56 lg:shrink-0 lg:flex-col lg:overflow-visible"
                    >
                        {TABS.map((item) => (
                            <Link
                                key={item.key}
                                href={`/admin/settings/${item.key}`}
                                preserveScroll
                                aria-current={
                                    tab === item.key ? "page" : undefined
                                }
                                data-active={tab === item.key}
                                className="nav-item flex shrink-0 items-center gap-2 rounded-xl px-3 py-2 text-sm whitespace-nowrap text-muted-foreground"
                            >
                                <item.icon className="size-4" />
                                {t(item.label)}
                            </Link>
                        ))}
                    </nav>
                    <div className="min-w-0 flex-1">
                        {tab === "templates" ? (
                            <TemplatesTab {...props} />
                        ) : (
                            <SettingsForm {...props} />
                        )}
                    </div>
                </div>
            </PageBody>
        </>
    );
}

function SettingsForm({
    tab,
    sections,
    values,
    secretsSet,
    timezones,
    plans,
    locales,
    yourIp,
    mailUsesSettings,
    activeAlerts,
    marketingWorkspaces,
}: Props) {
    const { t } = useTrans();
    const ask = useAsk();
    const initial: Record<string, unknown> = Object.fromEntries(
        Object.entries(values).map(([k, v]) => [
            f(k),
            FILE_KEYS.includes(k)
                ? null
                : (v ?? (typeof v === "boolean" ? false : "")),
        ]),
    );
    const form = useForm<Record<string, any>>(initial);
    const v = (key: string) => form.data[f(key)];
    const set = (key: string, value: unknown) => form.setData(f(key), value);
    const err = (key: string) => form.errors[f(key)];

    /** Save one card (`section`) or, on single-card tabs, the whole tab. Only that card's fields are sent. */
    const submitFor = (section?: string) => (e: FormEvent) => {
        e.preventDefault();
        const prefixes = section && sections ? sections[section] : null;
        const inSection = (field: string) => {
            const key = field.replace(/^remove_/, "").replaceAll("__", ".");

            return (
                !prefixes ||
                prefixes.some((p) => key === p || key.startsWith(`${p}.`))
            );
        };
        form.transform((d) => ({
            ...Object.fromEntries(
                Object.entries(d).filter(([k]) => inSection(k)),
            ),
            ...(section ? { section } : {}),
        }));
        form.post(`/admin/settings/${tab}`, {
            preserveScroll: true,
            forceFormData: tab === "general",
            onSuccess: () => {
                // Secrets are never sent back: clear what was typed. Chosen files are now saved.
                Object.keys(secretsSet).forEach((k) => form.setData(f(k), ""));
                FILE_KEYS.forEach((k) =>
                    form.setData((d: Record<string, any>) => ({
                        ...d,
                        [f(k)]: null,
                        [`remove_${f(k)}`]: false,
                    })),
                );
            },
        });
    };
    const submit = submitFor();

    const text = (
        key: string,
        label: string,
        opts: { type?: string; placeholder?: string; hint?: ReactNode } = {},
    ) => (
        <Field label={label} hint={opts.hint} error={err(key)} htmlFor={f(key)}>
            <Input
                id={f(key)}
                type={opts.type ?? "text"}
                value={(v(key) as string) ?? ""}
                placeholder={opts.placeholder}
                onChange={(e) => set(key, e.target.value)}
            />
        </Field>
    );
    const secret = (key: string, label: string) => (
        <Field
            label={label}
            error={err(key)}
            htmlFor={f(key)}
            hint={
                secretsSet[key]
                    ? t("Saved. Leave blank to keep the current value.")
                    : t("Not set.")
            }
        >
            <div className="relative">
                <Input
                    id={f(key)}
                    type="password"
                    autoComplete="new-password"
                    value={(v(key) as string) ?? ""}
                    placeholder={secretsSet[key] ? "••••••••••••" : ""}
                    onChange={(e) => set(key, e.target.value)}
                    className="pr-10"
                />
                <Lock className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
            </div>
        </Field>
    );
    const toggle = (key: string, label: string, hint?: string) => (
        <Toggle
            label={label}
            hint={hint}
            checked={!!v(key)}
            onChange={(c) => set(key, c)}
        />
    );
    const select = (
        key: string,
        label: string,
        options: [string, string][],
        hint?: string,
    ) => (
        <Field label={label} hint={hint} error={err(key)} htmlFor={f(key)}>
            <Select
                value={
                    v(key) === null || v(key) === undefined || v(key) === ""
                        ? options.some(([o]) => o === "")
                            ? "__none"
                            : ""
                        : String(v(key))
                }
                onValueChange={(val) => set(key, val === "__none" ? "" : val)}
            >
                <SelectTrigger id={f(key)}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent className="max-h-72">
                    {options.map(([value, label]) => (
                        <SelectItem
                            key={value}
                            value={value === "" ? "__none" : value}
                        >
                            {label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </Field>
    );
    const image = (
        key: string,
        label: string,
        hint: string,
        accept: string,
    ) => {
        const field = f(key);
        const file =
            form.data[field] instanceof File
                ? (form.data[field] as File)
                : null;
        const current =
            typeof values[key] === "string" ? (values[key] as string) : null;
        const removing = !!form.data[`remove_${field}`];

        return (
            <Field label={label} hint={hint} error={err(key)}>
                <div className="flex items-center gap-3">
                    <div className="flex size-14 items-center justify-center overflow-hidden rounded-xl border bg-surface-2">
                        {file ? (
                            <img
                                src={URL.createObjectURL(file)}
                                alt=""
                                className="size-full object-contain"
                            />
                        ) : current && !removing ? (
                            <img
                                src={current}
                                alt=""
                                className="size-full object-contain"
                            />
                        ) : (
                            <ImageUp className="size-5 text-muted-foreground" />
                        )}
                    </div>
                    <label className="flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border px-3 text-sm hover:bg-accent">
                        <ImageUp className="size-4" />
                        {file?.name ?? t("Choose file")}
                        <input
                            type="file"
                            className="sr-only"
                            accept={accept}
                            onChange={(e) =>
                                form.setData(field, e.target.files?.[0] ?? null)
                            }
                        />
                    </label>
                    {(current || file) && !removing && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                form.setData((d: Record<string, any>) => ({
                                    ...d,
                                    [field]: null,
                                    [`remove_${field}`]: true,
                                }))
                            }
                        >
                            <X className="size-3.5" />
                            {t("Remove")}
                        </Button>
                    )}
                </div>
            </Field>
        );
    };

    const save = (
        <Button type="submit" variant="gradient" disabled={form.processing}>
            {form.processing && <Spinner />}
            {t("Save changes")}
        </Button>
    );

    return (
        <div className="grid gap-6">
            {tab === "general" && (
                <>
                    <Card
                        title={t("Brand")}
                        description={t(
                            "Shown on login.msgcrm.in, in emails and the app.",
                        )}
                        icon={Globe}
                        footer={save}
                        onSubmit={submitFor("brand")}
                    >
                        {text("general.platform_name", t("Platform name"))}
                        <div className="grid gap-5 sm:grid-cols-3">
                            {image(
                                "general.logo_light",
                                t("Logo (light mode)"),
                                t("PNG, JPG, WebP or SVG, up to 1 MB"),
                                LOGO_ACCEPT,
                            )}
                            {image(
                                "general.logo_dark",
                                t("Logo (dark mode)"),
                                t(
                                    "Optional. PNG, JPG, WebP or SVG, up to 1 MB",
                                ),
                                LOGO_ACCEPT,
                            )}
                            {image(
                                "general.favicon",
                                t("Favicon"),
                                t("PNG, ICO or SVG, up to 256 KB"),
                                FAVICON_ACCEPT,
                            )}
                        </div>
                        <Field
                            label={t("Footer text")}
                            error={err("general.footer_text")}
                        >
                            <Textarea
                                rows={2}
                                value={
                                    (v("general.footer_text") as string) ?? ""
                                }
                                onChange={(e) =>
                                    set("general.footer_text", e.target.value)
                                }
                            />
                        </Field>
                    </Card>
                    <Card
                        title={t("Support & legal")}
                        icon={MessageSquare}
                        footer={save}
                        onSubmit={submitFor("support")}
                    >
                        <div className="grid gap-5 sm:grid-cols-3">
                            {text("general.support_email", t("Support email"), {
                                type: "email",
                            })}
                            {text("general.support_phone", t("Support phone"))}
                            {text(
                                "general.support_whatsapp",
                                t("Support WhatsApp"),
                                {
                                    type: "tel",
                                    placeholder: "+91 98765 43210",
                                    hint: t("Number with country code"),
                                },
                            )}
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            {text("general.terms_url", t("Terms URL"), {
                                type: "url",
                                placeholder: "https://",
                            })}
                            {text("general.privacy_url", t("Privacy URL"), {
                                type: "url",
                                placeholder: "https://",
                            })}
                        </div>
                    </Card>
                    <Card
                        title={t("Social links")}
                        icon={Globe}
                        footer={save}
                        onSubmit={submitFor("social")}
                    >
                        <p className="text-sm text-muted-foreground">
                            {t(
                                "Shown on the website (msgcrm.in) with the episodes. Saving them rebuilds the website.",
                            )}
                        </p>
                        <div className="grid gap-5 sm:grid-cols-3">
                            {text("general.social_youtube", t("YouTube"), {
                                type: "url",
                                placeholder: "https://www.youtube.com/…",
                            })}
                            {text("general.social_instagram", t("Instagram"), {
                                type: "url",
                                placeholder: "https://www.instagram.com/…",
                            })}
                            {text("general.social_facebook", t("Facebook"), {
                                type: "url",
                                placeholder: "https://www.facebook.com/…",
                            })}
                        </div>
                    </Card>
                    <Card
                        title={t("Search engines")}
                        icon={Globe}
                        footer={save}
                        onSubmit={submitFor("seo")}
                    >
                        <p className="text-sm text-muted-foreground">
                            {t(
                                "robots.txt and sitemap.xml are generated for every domain (resellers get their own). The public docs are always listed; app pages never are.",
                            )}
                        </p>
                        <label className="flex items-center gap-2 text-sm">
                            <Switch
                                checked={!!v("general.search_indexing")}
                                onCheckedChange={(c) =>
                                    set("general.search_indexing", c)
                                }
                            />
                            {t("Allow search engines to index the public docs")}
                        </label>
                        <Field
                            label={t("Extra robots.txt rules (optional)")}
                            error={err("general.robots_extra")}
                        >
                            <Textarea
                                rows={3}
                                value={
                                    (v("general.robots_extra") as string) ?? ""
                                }
                                onChange={(e) =>
                                    set("general.robots_extra", e.target.value)
                                }
                                placeholder={"User-agent: GPTBot\nDisallow: /"}
                                className="font-mono text-xs"
                            />
                        </Field>
                        <a
                            href="/robots.txt"
                            target="_blank"
                            rel="noreferrer"
                            className="text-xs text-brand hover:underline"
                        >
                            {t("View robots.txt")}
                        </a>
                    </Card>
                    <Card
                        title={t("Regional")}
                        icon={Globe}
                        footer={save}
                        onSubmit={submitFor("regional")}
                    >
                        <div className="grid gap-5 sm:grid-cols-2">
                            {select(
                                "general.timezone",
                                t("Default time zone"),
                                timezones.map((z) => [
                                    z,
                                    z.replaceAll("_", " "),
                                ]),
                                t("Used for new workspaces."),
                            )}
                            {select(
                                "general.default_locale",
                                t("Default language"),
                                Object.entries(locales),
                            )}
                        </div>
                    </Card>
                </>
            )}

            {tab === "email" && (
                <>
                    <Card
                        title={t("SMTP server")}
                        description={
                            mailUsesSettings
                                ? t("Emails are sent through this server.")
                                : t(
                                      "No host saved yet: emails use the .env mail settings (currently not delivered).",
                                  )
                        }
                        icon={Mail}
                        footer={save}
                        onSubmit={submit}
                    >
                        <div className="grid gap-5 sm:grid-cols-[1fr_8rem_10rem]">
                            {text("mail.host", t("Host"), {
                                placeholder: "smtp.example.com",
                            })}
                            {text("mail.port", t("Port"), {
                                type: "number",
                                placeholder: "587",
                            })}
                            {select("mail.encryption", t("Encryption"), [
                                ["tls", "TLS (STARTTLS)"],
                                ["ssl", "SSL"],
                                ["none", t("None")],
                            ])}
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            {text("mail.username", t("Username"))}
                            {secret("mail.password", t("Password"))}
                        </div>
                        <div className="grid gap-5 sm:grid-cols-3">
                            {text("mail.from_address", t("From address"), {
                                type: "email",
                            })}
                            {text("mail.from_name", t("From name"))}
                            {text("mail.reply_to", t("Reply-to"), {
                                type: "email",
                            })}
                        </div>
                    </Card>
                    <TestMailCard />
                </>
            )}

            {tab === "registration" && (
                <Card
                    title={t("Sign-up")}
                    icon={UserPlus}
                    footer={save}
                    onSubmit={submit}
                >
                    {toggle(
                        "registration.enabled",
                        t("Allow public sign-up"),
                        t(
                            "Off: only admins and resellers can create accounts.",
                        ),
                    )}
                    {toggle(
                        "registration.require_verification",
                        t("Require email verification"),
                        t(
                            "Needs working SMTP. Off: new accounts are verified immediately.",
                        ),
                    )}
                    <div className="grid gap-5 sm:grid-cols-2">
                        {select(
                            "registration.default_plan_id",
                            t("Default plan for new sign-ups"),
                            [
                                ["", t("No plan (free limits)")],
                                ...plans.map(
                                    (p) =>
                                        [String(p.id), p.name] as [
                                            string,
                                            string,
                                        ],
                                ),
                            ],
                        )}
                        {text("registration.trial_days", t("Trial days"), {
                            type: "number",
                            hint: t(
                                "0 = no trial. Sets the plan expiry for new sign-ups.",
                            ),
                        })}
                    </div>
                </Card>
            )}

            {tab === "whatsapp" && (
                <>
                    <Card
                        title={t("WhatsApp defaults")}
                        description={t(
                            "Apply to new numbers and new connections.",
                        )}
                        icon={Smartphone}
                        footer={save}
                        onSubmit={submit}
                    >
                        <div className="grid gap-5 sm:grid-cols-2">
                            {text(
                                "whatsapp.default_hourly_cap",
                                t("Default hourly cap per number"),
                                { type: "number", placeholder: t("No cap") },
                            )}
                            {text(
                                "whatsapp.default_daily_cap",
                                t("Default daily cap per number"),
                                { type: "number", placeholder: t("No cap") },
                            )}
                            {text(
                                "whatsapp.default_max_numbers",
                                t("Numbers per workspace without a plan"),
                                { type: "number" },
                            )}
                            {text(
                                "whatsapp.default_max_messages",
                                t("Messages per month without a plan"),
                                { type: "number" },
                            )}
                            {text(
                                "whatsapp.default_max_contacts",
                                t("Contacts per workspace without a plan"),
                                { type: "number", placeholder: t("No limit") },
                            )}
                            {text(
                                "whatsapp.default_max_storage_mb",
                                t("Media storage (MB) without a plan"),
                                { type: "number", placeholder: t("No limit") },
                            )}
                            {text(
                                "whatsapp.qr_expiry_seconds",
                                t("QR code expiry (seconds)"),
                                {
                                    type: "number",
                                    hint: t(
                                        "WhatsApp refreshes the code every ~20 s; linking stops after this time.",
                                    ),
                                },
                            )}
                            {text(
                                "whatsapp.reconnect_attempts",
                                t("Reconnect attempts before giving up"),
                                { type: "number" },
                            )}
                        </div>
                        {text(
                            "whatsapp.opt_out_keywords",
                            t("Opt-out keywords"),
                            {
                                hint: t(
                                    "Comma separated. Contacts who send one are opted out automatically.",
                                ),
                            },
                        )}
                        {text(
                            "whatsapp.opt_in_keywords",
                            t("Opt-in keywords"),
                            {
                                hint: t(
                                    "Comma separated. A contact who opted out by keyword is opted back in when they send one.",
                                ),
                            },
                        )}
                    </Card>
                    <Card
                        title={t("Number Safety Shield")}
                        description={t(
                            "Recommended values for every customer. Owners can change them for their workspace or a number; riskier values need a risk confirmation and are logged.",
                        )}
                        icon={ShieldCheck}
                        footer={save}
                        onSubmit={submit}
                    >
                        <p className="text-sm font-medium">
                            {t(
                                "Daily limit per number (warm-up from its first link)",
                            )}
                        </p>
                        <div className="grid gap-5 sm:grid-cols-4">
                            {text("safety.limit_day1_3", t("Days 1–3"), {
                                type: "number",
                            })}
                            {text("safety.limit_day4_7", t("Days 4–7"), {
                                type: "number",
                            })}
                            {text("safety.limit_week2", t("Week 2"), {
                                type: "number",
                            })}
                            {text("safety.limit_after", t("After that"), {
                                type: "number",
                            })}
                        </div>
                        <p className="text-sm font-medium">{t("Pacing")}</p>
                        <div className="grid gap-5 sm:grid-cols-4">
                            {text("safety.min_gap", t("Gap from (s)"), {
                                type: "number",
                            })}
                            {text("safety.max_gap", t("Gap to (s)"), {
                                type: "number",
                            })}
                            {text(
                                "safety.batch_size",
                                t("Break every (messages)"),
                                { type: "number", hint: t("0 = no breaks") },
                            )}
                            {text("safety.break_min", t("Break from (min)"), {
                                type: "number",
                            })}
                            {text("safety.break_max", t("Break to (min)"), {
                                type: "number",
                            })}
                            {text("safety.window_start", t("Send from"), {
                                type: "time",
                                hint: t("Workspace time zone"),
                            })}
                            {text("safety.window_end", t("Send until"), {
                                type: "time",
                                hint: t('Same as "from" = any time'),
                            })}
                        </div>
                        <p className="text-sm font-medium">
                            {t(
                                "Auto-pause over the last 50 sends from a number",
                            )}
                        </p>
                        <div className="grid gap-5 sm:grid-cols-4">
                            {text("safety.fail_pct", t("Failed above (%)"), {
                                type: "number",
                            })}
                            {text(
                                "safety.not_on_wa_pct",
                                t("Not on WhatsApp above (%)"),
                                { type: "number" },
                            )}
                            {text(
                                "safety.opt_out_pct",
                                t("STOP replies above (%)"),
                                { type: "number" },
                            )}
                            {text(
                                "safety.min_sample",
                                t("Check after (sends)"),
                                {
                                    type: "number",
                                    hint: t(
                                        "Rates count once a number has sent this many.",
                                    ),
                                },
                            )}
                        </div>
                    </Card>
                </>
            )}

            {tab === "payments" && (
                <>
                    <p className="flex items-center gap-2 rounded-xl border border-[color-mix(in_oklab,var(--info)_35%,transparent)] bg-[color-mix(in_oklab,var(--info)_10%,transparent)] px-4 py-3 text-sm">
                        <AlertTriangle className="size-4 text-info" />
                        {t(
                            "Customers pay on Billing; review UPI and bank payments under Admin → Payments.",
                        )}
                    </p>
                    <Card
                        title="Razorpay"
                        icon={CreditCard}
                        footer={save}
                        onSubmit={submitFor("razorpay")}
                    >
                        {toggle(
                            "payments.razorpay.enabled",
                            t("Enable Razorpay"),
                        )}
                        <div className="grid gap-5 sm:grid-cols-3">
                            {text("payments.razorpay.key_id", t("Key ID"), {
                                placeholder: "rzp_live_…",
                            })}
                            {secret(
                                "payments.razorpay.key_secret",
                                t("Key secret"),
                            )}
                            {secret(
                                "payments.razorpay.webhook_secret",
                                t("Webhook secret"),
                            )}
                        </div>
                    </Card>
                    <Card
                        title="UPI"
                        icon={KeyRound}
                        footer={save}
                        onSubmit={submitFor("upi")}
                    >
                        {toggle(
                            "payments.upi.enabled",
                            t("Enable UPI (direct)"),
                        )}
                        <div className="grid gap-5 sm:grid-cols-2">
                            {text("payments.upi.vpa", t("UPI ID"), {
                                placeholder: "business@okhdfcbank",
                            })}
                            {text("payments.upi.payee_name", t("Payee name"))}
                        </div>
                    </Card>
                    <Card
                        title={t("Bank transfer")}
                        icon={Landmark}
                        footer={save}
                        onSubmit={submitFor("bank")}
                    >
                        {toggle(
                            "payments.bank.enabled",
                            t("Enable bank transfer"),
                        )}
                        <div className="grid gap-5 sm:grid-cols-2">
                            {text(
                                "payments.bank.account_name",
                                t("Account name"),
                            )}
                            {secret(
                                "payments.bank.account_number",
                                t("Account number"),
                            )}
                            {text("payments.bank.ifsc", "IFSC", {
                                placeholder: "HDFC0001234",
                            })}
                            {text("payments.bank.bank_name", t("Bank name"))}
                            {text("payments.bank.branch", t("Branch"))}
                        </div>
                    </Card>
                    <Card
                        title={t("Invoices, add-ons and renewals")}
                        icon={Landmark}
                        footer={save}
                        onSubmit={submitFor("billing")}
                    >
                        <div className="grid gap-5 sm:grid-cols-3">
                            {text(
                                "billing.company_name",
                                t("Company name on invoices"),
                            )}
                            {text("billing.gstin", "GSTIN", {
                                placeholder: "27ABCDE1234F1Z5",
                            })}
                            {text("billing.state_code", t("State code"), {
                                placeholder: "27",
                                hint: t(
                                    "2-digit GST state code. Same state as the customer: CGST + SGST, otherwise IGST.",
                                ),
                            })}
                        </div>
                        {text("billing.address", t("Registered address"))}
                        <div className="grid gap-5 sm:grid-cols-3">
                            {text("billing.gst_rate", t("GST rate (%)"), {
                                type: "number",
                            })}
                            {text(
                                "billing.invoice_prefix",
                                t("Invoice number prefix"),
                            )}
                            {text(
                                "billing.grace_days",
                                t("Grace days after expiry"),
                                {
                                    type: "number",
                                    hint: t(
                                        "Sending pauses after this; data is kept.",
                                    ),
                                },
                            )}
                            {text(
                                "billing.wallet_min_topup",
                                t("Minimum wallet top-up (₹)"),
                                { type: "number" },
                            )}
                            {text(
                                "billing.addon_number_price",
                                t("Extra number price (₹/month, 0 = not sold)"),
                                { type: "number" },
                            )}
                            {text(
                                "billing.addon_messages_price",
                                t(
                                    "1,000 extra messages (₹/month, 0 = not sold)",
                                ),
                                { type: "number" },
                            )}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {t(
                                "WhatsApp renewal reminders go from the Platform WhatsApp number (Admin → System → Admin alerts → Senders) to the phone in the customer billing profile.",
                            )}
                        </p>
                    </Card>
                    <Card
                        title={t("Manual payments")}
                        icon={CreditCard}
                        footer={save}
                        onSubmit={submitFor("manual")}
                    >
                        {toggle(
                            "payments.manual.enabled",
                            t("Allow admins to record manual payments"),
                        )}
                        <Field
                            label={t("Instructions shown to customers")}
                            error={err("payments.manual.instructions")}
                        >
                            <Textarea
                                rows={3}
                                value={
                                    (v(
                                        "payments.manual.instructions",
                                    ) as string) ?? ""
                                }
                                onChange={(e) =>
                                    set(
                                        "payments.manual.instructions",
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </Card>
                </>
            )}

            {tab === "push" && (
                <Card
                    title={t("Web Push (Live Chat notifications)")}
                    description={t(
                        "VAPID keys let browsers and the installed app show new-message notifications even when the tab is closed.",
                    )}
                    icon={BellRing}
                    footer={save}
                    onSubmit={submit}
                >
                    <div className="flex flex-wrap items-center gap-3 rounded-xl bg-muted/60 px-4 py-3 text-sm">
                        <span className="flex-1">
                            {v("push.vapid_public")
                                ? t(
                                      "Keys are set. Users can turn on push notifications.",
                                  )
                                : t(
                                      "No keys yet: generate a pair to turn push notifications on.",
                                  )}
                        </span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                v("push.vapid_public")
                                    ? ask(
                                          t(
                                              "Generate new keys? Every browser must subscribe again.",
                                          ),
                                          () =>
                                              router.post(
                                                  "/admin/settings/push/generate",
                                                  {},
                                                  { preserveScroll: true },
                                              ),
                                      )
                                    : router.post(
                                          "/admin/settings/push/generate",
                                          {},
                                          { preserveScroll: true },
                                      )
                            }
                        >
                            {t("Generate keys")}
                        </Button>
                    </div>
                    {text("push.vapid_public", t("Public key"))}
                    {secret("push.vapid_private", t("Private key"))}
                    {text("push.subject", t("Contact (subject)"), {
                        placeholder: "mailto:support@example.com",
                        hint: t(
                            "A mailto: or https: address push services can contact.",
                        ),
                    })}
                </Card>
            )}

            {tab === "ai" && (
                <Card
                    title={t("AI provider")}
                    description={t(
                        "Optional. Powers AI replies, knowledge base and the writing assistant on plans that include AI.",
                    )}
                    icon={Sparkles}
                    footer={save}
                    onSubmit={submit}
                    tone="ai"
                >
                    <div className="grid gap-5 sm:grid-cols-2">
                        {select("ai.provider", t("Provider"), [
                            ["", t("Off")],
                            ["openai", "OpenAI"],
                            ["anthropic", "Anthropic"],
                        ])}
                        {text("ai.model", t("Model"), {
                            placeholder:
                                v("ai.provider") === "anthropic"
                                    ? "claude-opus-5-5"
                                    : "gpt-4o-mini",
                        })}
                    </div>
                    {secret("ai.api_key", t("API key"))}
                    {text(
                        "ai.default_monthly_tokens",
                        t("AI tokens per month without a plan"),
                        { type: "number", placeholder: t("No limit") },
                    )}
                </Card>
            )}

            {tab === "storage" && (
                <Card
                    title={t("File storage")}
                    description={t(
                        "Where uploads (logos, media) are stored. Local now; S3 or Cloudflare R2 by entering credentials.",
                    )}
                    icon={HardDrive}
                    footer={save}
                    onSubmit={submit}
                >
                    {select("storage.driver", t("Driver"), [
                        ["local", t("Local disk (this server)")],
                        ["s3", "S3 / R2"],
                    ])}
                    {v("storage.driver") === "s3" && (
                        <>
                            <div className="grid gap-5 sm:grid-cols-2">
                                {text("storage.s3_key", t("Access key ID"))}
                                {secret(
                                    "storage.s3_secret",
                                    t("Secret access key"),
                                )}
                                {text("storage.s3_bucket", t("Bucket"))}
                                {text("storage.s3_region", t("Region"), {
                                    placeholder: "auto",
                                })}
                            </div>
                            {text(
                                "storage.s3_endpoint",
                                t("Endpoint (R2 / custom)"),
                                {
                                    type: "url",
                                    placeholder:
                                        "https://<account>.r2.cloudflarestorage.com",
                                },
                            )}
                            {text("storage.s3_url", t("Public URL"), {
                                type: "url",
                                placeholder: "https://cdn.example.com",
                            })}
                        </>
                    )}
                </Card>
            )}

            {tab === "alerts" && (
                <Card
                    title={t("Alerts to the platform admin")}
                    description={t(
                        "A watchdog checks every minute: sites and API, WhatsApp engine, stuck queue, failed-job spikes, disk, numbers disconnected for long, backups and SSL. You get one message when a problem starts, reminders while it lasts, and one when it is resolved.",
                    )}
                    icon={Siren}
                    footer={
                        <div className="flex flex-wrap gap-2">
                            {save}
                            <Button type="button" variant="outline" asChild>
                                <Link href="/admin/admin-alerts">
                                    <Send />
                                    {t("Recipients, channels and test sends")}
                                </Link>
                            </Button>
                        </div>
                    }
                    onSubmit={submit}
                >
                    {toggle("alerts.enabled", t("Send alerts"))}
                    <p
                        className="text-sm text-muted-foreground"
                        data-test="alerts-module-link"
                    >
                        {t(
                            "Who gets alerts, on which channel (e-mail, WhatsApp, bell, push), quiet hours and the WhatsApp sender are set in",
                        )}{" "}
                        <Link
                            href="/admin/admin-alerts"
                            className="font-medium text-primary underline-offset-4 hover:underline"
                        >
                            {t("Admin alerts")}
                        </Link>
                        .
                    </p>
                    <div className="grid gap-5 sm:grid-cols-3">
                        {text(
                            "alerts.queue_stuck_jobs",
                            t("Queue stuck: jobs older than 5 min"),
                            { type: "number" },
                        )}
                        {text(
                            "alerts.failed_jobs_spike",
                            t("Failed jobs in 15 min"),
                            { type: "number" },
                        )}
                        {text("alerts.disk_pct", t("Disk use above (%)"), {
                            type: "number",
                        })}
                        {text("alerts.memory_pct", t("RAM use above (%)"), {
                            type: "number",
                        })}
                        {text(
                            "alerts.number_down_minutes",
                            t("Number disconnected for (minutes)"),
                            { type: "number" },
                        )}
                        {text(
                            "alerts.ssl_days",
                            t("SSL expires within (days)"),
                            { type: "number" },
                        )}
                        {text(
                            "alerts.remind_hours",
                            t("Remind every (hours, 0 = never)"),
                            { type: "number" },
                        )}
                    </div>
                    {text(
                        "alerts.extra_ssl_hosts",
                        t("Other domains to check SSL for"),
                        {
                            placeholder: "msgcrm.in",
                            hint: t(
                                "Comma separated. The app and API domains are always checked.",
                            ),
                        },
                    )}
                    <p className="text-xs text-muted-foreground">
                        {t(
                            "The watchdog runs on this server, so it cannot tell you when the whole server is down. Add a free external monitor for /health (see docs/MONITORING.md).",
                        )}
                    </p>
                    {(activeAlerts?.length ?? 0) > 0 && (
                        <ul
                            className="grid gap-1.5 border-t pt-3 text-sm"
                            data-test="alerts-list"
                        >
                            {activeAlerts!.map((a) => (
                                <li
                                    key={a.id}
                                    className="flex items-center justify-between gap-2"
                                >
                                    <span className="flex min-w-0 items-center gap-2">
                                        {a.status === "resolved" ? (
                                            <CheckCircle2 className="size-4 shrink-0 text-success" />
                                        ) : (
                                            <AlertTriangle
                                                className={
                                                    a.level === "critical"
                                                        ? "size-4 shrink-0 text-destructive-foreground"
                                                        : "size-4 shrink-0 text-warning"
                                                }
                                            />
                                        )}
                                        <span className="truncate">
                                            {a.title}
                                        </span>
                                    </span>
                                    <span className="shrink-0 text-xs text-muted-foreground">
                                        {a.status === "resolved"
                                            ? t("resolved")
                                            : t("active")}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            )}

            {tab === "marketing" && (
                <>
                    <Card
                        title={t("Lead form")}
                        description={t(
                            "Demo and partner requests from the marketing site arrive at POST /api/public/leads. Qualified leads become a contact and a deal in the workspace below.",
                        )}
                        icon={Megaphone}
                        footer={save}
                        onSubmit={submitFor("intake")}
                    >
                        {toggle("marketing.enabled", t("Accept leads"))}
                        {text(
                            "marketing.allowed_origins",
                            t("Allowed websites (CORS)"),
                            {
                                placeholder:
                                    "https://msgcrm.in, https://www.msgcrm.in",
                                hint: t(
                                    "Comma separated, https only. Browsers on other sites are refused.",
                                ),
                            },
                        )}
                        {select(
                            "marketing.workspace_id",
                            t("Workspace for contacts and deals"),
                            [
                                ["", t("None (store leads only)")],
                                ...(marketingWorkspaces ?? []).map(
                                    (w) =>
                                        [String(w.id), w.name] as [
                                            string,
                                            string,
                                        ],
                                ),
                            ],
                            t(
                                "Your own workspace. Pipelines are created there on the first lead if they don't exist.",
                            ),
                        )}
                        <div className="grid gap-5 sm:grid-cols-3">
                            {text(
                                "marketing.demo_pipeline",
                                t("Pipeline for demo requests"),
                            )}
                            {text(
                                "marketing.partner_pipeline",
                                t("Pipeline for partner leads"),
                            )}
                            {text("marketing.stage", t("Stage for new leads"))}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {t(
                                "Lead alerts (e-mail, WhatsApp, bell, push) and the daily not-fit summary are set in",
                            )}{" "}
                            <Link
                                href="/admin/admin-alerts?tab=events"
                                className="font-medium text-primary underline-offset-4 hover:underline"
                            >
                                {t("Admin alerts")}
                            </Link>
                            .
                        </p>
                    </Card>
                    <Card
                        title={t("Spam protection")}
                        icon={ShieldCheck}
                        footer={save}
                        onSubmit={submitFor("spam")}
                    >
                        {secret(
                            "marketing.turnstile_secret",
                            t("Cloudflare Turnstile secret key"),
                        )}
                        <p
                            className="-mt-2 text-xs text-muted-foreground"
                            data-test="turnstile-note"
                        >
                            {t(
                                "Add the site key on the website first, then save the secret here.",
                            )}{" "}
                            {t("Empty = the check is skipped.")}
                        </p>
                        <div className="grid gap-5 sm:grid-cols-3">
                            {text(
                                "marketing.limit_ip_hour",
                                t("Submissions per IP per hour"),
                                { type: "number" },
                            )}
                            {text(
                                "marketing.limit_contact_day",
                                t("Per phone / e-mail per day"),
                                { type: "number" },
                            )}
                            {text(
                                "marketing.dedupe_hours",
                                t(
                                    "Same phone again within (hours) = duplicate",
                                ),
                                { type: "number" },
                            )}
                        </div>
                        <Field
                            label={t("More blocked e-mail domains")}
                            error={err("marketing.disposable_domains")}
                            hint={t(
                                "One per line. About 70 throwaway providers (mailinator.com, yopmail.com…) are always blocked.",
                            )}
                        >
                            <Textarea
                                rows={3}
                                className="font-mono"
                                value={
                                    (v(
                                        "marketing.disposable_domains",
                                    ) as string) ?? ""
                                }
                                onChange={(e) =>
                                    set(
                                        "marketing.disposable_domains",
                                        e.target.value,
                                    )
                                }
                                placeholder="tempinbox.example"
                            />
                        </Field>
                    </Card>
                    <Card
                        title={t("Qualification rules")}
                        description={t(
                            'A lead matching any rule is saved as "Not a fit": kept for reports, no contact, deal or alert.',
                        )}
                        icon={Filter}
                        footer={save}
                        onSubmit={submitFor("qualify")}
                    >
                        {text(
                            "marketing.disqualify_business_types",
                            t("Business types that are not a fit"),
                            {
                                placeholder:
                                    "student, job_seeker, personal_use",
                                hint: t(
                                    "Comma separated, as the website sends them.",
                                ),
                            },
                        )}
                        <Field
                            label={t("Blocked words in the answers")}
                            error={err("marketing.disqualify_keywords")}
                            hint={t(
                                "One per line, whole words. Checked in the business name, message, city, interests and services.",
                            )}
                        >
                            <Textarea
                                rows={6}
                                value={
                                    (v(
                                        "marketing.disqualify_keywords",
                                    ) as string) ?? ""
                                }
                                onChange={(e) =>
                                    set(
                                        "marketing.disqualify_keywords",
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </Card>
                    <Card
                        title={t("Meta Conversions API")}
                        description={t(
                            "Server-side events to Meta: Lead and QualifiedLead for qualified leads (same event ID as the browser pixel, so Meta de-duplicates), LeadNotFit for not-fit leads, CompleteRegistration when the lead signs up and Purchase on their first payment.",
                        )}
                        icon={Bot}
                        footer={
                            <div className="flex flex-wrap gap-2">
                                {save}
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            "/admin/settings/marketing/test-capi",
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Send />
                                    {t("Send test event")}
                                </Button>
                            </div>
                        }
                        onSubmit={submitFor("capi")}
                    >
                        {toggle(
                            "marketing.capi_enabled",
                            t("Send events to Meta"),
                        )}
                        {String(
                            values["marketing.capi_test_code"] ?? "",
                        ).trim() === "" ? (
                            <div
                                className="flex items-center gap-2"
                                data-test="capi-mode"
                            >
                                <Badge className="bg-success/15 text-success hover:bg-success/15">
                                    {t("Live — real events count for ads")}
                                </Badge>
                            </div>
                        ) : (
                            <div
                                className="flex flex-wrap items-center gap-2 rounded-md border border-warning/40 bg-warning/10 p-2"
                                data-test="capi-mode"
                            >
                                <Badge className="bg-warning/25 font-semibold text-foreground hover:bg-warning/25">
                                    {t(
                                        "TEST MODE — events go only to Test events",
                                    )}
                                </Badge>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    data-test="clear-test-code"
                                    onClick={() =>
                                        router.post(
                                            "/admin/settings/marketing/clear-test-code",
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {t("Clear test code")}
                                </Button>
                            </div>
                        )}
                        <div className="grid gap-5 sm:grid-cols-2">
                            {text(
                                "marketing.pixel_id",
                                t("Pixel (dataset) ID"),
                                { placeholder: "123456789012345" },
                            )}
                            {secret("marketing.capi_token", t("Access token"))}
                            {text(
                                "marketing.capi_test_code",
                                t("Test event code (optional)"),
                                {
                                    placeholder: t("e.g. TEST12345"),
                                    hint: t(
                                        "While set, every event shows only under Test events in Events Manager. Clear it to go live.",
                                    ),
                                },
                            )}
                            {text(
                                "marketing.capi_version",
                                t("Graph API version"),
                                { placeholder: "v26.0" },
                            )}
                        </div>
                    </Card>
                </>
            )}

            {tab === "security" && (
                <Card
                    title={t("Security")}
                    icon={ShieldCheck}
                    footer={save}
                    onSubmit={submit}
                >
                    {toggle(
                        "security.force_admin_2fa",
                        t("Force two-factor authentication for admins"),
                        t(
                            "Admins without 2FA are sent to set it up before using the admin panel.",
                        ),
                    )}
                    <div className="grid gap-5 sm:grid-cols-3">
                        {text(
                            "security.session_lifetime",
                            t("Session lifetime (minutes)"),
                            { type: "number" },
                        )}
                        {text(
                            "security.login_attempts_per_email",
                            t("Login attempts per minute (per email)"),
                            { type: "number" },
                        )}
                        {text(
                            "security.login_attempts_per_ip",
                            t("Login attempts per minute (per IP)"),
                            { type: "number" },
                        )}
                    </div>
                    {toggle(
                        "security.turnstile_enabled",
                        t("Cloudflare Turnstile on sign-in forms"),
                        t(
                            "Login, sign-up and forgot password on this domain ask for the Turnstile check (uses the Turnstile secret under Marketing). Partner domains skip it and rely on the limits.",
                        ),
                    )}
                    <div className="grid gap-5 sm:grid-cols-3">
                        {text(
                            "security.turnstile_site_key",
                            t("Turnstile site key"),
                            { placeholder: "0x4AAAA…" },
                        )}
                        {text(
                            "security.reset_per_email_hour",
                            t("Reset links per email per hour"),
                            { type: "number" },
                        )}
                        {text(
                            "security.reset_per_ip_hour",
                            t("Reset links per IP per hour"),
                            { type: "number" },
                        )}
                        {text(
                            "security.lockout_attempts",
                            t("Wrong passwords before lockout"),
                            { type: "number" },
                        )}
                        {text(
                            "security.lockout_minutes",
                            t("Lockout (minutes, per account and IP)"),
                            { type: "number" },
                        )}
                        {text(
                            "security.signups_per_ip_day",
                            t("Sign-ups per IP per day"),
                            { type: "number" },
                        )}
                        {text(
                            "security.attack_threshold",
                            t("Attack alert: blocked attempts in 10 minutes"),
                            { type: "number" },
                        )}
                    </div>
                    <Field
                        label={t("Admin IP allowlist (optional)")}
                        error={err("security.admin_ip_allowlist")}
                        hint={t(
                            "One IP or CIDR per line. Empty = any IP. Your IP: :ip",
                            { ip: yourIp },
                        )}
                    >
                        <Textarea
                            rows={3}
                            className="font-mono"
                            value={
                                (v("security.admin_ip_allowlist") as string) ??
                                ""
                            }
                            onChange={(e) =>
                                set(
                                    "security.admin_ip_allowlist",
                                    e.target.value,
                                )
                            }
                            placeholder={"203.0.113.4\n198.51.100.0/24"}
                        />
                    </Field>
                </Card>
            )}

            {tab === "maintenance" && (
                <Card
                    title={t("Maintenance mode")}
                    description={t(
                        "Customers and resellers see a maintenance page. Super admins can still sign in and use everything.",
                    )}
                    icon={Wrench}
                    footer={save}
                    onSubmit={submit}
                >
                    {toggle("maintenance.enabled", t("Maintenance mode on"))}
                    <Field
                        label={t("Message")}
                        error={err("maintenance.message")}
                    >
                        <Textarea
                            rows={3}
                            value={(v("maintenance.message") as string) ?? ""}
                            onChange={(e) =>
                                set("maintenance.message", e.target.value)
                            }
                            placeholder={t(
                                "We are upgrading the platform and will be back by 11:00 IST.",
                            )}
                        />
                    </Field>
                    {!!v("maintenance.enabled") && (
                        <p className="flex items-center gap-2 text-sm text-warning">
                            <AlertTriangle className="size-4" />
                            {t("Maintenance mode is on.")}
                        </p>
                    )}
                </Card>
            )}
        </div>
    );
}

function TestMailCard() {
    const { t } = useTrans();
    const { auth, once } = usePage().props;
    const [to, setTo] = useState(auth.user.email);
    const [sending, setSending] = useState(false);
    const result = once?.mailTest;

    return (
        <Card
            title={t("Send test email")}
            description={t(
                "Uses the saved settings. Save first if you changed anything.",
            )}
            icon={Send}
        >
            <div className="flex flex-col gap-2 sm:flex-row">
                <Input
                    type="email"
                    value={to}
                    onChange={(e) => setTo(e.target.value)}
                    aria-label={t("Recipient")}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={sending}
                    onClick={() => {
                        setSending(true);
                        router.post(
                            "/admin/settings/email/test",
                            { to },
                            {
                                preserveScroll: true,
                                onFinish: () => setSending(false),
                            },
                        );
                    }}
                >
                    {sending ? <Spinner /> : <Send />}
                    {t("Send test email")}
                </Button>
            </div>
            {result && (
                <div
                    role="status"
                    className={cn(
                        "flex gap-3 rounded-xl border p-3 text-sm",
                        result.ok
                            ? "border-[color-mix(in_oklab,var(--success)_35%,transparent)] bg-[color-mix(in_oklab,var(--success)_10%,transparent)]"
                            : "border-[color-mix(in_oklab,var(--destructive)_35%,transparent)] bg-[color-mix(in_oklab,var(--destructive)_10%,transparent)]",
                    )}
                >
                    {result.ok ? (
                        <CheckCircle2 className="size-4 shrink-0 text-success" />
                    ) : (
                        <XCircle className="size-4 shrink-0 text-destructive-foreground" />
                    )}
                    <div className="grid min-w-0 gap-1">
                        <span className="font-medium">
                            {result.ok
                                ? t("Test email sent")
                                : t("Sending failed")}
                        </span>
                        <span
                            className={cn(
                                "break-words",
                                !result.ok && "font-mono text-xs",
                            )}
                        >
                            {result.message}
                        </span>
                    </div>
                </div>
            )}
        </Card>
    );
}

function TemplatesTab({ values, templates }: Props) {
    const { t } = useTrans();
    const initial: Record<string, string> = Object.fromEntries(
        Object.entries(values).map(([k, v]) => [f(k), (v as string) ?? ""]),
    );
    const form = useForm<Record<string, string>>(initial);
    const [active, setActive] = useState(templates[0]?.name ?? "");
    const [preview, setPreview] = useState<{
        subject: string;
        html: string;
    } | null>(null);
    const [loading, setLoading] = useState(false);
    const bodyRef = useRef<HTMLTextAreaElement>(null);
    const tpl = templates.find((x) => x.name === active)!;
    const key = (part: string) => f(`templates.${active}.${part}`);

    const insert = (variable: string) => {
        const el = bodyRef.current;
        const token = `{{${variable}}}`;
        const value = form.data[key("body")] ?? "";
        const pos = el?.selectionStart ?? value.length;
        form.setData(
            key("body"),
            value.slice(0, pos) + token + value.slice(el?.selectionEnd ?? pos),
        );
        requestAnimationFrame(() => el?.focus());
    };

    const runPreview = async () => {
        setLoading(true);
        const xsrf = decodeURIComponent(
            document.cookie
                .split("; ")
                .find((c) => c.startsWith("XSRF-TOKEN="))
                ?.split("=")[1] ?? "",
        );
        const res = await fetch("/admin/settings/templates/preview", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-XSRF-TOKEN": xsrf,
            },
            body: JSON.stringify({
                name: active,
                subject: form.data[key("subject")],
                body: form.data[key("body")],
                action: form.data[key("action")] || null,
            }),
            credentials: "same-origin",
        });
        setLoading(false);
        setPreview(res.ok ? await res.json() : null);
    };

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post("/admin/settings/templates", {
                    preserveScroll: true,
                });
            }}
            className="grid gap-6 xl:grid-cols-[14rem_1fr]"
        >
            <div className="flex gap-1 overflow-x-auto xl:flex-col">
                {templates.map((x) => (
                    <button
                        key={x.name}
                        type="button"
                        onClick={() => {
                            setActive(x.name);
                            setPreview(null);
                        }}
                        className={cn(
                            "shrink-0 rounded-xl px-3 py-2 text-left text-sm whitespace-nowrap hover:bg-accent",
                            active === x.name && "bg-accent font-medium",
                        )}
                    >
                        {t(x.label)}
                    </button>
                ))}
            </div>
            <div className="grid gap-6">
                <Card
                    title={t(tpl.label)}
                    icon={Mail}
                    footer={
                        <>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() =>
                                    form.setData((d) => ({
                                        ...d,
                                        [key("subject")]: tpl.defaults.subject,
                                        [key("body")]: tpl.defaults.body,
                                        [key("action")]:
                                            tpl.defaults.action ?? "",
                                    }))
                                }
                            >
                                <RotateCcw />
                                {t("Reset to default")}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={runPreview}
                                disabled={loading}
                            >
                                {loading ? <Spinner /> : <Eye />}
                                {t("Preview")}
                            </Button>
                            <Button
                                type="submit"
                                variant="gradient"
                                disabled={form.processing}
                            >
                                {form.processing && <Spinner />}
                                {t("Save templates")}
                            </Button>
                        </>
                    }
                >
                    <Field
                        label={t("Subject")}
                        error={form.errors[key("subject")]}
                    >
                        <Input
                            value={form.data[key("subject")] ?? ""}
                            onChange={(e) =>
                                form.setData(key("subject"), e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t("Body (Markdown)")}
                        error={form.errors[key("body")]}
                    >
                        <Textarea
                            ref={bodyRef}
                            rows={9}
                            className="font-mono text-[13px]"
                            value={form.data[key("body")] ?? ""}
                            onChange={(e) =>
                                form.setData(key("body"), e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t("Button label")}
                        hint={t(
                            "Shown when the email has a link. Empty = no button.",
                        )}
                        error={form.errors[key("action")]}
                    >
                        <Input
                            value={form.data[key("action")] ?? ""}
                            onChange={(e) =>
                                form.setData(key("action"), e.target.value)
                            }
                        />
                    </Field>
                    <div className="grid gap-2">
                        <span className="text-xs font-medium text-muted-foreground">
                            {t("Variables (click to insert)")}
                        </span>
                        <div className="flex flex-wrap gap-1.5">
                            {tpl.vars.map((variable) => (
                                <button
                                    key={variable}
                                    type="button"
                                    onClick={() => insert(variable)}
                                    className="rounded-full border bg-surface-2 px-2.5 py-1 font-mono text-xs hover:border-[color-mix(in_oklab,var(--primary)_45%,transparent)]"
                                >
                                    {`{{${variable}}}`}
                                </button>
                            ))}
                        </div>
                    </div>
                </Card>
                {preview && (
                    <Card
                        title={t("Preview")}
                        description={preview.subject}
                        icon={Eye}
                    >
                        <iframe
                            title={t("Email preview")}
                            srcDoc={preview.html}
                            className="h-[520px] w-full rounded-xl border bg-white"
                            sandbox=""
                        />
                        <Badge variant="muted" className="w-fit">
                            {t("Sample data")}
                        </Badge>
                    </Card>
                )}
            </div>
        </form>
    );
}

AdminSettings.layout = {
    breadcrumbs: [{ title: "Settings", href: "/admin/settings" }],
};
