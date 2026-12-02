/**
 * Live Chat alerts in the browser: notification sounds (synthesised, no audio files), the unread
 * badge on the favicon and tab title, service worker registration and Web Push subscription.
 */
import { postJson, xsrfToken } from '@/lib/http';

export type ChatAlertSettings = { scope: 'all' | 'assigned' | 'mentions'; sound: boolean; sound_name: SoundName; push: boolean };
export type ChatShared = { unread: number; alerts: ChatAlertSettings; vapidPublic: string | null; userId: number } | null;
export type SoundName = 'chime' | 'pop' | 'ding' | 'bell';

export const SOUNDS: SoundName[] = ['chime', 'pop', 'ding', 'bell'];

let audio: AudioContext | null = null;

/** Notes per sound: [frequency Hz, start s, duration s, type]. */
const NOTES: Record<SoundName, [number, number, number, OscillatorType][]> = {
    chime: [[880, 0, 0.18, 'sine'], [1318.5, 0.12, 0.3, 'sine']],
    pop: [[660, 0, 0.08, 'triangle'], [990, 0.05, 0.08, 'triangle']],
    ding: [[1568, 0, 0.45, 'sine']],
    bell: [[523.25, 0, 0.5, 'sine'], [1046.5, 0, 0.4, 'sine'], [1567.98, 0, 0.3, 'sine']],
};

export function playSound(name: SoundName = 'chime'): void {
    try {
        audio ??= new AudioContext();
        if (audio.state === 'suspended') void audio.resume();
        const now = audio.currentTime;
        for (const [freq, start, dur, type] of NOTES[name] ?? NOTES.chime) {
            const osc = audio.createOscillator();
            const gain = audio.createGain();
            osc.type = type;
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.0001, now + start);
            gain.gain.exponentialRampToValueAtTime(0.18, now + start + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + start + dur);
            osc.connect(gain).connect(audio.destination);
            osc.start(now + start);
            osc.stop(now + start + dur + 0.05);
        }
    } catch {
        /* audio unavailable (no user gesture yet, or unsupported) */
    }
}

const TITLE_PREFIX = /^\(\d+\+?\) /;

/** "(3) Live Chat - MsgCrm": keeps the count when Inertia changes the title. */
export function setTitleCount(count: number): void {
    const base = document.title.replace(TITLE_PREFIX, '');
    const next = count > 0 ? `(${count > 99 ? '99+' : count}) ${base}` : base;
    if (document.title !== next) document.title = next;
}

let originalIcon: string | null = null;
let iconImage: HTMLImageElement | null = null;

/** Draws the unread count on the favicon (restores the original at 0). */
export function setFaviconBadge(count: number): void {
    const link = document.querySelector<HTMLLinkElement>('link[rel="icon"]');
    if (!link) return;
    originalIcon ??= link.href;
    if (count <= 0) {
        link.href = originalIcon;
        return;
    }
    const draw = () => {
        const size = 64;
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = size;
        const ctx = canvas.getContext('2d');
        if (!ctx || !iconImage) return;
        ctx.drawImage(iconImage, 0, 0, size, size);
        const label = count > 9 ? '9+' : String(count);
        ctx.beginPath();
        ctx.arc(size - 18, 18, 18, 0, Math.PI * 2);
        ctx.fillStyle = '#ef4444';
        ctx.fill();
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#ffffff';
        ctx.stroke();
        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 22px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(label, size - 18, 19);
        try {
            link.href = canvas.toDataURL('image/png');
        } catch {
            /* cross-origin icon (reseller CDN): keep the title count only */
        }
    };
    if (iconImage?.complete) {
        draw();
    } else {
        iconImage = new Image();
        iconImage.crossOrigin = 'anonymous';
        iconImage.onload = draw;
        iconImage.src = originalIcon;
    }
}

export const pushSupported = () => typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

export async function registerServiceWorker(): Promise<ServiceWorkerRegistration | null> {
    if (!('serviceWorker' in navigator)) return null;
    try {
        return await navigator.serviceWorker.register('/sw.js', { scope: '/' });
    } catch {
        return null;
    }
}

function urlBase64ToUint8Array(base64: string): Uint8Array {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

/** Subscribe this browser to Web Push (permission must already be granted) and tell the server. */
export async function subscribePush(vapidPublic: string): Promise<boolean> {
    const reg = (await navigator.serviceWorker.getRegistration('/')) ?? (await registerServiceWorker());
    if (!reg) return false;
    await navigator.serviceWorker.ready;
    let sub = await reg.pushManager.getSubscription();
    const key = urlBase64ToUint8Array(vapidPublic);
    // Keys changed on the server (admin regenerated them): resubscribe.
    if (sub && sub.options.applicationServerKey && new Uint8Array(sub.options.applicationServerKey).toString() !== key.toString()) {
        await sub.unsubscribe();
        sub = null;
    }
    sub ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key as BufferSource });
    const res = await postJson('/push/subscriptions', sub.toJSON());

    return res.ok;
}

export async function unsubscribePush(): Promise<void> {
    const reg = await navigator.serviceWorker.getRegistration('/');
    const sub = await reg?.pushManager.getSubscription();
    if (!sub) return;
    await fetch('/push/subscriptions', {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ endpoint: sub.endpoint }),
    });
    await sub.unsubscribe();
}

export async function hasPushSubscription(): Promise<boolean> {
    if (!pushSupported()) return false;
    const reg = await navigator.serviceWorker.getRegistration('/');

    return !!(await reg?.pushManager.getSubscription());
}

/** "Install app" (PWA): Chrome/Edge/Android fire beforeinstallprompt; we keep it for a button. */
type InstallEvent = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: string }> };
let deferredInstall: InstallEvent | null = null;
const installListeners = new Set<() => void>();
if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredInstall = e as InstallEvent;
        installListeners.forEach((l) => l());
    });
}
export const canInstall = () => deferredInstall !== null;
export const onInstallable = (l: () => void) => {
    installListeners.add(l);

    return () => installListeners.delete(l);
};
export async function installApp(): Promise<boolean> {
    if (!deferredInstall) return false;
    await deferredInstall.prompt();
    const { outcome } = await deferredInstall.userChoice;
    deferredInstall = null;

    return outcome === 'accepted';
}
