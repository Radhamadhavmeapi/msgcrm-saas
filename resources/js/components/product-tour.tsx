import { router } from '@inertiajs/react';
import { Bot, ChartNoAxesCombined, Megaphone, MessagesSquare, Rocket, Smartphone } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { IconTile } from '@/components/ui/icon-tile';
import type { TileTone } from '@/components/ui/icon-tile';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

const STEPS: { icon: typeof Rocket; tone: TileTone; title: string; body: string; href?: string }[] = [
    { icon: Rocket, tone: 'emerald', title: 'Welcome aboard!', body: 'A quick look at the five places you will use most. It takes under a minute.' },
    { icon: Smartphone, tone: 'sky', title: 'Numbers', body: 'Link your WhatsApp number with a QR code or pairing code. Its health, limits and warm-up live here too.', href: '/numbers' },
    { icon: Megaphone, tone: 'violet', title: 'Campaigns & Quick Send', body: 'Send to a list, a tag or a segment with safe delays, opt-out handling and live progress.', href: '/campaigns' },
    { icon: MessagesSquare, tone: 'indigo', title: 'Live Chat', body: 'One shared inbox for your team: assign chats, add notes, use quick replies.', href: '/live-chat' },
    { icon: Bot, tone: 'amber', title: 'Automation & chatbots', body: 'Welcome and away messages, keyword replies, and drag-and-drop chatbot flows.', href: '/automation' },
    { icon: ChartNoAxesCombined, tone: 'teal', title: 'Reports & Help', body: 'See what works in Reports. Stuck? Open Help from your profile menu or press Ctrl K and search.', href: '/help' },
];

/** First-login product tour: a short step-through dialog. Finishing or skipping saves it as done. */
export function ProductTour() {
    const { t } = useTrans();
    const [open, setOpen] = useState(true);
    const [i, setI] = useState(0);
    const step = STEPS[i];
    const finish = () => {
        setOpen(false);
        router.post('/onboarding', { tour_done: true }, { preserveScroll: true, preserveState: true });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && finish()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader className="items-center text-center">
                    <IconTile icon={step.icon} tone={step.tone} />
                    <DialogTitle className="mt-2">{t(step.title)}</DialogTitle>
                    <DialogDescription>{t(step.body)}</DialogDescription>
                </DialogHeader>
                <div className="flex justify-center gap-1.5" aria-label={t('Step :n of :total', { n: i + 1, total: STEPS.length })}>
                    {STEPS.map((_, k) => (
                        <span key={k} className={cn('h-1.5 rounded-full transition-all', k === i ? 'w-5 bg-brand' : 'w-1.5 bg-muted')} />
                    ))}
                </div>
                <DialogFooter className="flex-row justify-between gap-2 sm:justify-between">
                    <Button variant="ghost" onClick={finish}>
                        {t('Skip tour')}
                    </Button>
                    <div className="flex gap-2">
                        {i > 0 && (
                            <Button variant="outline" onClick={() => setI(i - 1)}>
                                {t('Back')}
                            </Button>
                        )}
                        {i < STEPS.length - 1 ? (
                            <Button variant="gradient" onClick={() => setI(i + 1)}>
                                {t('Next')}
                            </Button>
                        ) : (
                            <Button variant="gradient" onClick={finish}>
                                {t('Get started')}
                            </Button>
                        )}
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
