/** What the visitor is on, for "Get the app" (dashboard card, /app, iPhone install sheet). Browser-only. */
export type Device = 'android' | 'ios' | 'desktop';

const ua = () => (typeof navigator === 'undefined' ? '' : navigator.userAgent);

export function detectDevice(): Device {
    const u = ua();
    if (/android/i.test(u)) return 'android';
    // iPadOS reports itself as a Mac: a "Mac" with a touch screen is an iPad.
    if (/iphone|ipad|ipod/i.test(u) || (/macintosh/i.test(u) && typeof navigator !== 'undefined' && navigator.maxTouchPoints > 1)) return 'ios';

    return 'desktop';
}

/** iOS lets only Safari add a site to the home screen: Chrome (CriOS), Firefox (FxiOS), Edge and in-app browsers cannot. */
export function isIosSafari(): boolean {
    const u = ua();

    return detectDevice() === 'ios' && /safari/i.test(u) && !/crios|fxios|edgios|opios|gsa\/|fban|fbav|instagram|line\/|whatsapp|snapchat|twitter/i.test(u);
}

/** Opened from the home screen (installed web app), on iPhone or Android. */
export function isStandalone(): boolean {
    if (typeof window === 'undefined') return false;

    return window.matchMedia?.('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;
}

/** Inside the MsgCRM Android app (Capacitor WebView; its User-Agent ends in "MsgCRMApp/x+y"). */
export function isNativeApp(): boolean {
    if (typeof window === 'undefined') return false;
    const cap = (window as unknown as { Capacitor?: { isNativePlatform?: () => boolean } }).Capacitor;

    return !!cap?.isNativePlatform?.() || /\bMsgCRMApp\//.test(ua());
}

let bottomInset: number | null = null;
/** Height of the iPhone home-bar area (env(safe-area-inset-bottom)) in px; 0 elsewhere. */
export function safeAreaBottom(): number {
    if (bottomInset !== null || typeof document === 'undefined') return bottomInset ?? 0;
    const probe = document.createElement('div');
    probe.style.cssText = 'position:fixed;visibility:hidden;pointer-events:none;height:env(safe-area-inset-bottom)';
    document.body.appendChild(probe);
    bottomInset = probe.getBoundingClientRect().height || 0;
    probe.remove();

    return bottomInset;
}
