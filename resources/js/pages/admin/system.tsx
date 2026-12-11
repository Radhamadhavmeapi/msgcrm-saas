import { Head, router } from '@inertiajs/react';
import { Activity, Cpu, Database, ExternalLink, HardDrive, Layers3, MousePointerClick, Server, Smartphone } from 'lucide-react';
import type { ReactNode } from 'react';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { LiveDot } from '@/components/ui/live-dot';
import { Meter } from '@/components/ui/meter';
import { Stagger, StaggerItem } from '@/components/ui/motion';
import { useAsk } from '@/components/admin/confirm-dialog';
import { useTrans } from '@/hooks/use-trans';
import { formatDateTime } from '@/lib/time';

type Props = {
    horizon: { status: string; masters: number };
    queues: { name: string; size: number | null }[];
    failedJobs: number | null;
    failedList: { uuid: string; queue: string; job: string; error: string; failed_at: string }[];
    engine: { ok: boolean; uptime_s: number; sessions: number; connected: number; memory_mb: number } | null;
    disks: { path: string; free: number; total: number }[];
    database: { driver: string; size_mb: number | null } | null;
    redis: { used_memory: string | null } | null;
    versions: { php: string; laravel: string; commit: string | null };
    interactive: {
        kinds: { kind: 'buttons' | 'list' | 'cta'; native: number; fallback: number; failed: number; text: number; rate: number | null }[];
        text_mode_numbers: { id: number; phone: string | null; until: string }[];
    } | null;
    stability: {
        days: { date: string; planned: number; unplanned: number; drops: number; numbers: number }[];
        unplanned: { at: string; reason: 'memory' | 'crash' | 'manual' | 'unknown'; memory_mb: number | null; detail: string | null }[];
    } | null;
};

function Tile({ icon: Icon, title, status, children }: { icon: typeof Activity; title: string; status: 'ok' | 'warn' | 'down'; children: ReactNode }) {
    const dot = status === 'ok' ? 'connected' : status === 'warn' ? 'connecting' : 'disconnected';

    return (
        <section className="flex h-full flex-col gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm">
            <div className="flex items-center gap-2">
                <div className="flex size-9 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                    <Icon className="size-4" />
                </div>
                <h2 className="font-semibold">{title}</h2>
                <LiveDot status={dot} className="ml-auto" label={status} />
            </div>
            <div className="text-sm">{children}</div>
        </section>
    );
}

const gb = (b: number) => (b / 1024 ** 3).toFixed(1);
const uptime = (s: number) => (s > 86400 ? `${Math.floor(s / 86400)}d ${Math.floor((s % 86400) / 3600)}h` : s > 3600 ? `${Math.floor(s / 3600)}h ${Math.floor((s % 3600) / 60)}m` : `${Math.floor(s / 60)}m`);

export default function AdminSystem({ horizon, queues, failedJobs, failedList, engine, disks, database, redis, versions, interactive, stability }: Props) {
    const ask = useAsk();
    const { t } = useTrans();

    return (
        <>
            <Head title={t('System')} />
            <PageBody>
                <PageHeader icon={Activity} tone="sky"
                    title={t('System')}
                    description={t('Queues, WhatsApp engine and server resources.')}
                    actions={
                        <Button asChild variant="outline">
                            <a href="/admin/horizon" target="_blank" rel="noreferrer">
                                <ExternalLink />
                                {t('Open Horizon')}
                            </a>
                        </Button>
                    }
                />
                <Stagger className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <StaggerItem>
                        <Tile icon={Layers3} title="Horizon" status={horizon.status === 'running' ? 'ok' : horizon.status === 'paused' ? 'warn' : 'down'}>
                            <p>
                                <Badge variant={horizon.status === 'running' ? 'success' : 'danger'}>{t(horizon.status)}</Badge>
                            </p>
                            <ul className="mt-3 grid gap-1 text-muted-foreground">
                                {queues.map((q) => (
                                    <li key={q.name} className="flex justify-between">
                                        <span>
                                            {t('Queue')} <code className="font-mono">{q.name}</code>
                                        </span>
                                        <span className="tabular">{q.size ?? '—'}</span>
                                    </li>
                                ))}
                                <li className="flex justify-between">
                                    <span>{t('Failed jobs')}</span>
                                    <span className={failedJobs ? 'font-medium text-destructive-foreground tabular' : 'tabular'}>{failedJobs ?? '—'}</span>
                                </li>
                            </ul>
                        </Tile>
                    </StaggerItem>
                    <StaggerItem>
                        <Tile icon={Smartphone} title={t('WhatsApp engine')} status={engine?.ok ? 'ok' : 'down'}>
                            {engine ? (
                                <ul className="grid gap-1 text-muted-foreground">
                                    <li className="flex justify-between">
                                        <span>{t('Connected numbers')}</span>
                                        <span className="font-medium text-foreground tabular">
                                            {engine.connected} / {engine.sessions}
                                        </span>
                                    </li>
                                    <li className="flex justify-between">
                                        <span>{t('Memory')}</span>
                                        <span className="tabular">{engine.memory_mb} MB</span>
                                    </li>
                                    <li className="flex justify-between">
                                        <span>{t('Uptime')}</span>
                                        <span className="tabular">{uptime(engine.uptime_s)}</span>
                                    </li>
                                </ul>
                            ) : (
                                <p className="text-destructive-foreground">{t('Engine not reachable.')}</p>
                            )}
                        </Tile>
                    </StaggerItem>
                    <StaggerItem>
                        <Tile icon={HardDrive} title={t('Disk space')} status={disks.some((d) => d.free / d.total < 0.1) ? 'warn' : 'ok'}>
                            <div className="grid gap-3">
                                {disks.map((d) => (
                                    <Meter key={d.path} label={d.path} used={Number(gb(d.total - d.free))} limit={Number(gb(d.total))} />
                                ))}
                                <p className="text-xs text-muted-foreground">{t('GB used of total')}</p>
                            </div>
                        </Tile>
                    </StaggerItem>
                    <StaggerItem>
                        <Tile icon={Database} title={t('Database')} status={database ? 'ok' : 'down'}>
                            <p className="text-muted-foreground">
                                {database?.driver} · <span className="tabular">{database?.size_mb ?? '—'} MB</span>
                            </p>
                        </Tile>
                    </StaggerItem>
                    <StaggerItem>
                        <Tile icon={Server} title="Redis" status={redis ? 'ok' : 'down'}>
                            <p className="text-muted-foreground">
                                {t('Memory used')}: <span className="tabular">{redis?.used_memory ?? '—'}</span>
                            </p>
                        </Tile>
                    </StaggerItem>
                    <StaggerItem>
                        <Tile icon={Cpu} title={t('Versions')} status="ok">
                            <ul className="grid gap-1 text-muted-foreground">
                                <li>PHP {versions.php}</li>
                                <li>Laravel {versions.laravel}</li>
                                <li>
                                    {t('Commit')} <code className="font-mono">{versions.commit?.slice(0, 7) ?? '—'}</code>
                                </li>
                            </ul>
                        </Tile>
                    </StaggerItem>
                    {interactive && (
                        <StaggerItem>
                            <Tile icon={MousePointerClick} title={t('Interactive messages (30 days)')} status={interactive.text_mode_numbers.length ? 'warn' : 'ok'}>
                                <table className="w-full text-xs" data-test="interactive-stats">
                                    <thead className="text-muted-foreground">
                                        <tr>
                                            <th className="text-left font-normal">{t('Type')}</th>
                                            <th className="text-right font-normal">{t('Native')}</th>
                                            <th className="text-right font-normal">{t('Text menu')}</th>
                                            <th className="text-right font-normal">{t('Failed')}</th>
                                            <th className="text-right font-normal">{t('Success')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="tabular">
                                        {interactive.kinds.map((k) => (
                                            <tr key={k.kind}>
                                                <td>{{ buttons: t('Buttons'), list: t('List'), cta: t('CTA') }[k.kind]}</td>
                                                <td className="text-right">{k.native}</td>
                                                <td className="text-right" title={t(':n by setting', { n: k.text })}>{k.fallback + k.text}</td>
                                                <td className="text-right">{k.failed}</td>
                                                <td className="text-right font-medium">{k.rate === null ? '—' : `${k.rate}%`}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                {interactive.text_mode_numbers.map((n) => (
                                    <p key={n.id} className="mt-1 text-xs text-muted-foreground">
                                        {t(':number uses text menus until :until (native refused 3 times in a row).', { number: n.phone ? `+${n.phone}` : `#${n.id}`, until: formatDateTime(n.until) })}
                                    </p>
                                ))}
                            </Tile>
                        </StaggerItem>
                    )}
                </Stagger>

                {stability && <Stability data={stability} />}

                <section id="failed-jobs" className="scroll-mt-20 rounded-2xl border bg-card/80 p-5 shadow-soft">
                    <div className="mb-3 flex flex-wrap items-center gap-2">
                        <h2 className="flex-1 text-sm font-semibold">{t('Failed jobs')}</h2>
                        {failedList.length > 1 && (
                            <>
                                <Button size="sm" variant="outline" onClick={() => router.post('/admin/system/failed-jobs/retry-all', {}, { preserveScroll: true })}>
                                    {t('Retry all')}
                                </Button>
                                <Button size="sm" variant="ghost" onClick={() => ask(t('Remove all failed jobs?'), () => router.delete('/admin/system/failed-jobs', { preserveScroll: true }))}>
                                    {t('Clear all')}
                                </Button>
                            </>
                        )}
                    </div>
                    {failedList.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('No failed jobs. 🎉')}</p>
                    ) : (
                        <ul className="divide-y">
                            {failedList.map((j) => (
                                <li key={j.uuid} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                                    <div className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="font-medium">{j.job}</span>
                                        <span className="font-mono text-xs break-words text-muted-foreground">{j.error}</span>
                                        <span className="text-xs text-muted-foreground">
                                            {j.queue} · {j.failed_at}
                                        </span>
                                    </div>
                                    <Button size="sm" variant="outline" onClick={() => router.post(`/admin/system/failed-jobs/${j.uuid}/retry`, {}, { preserveScroll: true })}>
                                        {t('Retry')}
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => router.delete(`/admin/system/failed-jobs/${j.uuid}`, { preserveScroll: true })}>
                                        {t('Remove')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </PageBody>
        </>
    );
}

/** Engine restarts (planned = deploys) and unplanned number drops per day, last 7 days (IST): is the engine stable? */
function Stability({ data }: { data: NonNullable<Props['stability']> }) {
    const { t } = useTrans();
    const unplanned = data.days.reduce((n, d) => n + d.unplanned, 0);
    const reason = { memory: t('memory limit'), crash: t('crash'), manual: t('manual restart'), unknown: t('unknown') };

    return (
        <section id="stability" className="scroll-mt-20 rounded-2xl border bg-card/80 p-5 shadow-soft" data-test="engine-stability">
            <div className="mb-3 flex flex-wrap items-center gap-2">
                <h2 className="flex-1 text-sm font-semibold">{t('Engine restarts / unplanned drops (7 days)')}</h2>
                <Badge variant={unplanned ? 'danger' : 'success'}>{unplanned ? t(':n unplanned restarts', { n: unplanned }) : t('No unplanned restarts')}</Badge>
            </div>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 text-left font-normal">{t('Day')}</th>
                            <th className="py-1 text-right font-normal">{t('Planned restarts (deploys)')}</th>
                            <th className="py-1 text-right font-normal">{t('Unplanned restarts')}</th>
                            <th className="py-1 text-right font-normal">{t('Unplanned drops')}</th>
                            <th className="py-1 text-right font-normal">{t('Numbers affected')}</th>
                        </tr>
                    </thead>
                    <tbody className="tabular">
                        {data.days.map((d) => (
                            <tr key={d.date} className="border-t">
                                <td className="py-1.5">{new Date(`${d.date}T12:00:00`).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' })}</td>
                                <td className="py-1.5 text-right text-muted-foreground">{d.planned}</td>
                                <td className={d.unplanned ? 'py-1.5 text-right font-medium text-destructive-foreground' : 'py-1.5 text-right'}>{d.unplanned}</td>
                                <td className="py-1.5 text-right">{d.drops}</td>
                                <td className="py-1.5 text-right text-muted-foreground">{d.numbers}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="mt-2 text-xs text-muted-foreground">{t('Drops = a number lost its connection on its own (not on purpose, not during a deploy); most reconnect within seconds.')}</p>
            {data.unplanned.length > 0 && (
                <ul className="mt-3 divide-y text-sm">
                    {data.unplanned.map((r) => (
                        <li key={r.at} className="grid gap-0.5 py-2">
                            <span className="font-medium">
                                {formatDateTime(r.at)} · {reason[r.reason] ?? r.reason}
                                {r.memory_mb ? ` · ${r.memory_mb} MB` : ''}
                            </span>
                            {r.detail && <span className="font-mono text-xs break-words whitespace-pre-line text-muted-foreground">{r.detail}</span>}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

AdminSystem.layout = { breadcrumbs: [{ title: 'System', href: '/admin/system' }] };
