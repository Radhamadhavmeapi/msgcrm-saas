import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, Ban, KeyRound, LogIn, Mail, ShieldOff, Trash2, UserCheck, Wallet } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { OncePassword } from '@/components/admin/once-password';
import type { AuditEntry } from '@/components/audit-list';
import { AuditList } from '@/components/audit-list';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { DetailList } from '@/components/ui/detail-list';
import { useTrans } from '@/hooks/use-trans';

type User = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    reseller: string | null;
    is_super_admin: boolean;
    admin_role_id: number | null;
    admin_role: string | null;
    is_reseller: boolean;
    two_factor: boolean;
    verified: boolean;
    suspended: boolean;
    created_at: string;
    can_act: boolean;
    last_login_at: string | null;
};

type Ws = { id: number; name: string; role: string; status: string; plan_id: number | null; plan: string | null; plan_expires_at: string | null; is_owner: boolean; wallet: string };

type Props = { user: User; workspaces: Ws[]; activity: AuditEntry[]; plans: { id: number; name: string }[]; adminRoles: { id: number; name: string }[]; isLastSuperAdmin: boolean };

/** Super admins only: platform role (super admin / sub-admin / none) and reseller access. */
function PlatformAccess({ user, adminRoles, isLastSuperAdmin }: { user: User; adminRoles: Props['adminRoles']; isLastSuperAdmin: boolean }) {
    const { t } = useTrans();
    const current = user.is_super_admin ? 'super_admin' : user.admin_role_id ? 'sub_admin' : 'none';
    const [role, setRole] = useState(current);
    const [roleId, setRoleId] = useState(user.admin_role_id ? String(user.admin_role_id) : adminRoles[0] ? String(adminRoles[0].id) : '');
    const [resellerName, setResellerName] = useState(user.name);
    const errors = usePage().props.errors as Record<string, string>;
    const changed = role !== current || (role === 'sub_admin' && roleId !== String(user.admin_role_id ?? ''));

    return (
        <Section title={t('Platform access')}>
            <div className="grid gap-5 md:grid-cols-2">
                <div className="grid content-start gap-3">
                    <Label>{t('Admin role')}</Label>
                    <Select value={role} onValueChange={setRole} disabled={isLastSuperAdmin}>
                        <SelectTrigger aria-label={t('Admin role')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">{t('No admin access')}</SelectItem>
                            <SelectItem value="sub_admin" disabled={adminRoles.length === 0}>
                                {t('Sub-admin')}
                            </SelectItem>
                            <SelectItem value="super_admin">{t('Super admin')}</SelectItem>
                        </SelectContent>
                    </Select>
                    {role === 'sub_admin' && (
                        <Select value={roleId} onValueChange={setRoleId}>
                            <SelectTrigger aria-label={t('Sub-admin role')}>
                                <SelectValue placeholder={t('Choose a role')} />
                            </SelectTrigger>
                            <SelectContent>
                                {adminRoles.map((r) => (
                                    <SelectItem key={r.id} value={String(r.id)}>
                                        {r.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                    {isLastSuperAdmin && <p className="text-xs text-muted-foreground">{t('This is the last super admin. Promote someone else first.')}</p>}
                    {adminRoles.length === 0 && (
                        <p className="text-xs text-muted-foreground">
                            {t('Create sub-admin roles under')}{' '}
                            <Link href="/admin/roles" className="underline">
                                {t('Roles & admins')}
                            </Link>
                        </p>
                    )}
                    <InputError message={errors.role} />
                    <Button
                        size="sm"
                        variant="gradient"
                        className="w-fit"
                        disabled={!changed}
                        onClick={() =>
                            confirm(role === 'super_admin' ? t('Give :name full super admin access?', { name: user.name }) : t('Change admin access for :name?', { name: user.name })) &&
                            router.post(`/admin/users/${user.id}/platform-role`, { role, admin_role_id: role === 'sub_admin' ? Number(roleId) : null }, { preserveScroll: true })
                        }
                    >
                        {t('Save admin role')}
                    </Button>
                </div>
                <div className="grid content-start gap-3">
                    <Label htmlFor="reseller-name">{t('Reseller')}</Label>
                    {user.is_reseller ? (
                        <>
                            <p className="text-sm">{t(':name runs the reseller ":reseller".', { name: user.name, reseller: user.reseller ?? '' })}</p>
                            <Button size="sm" variant="outline" className="w-fit" onClick={() => confirm(t('Revoke reseller access? Their customers keep working.')) && router.delete(`/admin/users/${user.id}/reseller`, { preserveScroll: true })}>
                                {t('Revoke reseller')}
                            </Button>
                        </>
                    ) : (
                        <>
                            <Input id="reseller-name" value={resellerName} onChange={(e) => setResellerName(e.target.value)} placeholder={t('Reseller brand name')} disabled={user.is_super_admin} />
                            <InputError message={errors.name ?? errors.slug} />
                            <Button size="sm" variant="outline" className="w-fit" disabled={user.is_super_admin || !resellerName.trim()} onClick={() => router.post(`/admin/users/${user.id}/reseller`, { name: resellerName }, { preserveScroll: true })}>
                                {t('Make reseller')}
                            </Button>
                            {user.is_super_admin && <p className="text-xs text-muted-foreground">{t('Super admins cannot own a reseller account.')}</p>}
                        </>
                    )}
                </div>
            </div>
        </Section>
    );
}

function Section({ title, children, action }: { title: string; children: ReactNode; action?: ReactNode }) {
    return (
        <section className="rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm">
            <div className="mb-4 flex items-center justify-between gap-2">
                <h2 className="text-sm font-semibold">{title}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}

function Confirm({ trigger, title, description, action, onConfirm, destructive = true }: { trigger: ReactNode; title: string; description: string; action: string; onConfirm: () => void; destructive?: boolean }) {
    const { t } = useTrans();

    return (
        <Dialog>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="rounded-2xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">{t('Cancel')}</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button variant={destructive ? 'destructive' : 'gradient'} onClick={onConfirm}>
                            {action}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function PasswordDialog({ userId }: { userId: number }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);
    const form = useForm({ password: '', generate: false });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/admin/users/${userId}/password`, { preserveScroll: true, onSuccess: () => (setOpen(false), form.reset()) });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <KeyRound />
                    {t('Set password')}
                </Button>
            </DialogTrigger>
            <DialogContent className="rounded-2xl">
                <DialogHeader>
                    <DialogTitle>{t('Set a new password')}</DialogTitle>
                    <DialogDescription>{t('Type one, or generate a strong one that is shown to you once.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.generate} onCheckedChange={(v) => form.setData('generate', v === true)} />
                        {t('Generate a password')}
                    </label>
                    {!form.data.generate && (
                        <div className="grid gap-2">
                            <Label htmlFor="new-password">{t('New password')}</Label>
                            <Input id="new-password" type="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                            <InputError message={form.errors.password} />
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('Save password')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function WalletCredit({ userId, ws }: { userId: number; ws: Ws }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);
    const form = useForm({ workspace_id: ws.id, amount: '', note: '' });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline" className="h-9">
                    <Wallet className="size-3.5" />
                    {t('Add credit')}
                </Button>
            </DialogTrigger>
            <DialogContent className="rounded-2xl">
                <DialogHeader>
                    <DialogTitle>{t('Add wallet credit')}</DialogTitle>
                    <DialogDescription>{t(':workspace · balance ₹:balance', { workspace: ws.name, balance: ws.wallet })}</DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/admin/users/${userId}/wallet-credit`, { preserveScroll: true, onSuccess: () => (setOpen(false), form.reset('amount', 'note')) });
                    }}
                    className="grid gap-4"
                >
                    <div className="grid gap-2">
                        <Label htmlFor={`amt-${ws.id}`}>{t('Amount (₹)')}</Label>
                        <Input id={`amt-${ws.id}`} type="number" min={1} step="0.01" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} required />
                        <InputError message={form.errors.amount} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`note-${ws.id}`}>{t('Note (visible in the ledger)')}</Label>
                        <Input id={`note-${ws.id}`} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} required placeholder={t('e.g. Goodwill credit')} />
                        <InputError message={form.errors.note} />
                    </div>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('Add credit')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function PlanEditor({ ws, plans }: { ws: Ws; plans: Props['plans'] }) {
    const { t } = useTrans();
    const form = useForm({ plan_id: ws.plan_id ? String(ws.plan_id) : 'none', plan_expires_at: ws.plan_expires_at ?? '' });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ plan_id: d.plan_id === 'none' ? null : Number(d.plan_id), plan_expires_at: d.plan_expires_at || null }));
                form.patch(`/admin/workspaces/${ws.id}/plan`, { preserveScroll: true });
            }}
            className="flex flex-wrap items-end gap-2"
        >
            <div className="grid gap-1">
                <Label className="text-xs text-muted-foreground">{t('Plan')}</Label>
                <Select value={form.data.plan_id} onValueChange={(v) => form.setData('plan_id', v)}>
                    <SelectTrigger className="h-9 w-40">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="none">{t('Free (no plan)')}</SelectItem>
                        {plans.map((p) => (
                            <SelectItem key={p.id} value={String(p.id)}>
                                {p.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            <div className="grid gap-1">
                <Label className="text-xs text-muted-foreground">{t('Expires')}</Label>
                <Input type="date" className="h-9 w-40" value={form.data.plan_expires_at} onChange={(e) => form.setData('plan_expires_at', e.target.value)} />
            </div>
            <Button size="sm" variant="outline" className="h-9" disabled={form.processing || !form.isDirty}>
                {t('Save')}
            </Button>
            <InputError message={form.errors.plan_id ?? form.errors.plan_expires_at} />
        </form>
    );
}

export default function AdminUserShow({ user, workspaces, activity, plans, adminRoles, isLastSuperAdmin }: Props) {
    const superAdmin = usePage<{ access: { superAdmin: boolean } }>().props.access.superAdmin;
    const { t, locale } = useTrans();
    const fmt = (iso: string | null) => (iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso)) : '—');
    const post = (path: string) => router.post(`/admin/users/${user.id}/${path}`, {}, { preserveScroll: true });

    return (
        <>
            <Head title={user.name} />
            <PageBody>
                <Link href="/admin/users" className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" />
                    {t('Users')}
                </Link>
                <PageHeader
                    title={user.name}
                    description={
                        <span className="flex flex-wrap items-center gap-2">
                            <span>{user.email}</span>
                            {user.verified ? <Badge variant="success">{t('Verified')}</Badge> : <Badge variant="warning">{t('Unverified')}</Badge>}
                            <StatusBadge status={user.suspended ? 'suspended' : 'active'} />
                            {user.two_factor && <Badge variant="brand">2FA</Badge>}
                            {user.is_super_admin && <Badge variant="ai">{t('Super admin')}</Badge>}
                        </span>
                    }
                />
                <OncePassword />

                <Section title={t('Actions')}>
                    <div className="flex flex-wrap gap-2">
                        {!user.verified && (
                            <Button variant="gradient" onClick={() => post('verify-email')}>
                                <BadgeCheck />
                                {t('Mark email verified')}
                            </Button>
                        )}
                        <Button variant="outline" onClick={() => post('send-reset')}>
                            <Mail />
                            {t('Send password-reset email')}
                        </Button>
                        {user.can_act && <PasswordDialog userId={user.id} />}
                        {user.can_act && user.two_factor && (
                            <Confirm
                                trigger={
                                    <Button variant="outline">
                                        <ShieldOff />
                                        {t('Reset 2FA')}
                                    </Button>
                                }
                                title={t('Remove two-factor authentication?')}
                                description={t('Use this when the user lost their authenticator. They can set it up again.')}
                                action={t('Reset 2FA')}
                                onConfirm={() => post('reset-2fa')}
                            />
                        )}
                        {user.can_act && !user.suspended && (
                            <Button variant="outline" onClick={() => router.post(`/admin/users/${user.id}/impersonate`)}>
                                <LogIn />
                                {t('Impersonate')}
                            </Button>
                        )}
                        {user.can_act &&
                            (user.suspended ? (
                                <Button variant="outline" onClick={() => post('unsuspend')}>
                                    <UserCheck />
                                    {t('Unsuspend')}
                                </Button>
                            ) : (
                                <Confirm
                                    trigger={
                                        <Button variant="outline" className="text-destructive-foreground">
                                            <Ban />
                                            {t('Suspend')}
                                        </Button>
                                    }
                                    title={t('Suspend :name?', { name: user.name })}
                                    description={t('They are signed out and cannot log in until unsuspended.')}
                                    action={t('Suspend')}
                                    onConfirm={() => post('suspend')}
                                />
                            ))}
                        {user.can_act && (
                            <Confirm
                                trigger={
                                    <Button variant="outline" className="text-destructive-foreground">
                                        <Trash2 />
                                        {t('Delete')}
                                    </Button>
                                }
                                title={t('Delete :name?', { name: user.name })}
                                description={t('Soft delete: the account can no longer sign in; its data is kept.')}
                                action={t('Delete')}
                                onConfirm={() => router.delete(`/admin/users/${user.id}`)}
                            />
                        )}
                    </div>
                </Section>

                {superAdmin && <PlatformAccess user={user} adminRoles={adminRoles} isLastSuperAdmin={isLastSuperAdmin} />}

                <div className="grid gap-4 lg:grid-cols-3">
                    <Section title={t('Details')}>
                        <DetailList
                            divided
                            className="gap-3 [&_dd]:font-medium"
                            items={[
                                { label: t('Phone'), value: user.phone ?? '—' },
                                { label: t('Reseller'), value: user.reseller ?? t('Direct') },
                                { label: t('Signed up'), value: fmt(user.created_at) },
                                { label: t('Last login'), value: fmt(user.last_login_at) },
                            ]}
                        />
                    </Section>
                    <div className="lg:col-span-2">
                        <Section title={t('Workspaces')}>
                            {workspaces.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('No workspaces.')}</p>
                            ) : (
                                <ul className="grid gap-3">
                                    {workspaces.map((w) => (
                                        <li key={w.id} className="grid gap-3 rounded-xl border bg-surface/50 p-4">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium">{w.name}</span>
                                                <Badge variant="muted">{t(`role.${w.role}`)}</Badge>
                                                <StatusBadge status={w.status} />
                                                <span className="ml-auto text-xs text-muted-foreground tabular">#{w.id}</span>
                                            </div>
                                            {w.is_owner ? (
                                                <div className="flex flex-wrap items-end justify-between gap-3">
                                                    <PlanEditor ws={w} plans={plans} />
                                                    <div className="flex items-end gap-2">
                                                        <div className="grid text-right">
                                                            <span className="text-xs text-muted-foreground">{t('Wallet')}</span>
                                                            <span className="font-semibold tabular">₹{w.wallet}</span>
                                                        </div>
                                                        <WalletCredit userId={user.id} ws={w} />
                                                    </div>
                                                </div>
                                            ) : (
                                                <p className="text-xs text-muted-foreground">{t('Plan is managed on the owner\'s account.')}</p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>
                    </div>
                </div>

                <Section title={t('Activity')}>
                    <AuditList entries={activity} showMeta />
                </Section>
            </PageBody>
        </>
    );
}

AdminUserShow.layout = ({ user }: Props) => ({
    breadcrumbs: [{ title: 'Users', href: '/admin/users' }, { title: user.name, href: `/admin/users/${user.id}`, raw: true }],
});
