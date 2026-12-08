/** Days-left colours: green > 7, amber <= 7, red <= 3, grey when expired. */
export function expiryTone(days: number | null | undefined): string {
    if (days === null || days === undefined || days < 0) return 'text-muted-foreground';
    if (days <= 3) return 'text-destructive';
    if (days <= 7) return 'text-warning';
    return 'text-success';
}

/** ":n days left" / "Expires today" / "Expired". */
export function daysLeftText(t: (k: string, r?: Record<string, string | number>) => string, days: number | null | undefined): string {
    if (days === null || days === undefined) return '—';
    if (days < 0) return t('Expired');
    if (days === 0) return t('Expires today');
    return days === 1 ? t('1 day left') : t(':n days left', { n: days });
}

export function shortDate(s: string | null | undefined, locale: string, year = false): string {
    return s ? new Date(s).toLocaleDateString(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short', ...(year ? { year: 'numeric' as const } : {}), timeZone: 'Asia/Kolkata' }) : '—';
}
