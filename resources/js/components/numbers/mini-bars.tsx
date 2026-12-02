import { useState } from "react";
import { cn } from "@/lib/utils";

export type MiniBarPoint = {
    label: string;
    value: number | null;
    display?: string;
};

/**
 * Single-series 7-day bars: thin marks with 4px rounded ends on the baseline, a 2px gap between
 * bars, hover tooltip per bar (hit target = full column), recessive baseline. Empty days (null)
 * show as a faint stub so "no data" is not read as zero.
 */
export function MiniBars({
    points,
    max,
    highlight,
    className,
    ariaLabel,
}: {
    points: MiniBarPoint[];
    max?: number;
    highlight?: (i: number) => boolean;
    className?: string;
    ariaLabel: string;
}) {
    const [hover, setHover] = useState<number | null>(null);
    const top = max ?? Math.max(1, ...points.map((p) => p.value ?? 0));

    return (
        <div
            className={cn("relative", className)}
            role="img"
            aria-label={ariaLabel}
        >
            <div className="flex h-14 items-end gap-0.5 border-b border-border/70">
                {points.map((p, i) => {
                    const h =
                        p.value === null
                            ? 0
                            : Math.max(
                                  p.value > 0 ? 6 : 0,
                                  (p.value / top) * 100,
                              );

                    return (
                        <div
                            key={i}
                            className="flex h-full flex-1 cursor-default items-end"
                            onMouseEnter={() => setHover(i)}
                            onMouseLeave={() => setHover(null)}
                            onFocus={() => setHover(i)}
                            onBlur={() => setHover(null)}
                            tabIndex={0}
                            aria-label={`${p.label}: ${p.display ?? p.value ?? "—"}`}
                        >
                            {p.value === null ? (
                                <div className="h-0.5 w-full rounded-full bg-muted" />
                            ) : (
                                <div
                                    className={cn(
                                        "w-full rounded-t-[4px] transition-opacity",
                                        hover !== null &&
                                            hover !== i &&
                                            "opacity-50",
                                    )}
                                    style={{
                                        height: `${h}%`,
                                        background:
                                            highlight?.(i) === false
                                                ? "var(--series-other)"
                                                : "var(--series-1)",
                                    }}
                                />
                            )}
                        </div>
                    );
                })}
            </div>
            {hover !== null && points[hover] && (
                <div
                    className="pointer-events-none absolute -top-8 z-10 -translate-x-1/2 rounded-md border bg-popover px-2 py-1 text-[11px] whitespace-nowrap text-popover-foreground shadow-md"
                    style={{
                        left: `${((hover + 0.5) / points.length) * 100}%`,
                    }}
                >
                    <span className="text-muted-foreground">
                        {points[hover].label}
                    </span>{" "}
                    <span className="font-semibold tabular">
                        {points[hover].display ?? points[hover].value ?? "—"}
                    </span>
                </div>
            )}
        </div>
    );
}
