import { Head, router, useForm } from '@inertiajs/react';
import { DatabaseBackup, Download, Loader2, Play, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useAsk } from '@/components/admin/confirm-dialog';
import type { Remote } from '@/components/admin/remote-backup';
import { RemoteBackupCard } from '@/components/admin/remote-backup';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes } from '@/lib/template';

type Backup = { id: string; label: string; stamp: string; at: string; db_bytes: number; total_bytes: number };

export default function Backups({ backups, scannedAt, running, schedule, remote }: { backups: Backup[]; scannedAt: string | null; running: boolean; schedule: string; remote: Remote }) {
    const { t, locale } = useTrans();
    const ask = useAsk();
    const [downloading, setDownloading] = useState<Backup | null>(null);
    const form = useForm({ id: '', password: '' });
    const last = backups[0];
    const fmt = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
    const label: Record<string, string> = { nightly: t('Nightly'), predeploy: t('Before deploy'), manual: t('Manual') };

    return (
        <>
            <Head title={t('Backups')} />
            <PageBody>
                <PageHeader icon={DatabaseBackup} tone="indigo" title={t('Backups')} description={schedule}
                    stats={[{ label: t('Last backup'), value: last ? (relativeTime(last.at, locale) ?? '—') : '—' }, { label: t('Database size'), value: last ? formatBytes(last.db_bytes) : '—' }, { label: t('Backups kept'), value: backups.length }]}
                    actions={<Button variant="gradient" disabled={running} onClick={() => ask(t('Run a backup now?'), () => router.post('/admin/backups/run', {}, { preserveScroll: true }), { description: t('Dumps the database and copies uploads in the background (a few minutes). Sending keeps working.'), destructive: false, confirmLabel: t('Run backup') })} data-test="run-backup">{running ? <Loader2 className="animate-spin" /> : <Play />}{running ? t('Backup running…') : t('Run backup now')}</Button>} />
                <RemoteBackupCard remote={remote} />
                <h2 className="mt-2 text-sm font-semibold">{t('On this server')}</h2>
                <p className="flex items-center gap-1.5 text-xs text-muted-foreground"><ShieldCheck className="size-3.5" />{t('Downloads contain every customer\'s data: you are asked for your password, the link works once for one hour, and each step is audit-logged.')}{scannedAt && ` ${t('List updated :when.', { when: relativeTime(scannedAt, locale) ?? '' })}`}</p>
                {backups.length === 0 ? <EmptyState icon={DatabaseBackup} title={t('No backups found yet')} description={t('The list refreshes every 5 minutes.')} /> : (
                    <div className="overflow-x-auto rounded-2xl border bg-card/80 shadow-soft">
                        <table className="w-full min-w-[36rem] text-sm" data-test="backups-table">
                            <thead className="text-xs text-muted-foreground"><tr className="border-b"><th className="px-4 py-2 text-left font-medium">{t('When')}</th><th className="px-4 py-2 text-left font-medium">{t('Type')}</th><th className="px-4 py-2 text-right font-medium">{t('Database')}</th><th className="px-4 py-2 text-right font-medium">{t('Total')}</th><th className="px-4 py-2" /></tr></thead>
                            <tbody>
                                {backups.map((b) => (
                                    <tr key={b.id} className="border-b last:border-0">
                                        <td className="px-4 py-2">{fmt(b.at)} <span className="text-xs text-muted-foreground">{relativeTime(b.at, locale)}</span></td>
                                        <td className="px-4 py-2"><Badge variant={b.label === 'manual' ? 'brand' : 'muted'}>{label[b.label] ?? b.label}</Badge></td>
                                        <td className="px-4 py-2 text-right tabular">{formatBytes(b.db_bytes)}</td>
                                        <td className="px-4 py-2 text-right tabular">{formatBytes(b.total_bytes)}</td>
                                        <td className="px-4 py-2 text-right"><Button size="sm" variant="ghost" onClick={() => { form.setData({ id: b.id, password: '' }); setDownloading(b); }}><Download className="size-3.5" />{t('Download DB')}</Button></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </PageBody>
            <Dialog open={!!downloading} onOpenChange={(o) => !o && setDownloading(null)}>
                <DialogContent className="rounded-2xl sm:max-w-sm">
                    <DialogHeader><DialogTitle>{t('Confirm it is you')}</DialogTitle><DialogDescription>{t('Enter your password to prepare the database dump from :when.', { when: downloading ? fmt(downloading.at) : '' })}</DialogDescription></DialogHeader>
                    <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/admin/backups/download', { preserveScroll: true, onSuccess: () => { form.reset('password'); setDownloading(null); } }); }}>
                        <div className="grid gap-1.5"><Label htmlFor="bk-pw">{t('Password')}</Label><Input id="bk-pw" type="password" autoComplete="current-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} autoFocus /><InputError message={form.errors.password} /></div>
                        <DialogFooter><Button type="submit" disabled={form.processing || !form.data.password}>{t('Prepare download')}</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

Backups.layout = { breadcrumbs: [{ title: 'Backups', href: '/admin/backups' }] };
