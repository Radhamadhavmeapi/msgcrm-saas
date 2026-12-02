import { usePage } from '@inertiajs/react';
import { Bot, CheckCheck, Clock3, Zap } from 'lucide-react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { useEffect, useState } from 'react';
import { LogoMark } from '@/components/app-logo';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Msg = { from: 'customer' | 'bot'; text: string; time: string };

const script: Msg[] = [
    { from: 'customer', text: 'Hi! Is the Diwali sale still on?', time: '10:24' },
    { from: 'bot', text: 'Yes! 20% off everything till Sunday. Want the catalogue?', time: '10:24' },
    { from: 'customer', text: 'Yes please 🙏', time: '10:25' },
    { from: 'bot', text: 'Here you go 📒 Reply ORDER to place an order on WhatsApp.', time: '10:25' },
];

/** Animated WhatsApp-style conversation: a customer asks, the bot types and auto-replies. Loops. */
export function PhoneMockup() {
    const { t } = useTrans();
    const { brand } = usePage().props;
    const reduce = useReducedMotion();
    const [shown, setShown] = useState(reduce ? script.length : 0);
    const [typing, setTyping] = useState(false);

    useEffect(() => {
        if (reduce) {
            return;
        }

        if (shown >= script.length) {
            const id = setTimeout(() => setShown(0), 4200);

            return () => clearTimeout(id);
        }

        const next = script[shown];
        const delay = shown === 0 ? 900 : next.from === 'bot' ? 1500 : 1600;
        setTyping(next.from === 'bot');
        const id = setTimeout(() => {
            setTyping(false);
            setShown((s) => s + 1);
        }, delay);

        return () => clearTimeout(id);
    }, [shown, reduce]);

    return (
        <div className="relative mx-auto w-[300px]">
            {/* floating stat cards */}
            <motion.div
                className="absolute top-16 -left-32 z-10 hidden rounded-2xl border bg-popover/90 p-3 shadow-lift backdrop-blur xl:block"
                animate={reduce ? undefined : { y: [0, -8, 0] }}
                transition={{ duration: 6, repeat: Infinity, ease: 'easeInOut' }}
            >
                <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <CheckCheck className="size-3.5 text-info" />
                    {t('Delivered')}
                </p>
                <p className="text-2xl font-semibold text-gradient tabular">98%</p>
            </motion.div>
            <motion.div
                className="absolute -right-28 bottom-28 z-10 hidden rounded-2xl border bg-popover/90 p-3 shadow-lift backdrop-blur xl:block"
                animate={reduce ? undefined : { y: [0, 8, 0] }}
                transition={{ duration: 7, repeat: Infinity, ease: 'easeInOut' }}
            >
                <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <Zap className="size-3.5 text-ai" />
                    {t('Auto-reply in')}
                </p>
                <p className="text-2xl font-semibold text-gradient-ai tabular">2s</p>
            </motion.div>
            <motion.div
                className="absolute -right-20 top-6 z-10 hidden items-center gap-2 rounded-full border bg-popover/90 px-3 py-1.5 text-xs shadow-lift backdrop-blur xl:flex"
                animate={reduce ? undefined : { y: [0, -6, 0] }}
                transition={{ duration: 5, repeat: Infinity, ease: 'easeInOut', delay: 1 }}
            >
                <span className="relative inline-flex size-2">
                    <span className="absolute inset-0 animate-pulse-ring rounded-full bg-success" />
                    <span className="relative size-2 rounded-full bg-success" />
                </span>
                {t('3 numbers live')}
            </motion.div>

            {/* phone */}
            <div className="relative rounded-[44px] border border-border-strong bg-[#0b141a] p-2.5 shadow-[0_40px_80px_-20px_rgb(0_0_0/0.6)]">
                <div className="absolute top-3 left-1/2 z-10 h-5 w-24 -translate-x-1/2 rounded-full bg-black" />
                <div className="overflow-hidden rounded-[36px] bg-[#0b141a]">
                    <div className="flex items-center gap-2.5 bg-[#1f2c34] px-4 pt-9 pb-3">
                        <LogoMark className="size-8" />
                        <div className="grid leading-tight">
                            <span className="text-sm font-medium text-white">{brand?.app_name ?? 'MsgCRM'}</span>
                            <span className="flex items-center gap-1 text-[11px] text-emerald-300">
                                <Bot className="size-3" />
                                {typing ? t('typing…') : t('online')}
                            </span>
                        </div>
                    </div>
                    <div
                        className="flex h-[430px] flex-col justify-end gap-2 px-3 py-4"
                        style={{
                            backgroundColor: '#0b141a',
                            backgroundImage: 'radial-gradient(rgb(255 255 255 / 0.04) 1px, transparent 1px)',
                            backgroundSize: '16px 16px',
                        }}
                    >
                        <AnimatePresence initial={false}>
                            {script.slice(0, shown).map((m, i) => (
                                <motion.div
                                    key={`${i}-${shown > i}`}
                                    layout
                                    initial={{ opacity: 0, y: 12, scale: 0.96 }}
                                    animate={{ opacity: 1, y: 0, scale: 1 }}
                                    exit={{ opacity: 0 }}
                                    transition={{ duration: 0.25 }}
                                    className={cn(
                                        'max-w-[80%] rounded-2xl px-3 py-2 text-[13px] leading-snug text-[#e9edef] shadow',
                                        m.from === 'customer' ? 'self-start rounded-tl-sm bg-[#202c33]' : 'self-end rounded-tr-sm bg-[#005c4b]',
                                    )}
                                >
                                    {m.from === 'bot' && (
                                        <span className="mb-0.5 flex items-center gap-1 text-[10px] font-medium text-emerald-300">
                                            <Bot className="size-3" />
                                            {t('Auto-reply')}
                                        </span>
                                    )}
                                    {t(m.text)}
                                    <span className="mt-0.5 flex items-center justify-end gap-1 text-[10px] text-white/50">
                                        {m.time}
                                        {m.from === 'bot' && <CheckCheck className="size-3 text-sky-400" />}
                                    </span>
                                </motion.div>
                            ))}
                            {typing && (
                                <motion.div
                                    key="typing"
                                    initial={{ opacity: 0, y: 8 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={{ opacity: 0 }}
                                    className="flex gap-1 self-end rounded-2xl rounded-tr-sm bg-[#005c4b] px-3 py-3"
                                    aria-hidden
                                >
                                    {[0, 1, 2].map((d) => (
                                        <motion.span
                                            key={d}
                                            className="size-1.5 rounded-full bg-white/70"
                                            animate={{ opacity: [0.3, 1, 0.3] }}
                                            transition={{ duration: 1, repeat: Infinity, delay: d * 0.18 }}
                                        />
                                    ))}
                                </motion.div>
                            )}
                        </AnimatePresence>
                    </div>
                    <div className="flex items-center gap-2 bg-[#1f2c34] px-3 py-2.5">
                        <div className="flex h-9 flex-1 items-center rounded-full bg-[#2a3942] px-4 text-xs text-white/40">{t('Message')}</div>
                        <div className="flex size-9 items-center justify-center rounded-full bg-[#00a884]">
                            <Clock3 className="size-4 text-white" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
