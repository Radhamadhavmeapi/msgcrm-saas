/** Small JSON fetch helper for same-origin calls outside Inertia visits (CSRF via XSRF cookie). */
export function xsrfToken(): string {
    return decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

export async function postJson<T = unknown>(url: string, body: unknown = {}): Promise<{ ok: boolean; status: number; data: T & { message?: string; errors?: Record<string, string[]> } }> {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));

    return { ok: res.ok, status: res.status, data };
}

export function firstError(data: { message?: string; errors?: Record<string, string[]> }, fallback: string): string {
    return Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? fallback;
}
