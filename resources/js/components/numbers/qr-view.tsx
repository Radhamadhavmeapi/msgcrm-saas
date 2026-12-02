import QRCode from "qrcode";
import { useEffect, useState } from "react";
import { Skeleton } from "@/components/ui/skeleton";
import { useTrans } from "@/hooks/use-trans";

function useCountdown(expiresAt?: string) {
    const [left, setLeft] = useState(0);

    useEffect(() => {
        if (!expiresAt) {
            return;
        }

        const tick = () =>
            setLeft(
                Math.max(
                    0,
                    Math.round(
                        (new Date(expiresAt).getTime() - Date.now()) / 1000,
                    ),
                ),
            );
        tick();
        const id = setInterval(tick, 500);

        return () => clearInterval(id);
    }, [expiresAt]);

    return left;
}

/** Renders the WhatsApp QR (refreshes live) with a countdown to the next code. */
export function QrView({
    qr,
    expiresAt,
    total = 20,
}: {
    qr?: string;
    expiresAt?: string;
    total?: number;
}) {
    const { t } = useTrans();
    const [src, setSrc] = useState<string | null>(null);
    const left = useCountdown(expiresAt);

    useEffect(() => {
        if (!qr) {
            setSrc(null);

            return;
        }

        void QRCode.toDataURL(qr, {
            margin: 1,
            width: 560,
            errorCorrectionLevel: "L",
            color: { dark: "#0b1220", light: "#ffffff" },
        }).then(setSrc);
    }, [qr]);

    return (
        <div className="flex flex-col items-center gap-3">
            <div className="relative rounded-2xl border-gradient p-2 glow">
                {src ? (
                    <img
                        src={src}
                        alt={t("WhatsApp QR code")}
                        className="size-60 rounded-xl bg-white p-2 sm:size-64"
                    />
                ) : (
                    <Skeleton className="size-60 rounded-xl sm:size-64" />
                )}
            </div>
            <div
                className="flex items-center gap-2 text-xs text-muted-foreground"
                aria-live="polite"
            >
                {src ? (
                    <>
                        <div className="h-1 w-24 overflow-hidden rounded-full bg-muted">
                            <div
                                className="h-full bg-brand-gradient transition-[width] duration-500"
                                style={{
                                    width: `${Math.min(100, (left / total) * 100)}%`,
                                }}
                            />
                        </div>
                        <span className="tabular">
                            {left > 0
                                ? t("New code in :s s", { s: left })
                                : t("Refreshing…")}
                        </span>
                    </>
                ) : (
                    <span>{t("Generating QR code…")}</span>
                )}
            </div>
        </div>
    );
}
