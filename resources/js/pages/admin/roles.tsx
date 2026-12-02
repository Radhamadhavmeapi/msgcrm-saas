import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import type { Level } from '@/components/permission-matrix';
import { PermissionMatrix } from '@/components/permission-matrix';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';

type Role = { id: number; name: string; description: string | null; permissions: string[]; users: number };
type Module = { key: string; label: string };
type Admin = { id: number; name: string; email: string; super: boolean; role: string | null };

const toLevels = (perms: string[], modules: Module[]): Record<string, Level> =>
    Object.fromEntries(modules.map((m) => [m.key, perms.includes(`${m.key}.manage`) ? 'manage' : perms.includes(`${m.key}.view`) ? 'view' : null]));
const toPerms = (levels: Record<string, Level>): string[] => Object.entries(levels).flatMap(([m, l]) => (l ? [`${m}.${l}`] : []));

function Editor({ role, modules, onClose }: { role: Role | null; modules: Module[]; onClose: () => void }) {
    const { t } = useTrans();
    const [levels, setLevels] = useState(() => toLevels(role?.permissions ?? [], modules));
    const form = useForm({ name: role?.name ?? '', description: role?.description ?? '', permissions: [] as string[] });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, permissions: toPerms(levels) }));
        const opts = { preserveScroll: true, onSuccess: onClose };
        role ? form.put(`/admin/roles/${role.id}`, opts) : form.post('/admin/roles', opts);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{role ? t('Edit role') : t('New sub-admin role')}</DialogTitle>
                    <DialogDescription>{t('Tick what this role may see (View) and change (Manage). Roles, promotions and impersonation stay with super admins.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="r-name">{t('Name')}</Label>
                            <Input id="r-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('e.g. Support, Finance')} required />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="r-desc">{t('Description')}</Label>
                            <Input id="r-desc" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        </div>
                    </div>
                    <PermissionMatrix modules={modules} columns={[{ key: 'role', label: t('Access') }]} value={{ role: levels }} onChange={(_, m, l) => setLevels((v) => ({ ...v, [m]: l }))} />
                    <InputError message={form.errors.permissions} />
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {role ? t('Save role') : t('Create role')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function AdminRoles({ roles, modules, admins }: { roles: Role[]; modules: Module[]; admins: Admin[] }) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<Role | 'new' | null>(null);
    const label = Object.fromEntries(modules.map((m) => [m.key, m.label]));

    return (
        <>
            <Head title={t('Roles & admins')} />
            <PageBody>
                <PageHeader
                    icon={ShieldCheck}
                    tone="violet"
                    title={t('Roles & admins')}
                    description={t('Sub-admin roles with per-module permissions. Promote or revoke people from their user page.')}
                    actions={
                        <Button variant="gradient" onClick={() => setEditing('new')}>
                            <Plus />
                            {t('New role')}
                        </Button>
                    }
                />

                <section className="grid gap-3">
                    <h2 className="font-medium">{t('Sub-admin roles')}</h2>
                    {roles.length === 0 ? (
                        <EmptyState icon={ShieldCheck} title={t('No sub-admin roles yet')} description={t('Create a role such as Support (view users, manage numbers) or Finance (manage payments), then assign it on a user page.')} />
                    ) : (
                        <ul className="grid gap-3 md:grid-cols-2">
                            {roles.map((r) => (
                                <li key={r.id} className="grid min-w-0 gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                    <div className="flex items-start gap-3">
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">{r.name}</p>
                                            {r.description && <p className="truncate text-xs text-muted-foreground">{r.description}</p>}
                                        </div>
                                        <Badge variant="secondary">{t(':n people', { n: r.users })}</Badge>
                                        <Button variant="ghost" size="icon" className="size-8" aria-label={t('Edit :name', { name: r.name })} onClick={() => setEditing(r)}>
                                            <Pencil className="size-4" />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-8 text-destructive-foreground"
                                            aria-label={t('Delete :name', { name: r.name })}
                                            onClick={() => confirm(r.users ? t('Delete ":name"? :n people lose admin access.', { name: r.name, n: r.users }) : t('Delete ":name"?', { name: r.name })) && router.delete(`/admin/roles/${r.id}`, { preserveScroll: true })}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                    <div className="flex flex-wrap gap-1">
                                        {r.permissions.length === 0 && <span className="text-xs text-muted-foreground">{t('No permissions')}</span>}
                                        {r.permissions
                                            .filter((p) => p.endsWith('.manage') || !r.permissions.includes(p.replace('.view', '.manage')))
                                            .map((p) => {
                                                const [m, l] = p.split('.');

                                                return (
                                                    <Badge key={p} variant={l === 'manage' ? 'brand' : 'muted'}>
                                                        {t(label[m] ?? m)} · {l === 'manage' ? t('Manage') : t('View')}
                                                    </Badge>
                                                );
                                            })}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="grid gap-3">
                    <h2 className="font-medium">{t('Platform admins')}</h2>
                    <ul className="divide-y rounded-2xl border bg-card/80 shadow-soft">
                        {admins.map((a) => (
                            <li key={a.id} className="flex items-center gap-3 px-4 py-3 text-sm">
                                <span className="min-w-0 flex-1">
                                    <Link href={`/admin/users/${a.id}`} className="block truncate font-medium hover:underline">
                                        {a.name}
                                    </Link>
                                    <span className="block truncate text-xs text-muted-foreground">{a.email}</span>
                                </span>
                                <Badge variant={a.super ? 'ai' : 'secondary'}>{a.super ? t('Super admin') : t('Sub-admin · :role', { role: a.role ?? '' })}</Badge>
                            </li>
                        ))}
                    </ul>
                </section>
            </PageBody>
            {editing && <Editor role={editing === 'new' ? null : editing} modules={modules} onClose={() => setEditing(null)} />}
        </>
    );
}

AdminRoles.layout = { breadcrumbs: [{ title: 'Roles & admins', href: '/admin/roles' }] };
