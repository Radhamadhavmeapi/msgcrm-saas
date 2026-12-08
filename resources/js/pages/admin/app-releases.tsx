import { Head, router, useForm } from '@inertiajs/react';
import { Download, ExternalLink, Pencil, Plus, Smartphone, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useAsk } from '@/components/admin/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes } from '@/lib/template';
import { formatDateTime } from '@/lib/time';

type Release = {
    id: number; version_code: number; version_name: string; notes: string | null; apk_size: number | null; sha256: string | null; required: boolean;
    min_version_code: number | null; status: 'draft' | 'published'; source: string; has_apk: boolean; published_at: string | null; created_at: string;
};
type Props = {
    releases: Release[]; latest: { version_code: number; version_name: string } | null; minimum: number | null;
    versions: { name: string; code: number; users: number }[];
    outdated: { id: number; name: string; email: string; app_version_name: string; app_version_code: number; app_seen_at: string | null }[];
    downloadPage: string;
};

/** Admin → Android App: releases (draft/published), minimum version, and who runs which app version. */
export default function AppReleases({ releases, latest, minimum, versions, outdated, downloadPage }: Props) {
    const { t } = useTrans();
    const ask = useAsk();
    const [editing, setEditing] = useState<Release | 'new' | null>(null);
    const totalUsers = versions.reduce((s, v) => s + v.users, 0);

    return (
        <>
            <Head title={t('Android App')} />
            <PageBody>
                <PageHeader icon={Smartphone} tone="emerald" title={t('Android App')} description={t('Upload APKs, publish updates and see which app version people use.')}
                    stats={[{ label: t('Latest published'), value: latest ? `v${latest.version_name} (${latest.version_code})` : '—' }, { label: t('Minimum version'), value: minimum ?? '—' }, { label: t('App users (30 days)'), value: totalUsers }]}
                    actions={<>
                        <Button variant="outline" asChild><a href={downloadPage} target="_blank" rel="noreferrer"><ExternalLink />{t('Download page')}</a></Button>
                        <Button variant="gradient" onClick={() => setEditing('new')} data-test="new-release"><Plus />{t('New release')}</Button>
                    </>} />

                {releases.length === 0 ? <EmptyState icon={Smartphone} title={t('No releases yet')} description={t('Builds from GitHub Actions arrive here as drafts.')} /> : (
                    <div className="overflow-x-auto rounded-2xl border bg-card/80 shadow-soft">
                        <table className="w-full text-sm" data-test="releases-table">
                            <thead className="text-xs text-muted-foreground"><tr className="border-b">
                                <th className="px-4 py-2 text-left font-medium">{t('Version')}</th><th className="px-4 py-2 text-left font-medium">{t('Status')}</th>
                                <th className="px-4 py-2 text-left font-medium">{t('Update type')}</th><th className="px-4 py-2 text-left font-medium">{t('APK')}</th>
                                <th className="px-4 py-2 text-left font-medium">{t('Published')}</th><th className="px-4 py-2" />
                            </tr></thead>
                            <tbody>
                                {releases.map((r) => (
                                    <tr key={r.id} className="border-b align-top last:border-0">
                                        <td className="px-4 py-2"><div className="font-medium">v{r.version_name} <span className="text-xs text-muted-foreground">({r.version_code})</span></div>{r.notes && <p className="max-w-md text-xs whitespace-pre-line text-muted-foreground">{r.notes}</p>}</td>
                                        <td className="px-4 py-2"><Badge variant={r.status === 'published' ? 'brand' : 'muted'}>{r.status === 'published' ? t('Published') : t('Draft')}</Badge>{r.source === 'ci' && <span className="ml-1 text-xs text-muted-foreground">CI</span>}</td>
                                        <td className="px-4 py-2">{r.required ? t('Required') : t('Optional')}{r.min_version_code ? <div className="text-xs text-muted-foreground">{t('Minimum :code', { code: r.min_version_code })}</div> : null}</td>
                                        <td className="px-4 py-2">{r.has_apk ? <a className="inline-flex items-center gap-1 text-brand hover:underline" href={`/admin/app-releases/${r.id}/apk`}><Download className="size-3.5" />{formatBytes(r.apk_size ?? 0)}</a> : <span className="text-muted-foreground">{t('Not uploaded')}</span>}{r.sha256 && <div className="font-mono text-[10px] text-muted-foreground" title={r.sha256}>{r.sha256.slice(0, 16)}…</div>}</td>
                                        <td className="px-4 py-2 text-xs text-muted-foreground">{r.published_at ? formatDateTime(r.published_at) : '—'}</td>
                                        <td className="px-4 py-2 text-right whitespace-nowrap">
                                            {r.status === 'published'
                                                ? <Button size="sm" variant="outline" onClick={() => ask(t('Unpublish v:v?', { v: r.version_name }), () => router.post(`/admin/app-releases/${r.id}/unpublish`, {}, { preserveScroll: true }), { description: t('The app stops offering it; the previous published version becomes the latest.'), confirmLabel: t('Unpublish') })}>{t('Unpublish')}</Button>
                                                : <Button size="sm" variant="gradient" disabled={!r.has_apk} onClick={() => ask(t('Publish v:v?', { v: r.version_name }), () => router.post(`/admin/app-releases/${r.id}/publish`, {}, { preserveScroll: true }), { description: r.required ? t('Required update: older apps must update before they can be used.') : t('Optional update: the app offers it on the next launch.'), destructive: false, confirmLabel: t('Publish') })} data-test="publish">{t('Publish')}</Button>}
                                            <Button size="icon" variant="ghost" onClick={() => setEditing(r)} aria-label={t('Edit')}><Pencil /></Button>
                                            {r.status === 'draft' && <Button size="icon" variant="ghost" onClick={() => ask(t('Delete v:v?', { v: r.version_name }), () => router.delete(`/admin/app-releases/${r.id}`, { preserveScroll: true }))} aria-label={t('Delete')}><Trash2 /></Button>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="rounded-2xl border bg-card/80 p-5 shadow-soft" data-test="app-versions">
                        <h2 className="text-sm font-semibold">{t('Users per app version (last 30 days)')}</h2>
                        {versions.length === 0 ? <p className="mt-2 text-sm text-muted-foreground">{t('Nobody has opened the app yet.')}</p> : (
                            <ul className="mt-3 grid gap-2">
                                {versions.map((v) => (
                                    <li key={`${v.name}-${v.code}`} className="grid gap-1">
                                        <div className="flex justify-between text-sm"><span>v{v.name} <span className="text-xs text-muted-foreground">({v.code})</span></span><span className="tabular-nums">{v.users}</span></div>
                                        <div className="h-2 rounded-full bg-muted"><div className="h-2 rounded-full bg-brand" style={{ width: `${Math.max(3, (v.users / Math.max(1, totalUsers)) * 100)}%` }} /></div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                    <section className="rounded-2xl border bg-card/80 p-5 shadow-soft" data-test="app-outdated">
                        <h2 className="text-sm font-semibold">{t('Users on an older version')}</h2>
                        {outdated.length === 0 ? <p className="mt-2 text-sm text-muted-foreground">{t('Everyone is up to date.')}</p> : (
                            <ul className="mt-3 divide-y text-sm">
                                {outdated.map((u) => (
                                    <li key={u.id} className="flex items-center justify-between gap-3 py-2">
                                        <a href={`/admin/users/${u.id}`} className="min-w-0 hover:underline"><div className="truncate font-medium">{u.name}</div><div className="truncate text-xs text-muted-foreground">{u.email}</div></a>
                                        <div className="text-right text-xs"><div>v{u.app_version_name} ({u.app_version_code})</div>{u.app_seen_at && <div className="text-muted-foreground">{formatDateTime(u.app_seen_at)}</div>}</div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </PageBody>
            {editing && <ReleaseDialog release={editing === 'new' ? null : editing} suggestCode={releases[0] ? releases[0].version_code + 1 : 10000} onClose={() => setEditing(null)} />}
        </>
    );
}

function ReleaseDialog({ release, suggestCode, onClose }: { release: Release | null; suggestCode: number; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm<{ version_code: string; version_name: string; notes: string; required: boolean; min_version_code: string; apk: File | null; _method?: string }>({
        version_code: String(release?.version_code ?? suggestCode), version_name: release?.version_name ?? '', notes: release?.notes ?? '',
        required: release?.required ?? false, min_version_code: release?.min_version_code ? String(release.min_version_code) : '', apk: null,
        ...(release ? { _method: 'put' } : {}),
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, min_version_code: d.min_version_code || null, required: d.required ? 1 : 0 }));
        form.post(release ? `/admin/app-releases/${release.id}` : '/admin/app-releases', { forceFormData: true, preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{release ? t('Edit v:v', { v: release.version_name }) : t('New release')}</DialogTitle>
                        <DialogDescription>{t('Saved as a draft. Publish it when you have tested the APK on a phone.')}</DialogDescription>
                    </DialogHeader>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-1.5"><Label htmlFor="vn">{t('Version name')}</Label><Input id="vn" placeholder="1.0.0" value={form.data.version_name} onChange={(e) => form.setData('version_name', e.target.value)} /><InputError message={form.errors.version_name} /></div>
                        <div className="grid gap-1.5"><Label htmlFor="vc">{t('Version code')}</Label><Input id="vc" inputMode="numeric" value={form.data.version_code} onChange={(e) => form.setData('version_code', e.target.value)} /><InputError message={form.errors.version_code} /></div>
                    </div>
                    <div className="grid gap-1.5"><Label htmlFor="notes">{t("What's new")}</Label><Textarea id="notes" rows={4} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} /><InputError message={form.errors.notes} /></div>
                    <div className="grid gap-1.5"><Label htmlFor="apk">{t('APK file')}{release?.has_apk ? ` (${t('leave empty to keep the current one')})` : ''}</Label><Input id="apk" type="file" accept=".apk,application/vnd.android.package-archive" onChange={(e) => form.setData('apk', e.target.files?.[0] ?? null)} /><InputError message={form.errors.apk} /></div>
                    <label className="flex min-h-11 items-center justify-between gap-3 rounded-xl border px-3 py-2 text-sm"><span><span className="font-medium">{t('Required update')}</span><span className="block text-xs text-muted-foreground">{t('Older apps are blocked until they update.')}</span></span><Switch checked={form.data.required} onCheckedChange={(v) => form.setData('required', v)} /></label>
                    <div className="grid gap-1.5"><Label htmlFor="min">{t('Minimum supported version code (optional)')}</Label><Input id="min" inputMode="numeric" value={form.data.min_version_code} onChange={(e) => form.setData('min_version_code', e.target.value)} /><InputError message={form.errors.min_version_code} /></div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" variant="gradient" disabled={form.processing}>{form.processing && form.progress ? `${form.progress.percentage ?? 0}%` : t('Save draft')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
