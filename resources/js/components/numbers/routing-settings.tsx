import { router } from '@inertiajs/react';
import { Route } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

export type RoutingProps = {
    mode: 'off' | 'round_robin' | 'least_busy' | 'sticky';
    branch_id: number | null;
    branches: { id: number; name: string }[];
    members: { id: number; name: string; role: string; all: boolean; on: boolean; available: boolean }[];
    hours: Record<string, [string, string] | null>;
    timezone: string;
    away_enabled: boolean;
    away_text: string;
    can_team: boolean;
};

const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
const DAY_LABEL: Record<(typeof DAYS)[number], string> = { mon: 'Mon', tue: 'Tue', wed: 'Wed', thu: 'Thu', fri: 'Fri', sat: 'Sat', sun: 'Sun' };

/** Numbers → number → Team & routing: who works the chats, how new chats are assigned, business hours + outside-hours reply. */
export function RoutingSettings({ numberId, routing }: { numberId: number; routing: RoutingProps }) {
    const { t } = useTrans();
    const [mode, setMode] = useState(routing.mode);
    const [branch, setBranch] = useState<number | null>(routing.branch_id);
    const [hours, setHours] = useState(routing.hours ?? {});
    const [away, setAway] = useState(routing.away_enabled);
    const [awayText, setAwayText] = useState(routing.away_text);
    const [team, setTeam] = useState<number[]>(routing.members.filter((m) => m.on && !m.all).map((m) => m.id));
    const [saving, setSaving] = useState(false);
    const limited = routing.members.filter((m) => (m.role === 'agent' || m.role === 'viewer') && !m.all);
    const modes = [
        { v: 'off', l: t('Off') },
        { v: 'round_robin', l: t('Round-robin among its agents') },
        { v: 'least_busy', l: t('Least busy agent') },
        { v: 'sticky', l: t('Sticky: same contact → same agent') },
    ];
    const save = () => {
        setSaving(true);
        router.put(
            `/numbers/${numberId}/routing`,
            { routing_mode: mode, branch_id: branch, hours, away_enabled: away, away_text: awayText, ...(routing.can_team ? { member_ids: team } : {}) },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    return (
        <div className="grid gap-4" data-test="number-routing">
            <div className="grid gap-2">
                <Label>{t('Auto-assign new chats')}</Label>
                <Select value={mode} onValueChange={(v) => setMode(v as RoutingProps['mode'])}>
                    <SelectTrigger className="min-h-11">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {modes.map((m) => (
                            <SelectItem key={m.v} value={m.v}>
                                {m.l}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <p className="text-xs text-muted-foreground">{t('Only available agents inside their working hours get chats. They see them under "Assigned to me".')}</p>
            </div>

            {routing.branches.length > 0 && (
                <div className="grid gap-2">
                    <Label>{t('Branch')}</Label>
                    <Select value={branch ? String(branch) : 'none'} onValueChange={(v) => setBranch(v === 'none' ? null : Number(v))}>
                        <SelectTrigger className="min-h-11">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">{t('No branch')}</SelectItem>
                            {routing.branches.map((b) => (
                                <SelectItem key={b.id} value={String(b.id)}>
                                    {b.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}

            <div className="grid gap-2">
                <Label>{t('Team on this number')}</Label>
                <div className="grid gap-1 rounded-md border p-2">
                    {routing.members.map((m) => (
                        <label key={m.id} className="flex min-h-11 items-center gap-2 text-sm">
                            <Checkbox
                                checked={m.all || team.includes(m.id)}
                                disabled={m.all || !routing.can_team || !limited.some((x) => x.id === m.id)}
                                onCheckedChange={(c) => setTeam((v) => (c ? [...v, m.id] : v.filter((x) => x !== m.id)))}
                            />
                            <span className="flex-1">{m.name}</span>
                            <span className="text-xs text-muted-foreground">
                                {t(`role.${m.role}`)}
                                {m.all ? ` · ${t('All numbers')}` : ''}
                                {!m.available ? ` · ${t('Away')}` : ''}
                            </span>
                        </label>
                    ))}
                </div>
            </div>

            <div className="grid gap-2">
                <Label>{t('Business hours')}</Label>
                <div className="grid gap-1.5">
                    {DAYS.map((d) => {
                        const span = hours[d] ?? null;
                        return (
                            <div key={d} className="flex flex-wrap items-center gap-2 text-sm">
                                <label className="flex min-h-11 w-24 items-center gap-2">
                                    <Checkbox checked={!!span} onCheckedChange={(c) => setHours((h) => ({ ...h, [d]: c ? ['09:00', '19:00'] : null }))} />
                                    {t(DAY_LABEL[d])}
                                </label>
                                {span ? (
                                    <>
                                        <Input type="time" className="h-11 w-28" value={span[0]} onChange={(e) => setHours((h) => ({ ...h, [d]: [e.target.value, span[1]] }))} />
                                        <span>–</span>
                                        <Input type="time" className="h-11 w-28" value={span[1]} onChange={(e) => setHours((h) => ({ ...h, [d]: [span[0], e.target.value] }))} />
                                    </>
                                ) : (
                                    <span className="text-muted-foreground">{t('Closed')}</span>
                                )}
                            </div>
                        );
                    })}
                </div>
            </div>

            <label className="flex min-h-11 items-center justify-between gap-4">
                <span className="text-sm font-medium">{t('Auto-reply outside business hours')}</span>
                <Switch checked={away} onCheckedChange={setAway} />
            </label>
            {away && <Textarea value={awayText} onChange={(e) => setAwayText(e.target.value)} rows={3} maxLength={4096} />}

            <Button onClick={save} disabled={saving} className="min-h-11 w-fit gap-1.5">
                <Route className="size-4" />
                {t('Save team & routing')}
            </Button>
        </div>
    );
}
