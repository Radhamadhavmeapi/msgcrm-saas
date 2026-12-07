/**
 * Every time on screen is shown in one zone: IST on admin pages, the workspace's own zone on customer pages
 * (IST when none is set). The server stores and sends UTC; the zone comes from the shared `tz` prop.
 *
 * installTimeZoneDefault() makes every Intl.DateTimeFormat / Date#toLocale*String call that does not name a
 * timeZone use that zone, so no screen silently falls back to the browser's (or the server's) zone.
 */
export const ADMIN_TZ = 'Asia/Kolkata';

let zone = ADMIN_TZ;

export function displayTimeZone(): string {
    return zone;
}

export function isValidTimeZone(tz: unknown): tz is string {
    if (typeof tz !== 'string' || tz === '') return false;
    try {
        new OriginalDTF('en', { timeZone: tz });

        return true;
    } catch {
        return false;
    }
}

export function setDisplayTimeZone(tz: unknown): void {
    zone = isValidTimeZone(tz) ? tz : ADMIN_TZ;
}

const OriginalDTF = Intl.DateTimeFormat;
const withZone = (options?: Intl.DateTimeFormatOptions): Intl.DateTimeFormatOptions => (options?.timeZone ? options : { ...(options ?? {}), timeZone: zone });
let installed = false;

export function installTimeZoneDefault(): void {
    if (installed) return;
    installed = true;

    const Patched = function (this: unknown, locales?: string | string[], options?: Intl.DateTimeFormatOptions) {
        return new OriginalDTF(locales, withZone(options));
    } as unknown as typeof Intl.DateTimeFormat;
    Object.setPrototypeOf(Patched, OriginalDTF);
    (Patched as { prototype: unknown }).prototype = OriginalDTF.prototype;
    Intl.DateTimeFormat = Patched;

    const proto = Date.prototype;
    for (const m of ['toLocaleString', 'toLocaleDateString', 'toLocaleTimeString'] as const) {
        const original = proto[m];
        proto[m] = function (this: Date, locales?: string | string[], options?: Intl.DateTimeFormatOptions) {
            return original.call(this, locales, withZone(options));
        };
    }
}

/** "7 Dec 2026, 11:16 PM IST" in the display zone (or the given one). */
export function formatDateTime(value: string | number | Date | null | undefined, tz?: string): string {
    if (value === null || value === undefined || value === '') return '';
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return '';
    const timeZone = tz && isValidTimeZone(tz) ? tz : zone;
    const parts = Object.fromEntries(
        new OriginalDTF('en-GB', { timeZone, day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true, timeZoneName: 'short' })
            .formatToParts(d)
            .map((p) => [p.type, p.value]),
    );
    const name = timeZone === ADMIN_TZ ? 'IST' : parts.timeZoneName;

    return `${parts.day} ${parts.month} ${parts.year}, ${parts.hour}:${parts.minute} ${String(parts.dayPeriod ?? '').toUpperCase()} ${name}`.replace(/\s+/g, ' ').trim();
}
