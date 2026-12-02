import { router, useForm } from "@inertiajs/react";
import {
    CheckCircle2,
    CloudUpload,
    Copy,
    KeyRound,
    Loader2,
    Play,
    PlugZap,
    Save,
    TriangleAlert,
    XCircle,
} from "lucide-react";
import type { FormEvent } from "react";
import { useEffect, useState } from "react";
import { useAsk } from "@/components/admin/confirm-dialog";
import InputError from "@/components/input-error";
import { relativeTime } from "@/components/numbers/number-card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { useTrans } from "@/hooks/use-trans";
import { formatBytes } from "@/lib/template";

export type RemoteRun = {
    id: number;
    trigger: string;
    status: "running" | "ok" | "failed";
    snapshot: string | null;
    db_bytes: number;
    media_uploaded: number;
    media_bytes: number;
    media_total: number;
    pruned: number;
    error: string | null;
    started_at: string;
    finished_at: string | null;
};
export type Remote = {
    settings: {
        enabled: boolean;
        endpoint: string;
        region: string;
        bucket: string;
        key: string;
        has_secret: boolean;
        prefix: string;
    };
    configured: boolean;
    key: {
        present: boolean;
        fingerprint: string | null;
        revealed_at: string | null;
    };
    running: boolean;
    last_success: string | null;
    runs: RemoteRun[];
};

const PRESETS = [
    {
        id: "r2",
        label: "Cloudflare R2",
        endpoint: "https://<account-id>.r2.cloudflarestorage.com",
        region: "auto",
    },
    {
        id: "b2",
        label: "Backblaze B2",
        endpoint: "https://s3.<region>.backblazeb2.com",
        region: "us-west-004",
    },
    {
        id: "s3",
        label: "AWS S3",
        endpoint: "https://s3.<region>.amazonaws.com",
        region: "ap-south-1",
    },
];

export function RemoteBackupCard({ remote }: { remote: Remote }) {
    const { t, locale } = useTrans();
    const ask = useAsk();
    const s = remote.settings;
    const form = useForm({
        enabled: s.enabled,
        endpoint: s.endpoint,
        region: s.region,
        bucket: s.bucket,
        key: s.key,
        secret: "",
        prefix: s.prefix,
    });
    const keyForm = useForm({ password: "" });
    const [keyOpen, setKeyOpen] = useState(false);
    const [revealed, setRevealed] = useState<string | null>(null);
    const stale =
        remote.configured &&
        (!remote.last_success ||
            Date.now() - new Date(remote.last_success).getTime() >
                26 * 3600 * 1000);
    const fmt = (iso: string) =>
        new Intl.DateTimeFormat(locale === "hi" ? "hi-IN" : "en-IN", {
            dateStyle: "medium",
            timeStyle: "short",
        }).format(new Date(iso));

    useEffect(
        () =>
            router.on("flash", (event) => {
                const k = (event as CustomEvent).detail?.flash?.backupKey as
                    string | undefined;
                if (k) {
                    setRevealed(k);
                    setKeyOpen(true);
                }
            }),
        [],
    );

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put("/admin/backups/remote", {
            preserveScroll: true,
            onSuccess: () => form.setData("secret", ""),
        });
    };

    return (
        <section
            className="grid gap-5 rounded-2xl border bg-card/80 p-5 shadow-soft"
            data-test="remote-backup"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="grid gap-1">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <CloudUpload className="size-4 text-brand" />
                        {t("Remote storage")}
                    </h2>
                    <p className="max-w-2xl text-xs text-muted-foreground">
                        {t(
                            "Daily at 03:10 IST: the database (with WhatsApp sessions), the .env files and new uploads go to S3-compatible storage, encrypted with AES-256 before they leave the server. Kept: 7 daily, 4 weekly, 3 monthly.",
                        )}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    {remote.last_success ? (
                        <Badge
                            variant={stale ? "danger" : "brand"}
                            className="gap-1"
                        >
                            {stale ? (
                                <TriangleAlert className="size-3" />
                            ) : (
                                <CheckCircle2 className="size-3" />
                            )}
                            {t("Last success :when", {
                                when:
                                    relativeTime(remote.last_success, locale) ??
                                    "",
                            })}
                        </Badge>
                    ) : (
                        <Badge variant="muted">
                            {t("No remote backup yet")}
                        </Badge>
                    )}
                    <Button
                        variant="gradient"
                        size="sm"
                        disabled={
                            !remote.configured ||
                            !remote.key.present ||
                            remote.running
                        }
                        onClick={() =>
                            ask(
                                t("Run a remote backup now?"),
                                () =>
                                    router.post(
                                        "/admin/backups/remote/run",
                                        {},
                                        { preserveScroll: true },
                                    ),
                                {
                                    description: t(
                                        "Runs in the background; you get a notification when it finishes.",
                                    ),
                                    destructive: false,
                                    confirmLabel: t("Run now"),
                                },
                            )
                        }
                    >
                        {remote.running ? (
                            <Loader2 className="animate-spin" />
                        ) : (
                            <Play />
                        )}
                        {remote.running ? t("Running…") : t("Run now")}
                    </Button>
                </div>
            </div>

            <div className="grid gap-5 lg:grid-cols-3">
                <form onSubmit={save} className="grid gap-3 lg:col-span-2">
                    <div className="flex flex-wrap gap-2">
                        {PRESETS.map((p) => (
                            <Button
                                key={p.id}
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    form.setData((d) => ({
                                        ...d,
                                        endpoint: d.endpoint || p.endpoint,
                                        region: p.region,
                                    }))
                                }
                            >
                                {p.label}
                            </Button>
                        ))}
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="rb-endpoint">{t("Endpoint")}</Label>
                            <Input
                                id="rb-endpoint"
                                value={form.data.endpoint}
                                onChange={(e) =>
                                    form.setData("endpoint", e.target.value)
                                }
                                placeholder="https://<account-id>.r2.cloudflarestorage.com"
                            />
                            <InputError message={form.errors.endpoint} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="rb-bucket">{t("Bucket")}</Label>
                            <Input
                                id="rb-bucket"
                                value={form.data.bucket}
                                onChange={(e) =>
                                    form.setData("bucket", e.target.value)
                                }
                                placeholder="msgcrm-backups"
                            />
                            <InputError message={form.errors.bucket} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="rb-region">{t("Region")}</Label>
                            <Input
                                id="rb-region"
                                value={form.data.region}
                                onChange={(e) =>
                                    form.setData("region", e.target.value)
                                }
                                placeholder="auto"
                            />
                            <InputError message={form.errors.region} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="rb-key">{t("Access key ID")}</Label>
                            <Input
                                id="rb-key"
                                value={form.data.key}
                                onChange={(e) =>
                                    form.setData("key", e.target.value)
                                }
                                autoComplete="off"
                            />
                            <InputError message={form.errors.key} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="rb-secret">
                                {t("Secret access key")}
                            </Label>
                            <Input
                                id="rb-secret"
                                type="password"
                                value={form.data.secret}
                                onChange={(e) =>
                                    form.setData("secret", e.target.value)
                                }
                                autoComplete="new-password"
                                placeholder={
                                    s.has_secret
                                        ? t("Saved; leave empty to keep")
                                        : ""
                                }
                            />
                            <InputError message={form.errors.secret} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="rb-prefix">
                                {t("Folder in the bucket")}
                            </Label>
                            <Input
                                id="rb-prefix"
                                value={form.data.prefix}
                                onChange={(e) =>
                                    form.setData("prefix", e.target.value)
                                }
                                placeholder="msgcrm"
                            />
                            <InputError message={form.errors.prefix} />
                        </div>
                        <label className="flex items-center gap-2 self-end pb-2 text-sm">
                            <Switch
                                checked={form.data.enabled}
                                onCheckedChange={(v) =>
                                    form.setData("enabled", v)
                                }
                            />
                            {t("Daily remote backup on")}
                        </label>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {t(
                            "Use a bucket only for backups, and a key that can read, write, list and delete in it, nothing else. Turn on object versioning or lock in the provider if you can.",
                        )}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={form.processing}>
                            <Save />
                            {t("Save")}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() =>
                                form.post("/admin/backups/remote/test", {
                                    preserveScroll: true,
                                })
                            }
                        >
                            <PlugZap />
                            {t("Test connection")}
                        </Button>
                    </div>
                </form>

                <div className="grid content-start gap-3 rounded-xl border bg-surface/50 p-4">
                    <span className="flex items-center gap-2 text-sm font-medium">
                        <KeyRound className="size-4 text-brand" />
                        {t("Encryption key")}
                    </span>
                    {remote.key.present ? (
                        <>
                            <p className="text-xs text-muted-foreground">
                                {t(
                                    "AES-256 key in .env (BACKUP_ENCRYPTION_KEY). Fingerprint:",
                                )}{" "}
                                <code className="rounded bg-muted px-1">
                                    {remote.key.fingerprint}
                                </code>
                            </p>
                            {remote.key.revealed_at ? (
                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        "Shown once :when. It is not shown again; keep your offline copy safe.",
                                        { when: fmt(remote.key.revealed_at) },
                                    )}
                                </p>
                            ) : (
                                <>
                                    <p className="text-xs">
                                        {t(
                                            "Without this key nobody (you included) can read the remote backups. It is shown once: save it in a password manager and on paper, away from this server.",
                                        )}
                                    </p>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="w-fit"
                                        onClick={() => setKeyOpen(true)}
                                    >
                                        {t("Show key once")}
                                    </Button>
                                </>
                            )}
                        </>
                    ) : (
                        <p className="text-xs text-destructive-foreground">
                            {t(
                                "No key yet. On the server run: php artisan backup:key, then php artisan config:cache.",
                            )}
                        </p>
                    )}
                </div>
            </div>

            {remote.runs.length > 0 && (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full min-w-[40rem] text-sm">
                        <thead className="text-xs text-muted-foreground">
                            <tr className="border-b">
                                <th className="px-3 py-2 text-left font-medium">
                                    {t("Started")}
                                </th>
                                <th className="px-3 py-2 text-left font-medium">
                                    {t("Status")}
                                </th>
                                <th className="px-3 py-2 text-right font-medium">
                                    {t("Database")}
                                </th>
                                <th className="px-3 py-2 text-right font-medium">
                                    {t("New uploads")}
                                </th>
                                <th className="px-3 py-2 text-right font-medium">
                                    {t("Pruned")}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {remote.runs.map((r) => (
                                <tr
                                    key={r.id}
                                    className="border-b last:border-0 align-top"
                                >
                                    <td className="px-3 py-2">
                                        {fmt(r.started_at)}{" "}
                                        <span className="text-xs text-muted-foreground">
                                            {r.trigger === "manual"
                                                ? t("manual")
                                                : t("scheduled")}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2">
                                        {r.status === "ok" ? (
                                            <Badge
                                                variant="brand"
                                                className="gap-1"
                                            >
                                                <CheckCircle2 className="size-3" />
                                                {t("OK")}
                                            </Badge>
                                        ) : r.status === "failed" ? (
                                            <span className="grid gap-1">
                                                <Badge
                                                    variant="danger"
                                                    className="w-fit gap-1"
                                                >
                                                    <XCircle className="size-3" />
                                                    {t("Failed")}
                                                </Badge>
                                                <span className="text-xs break-words text-muted-foreground">
                                                    {r.error}
                                                </span>
                                            </span>
                                        ) : (
                                            <Badge
                                                variant="muted"
                                                className="gap-1"
                                            >
                                                <Loader2 className="size-3 animate-spin" />
                                                {t("Running")}
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular">
                                        {r.db_bytes
                                            ? formatBytes(r.db_bytes)
                                            : "—"}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular">
                                        {r.media_uploaded} / {r.media_total}{" "}
                                        {r.media_bytes ? (
                                            <span className="text-xs text-muted-foreground">
                                                ({formatBytes(r.media_bytes)})
                                            </span>
                                        ) : null}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular">
                                        {r.pruned}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <Dialog
                open={keyOpen}
                onOpenChange={(o) => {
                    setKeyOpen(o);
                    if (!o) {
                        setRevealed(null);
                        keyForm.reset();
                    }
                }}
            >
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {revealed
                                ? t("Save this key now")
                                : t("Confirm it is you")}
                        </DialogTitle>
                        <DialogDescription>
                            {revealed
                                ? t(
                                      "This is the only time it is shown. Copy it to a password manager and keep a paper copy offline.",
                                  )
                                : t(
                                      "Enter your password to show the backup encryption key once.",
                                  )}
                        </DialogDescription>
                    </DialogHeader>
                    {revealed ? (
                        <div className="grid gap-3">
                            <code
                                className="rounded-lg bg-muted p-3 text-sm break-all select-all"
                                data-test="backup-key"
                            >
                                {revealed}
                            </code>
                            <p className="text-xs text-muted-foreground">
                                {t("Fingerprint:")} {remote.key.fingerprint}
                            </p>
                            <DialogFooter>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        navigator.clipboard.writeText(revealed)
                                    }
                                >
                                    <Copy />
                                    {t("Copy")}
                                </Button>
                                <Button onClick={() => setKeyOpen(false)}>
                                    {t("I saved it")}
                                </Button>
                            </DialogFooter>
                        </div>
                    ) : (
                        <form
                            className="grid gap-3"
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                keyForm.post("/admin/backups/key", {
                                    preserveScroll: true,
                                    onSuccess: () => keyForm.reset(),
                                });
                            }}
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="bk-key-pw">
                                    {t("Password")}
                                </Label>
                                <Input
                                    id="bk-key-pw"
                                    type="password"
                                    autoComplete="current-password"
                                    value={keyForm.data.password}
                                    onChange={(e) =>
                                        keyForm.setData(
                                            "password",
                                            e.target.value,
                                        )
                                    }
                                    autoFocus
                                />
                                <InputError message={keyForm.errors.password} />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={
                                        keyForm.processing ||
                                        !keyForm.data.password
                                    }
                                >
                                    {t("Show key")}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}
