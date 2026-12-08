import { Head, Link, router, useForm } from "@inertiajs/react";
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Loader2,
    Upload,
} from "lucide-react";
import type { FormEvent } from "react";
import { useEffect, useRef, useState } from "react";
import { ContactsNav } from "@/components/contacts/contacts-nav";
import { TagPill } from "@/components/contacts/tag-pill";
import InputError from "@/components/input-error";
import { relativeTime } from "@/components/numbers/number-card";
import { PageBody, PageHeader } from "@/components/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { Stepper } from "@/components/ui/stepper";
import { useTrans } from "@/hooks/use-trans";
import { cn } from "@/lib/utils";
import type { TagRef } from "@/types/contacts";

type ImportCard = {
    id: number;
    name: string;
    status: "pending" | "queued" | "processing" | "done" | "failed";
    total: number;
    processed: number;
    created: number;
    updated: number;
    skipped: number;
    failed: number;
    has_errors: boolean;
    message: string | null;
    created_at: string;
    finished_at: string | null;
};

type Current = ImportCard & {
    headers: string[];
    sample: string[][];
    suggested: string[];
};

type Props = {
    imports: ImportCard[];
    current: Current | null;
    fields?: { key: string; label: string }[];
    tags?: TagRef[];
};

function UploadStep() {
    const { t } = useTrans();
    const form = useForm<{ file: File | null }>({ file: null });
    const [drag, setDrag] = useState(false);
    const input = useRef<HTMLInputElement>(null);

    const pick = (f: File | undefined) => {
        if (f) {
            form.setData("file", f);
        }
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post("/contacts/import", { forceFormData: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-4">
            <label
                onDragOver={(e) => {
                    e.preventDefault();
                    setDrag(true);
                }}
                onDragLeave={() => setDrag(false)}
                onDrop={(e) => {
                    e.preventDefault();
                    setDrag(false);
                    pick(e.dataTransfer.files[0]);
                }}
                className={cn(
                    "flex cursor-pointer flex-col items-center justify-center gap-3 rounded-2xl border-2 border-dashed bg-surface/40 px-6 py-12 text-center transition-colors hover:bg-accent/50",
                    drag &&
                        "border-[color-mix(in_oklab,var(--primary)_60%,transparent)] bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]",
                )}
            >
                <span className="flex size-12 items-center justify-center rounded-2xl bg-brand-gradient text-primary-foreground">
                    <FileSpreadsheet className="size-6" />
                </span>
                <span className="font-medium">
                    {form.data.file
                        ? form.data.file.name
                        : t(
                              "Drop a CSV or Excel file here, or click to choose",
                          )}
                </span>
                <span className="text-xs text-muted-foreground">
                    {t(
                        "First row = column headings. Up to 20 MB (about 200,000 rows).",
                    )}
                </span>
                <input
                    ref={input}
                    type="file"
                    accept=".csv,.txt,.xlsx"
                    className="sr-only"
                    onChange={(e) => pick(e.target.files?.[0])}
                />
            </label>
            <InputError message={form.errors.file} />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <a
                    href="/contacts/import/sample"
                    className="inline-flex items-center gap-1 text-sm text-brand hover:underline"
                >
                    <Download className="size-3.5" />
                    {t("Download a sample file")}
                </a>
                <Button
                    type="submit"
                    variant="gradient"
                    disabled={!form.data.file || form.processing}
                >
                    {form.processing ? <Spinner /> : <Upload />}
                    {t("Upload and map columns")}
                </Button>
            </div>
        </form>
    );
}

function MapStep({
    current,
    fields,
    tags,
}: {
    current: Current;
    fields: { key: string; label: string }[];
    tags: TagRef[];
}) {
    const { t } = useTrans();
    const form = useForm({
        mapping: current.suggested,
        duplicates: "fill",
        tag_ids: [] as number[],
        opt_in: false,
        consent: false,
    });
    const targets = [
        { value: "skip", label: t("Don't import") },
        { value: "phone", label: t("Phone number") },
        { value: "name", label: t("Name") },
        { value: "email", label: t("Email") },
        { value: "company", label: t("Company") },
        { value: "tags", label: t("Tags (comma or ; separated)") },
        { value: "stage", label: t("Stage") },
        ...fields.map((f) => ({ value: `field:${f.key}`, label: f.label })),
    ];
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/contacts/import/${current.id}/start`);
    };
    const hasPhone = form.data.mapping.includes("phone");

    return (
        <form onSubmit={submit} className="grid gap-6">
            <div className="overflow-x-auto rounded-2xl border bg-card/70">
                <table className="w-full text-sm">
                    <thead className="bg-surface-2/80">
                        <tr>
                            {current.headers.map((h, i) => (
                                <th
                                    key={i}
                                    scope="col"
                                    className="min-w-44 px-3 py-2 text-left align-top"
                                >
                                    <div className="mb-2 truncate text-xs font-medium text-muted-foreground">
                                        {h || t("Column :n", { n: i + 1 })}
                                    </div>
                                    <Select
                                        value={form.data.mapping[i] ?? "skip"}
                                        onValueChange={(v) =>
                                            form.setData(
                                                "mapping",
                                                current.headers.map((_, j) =>
                                                    j === i
                                                        ? v
                                                        : v === "phone" &&
                                                            form.data.mapping[
                                                                j
                                                            ] === "phone"
                                                          ? "skip"
                                                          : (form.data.mapping[
                                                                j
                                                            ] ?? "skip"),
                                                ),
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            className={cn(
                                                "h-8",
                                                form.data.mapping[i] ===
                                                    "phone" &&
                                                    "border-[color-mix(in_oklab,var(--primary)_60%,transparent)]",
                                            )}
                                            aria-label={t("Map :column to", {
                                                column: h,
                                            })}
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {targets.map((o) => (
                                                <SelectItem
                                                    key={o.value}
                                                    value={o.value}
                                                >
                                                    {o.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {current.sample.map((row, r) => (
                            <tr key={r} className="border-t">
                                {current.headers.map((_, i) => (
                                    <td
                                        key={i}
                                        className={cn(
                                            "max-w-56 truncate px-3 py-2",
                                            form.data.mapping[i] === "skip" &&
                                                "text-muted-foreground/50",
                                        )}
                                    >
                                        {row[i] ?? ""}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="text-xs text-muted-foreground">
                {t("Preview of the first :n of :total rows.", {
                    n: current.sample.length,
                    total: current.total,
                })}
            </p>
            <InputError message={form.errors.mapping} />

            <div className="grid gap-6 md:grid-cols-2">
                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm font-medium">
                        {t("If a contact with the same number already exists")}
                    </legend>
                    {[
                        ["fill", t("Fill in empty details only (recommended)")],
                        ["overwrite", t("Overwrite with values from the file")],
                        ["skip", t("Skip that row")],
                    ].map(([v, l]) => (
                        <label
                            key={v}
                            className="flex items-center gap-2 text-sm"
                        >
                            <input
                                type="radio"
                                name="dup"
                                value={v}
                                checked={form.data.duplicates === v}
                                onChange={() => form.setData("duplicates", v)}
                                className="accent-[var(--primary)]"
                            />
                            {l}
                        </label>
                    ))}
                    <p className="text-xs text-muted-foreground">
                        {t(
                            "Numbers are converted to international format (+91 added to 10-digit numbers). Repeated numbers in the file are imported once.",
                        )}
                    </p>
                </fieldset>
                <div className="grid content-start gap-4">
                    {tags.length > 0 && (
                        <fieldset>
                            <legend className="mb-2 text-sm font-medium">
                                {t("Tag everyone in this file")}
                            </legend>
                            <div className="flex flex-wrap gap-1.5">
                                {tags.map((tag) => {
                                    const on = form.data.tag_ids.includes(
                                        tag.id,
                                    );

                                    return (
                                        <button
                                            key={tag.id}
                                            type="button"
                                            aria-pressed={on}
                                            onClick={() =>
                                                form.setData(
                                                    "tag_ids",
                                                    on
                                                        ? form.data.tag_ids.filter(
                                                              (x) =>
                                                                  x !== tag.id,
                                                          )
                                                        : [
                                                              ...form.data
                                                                  .tag_ids,
                                                              tag.id,
                                                          ],
                                                )
                                            }
                                            className={cn(
                                                !on &&
                                                    "opacity-45 hover:opacity-80",
                                            )}
                                        >
                                            <TagPill
                                                tag={tag}
                                                className="h-6 px-2.5 text-xs"
                                            />
                                        </button>
                                    );
                                })}
                            </div>
                        </fieldset>
                    )}
                    <label className="flex items-start gap-2 rounded-lg border p-3 text-sm">
                        <Checkbox
                            checked={form.data.consent}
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
                                {t(
                                    "Required. Messaging people who did not agree gets numbers blocked.",
                                )}
                            </span>
                        </span>
                    </label>
                    <InputError
                        message={
                            (form.errors as Record<string, string | undefined>)
                                .consent
                        }
                    />
                    <label className="flex items-start gap-2 text-sm">
                        <Checkbox
                            checked={form.data.opt_in}
                            onCheckedChange={(v) =>
                                form.setData("opt_in", v === true)
                            }
                            className="mt-0.5"
                        />
                        <span>
                            {t(
                                "These people agreed to receive WhatsApp messages from us",
                            )}
                            <span className="block text-xs text-muted-foreground">
                                {t(
                                    'Records opt-in with source "import". Contacts who opted out stay opted out.',
                                )}
                            </span>
                        </span>
                    </label>
                </div>
            </div>
            <div className="flex justify-between gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    onClick={() => router.get("/contacts/import")}
                >
                    {t("Choose another file")}
                </Button>
                <Button
                    type="submit"
                    variant="gradient"
                    disabled={
                        !hasPhone || !form.data.consent || form.processing
                    }
                >
                    {form.processing && <Spinner />}
                    {t("Import :count rows", { count: current.total })}
                </Button>
            </div>
        </form>
    );
}

function ProgressStep({ current }: { current: ImportCard }) {
    const { t } = useTrans();
    const running =
        current.status === "queued" || current.status === "processing";

    useEffect(() => {
        if (!running) {
            return;
        }

        const id = setInterval(
            () => router.reload({ only: ["current", "imports"] }),
            2000,
        );

        return () => clearInterval(id);
    }, [running]);

    const pct = current.total
        ? Math.min(100, Math.round((current.processed / current.total) * 100))
        : 0;

    return (
        <div className="grid gap-5" aria-live="polite">
            <div className="flex items-center gap-3">
                {running ? (
                    <Loader2 className="size-6 animate-spin text-brand" />
                ) : current.status === "done" ? (
                    <CheckCircle2 className="size-6 text-brand" />
                ) : (
                    <AlertTriangle className="size-6 text-destructive-foreground" />
                )}
                <div>
                    <p className="font-medium">
                        {running
                            ? t("Importing :name…", { name: current.name })
                            : current.status === "done"
                              ? t("Import finished")
                              : t("Import failed")}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {running
                            ? t(
                                  "You can leave this page; the import continues in the background.",
                              )
                            : (current.message ??
                              t(":processed of :total rows processed.", {
                                  processed: current.processed,
                                  total: current.total,
                              }))}
                    </p>
                </div>
            </div>
            <div className="grid gap-1.5">
                <div
                    className="h-2.5 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={running ? pct : 100}
                >
                    <div
                        className="h-full rounded-full bg-brand-gradient transition-[width] duration-500"
                        style={{ width: `${running ? pct : 100}%` }}
                    />
                </div>
                <p className="text-right text-xs text-muted-foreground tabular">
                    {running ? pct : 100}%
                </p>
            </div>
            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[
                    [t("Created"), current.created],
                    [t("Updated"), current.updated],
                    [t("Skipped"), current.skipped],
                    [t("Failed"), current.failed],
                ].map(([l, v]) => (
                    <div
                        key={l}
                        className="rounded-xl border bg-card/70 px-4 py-3"
                    >
                        <dt className="text-xs text-muted-foreground">{l}</dt>
                        <dd className="text-xl font-semibold tabular">{v}</dd>
                    </div>
                ))}
            </dl>
            <div className="flex flex-wrap gap-2">
                {current.has_errors && (
                    <Button variant="outline" asChild>
                        <a href={`/contacts/import/${current.id}/errors`}>
                            <Download />
                            {t("Download error report")}
                        </a>
                    </Button>
                )}
                {!running && (
                    <>
                        <Button variant="gradient" asChild>
                            <Link href="/contacts">{t("View contacts")}</Link>
                        </Button>
                        <Button variant="ghost" asChild>
                            <Link href="/contacts/import">
                                {t("Import another file")}
                            </Link>
                        </Button>
                    </>
                )}
            </div>
        </div>
    );
}

export default function ContactsImport({
    imports,
    current,
    fields = [],
    tags = [],
}: Props) {
    const { t, locale } = useTrans();
    const step = !current ? 0 : current.status === "pending" ? 1 : 2;
    const statusLabel: Record<string, string> = {
        pending: t("Waiting for mapping"),
        queued: t("Queued"),
        processing: t("Importing"),
        done: t("Done"),
        failed: t("Failed"),
    };

    return (
        <>
            <Head title={t("Import contacts")} />
            <PageBody>
                <PageHeader
                    icon={Upload}
                    tone="sky"
                    title={t("Import contacts")}
                    description={t(
                        "Bring in contacts from a CSV or Excel file. Large files are processed in the background.",
                    )}
                />
                <ContactsNav canManage />
                <section className="grid gap-6 rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm sm:p-6">
                    <Stepper
                        steps={[
                            t("Upload file"),
                            t("Map columns"),
                            t("Import"),
                        ]}
                        current={step}
                    />
                    {step === 0 && <UploadStep />}
                    {step === 1 && current && (
                        <MapStep
                            current={current}
                            fields={fields}
                            tags={tags}
                        />
                    )}
                    {step === 2 && current && (
                        <ProgressStep current={current} />
                    )}
                </section>
                {imports.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-sm font-medium">
                            {t("Recent imports")}
                        </h2>
                        <ul className="grid gap-2">
                            {imports.map((i) => (
                                <li key={i.id}>
                                    <Link
                                        href={`/contacts/import/${i.id}`}
                                        className="flex items-center gap-3 rounded-xl border bg-card/70 px-4 py-3 text-sm hover:bg-accent/60"
                                    >
                                        <FileSpreadsheet className="size-4 shrink-0 text-muted-foreground" />
                                        <span className="min-w-0 flex-1 truncate font-medium">
                                            {i.name}
                                        </span>
                                        <span className="hidden text-xs text-muted-foreground sm:inline">
                                            {t(
                                                ":created new · :updated updated · :failed failed",
                                                {
                                                    created: i.created,
                                                    updated: i.updated,
                                                    failed: i.failed,
                                                },
                                            )}
                                        </span>
                                        <Badge
                                            variant={
                                                i.status === "done"
                                                    ? "brand"
                                                    : i.status === "failed"
                                                      ? "destructive"
                                                      : "outline"
                                            }
                                        >
                                            {statusLabel[i.status]}
                                        </Badge>
                                        <span className="w-24 text-right text-xs text-muted-foreground">
                                            {relativeTime(i.created_at, locale)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </PageBody>
        </>
    );
}

ContactsImport.layout = {
    breadcrumbs: [
        { title: "Contacts", href: "/contacts" },
        { title: "Import", href: "/contacts/import" },
    ],
};
