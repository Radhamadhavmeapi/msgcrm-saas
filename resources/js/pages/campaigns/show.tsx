import { Dismissible } from "@/components/dismiss-button";
import { Head, Link, router, usePage } from "@inertiajs/react";
import {
    ArrowLeft,
    Ban,
    Copy,
    Download,
    Megaphone,
    MoreHorizontal,
    Paperclip,
    Pause,
    Play,
    RotateCcw,
    Trash2,
} from "lucide-react";
import {
    CampaignProgress,
    CampaignStatus,
} from "@/components/campaigns/campaign-status";
import { relativeTime } from "@/components/numbers/number-card";
import {
    SafetyLevel,
    SafetyPausedBanner,
    SafetyResumeButton,
} from "@/components/numbers/safety-shield";
import type { NumberSafety } from "@/components/numbers/safety-shield";
import { PageBody, PageHeader } from "@/components/page-header";
import { Pagination } from "@/components/pagination";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { DataTable } from "@/components/ui/data-table";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { FilterChips } from "@/components/ui/filter-chips";
import type { CampaignCard } from "@/hooks/use-campaign-live";
import { useCampaignsLive } from "@/hooks/use-campaign-live";
import { DetailList } from "@/components/ui/detail-list";
import { useTrans } from "@/hooks/use-trans";
import { formatPhone } from "@/lib/phone";
import type { CurrentWorkspace, Paginated } from "@/types";

type Detail = CampaignCard & {
    settings: Record<string, any>;
    template: { id: number; name: string } | null;
    content: { text?: string } | null;
    variants: { key: string; template: string; weight: number }[];
    steps: { position: number; delay_minutes: number; template: string }[];
    numbers: {
        id: number;
        name: string | null;
        phone: string | null;
        status: string;
        safety?: NumberSafety;
    }[];
    safety_pause: string | null;
    hold?: { reason: string; resume_at: string | null; action: string | null } | null;
    creator: string | null;
    /** Recipients that got the text without the file (the owner may send them the file once). */
    attachment_resend?: { count: number; file: string; kind: string; running: boolean } | null;
};
type Recipient = {
    id: number;
    phone: string;
    name: string | null;
    contact_id: number | null;
    variant: string | null;
    status: string;
    error: string | null;
    step: number;
    number: string | null;
    sent_at: string | null;
    next_at: string | null;
};
type Breakdown = {
    sent: number;
    delivered: number;
    read: number;
    replied: number;
};

type Props = {
    campaign: Detail;
    perNumber: (Breakdown & {
        id: number;
        name: string | null;
        phone: string | null;
    })[];
    perVariant: (Breakdown & {
        variant: string;
        total: number;
        failed: number;
    })[];
    recipients: Paginated<Recipient>;
    statusCounts: Record<string, number>;
    filter: string | null;
    canManage: boolean;
};

const pct = (a: number, b: number) =>
    b ? `${Math.round((a / b) * 100)}%` : "—";

/** Why the campaign is not sending right now and when it continues: never a silent "Pending". */
function HoldBanner({ hold }: { hold: { reason: string; resume_at: string | null; action: string | null } }) {
    const { t, locale } = useTrans();
    const when = hold.resume_at ? new Date(hold.resume_at).toLocaleString(locale === "hi" ? "hi-IN" : "en-IN", { weekday: "short", day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" }) : null;
    const text: Record<string, string> = {
        outside_window: t("Outside your sending hours."),
        daily_limit: t("Your daily limit is reached on every number in this campaign."),
        batch_pause: t("Short break between batches (pacing)."),
        waiting_for_number: t("No number in this campaign is connected."),
        throttled: t("Sending is slowed down by the platform for this hour."),
        scheduled: t("Scheduled."),
        number_safety: t("Paused by auto-pause (Safety Shield)."),
        number_disconnected: t("A number in this campaign disconnected."),
        plan_limit: t("Monthly message limit reached."),
        plan_expired: t("Plan expired."),
        sending_suspended: t("Sending is suspended for this workspace."),
        paused_by_user: t("Paused by you."),
    };
    const next =
        when
            ? t("Continues automatically at :time.", { time: when })
            : hold.action === "reconnect"
              ? t("Continues when the number is connected again.")
              : hold.action === "billing"
                ? t("Continues after you renew or upgrade.")
                : t("Press Resume to continue.");

    return (
        <p className="flex items-start gap-2 rounded-xl border border-[color-mix(in_oklab,var(--warning)_45%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)] py-3 pr-10 pl-4 text-sm" role="status" data-test="campaign-hold">
            <span className="font-medium">{text[hold.reason] ?? hold.reason}</span>
            <span>{next}</span>
        </p>
    );
}

export default function CampaignShow({
    campaign,
    perNumber,
    perVariant,
    recipients,
    statusCounts,
    filter,
    canManage,
}: Props) {
    const { t, locale } = useTrans();
    const workspace = usePage().props.workspace as CurrentWorkspace | undefined;
    const [c] = useCampaignsLive(
        workspace?.id,
        [campaign],
        ["campaign", "perNumber", "perVariant", "statusCounts", "recipients"],
    );
    const act = (a: string) =>
        router.post(`/campaigns/${c.id}/${a}`, {}, { preserveScroll: true });
    const statusLabel: Record<string, string> = {
        pending: t("Pending"),
        sending: t("Sending"),
        waiting: t("Waiting"),
        sent: t("Sent"),
        delivered: t("Delivered"),
        read: t("Read"),
        replied: t("Replied"),
        failed: t("Failed"),
        skipped: t("Skipped"),
    };
    const errorLabel: Record<string, string> = {
        opted_out: t("Opted out"),
        cancelled: t("Cancelled"),
    };
    const isQuick = c.kind === "quick";
    const s = campaign.settings;

    return (
        <>
            <Head title={c.name} />
            <PageBody>
                <Link
                    href={isQuick ? "/quick-send" : "/campaigns"}
                    className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    {isQuick ? t("Quick Send") : t("Campaigns")}
                </Link>
                <PageHeader
                    icon={Megaphone}
                    tone="rose"
                    title={c.name}
                    description={<CampaignStatus c={c} />}
                    stats={[
                        {
                            label: t("Sent"),
                            value: `${c.sent.toLocaleString()} / ${c.total.toLocaleString()}`,
                        },
                        {
                            label: t("Delivered"),
                            value: pct(c.delivered, c.sent),
                            hint: c.delivered.toLocaleString(),
                        },
                        {
                            label: t("Read"),
                            value: pct(c.read, c.sent),
                            hint: c.read.toLocaleString(),
                        },
                        {
                            label: t("Replied"),
                            value: pct(c.replied, c.sent),
                            hint: c.replied.toLocaleString(),
                        },
                    ]}
                    actions={
                        <>
                            {(canManage || isQuick) &&
                                (c.status === "running" ||
                                    c.status === "scheduled") && (
                                    <Button
                                        variant="outline"
                                        onClick={() => act("pause")}
                                    >
                                        <Pause />
                                        {t("Pause")}
                                    </Button>
                                )}
                            {(canManage || isQuick) &&
                                c.status === "paused" &&
                                campaign.safety_pause && (
                                    <SafetyResumeButton
                                        url={`/campaigns/${c.id}/resume`}
                                        size="default"
                                    />
                                )}
                            {(canManage || isQuick) &&
                                c.status === "paused" &&
                                !campaign.safety_pause && (
                                    <Button
                                        variant="gradient"
                                        onClick={() => act("resume")}
                                    >
                                        <Play />
                                        {t("Resume")}
                                    </Button>
                                )}
                            {canManage && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            aria-label={t("More actions")}
                                        >
                                            <MoreHorizontal />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        {c.failed > 0 && (
                                            <DropdownMenuItem
                                                onSelect={() => act("retry")}
                                            >
                                                <RotateCcw className="mr-2" />
                                                {t("Retry :count failed", {
                                                    count: c.failed,
                                                })}
                                            </DropdownMenuItem>
                                        )}
                                        {!isQuick && (
                                            <DropdownMenuItem asChild>
                                                <Link
                                                    href={`/campaigns/create?from=${c.id}`}
                                                >
                                                    <Copy className="mr-2" />
                                                    {t("Duplicate")}
                                                </Link>
                                            </DropdownMenuItem>
                                        )}
                                        <DropdownMenuItem asChild>
                                            <a
                                                href={`/campaigns/${c.id}/export?format=csv`}
                                            >
                                                <Download className="mr-2" />
                                                {t("Export report (CSV)")}
                                            </a>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem asChild>
                                            <a
                                                href={`/campaigns/${c.id}/export?format=xlsx`}
                                                data-test="campaign-export-xlsx"
                                            >
                                                <Download className="mr-2" />
                                                {t(
                                                    "Export report (Excel, with summary)",
                                                )}
                                            </a>
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        {[
                                            "scheduled",
                                            "running",
                                            "paused",
                                        ].includes(c.status) ? (
                                            <DropdownMenuItem
                                                className="text-destructive-foreground"
                                                onSelect={() =>
                                                    confirm(
                                                        t(
                                                            "Cancel this campaign? Pending messages will not be sent.",
                                                        ),
                                                    ) && act("cancel")
                                                }
                                            >
                                                <Ban className="mr-2" />
                                                {t("Cancel campaign")}
                                            </DropdownMenuItem>
                                        ) : (
                                            <DropdownMenuItem
                                                className="text-destructive-foreground"
                                                onSelect={() =>
                                                    confirm(
                                                        t(
                                                            "Delete this campaign and its report?",
                                                        ),
                                                    ) &&
                                                    router.delete(
                                                        `/campaigns/${c.id}`,
                                                    )
                                                }
                                            >
                                                <Trash2 className="mr-2" />
                                                {t("Delete")}
                                            </DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </>
                    }
                />

                <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                    <CampaignProgress c={c} className="[&>div]:h-3" />
                    <div className="flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground">
                        <span className="flex items-center gap-1.5">
                            <span className="size-2 rounded-full bg-[var(--tile-sky)]" />
                            {t("Read")} {c.read}
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className="size-2 rounded-full bg-brand-gradient" />
                            {t("Sent")} {c.sent - c.read}
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className="size-2 rounded-full bg-destructive" />
                            {t("Failed")} {c.failed}
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className="size-2 rounded-full bg-muted-foreground/40" />
                            {t("Skipped")} {c.skipped}
                        </span>
                        <span className="ml-auto">
                            {t(":n waiting", { n: c.pending })}
                        </span>
                    </div>
                </section>

                {campaign.hold && !(c.status === "paused" && campaign.safety_pause) && (
                    <Dismissible id={`hold:${c.id}:${campaign.hold.reason}:${(campaign.hold.resume_at ?? "").slice(0, 13)}`}>
                        <HoldBanner hold={campaign.hold} />
                    </Dismissible>
                )}
                {campaign.attachment_resend && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-[color-mix(in_oklab,var(--warning)_45%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)] px-4 py-3 text-sm" role="status" data-test="attachment-resend">
                        <Paperclip className="size-4 shrink-0 text-warning" />
                        <span className="min-w-0 flex-1">
                            {t(":count recipients got the text without the attachment (:file).", { count: campaign.attachment_resend.count, file: campaign.attachment_resend.file })}{" "}
                            <span className="text-muted-foreground">{t("Nothing is resent unless you choose to.")}</span>
                        </span>
                        {campaign.attachment_resend.running ? (
                            <Badge variant="outline">{t("Sending the attachment…")}</Badge>
                        ) : (
                            (canManage || isQuick) && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    data-test="attachment-resend-button"
                                    onClick={() =>
                                        confirm(t("Send :file to :count recipients who got the text only? Each gets only the file, once, one by one.", { file: campaign.attachment_resend!.file, count: campaign.attachment_resend!.count })) &&
                                        router.post(`/campaigns/${c.id}/resend-attachment`, {}, { preserveScroll: true })
                                    }
                                >
                                    {t("Resend attachment to recipients who got text only")}
                                </Button>
                            )
                        )}
                    </div>
                )}
                {c.status === "paused" && campaign.safety_pause && (
                    <Dismissible id={`safety:${c.id}:${campaign.safety_pause.slice(0, 40).replace(/[^A-Za-z0-9]/g, "")}`}>
                    <SafetyPausedBanner
                        reason={`${campaign.safety_pause} ${t("Its messages stay on their own numbers; nothing is moved to the others.")}`}
                    />
                    </Dismissible>
                )}
                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="grid min-w-0 content-start gap-3 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft">
                        <h2 className="font-medium">{t("Setup")}</h2>
                        <DetailList
                            items={[
                                campaign.template
                                    ? {
                                          label: t("Template"),
                                          value: campaign.template.name,
                                      }
                                    : {
                                          label: t("Message"),
                                          value:
                                              campaign.content?.text?.trim() ||
                                              "—",
                                          wrap: true,
                                      },
                                {
                                    label: t("Numbers"),
                                    value: campaign.numbers.length ? (
                                        <span className="grid gap-1">
                                            {campaign.numbers.map((n) => (
                                                <span
                                                    key={n.id}
                                                    className="flex flex-wrap items-center gap-2"
                                                >
                                                    {n.name ||
                                                        (n.phone
                                                            ? formatPhone(
                                                                  n.phone,
                                                              )
                                                            : "#")}
                                                    <SafetyLevel
                                                        safety={n.safety}
                                                        withLimit
                                                    />
                                                </span>
                                            ))}
                                        </span>
                                    ) : (
                                        "—"
                                    ),
                                },
                                {
                                    label: t("Gap"),
                                    value: t(":min–:max seconds", {
                                        min: s.min_delay,
                                        max: s.max_delay,
                                    }),
                                },
                                {
                                    label: t("Batch pause"),
                                    value: s.batch_size
                                        ? t(":pause min after every :batch", {
                                              pause: s.batch_pause,
                                              batch: s.batch_size,
                                          })
                                        : t("None"),
                                },
                                {
                                    label: t("Send window"),
                                    value: s.window_start
                                        ? `${s.window_start}–${s.window_end} (${s.timezone})`
                                        : t("Any time"),
                                },
                                {
                                    label: t("Started"),
                                    value:
                                        (c.started_at
                                            ? relativeTime(c.started_at, locale)
                                            : c.scheduled_at
                                              ? t("scheduled :when", {
                                                    when:
                                                        relativeTime(
                                                            c.scheduled_at,
                                                            locale,
                                                        ) ?? "",
                                                })
                                              : null) ?? "—",
                                },
                                {
                                    label: t("Created by"),
                                    value: campaign.creator ?? "—",
                                },
                            ]}
                        />
                        {campaign.steps.length > 0 && (
                            <ol className="mt-2 grid gap-1.5 border-t pt-3">
                                {campaign.steps.map((st) => (
                                    <li
                                        key={st.position}
                                        className="flex min-w-0 justify-between gap-2 text-xs"
                                    >
                                        <span
                                            className="min-w-0 truncate"
                                            title={st.template}
                                        >
                                            {t("Step :n: :name", {
                                                n: st.position + 1,
                                                name: st.template,
                                            })}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {st.delay_minutes >= 1440
                                                ? t("+:n days", {
                                                      n:
                                                          st.delay_minutes /
                                                          1440,
                                                  })
                                                : t("+:n hours", {
                                                      n:
                                                          Math.round(
                                                              (st.delay_minutes /
                                                                  60) *
                                                                  10,
                                                          ) / 10,
                                                  })}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>

                    <section className="grid min-w-0 content-start gap-3 overflow-x-auto rounded-2xl border bg-card/80 p-5 shadow-soft lg:col-span-2">
                        <h2 className="font-medium">{t("By number")}</h2>
                        {perNumber.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t("Nothing sent yet.")}
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-xs text-muted-foreground">
                                    <tr>
                                        <th className="pb-2 text-left font-medium">
                                            {t("Number")}
                                        </th>
                                        <th className="pb-2 text-right font-medium">
                                            {t("Sent")}
                                        </th>
                                        <th className="pb-2 text-right font-medium">
                                            {t("Delivered")}
                                        </th>
                                        <th className="pb-2 text-right font-medium">
                                            {t("Read")}
                                        </th>
                                        <th className="pb-2 text-right font-medium">
                                            {t("Replied")}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="tabular">
                                    {perNumber.map((n) => (
                                        <tr key={n.id} className="border-t">
                                            <td className="py-2">
                                                {n.name ||
                                                    (n.phone
                                                        ? formatPhone(n.phone)
                                                        : "#" + n.id)}
                                            </td>
                                            <td className="py-2 text-right">
                                                {n.sent}
                                            </td>
                                            <td className="py-2 text-right">
                                                {pct(n.delivered, n.sent)}
                                            </td>
                                            <td className="py-2 text-right">
                                                {pct(n.read, n.sent)}
                                            </td>
                                            <td className="py-2 text-right">
                                                {pct(n.replied, n.sent)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        {perVariant.length > 1 && (
                            <>
                                <h2 className="mt-3 font-medium">
                                    {t("A/B results")}
                                </h2>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {perVariant.map((v) => {
                                        const meta = campaign.variants.find(
                                            (x) => x.key === v.variant,
                                        );
                                        const best = Math.max(
                                            ...perVariant.map((x) =>
                                                x.sent ? x.replied / x.sent : 0,
                                            ),
                                        );
                                        const mine = v.sent
                                            ? v.replied / v.sent
                                            : 0;

                                        return (
                                            <div
                                                key={v.variant}
                                                className="rounded-xl border p-4"
                                            >
                                                <p className="flex items-center justify-between gap-2 text-sm font-medium">
                                                    <span>
                                                        {t("Variant :v", {
                                                            v: v.variant,
                                                        })}{" "}
                                                        · {meta?.template}
                                                    </span>
                                                    {v.sent > 0 &&
                                                        mine === best &&
                                                        best > 0 && (
                                                            <Badge variant="brand">
                                                                {t("Leading")}
                                                            </Badge>
                                                        )}
                                                </p>
                                                <p className="mt-2 grid grid-cols-3 text-center text-xs text-muted-foreground">
                                                    <span>
                                                        <b className="block text-base text-foreground tabular">
                                                            {v.sent}
                                                        </b>
                                                        {t("sent")}
                                                    </span>
                                                    <span>
                                                        <b className="block text-base text-foreground tabular">
                                                            {pct(
                                                                v.read,
                                                                v.sent,
                                                            )}
                                                        </b>
                                                        {t("read")}
                                                    </span>
                                                    <span>
                                                        <b className="block text-base text-foreground tabular">
                                                            {pct(
                                                                v.replied,
                                                                v.sent,
                                                            )}
                                                        </b>
                                                        {t("replied")}
                                                    </span>
                                                </p>
                                            </div>
                                        );
                                    })}
                                </div>
                            </>
                        )}
                    </section>
                </div>

                <section className="grid gap-3">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h2 className="font-medium">{t("Recipients")}</h2>
                        <FilterChips
                            label={t("Filter by status")}
                            value={filter}
                            onChange={(status) =>
                                router.get(
                                    `/campaigns/${c.id}`,
                                    status ? { status } : {},
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                        replace: true,
                                    },
                                )
                            }
                            chips={[
                                { value: null, label: t("All") },
                                ...Object.entries(statusCounts).map(
                                    ([k, n]) => ({
                                        value: k,
                                        label: statusLabel[k] ?? k,
                                        count: n,
                                    }),
                                ),
                            ]}
                        />
                    </div>
                    <DataTable
                        label={t("Recipients")}
                        rows={recipients.data}
                        columns={[
                            {
                                key: "who",
                                header: t("Recipient"),
                                cell: (r) =>
                                    r.contact_id ? (
                                        <Link
                                            href={`/contacts/${r.contact_id}`}
                                            className="grid hover:underline"
                                        >
                                            <span className="font-medium">
                                                {r.name || t("Unnamed")}
                                            </span>
                                            <span className="text-xs text-muted-foreground tabular">
                                                {formatPhone(r.phone)}
                                            </span>
                                        </Link>
                                    ) : (
                                        <span className="tabular">
                                            {formatPhone(r.phone)}
                                        </span>
                                    ),
                            },
                            ...(campaign.variants.length > 0
                                ? [
                                      {
                                          key: "variant",
                                          header: t("Variant"),
                                          cell: (r: Recipient) =>
                                              r.variant ?? "—",
                                      },
                                  ]
                                : []),
                            {
                                key: "status",
                                header: t("Status"),
                                cell: (r) => (
                                    <span className="inline-flex flex-wrap items-center gap-1.5">
                                        <Badge
                                            variant={
                                                r.status === "failed"
                                                    ? "destructive"
                                                    : [
                                                            "read",
                                                            "replied",
                                                        ].includes(r.status)
                                                      ? "brand"
                                                      : "outline"
                                            }
                                        >
                                            {statusLabel[r.status] ?? r.status}
                                        </Badge>
                                        {r.error && (
                                            <span className="text-xs text-muted-foreground">
                                                {errorLabel[r.error] ?? r.error}
                                            </span>
                                        )}
                                        {r.status === "waiting" &&
                                            r.next_at && (
                                                <span className="text-xs text-muted-foreground">
                                                    {t("next :when", {
                                                        when:
                                                            relativeTime(
                                                                r.next_at,
                                                                locale,
                                                            ) ?? "",
                                                    })}
                                                </span>
                                            )}
                                    </span>
                                ),
                            },
                            {
                                key: "number",
                                header: t("From"),
                                cell: (r) => r.number ?? "—",
                            },
                            {
                                key: "sent",
                                header: t("Sent"),
                                cell: (r) => (
                                    <span className="text-xs text-muted-foreground">
                                        {relativeTime(r.sent_at, locale) ?? "—"}
                                    </span>
                                ),
                            },
                        ]}
                    />
                    <Pagination page={recipients} />
                </section>
            </PageBody>
        </>
    );
}

CampaignShow.layout = ({ campaign }: Props) => ({
    breadcrumbs: [
        campaign.kind === "quick"
            ? { title: "Quick Send", href: "/quick-send" }
            : { title: "Campaigns", href: "/campaigns" },
        { title: campaign.name, href: `/campaigns/${campaign.id}`, raw: true },
    ],
});
