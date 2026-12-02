import { router, useForm } from "@inertiajs/react";
import { CheckCircle2, Copy, KeyRound, QrCode, Smartphone } from "lucide-react";
import { motion } from "motion/react";
import type { FormEvent } from "react";
import { useEffect, useState } from "react";
import InputError from "@/components/input-error";
import { QrView } from "@/components/numbers/qr-view";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Spinner } from "@/components/ui/spinner";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { useClipboard } from "@/hooks/use-clipboard";
import { useTrans } from "@/hooks/use-trans";
import { formatPairingCode, formatPhone } from "@/lib/phone";
import type { Linking } from "@/types";

type Method = "qr" | "pairing_code";

function Steps({ items }: { items: string[] }) {
    return (
        <ol className="grid gap-2 text-sm">
            {items.map((s, i) => (
                <li key={s} className="flex gap-3">
                    <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] text-[11px] font-semibold text-brand">
                        {i + 1}
                    </span>
                    <span className="text-muted-foreground">{s}</span>
                </li>
            ))}
        </ol>
    );
}

function PairingCode({ code }: { code: string }) {
    const [copied, copy] = useClipboard();
    const { t } = useTrans();
    const pretty = formatPairingCode(code);

    return (
        <div className="flex flex-col items-center gap-3">
            <div
                className="flex gap-1.5"
                aria-label={t("Pairing code :code", { code: pretty })}
            >
                {pretty.split("").map((ch, i) =>
                    ch === "-" ? (
                        <span
                            key={i}
                            className="self-center px-1 text-2xl text-muted-foreground"
                        >
                            –
                        </span>
                    ) : (
                        <span
                            key={i}
                            className="flex h-14 w-10 items-center justify-center rounded-xl border-gradient font-mono text-2xl font-semibold glow sm:w-11"
                        >
                            {ch}
                        </span>
                    ),
                )}
            </div>
            <Button
                variant="ghost"
                size="sm"
                onClick={() => copy(code)}
                className="gap-1.5"
            >
                <Copy className="size-3.5" />
                {copied ? t("Copied") : t("Copy code")}
            </Button>
        </div>
    );
}

/**
 * Connect a number: "Scan QR" or "Link with phone number" (8-character pairing code).
 * `relinkId` re-links an existing number instead of creating one.
 */
export function ConnectDialog({
    open,
    onOpenChange,
    linking,
    relinkId,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    linking: Linking | null;
    relinkId?: number;
}) {
    const { t } = useTrans();
    const [method, setMethod] = useState<Method>(
        linking?.number.connect_method ?? "qr",
    );
    const form = useForm({ name: "", phone: "", method: "qr" as Method });
    const status = linking?.number.status;
    const waiting =
        !!linking &&
        !["connected", "disconnected", "logged_out"].includes(status ?? "");

    // Fallback while waiting for the first code: re-read server props (cached QR / status).
    useEffect(() => {
        if (
            !open ||
            !linking ||
            linking.qr ||
            linking.pairing_code ||
            !waiting
        ) {
            return;
        }

        const id = setInterval(
            () => router.reload({ only: ["linking", "numbers", "number"] }),
            3000,
        );

        return () => clearInterval(id);
    }, [open, linking, waiting]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, method }));
        form.post(relinkId ? `/numbers/${relinkId}/connect` : "/numbers", {
            preserveScroll: true,
        });
    };

    const qrSteps = [
        t("Open WhatsApp on your phone."),
        t("Tap Menu (⋮) or Settings, then Linked devices."),
        t("Tap Link a device and point your phone at this code."),
    ];
    const pairSteps = [
        t("Open WhatsApp on the phone with this number."),
        t("Go to Linked devices, then Link a device."),
        t("Tap Link with phone number instead and enter the code."),
    ];

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92svh] overflow-y-auto rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Smartphone className="size-5 text-brand" />
                        {relinkId
                            ? t("Link this number again")
                            : t("Connect a WhatsApp number")}
                    </DialogTitle>
                    <DialogDescription>
                        {t(
                            "Use WhatsApp or WhatsApp Business on your phone. Your phone keeps working as usual.",
                        )}
                    </DialogDescription>
                </DialogHeader>

                {status === "connected" ? (
                    <motion.div
                        initial={{ scale: 0.95, opacity: 0 }}
                        animate={{ scale: 1, opacity: 1 }}
                        className="flex flex-col items-center gap-3 py-8 text-center"
                    >
                        <div className="flex size-16 items-center justify-center rounded-full bg-brand-gradient text-primary-foreground glow">
                            <CheckCircle2 className="size-8" />
                        </div>
                        <p className="text-lg font-semibold">
                            {t("Connected!")}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {formatPhone(linking?.number.phone)}
                        </p>
                        <Button
                            variant="gradient"
                            onClick={() => onOpenChange(false)}
                        >
                            {t("Done")}
                        </Button>
                    </motion.div>
                ) : linking && waiting ? (
                    <div className="grid gap-6 py-2 sm:grid-cols-[auto_1fr] sm:items-center">
                        {linking.number.connect_method === "pairing_code" ? (
                            linking.pairing_code ? (
                                <PairingCode code={linking.pairing_code} />
                            ) : (
                                <div className="flex flex-col items-center gap-2 py-6">
                                    <Spinner />
                                    <p className="text-xs text-muted-foreground">
                                        {t("Getting your pairing code…")}
                                    </p>
                                </div>
                            )
                        ) : (
                            <QrView
                                qr={linking.qr}
                                expiresAt={linking.expires_at}
                            />
                        )}
                        <div className="grid gap-4">
                            <Steps
                                items={
                                    linking.number.connect_method ===
                                    "pairing_code"
                                        ? pairSteps
                                        : qrSteps
                                }
                            />
                            <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                <Spinner className="size-3" />
                                {t("Waiting for your phone…")}
                            </p>
                        </div>
                    </div>
                ) : (
                    <form onSubmit={submit} className="grid gap-5">
                        {linking &&
                            (status === "disconnected" ||
                                status === "logged_out") && (
                                <p className="rounded-xl border border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)] p-3 text-sm">
                                    {linking.number.last_error ===
                                        "qr_timeout" ||
                                    linking.number.last_error ===
                                        "pairing_timeout"
                                        ? t(
                                              "The code expired before the phone was linked. Try again.",
                                          )
                                        : t(
                                              "Linking did not finish. Try again.",
                                          )}
                                </p>
                            )}
                        <Tabs
                            value={method}
                            onValueChange={(v) => setMethod(v as Method)}
                        >
                            <TabsList className="grid w-full grid-cols-2">
                                <TabsTrigger value="qr" className="gap-1.5">
                                    <QrCode className="size-4" />
                                    {t("Scan QR")}
                                </TabsTrigger>
                                <TabsTrigger
                                    value="pairing_code"
                                    className="gap-1.5"
                                >
                                    <KeyRound className="size-4" />
                                    {t("Link with phone number")}
                                </TabsTrigger>
                            </TabsList>
                            <TabsContent value="qr" className="pt-4">
                                <Steps items={qrSteps} />
                            </TabsContent>
                            <TabsContent
                                value="pairing_code"
                                className="grid gap-4 pt-4"
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor="phone">
                                        {t("Phone number with country code")}
                                    </Label>
                                    <Input
                                        id="phone"
                                        inputMode="tel"
                                        autoComplete="tel"
                                        placeholder="+91 98765 43210"
                                        value={form.data.phone}
                                        onChange={(e) =>
                                            form.setData(
                                                "phone",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={form.errors.phone} />
                                </div>
                                <Steps items={pairSteps} />
                            </TabsContent>
                        </Tabs>
                        {!relinkId && (
                            <div className="grid gap-2">
                                <Label htmlFor="number-name">
                                    {t("Name (optional)")}
                                </Label>
                                <Input
                                    id="number-name"
                                    placeholder={t("e.g. Sales line")}
                                    value={form.data.name}
                                    maxLength={100}
                                    onChange={(e) =>
                                        form.setData("name", e.target.value)
                                    }
                                />
                                <InputError message={form.errors.name} />
                            </div>
                        )}
                        <InputError message={form.errors.method} />
                        <Button
                            type="submit"
                            variant="gradient"
                            size="lg"
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            {method === "qr"
                                ? t("Show QR code")
                                : t("Get pairing code")}
                        </Button>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
