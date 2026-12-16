import { xsrfToken } from '@/lib/http';

/** Admin → Website → Episodes: JSON calls and chunked uploads (the server takes ≤ 50 MB per request; videos may be 100 MB). */

export type JsonResult<T> = { ok: boolean; status: number; data: T & { message?: string; errors?: Record<string, string[] | string> } };

export async function sendJson<T = Record<string, unknown>>(method: 'POST' | 'PUT' | 'DELETE', url: string, body: unknown = {}): Promise<JsonResult<T>> {
    const res = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
        body: method === 'DELETE' ? undefined : JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));

    return { ok: res.ok, status: res.status, data };
}

/** The first error message of a JSON answer. */
export function errorOf(data: { message?: string; errors?: Record<string, string[] | string> }, fallback: string): string {
    const first = Object.values(data.errors ?? {})[0];

    return (Array.isArray(first) ? first[0] : first) ?? data.message ?? fallback;
}

const randomId = () => Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join('');

function postChunk(url: string, form: FormData, onProgress: (loaded: number) => void): Promise<{ status: number; data: Record<string, unknown> }> {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-XSRF-TOKEN', xsrfToken());
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.onprogress = (e) => onProgress(e.loaded);
        xhr.onload = () => {
            let data: Record<string, unknown> = {};
            try {
                data = JSON.parse(xhr.responseText);
            } catch {
                /* not JSON */
            }
            resolve({ status: xhr.status, data });
        };
        xhr.onerror = () => reject(new Error('network'));
        xhr.send(form);
    });
}

/**
 * Upload one file in chunks to `url` (extra form fields in `fields`). Resolves with the last answer's data;
 * throws an Error with the server's message on a refusal. `onProgress` gets 0–100.
 */
export async function uploadChunked(url: string, file: File, chunkBytes: number, fields: Record<string, string> = {}, onProgress: (pct: number) => void = () => {}): Promise<Record<string, unknown>> {
    const total = Math.max(1, Math.ceil(file.size / chunkBytes));
    const id = randomId();
    let last: Record<string, unknown> = {};
    for (let i = 0; i < total; i++) {
        const form = new FormData();
        Object.entries(fields).forEach(([k, v]) => form.append(k, v));
        form.append('upload_id', id);
        form.append('index', String(i));
        form.append('total', String(total));
        form.append('name', file.name);
        form.append('file', file.slice(i * chunkBytes, Math.min(file.size, (i + 1) * chunkBytes)), file.name);
        const r = await postChunk(url, form, (loaded) => onProgress(Math.min(99, Math.round(((i * chunkBytes + loaded) / file.size) * 100))));
        if (r.status < 200 || r.status >= 300) {
            throw new Error(errorOf(r.data as { message?: string }, `Upload failed (${r.status})`));
        }
        last = r.data;
    }
    onProgress(100);

    return last;
}

/** EP01.mp4 / EP 1 / ep-01 / episode_12.png / 07.mp4 → 1 / 1 / 1 / 12 / 7 (same rule as the server). */
export function numberFromName(name: string): number | null {
    const base = name.split('/').pop()!.replace(/\.[^.]+$/, '');
    const m = base.match(/(?:^|[^a-z])(?:ep|episode)[\s._-]*0*(\d{1,4})(?!\d)/i) || base.match(/^0*(\d{1,4})(?!\d)/);
    const n = m ? Number(m[1]) : NaN;

    return Number.isInteger(n) && n >= 1 && n <= 9999 ? n : null;
}

export const pad = (n: number | null | undefined) => String(n ?? '').padStart(2, '0');

/** "16 Dec, 9:00 am" in IST. */
export const ist = (iso: string | null | undefined) =>
    iso ? new Date(iso).toLocaleString('en-IN', { timeZone: 'Asia/Kolkata', day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';

/** "2026-12-20T09:00" (for datetime-local) from an IST ISO string ("2026-12-20T09:00:00+05:30"). */
export const istInput = (iso: string | null | undefined) => {
    if (!iso) return '';
    const d = new Date(new Date(iso).getTime() + 330 * 60000);

    return d.toISOString().slice(0, 16);
};

export const mb = (bytes: number | null | undefined) => (bytes ? `${(bytes / 1048576).toFixed(bytes >= 10 * 1048576 ? 0 : 1)} MB` : '—');
