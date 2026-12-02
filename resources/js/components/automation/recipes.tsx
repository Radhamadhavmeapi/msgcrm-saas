import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { ArrowRight, BadgeIndianRupee, Cake, Flame, Hand, Headset, Moon, Sparkles, Star, UtensilsCrossed } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { TileTone } from '@/components/ui/icon-tile';
import { IconTile } from '@/components/ui/icon-tile';
import { useTrans } from '@/hooks/use-trans';
import type { RuleDraft } from './rule-builder';
import type { AutomationProps } from './shared';

type Recipe = { key: string; icon: LucideIcon; tone: TileTone; title: string; desc: string; draft?: RuleDraft; href?: string };

const findTag = (p: AutomationProps, words: string[]) => p.tags.find((x) => words.some((w) => x.name.toLowerCase().includes(w)))?.id;

/** Ready-made rules: one click opens the builder already filled in. */
export function recipes(p: AutomationProps, t: (k: string, r?: Record<string, string | number>) => string): Recipe[] {
    const base: Pick<RuleDraft, 'number_ids' | 'conditions' | 'match_type' | 'keywords' | 'cooldown_minutes' | 'stop_processing'> = { number_ids: [], conditions: [], match_type: 'contains', keywords: [], cooldown_minutes: 0, stop_processing: true };
    const hot = findTag(p, ['hot', 'lead']);

    return [
        {
            key: 'price', icon: BadgeIndianRupee, tone: 'emerald', title: t('Answer price questions'), desc: t('Reply with your price list when someone asks “price”, “rate” or “kitna”.'),
            draft: { ...base, name: t('Price questions'), trigger: 'keyword', keywords: ['price', 'rate', 'cost', 'kitna', 'kitne ka'], cooldown_minutes: 360, steps: [{ type: 'reply_text', text: `${t('Hi {{first_name|there}}! 😊 Here is our price list:')}\n\n• …\n• …\n\n${t('Reply *ORDER* to place an order.')}` }] },
        },
        {
            key: 'welcome', icon: Sparkles, tone: 'violet', title: t('Welcome new contacts'), desc: t('Greet people the first time they message you.'),
            draft: { ...base, name: t('Welcome new contacts'), trigger: 'first_message', stop_processing: false, steps: [{ type: 'reply_text', text: t('{{greeting}} {{first_name|there}}! 👋 Welcome to {{business_name}}. How can we help you today?') }] },
        },
        {
            key: 'away', icon: Moon, tone: 'indigo', title: t('Away after hours'), desc: t('Let people know you are closed, once every few hours.'),
            draft: { ...base, name: t('Away after hours'), trigger: 'any_message', conditions: [{ type: 'hours', value: 'closed' }], cooldown_minutes: 360, stop_processing: false, steps: [{ type: 'reply_text', text: t('Thanks for your message, {{first_name|there}}! 🌙 We are closed right now and will reply as soon as we open.') }] },
        },
        {
            key: 'menu', icon: UtensilsCrossed, tone: 'amber', title: t('Send catalog on “menu”'), desc: t('Reply with your catalog template when someone types menu.'),
            draft: { ...base, name: t('Catalog on menu'), trigger: 'keyword', match_type: 'exact', keywords: ['menu', 'catalog', 'catalogue'], steps: [{ type: 'reply_template', template_id: p.templates[0]?.id ?? null }] },
        },
        {
            key: 'hot', icon: Flame, tone: 'rose', title: t('Tag hot leads'), desc: t('Tag people who say “buy”, “order” or “interested” and tell your team.'),
            draft: { ...base, name: t('Tag hot leads'), trigger: 'keyword', keywords: ['buy', 'order', 'interested', 'book', 'booking'], stop_processing: false, steps: [{ type: 'add_tag', tag_ids: hot ? [hot] : [] }, { type: 'notify_me', user_id: null }] },
        },
        {
            key: 'handoff', icon: Headset, tone: 'sky', title: t('Hand off to a person'), desc: t('When someone asks for a human, assign the chat and notify the team.'),
            draft: { ...base, name: t('Human hand-off'), trigger: 'keyword', keywords: ['agent', 'human', 'talk to person', 'call me', 'customer care'], steps: [{ type: 'reply_text', text: t('Sure {{first_name|}}! 🙋 Connecting you to a team member. Please wait a moment.') }, { type: 'assign_agent', user_id: p.members[0]?.id ?? null }, { type: 'notify_me', user_id: null }] },
        },
        {
            key: 'optout', icon: Hand, tone: 'teal', title: t('Opt-out words'), desc: t('Stop messaging people who say “band karo” or “no more messages”. STOP always works.'),
            draft: { ...base, name: t('Opt-out words'), trigger: 'keyword', keywords: ['band karo', 'no more messages', 'unsubscribe me', 'mat bhejo'], steps: [{ type: 'opt_out' }] },
        },
        {
            key: 'review', icon: Star, tone: 'amber', title: t('Ask for a review'), desc: t('After a chat is resolved, ask for a quick review.'),
            draft: { ...base, name: t('Review request'), trigger: 'resolved', stop_processing: false, cooldown_minutes: 1440 * 30, steps: [{ type: 'reply_text', text: t('Thank you for chatting with {{business_name}}, {{first_name|there}}! 🙏 Could you leave us a quick review? {{business_website}}') }] },
        },
        { key: 'birthday', icon: Cake, tone: 'rose', title: t('Birthday wishes'), desc: t('Send a wish every year on each contact\'s birthday.'), href: '/automation/schedules#birthday' },
    ];
}

export function RecipesGallery({ p, onUse }: { p: AutomationProps; onUse: (draft: RuleDraft) => void }) {
    const { t } = useTrans();

    return (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {recipes(p, t).map((r) => (
                <li key={r.key} className="group flex flex-col gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft transition-shadow hover:shadow-md">
                    <div className="flex items-start gap-3">
                        <IconTile icon={r.icon} tone={r.tone} />
                        <div className="min-w-0">
                            <h3 className="font-semibold tracking-tight">{r.title}</h3>
                            <p className="text-sm text-muted-foreground">{r.desc}</p>
                        </div>
                    </div>
                    <div className="mt-auto">
                        {r.href ? (
                            <Button variant="outline" size="sm" asChild disabled={!p.canManage}>
                                <Link href={r.href}>
                                    {t('Set up')}
                                    <ArrowRight className="size-4" />
                                </Link>
                            </Button>
                        ) : (
                            <Button variant="outline" size="sm" onClick={() => r.draft && onUse(r.draft)} disabled={!p.canManage}>
                                {t('Use recipe')}
                                <ArrowRight className="size-4" />
                            </Button>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}
