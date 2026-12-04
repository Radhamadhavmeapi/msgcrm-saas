import { ChevronLeft, ChevronRight, Copy, Download, ExternalLink, FileText, Link2, MapPin, Mic, Pause, Play, Square, Trash2, UserRound, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { MediaItem } from '@/components/messaging/media-picker';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes } from '@/lib/template';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

const fmt = (s: number) => (Number.isFinite(s) ? `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}` : '0:00');

/** Stable bar heights for a clip (seeded by its id), so every voice note gets its own waveform without decoding it. */
function bars(seed: number, n = 36): number[] {
    let x = seed * 9301 + 49297;

    return Array.from({ length: n }, (_, i) => {
        x = (x * 9301 + 49297) % 233280;
        const r = x / 233280;
        const envelope = Math.sin((Math.PI * (i + 1)) / (n + 1));

        return 0.2 + 0.8 * Math.min(1, r * 0.6 + envelope * 0.55);
    });
}

const SPEEDS = [1, 1.5, 2] as const;

/** Voice note / audio: play-pause, waveform you can tap to seek, 1x / 1.5x / 2x. */
export function VoiceNote({ media, out }: { media: MediaItem; out: boolean }) {
    const { t } = useTrans();
    const audio = useRef<HTMLAudioElement>(null);
    const [playing, setPlaying] = useState(false);
    const [pos, setPos] = useState(0);
    const [dur, setDur] = useState(0);
    const [speed, setSpeed] = useState<(typeof SPEEDS)[number]>(1);
    const heights = useMemo(() => bars(media.id), [media.id]);
    const progress = dur > 0 ? pos / dur : 0;

    const toggle = () => {
        const a = audio.current;
        if (!a) return;
        if (a.paused) {
            a.playbackRate = speed;
            void a.play();
        } else {
            a.pause();
        }
    };
    const cycle = () => {
        const next = SPEEDS[(SPEEDS.indexOf(speed) + 1) % SPEEDS.length];
        setSpeed(next);
        if (audio.current) audio.current.playbackRate = next;
    };

    return (
        <div className="flex w-64 max-w-full items-center gap-2 py-1" data-test="voice-note">
            <audio
                ref={audio}
                src={media.url}
                preload="metadata"
                onPlay={() => setPlaying(true)}
                onPause={() => setPlaying(false)}
                onEnded={() => { setPlaying(false); setPos(0); }}
                onTimeUpdate={(e) => setPos(e.currentTarget.currentTime)}
                onLoadedMetadata={(e) => setDur(e.currentTarget.duration)}
            />
            <button type="button" onClick={toggle} className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[var(--chat-accent)] text-white" aria-label={playing ? t('Pause') : t('Play')}>
                {playing ? <Pause className="size-4" /> : <Play className="size-4 translate-x-px" />}
            </button>
            <span className="min-w-0 flex-1">
                <span
                    role="slider"
                    tabIndex={0}
                    aria-label={t('Position')}
                    aria-valuemin={0}
                    aria-valuemax={Math.round(dur)}
                    aria-valuenow={Math.round(pos)}
                    className="flex h-7 cursor-pointer items-center gap-[2px]"
                    onClick={(e) => {
                        const r = e.currentTarget.getBoundingClientRect();
                        if (audio.current && dur) audio.current.currentTime = ((e.clientX - r.left) / r.width) * dur;
                    }}
                    onKeyDown={(e) => {
                        if (!audio.current) return;
                        if (e.key === 'ArrowRight') audio.current.currentTime = Math.min(dur, pos + 5);
                        if (e.key === 'ArrowLeft') audio.current.currentTime = Math.max(0, pos - 5);
                    }}
                >
                    {heights.map((h, i) => (
                        <span key={i} className={cn('w-[3px] rounded-full', i / heights.length < progress ? 'bg-[var(--chat-accent)]' : out ? 'bg-black/25 dark:bg-white/35' : 'bg-black/20 dark:bg-white/30')} style={{ height: `${Math.round(h * 100)}%` }} />
                    ))}
                </span>
                <span className="flex justify-between text-[11px] text-[var(--chat-meta)]">
                    <span className="tabular">{fmt(playing || pos ? pos : dur)}</span>
                </span>
            </span>
            <button type="button" onClick={cycle} className="shrink-0 rounded-full bg-black/10 px-1.5 py-0.5 text-[11px] font-semibold tabular dark:bg-white/15" aria-label={t('Playback speed')} data-test="voice-speed">
                {speed}x
            </button>
        </div>
    );
}

/**
 * Record a voice note in the browser. Ogg/Opus where the browser can (it then goes as a real voice note),
 * else MP4/WebM audio (it goes as an audio file).
 */
export function useVoiceRecorder(onDone: (file: File, voice: boolean) => void) {
    const [recording, setRecording] = useState(false);
    const [seconds, setSeconds] = useState(0);
    const [error, setError] = useState<string | null>(null);
    const rec = useRef<MediaRecorder | null>(null);
    const chunks = useRef<Blob[]>([]);
    const cancelled = useRef(false);
    const timer = useRef<ReturnType<typeof setInterval> | null>(null);

    const stopTracks = () => rec.current?.stream.getTracks().forEach((tr) => tr.stop());

    const start = useCallback(async () => {
        setError(null);
        if (typeof MediaRecorder === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            setError('unsupported');

            return;
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const mime = ['audio/ogg;codecs=opus', 'audio/mp4', 'audio/webm;codecs=opus'].find((m) => MediaRecorder.isTypeSupported(m)) ?? '';
            const r = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined);
            chunks.current = [];
            cancelled.current = false;
            r.ondataavailable = (e) => e.data.size && chunks.current.push(e.data);
            r.onstop = () => {
                if (timer.current) clearInterval(timer.current);
                setRecording(false);
                if (cancelled.current || !chunks.current.length) return;
                const type = r.mimeType || mime || 'audio/webm';
                const ogg = type.includes('ogg');
                const ext = ogg ? 'ogg' : type.includes('mp4') ? 'm4a' : 'webm';
                onDone(new File(chunks.current, `voice-note-${Date.now()}.${ext}`, { type: type.split(';')[0] }), ogg);
            };
            rec.current = r;
            r.start(250);
            setSeconds(0);
            setRecording(true);
            timer.current = setInterval(() => setSeconds((s) => s + 1), 1000);
        } catch {
            setError('denied');
        }
    }, [onDone]);

    const stop = useCallback(() => {
        rec.current?.state === 'recording' && rec.current.stop();
        stopTracks();
    }, []);
    const cancel = useCallback(() => {
        cancelled.current = true;
        stop();
    }, [stop]);

    useEffect(() => () => {
        cancelled.current = true;
        rec.current?.state === 'recording' && rec.current.stop();
        stopTracks();
        if (timer.current) clearInterval(timer.current);
    }, []);

    return { recording, seconds, error, start, stop, cancel };
}

/** The bar shown in the composer while recording. */
export function RecordingBar({ seconds, onCancel, onStop }: { seconds: number; onCancel: () => void; onStop: () => void }) {
    const { t } = useTrans();

    return (
        <div className="flex flex-1 items-center gap-3 px-2" data-test="voice-recording">
            <button type="button" onClick={onCancel} className="rounded-full p-2 text-destructive-foreground hover:bg-destructive/10" aria-label={t('Discard recording')}>
                <Trash2 className="size-5" />
            </button>
            <span className="size-2.5 animate-pulse rounded-full bg-red-500" />
            <span className="tabular text-sm">{fmt(seconds)}</span>
            <span className="flex-1 truncate text-xs text-muted-foreground">{t('Recording… tap stop to send')}</span>
            <button type="button" onClick={onStop} className="flex size-10 items-center justify-center rounded-full bg-[var(--chat-accent)] text-white" aria-label={t('Stop and send')}>
                <Square className="size-4 fill-current" />
            </button>
        </div>
    );
}

export function MicButton({ onClick }: { onClick: () => void }) {
    const { t } = useTrans();

    return (
        <button type="button" onClick={onClick} className="flex size-10 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-accent" aria-label={t('Record a voice note')} data-test="voice-record">
            <Mic className="size-5" />
        </button>
    );
}

/** Full-screen image / video viewer with previous / next over every picture in the chat. */
export function Lightbox({ items, index, onClose, onIndex }: { items: MediaItem[]; index: number | null; onClose: () => void; onIndex: (i: number) => void }) {
    const { t } = useTrans();
    const m = index !== null ? items[index] : null;

    useEffect(() => {
        if (index === null) return;
        const key = (e: KeyboardEvent) => {
            if (e.key === 'ArrowLeft' && index > 0) onIndex(index - 1);
            if (e.key === 'ArrowRight' && index < items.length - 1) onIndex(index + 1);
        };
        window.addEventListener('keydown', key);

        return () => window.removeEventListener('keydown', key);
    }, [index, items.length, onIndex]);

    return (
        <Dialog open={m !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-w-[min(96vw,1100px)] border-0 bg-black/95 p-2 text-white sm:max-w-[min(96vw,1100px)]" data-test="lightbox">
                <DialogTitle className="sr-only">{m?.name ?? t('Media')}</DialogTitle>
                <DialogDescription className="sr-only">{t('Use the arrow keys for the previous or next picture.')}</DialogDescription>
                {m && (
                    <div className="relative flex min-h-[50vh] items-center justify-center">
                        {m.kind === 'video' ? <video src={m.url} controls autoPlay className="max-h-[80vh] max-w-full" /> : <img src={m.url} alt={m.name} className="max-h-[80vh] max-w-full object-contain" />}
                        {index! > 0 && (
                            <button type="button" onClick={() => onIndex(index! - 1)} className="absolute left-1 rounded-full bg-white/15 p-2 hover:bg-white/25" aria-label={t('Previous')}>
                                <ChevronLeft className="size-5" />
                            </button>
                        )}
                        {index! < items.length - 1 && (
                            <button type="button" onClick={() => onIndex(index! + 1)} className="absolute right-1 rounded-full bg-white/15 p-2 hover:bg-white/25" aria-label={t('Next')}>
                                <ChevronRight className="size-5" />
                            </button>
                        )}
                        <span className="absolute top-1 left-1 flex items-center gap-2 text-xs opacity-80">
                            {index! + 1} / {items.length}
                            <a href={`${m.url}?download=1`} className="rounded-full p-1.5 hover:bg-white/20" aria-label={t('Download')}>
                                <Download className="size-4" />
                            </a>
                        </span>
                        <button type="button" onClick={onClose} className="absolute top-1 right-1 rounded-full p-1.5 hover:bg-white/20" aria-label={t('Close')}>
                            <X className="size-4" />
                        </button>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** A picture or video thumbnail in a bubble (opens the viewer). */
export function MediaThumb({ m, onOpen, className }: { m: MediaItem; onOpen: () => void; className?: string }) {
    const { t } = useTrans();

    return (
        <button type="button" onClick={onOpen} className={cn('relative block overflow-hidden rounded-md bg-black/10', className)} aria-label={t('Open :name', { name: m.name })}>
            {m.kind === 'video' && !m.thumb_url ? (
                <video src={m.url} preload="metadata" muted className="h-full max-h-72 w-full object-cover" />
            ) : (
                <img src={m.thumb_url ?? m.url} alt={m.name} loading="lazy" decoding="async" className="h-full max-h-72 w-full object-cover" />
            )}
            {m.kind === 'video' && (
                <span className="absolute inset-0 flex items-center justify-center">
                    <span className="rounded-full bg-black/50 p-2.5 text-white">
                        <Play className="size-5 translate-x-px" />
                    </span>
                </span>
            )}
        </button>
    );
}

/** Up to 4 pictures sent together, as a grid (+N on the last tile). */
export function MediaGrid({ items, onOpen }: { items: MediaItem[]; onOpen: (m: MediaItem) => void }) {
    const shown = items.slice(0, 4);

    return (
        <div className="grid w-72 max-w-full grid-cols-2 gap-1" data-test="media-grid">
            {shown.map((m, i) => (
                <div key={m.id} className="relative aspect-square">
                    <MediaThumb m={m} onOpen={() => onOpen(m)} className="size-full" />
                    {i === 3 && items.length > 4 && <span className="pointer-events-none absolute inset-0 flex items-center justify-center rounded-md bg-black/50 text-2xl font-semibold text-white">+{items.length - 4}</span>}
                </div>
            ))}
        </div>
    );
}

export function DocumentCard({ m }: { m: MediaItem }) {
    const { t } = useTrans();
    const ext = (m.name.split('.').pop() ?? '').toUpperCase().slice(0, 4);

    return (
        <a href={`${m.url}?download=1`} className="mb-1 flex w-64 max-w-full items-center gap-2 rounded-md bg-black/5 p-2 hover:bg-black/10 dark:bg-white/10 dark:hover:bg-white/15" data-test="document-card">
            <span className="relative shrink-0">
                <FileText className="size-8 text-[#e2574c]" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-medium">{m.name}</span>
                <span className="text-[11px] text-[var(--chat-meta)]">
                    {ext && `${ext} · `}
                    {formatBytes(m.size)}
                </span>
            </span>
            <Download className="size-4 shrink-0 opacity-60" aria-label={t('Download')} />
        </a>
    );
}

export type LocationMeta = { lat: number; lng: number; name?: string | null; address?: string | null; live?: boolean };
export type ContactMeta = { name?: string | null; phone?: string | null };

/** A location pin: our own drawn map tile (no third-party map images), opens in a maps app. */
export function LocationCard({ l }: { l: LocationMeta }) {
    const { t } = useTrans();
    const href = `https://www.google.com/maps/search/?api=1&query=${l.lat},${l.lng}`;

    return (
        <a href={href} target="_blank" rel="noreferrer" className="mb-1 block w-64 max-w-full overflow-hidden rounded-md bg-black/5 dark:bg-white/10" data-test="location-card">
            <span className="relative block h-28 bg-[linear-gradient(135deg,#dfe9d8_25%,#e9efe4_25%,#e9efe4_50%,#dfe9d8_50%,#dfe9d8_75%,#e9efe4_75%)] [background-size:28px_28px] dark:bg-[linear-gradient(135deg,#1e2a24_25%,#24322b_25%,#24322b_50%,#1e2a24_50%,#1e2a24_75%,#24322b_75%)]">
                <span className="absolute top-1/2 left-0 h-2 w-full -translate-y-1/2 bg-white/80 dark:bg-white/15" />
                <span className="absolute top-0 left-1/3 h-full w-2 bg-white/80 dark:bg-white/15" />
                <MapPin className="absolute top-1/2 left-1/2 size-8 -translate-x-1/2 -translate-y-full fill-red-500 text-red-700" />
            </span>
            <span className="block px-2 py-1.5">
                <span className="block truncate text-[13px] font-medium">{l.name || (l.live ? t('Live location') : t('Location'))}</span>
                <span className="block truncate text-[11px] text-[var(--chat-meta)]">{l.address || `${l.lat.toFixed(5)}, ${l.lng.toFixed(5)}`}</span>
            </span>
        </a>
    );
}

export function ContactCard({ c }: { c: ContactMeta }) {
    const { t } = useTrans();

    return (
        <div className="mb-1 w-64 max-w-full overflow-hidden rounded-md bg-black/5 dark:bg-white/10" data-test="contact-card">
            <div className="flex items-center gap-2 p-2">
                <span className="flex size-10 items-center justify-center rounded-full bg-[var(--chat-meta)]/30">
                    <UserRound className="size-5" />
                </span>
                <span className="min-w-0">
                    <span className="block truncate text-[13px] font-medium">{c.name || t('Contact')}</span>
                    {c.phone && <span className="block truncate text-[11px] text-[var(--chat-meta)]">{formatPhone(c.phone)}</span>}
                </span>
            </div>
            {c.phone && (
                <button type="button" onClick={() => navigator.clipboard?.writeText('+' + c.phone)} className="flex w-full items-center justify-center gap-1 border-t border-black/10 py-1.5 text-[13px] font-medium text-[var(--chat-accent)] dark:border-white/10">
                    <Copy className="size-3.5" />
                    {t('Copy number')}
                </button>
            )}
        </div>
    );
}

/** First link in a text: a small card with the site's address (we do not fetch other sites from the browser). */
export function LinkPreview({ text }: { text: string }) {
    const url = /https?:\/\/[^\s<>"')]+/i.exec(text)?.[0];
    if (!url) return null;
    let host = '';
    try {
        host = new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return null;
    }

    return (
        <a href={url} target="_blank" rel="noreferrer noopener" className="mb-1 flex items-center gap-2 rounded-md bg-black/5 p-2 hover:bg-black/10 dark:bg-white/10" data-test="link-preview">
            <span className="flex size-9 shrink-0 items-center justify-center rounded bg-[var(--chat-accent)]/15 text-[var(--chat-accent)]">
                <Link2 className="size-4" />
            </span>
            <span className="min-w-0">
                <span className="block truncate text-[13px] font-medium">{host}</span>
                <span className="block truncate text-[11px] text-[var(--chat-meta)]">{url}</span>
            </span>
            <ExternalLink className="ml-auto size-3.5 shrink-0 opacity-60" />
        </a>
    );
}
