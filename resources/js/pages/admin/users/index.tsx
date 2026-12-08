import { Head, Link, router, useForm } from '@inertiajs/react';
import { BadgeCheck, Ban, MoreHorizontal, ShieldCheck, UserCheck, UserPlus, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useConfirm } from '@/components/admin/confirm-dialog';
import { DetailDrawer } from '@/components/admin/detail-drawer';
import { StickyFilters } from '@/components/admin/sticky-filters';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { ListToolbar } from '@/components/list-toolbar';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { UserCell } from '@/components/user-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DataTable } from '@/components/ui/data-table';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useTableLabels } from '@/hooks/use-table-labels';
import { useTrans } from '@/hooks/use-trans';
import { useAsk } from '@/components/admin/confirm-dialog';
import { daysLeftText, expiryTone, shortDate } from '@/lib/expiry';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    reseller: string | null;
    workspaces: number;
    plan: string | null;
    plan_expires_at: string | null;
    days_left: number | null;
    is_super_admin: boolean;
    two_factor: boolean;
    verified: boolean;
    suspended: boolean;
    created_at: string;
    can_act: boolean;
    tags?: string[];
};

type Filters = { search: string; status: string | null; reseller: string | null; plan: string | null; from: string | null; to: string | null };

type Props = {
    users: Paginated<Row>;
    filters: Filters;
    counts: Record<string, number>;
    resellers: { id: number; name: string }[];
    plans: { id: number; name: string }[];
};

function applyFilters(next: Partial<Filters>, current: Filters) {
    const merged = { ...current, ...next };
    const query = Object.fromEntries(Object.entries(merged).filter(([, v]) => v !== null && v !== '' && v !== undefined));
    router.get('/admin/users', query, { preserveState: true, preserveScroll: true, replace: true });
}

function CreateUserDialog({ open, onOpenChange, plans }: { open: boolean; onOpenChange: (o: boolean) => void; plans: Props['plans'] }) {
    const { t } = useTrans();
    const form = useForm({ name: '', email: '', phone: '', password: '', workspace_name: '', plan_id: '', mark_verified: true, send_welcome: false });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, plan_id: d.plan_id || null, password: d.password || null }));
        form.post('/admin/users', { onSuccess: () => onOpenChange(false) });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Create user')}</DialogTitle>
                    <DialogDescription>{t('Creates the login and their own workspace.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="cu-name">{t('Full name')}</Label>
                            <Input id="cu-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="cu-email">{t('Email address')}</Label>
                            <Input id="cu-email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} required />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="cu-phone">{t('Phone (optional)')}</Label>
                            <Input id="cu-phone" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder="+91" />
                            <InputError message={form.errors.phone} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="cu-ws">{t('Workspace name')}</Label>
                            <Input id="cu-ws" value={form.data.workspace_name} onChange={(e) => form.setData('workspace_name', e.target.value)} required />
                            <InputError message={form.errors.workspace_name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="cu-pass">{t('Password (optional)')}</Label>
                            <Input id="cu-pass" type="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} placeholder={t('Leave empty to generate')} />
                            <InputError message={form.errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Plan')}</Label>
                            <Select value={form.data.plan_id || 'none'} onValueChange={(v) => form.setData('plan_id', v === 'none' ? '' : v)}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('No plan (free limits)')}</SelectItem>
                                    {plans.map((p) => (
                                        <SelectItem key={p.id} value={String(p.id)}>
                                            {p.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.mark_verified} onCheckedChange={(v) => form.setData('mark_verified', v === true)} />
                        {t('Mark email as verified')}
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.send_welcome} onCheckedChange={(v) => form.setData('send_welcome', v === true)} />
                        {t('Send welcome email')}
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('Create user')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function AdminUsers({ users, filters, counts, resellers, plans }: Props) {
    const ask = useAsk();
    const askConfirm = useConfirm();
    const [peek, setPeek] = useState<Row | null>(null);
    const tableLabels = useTableLabels();
    const { t, locale } = useTrans();
    const [creating, setCreating] = useState(false);
    const date = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso));
    const bulk = (ids: number[], action: string, clear: () => void) => router.post('/admin/users/bulk', { ids, action }, { preserveScroll: true, onSuccess: clear });

    return (
        <>
            <Head title={t('Users')} />
            <PageBody>
                <PageHeader icon={Users} tone="violet"
                    title={t('Users')}
                    description={t('Every account on the platform. Every action here is recorded in the audit log.')}
                    actions={
                        <Button variant="gradient" onClick={() => setCreating(true)}>
                            <UserPlus />
                            {t('Create user')}
                        </Button>
                    }
                />
                <StickyFilters />
                <ListToolbar
                    path="/admin/users"
                    filters={filters}
                    counts={counts}
                    searchPlaceholder={t('Search name, email or phone')}
                    chips={[
                        { value: null, label: 'All', countKey: 'all' },
                        { value: 'unverified', label: 'Unverified', countKey: 'unverified' },
                        { value: 'verified', label: 'Verified', countKey: 'verified' },
                        { value: 'suspended', label: 'Suspended', countKey: 'suspended' },
                        { value: 'admins', label: 'Super admins', countKey: 'admins' },
                        { value: 'expiring', label: 'Expiring in 7 days', countKey: 'expiring' },
                        { value: 'expired', label: 'Expired', countKey: 'expired' },
                    ]}
                />
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1">
                        <Label className="text-xs text-muted-foreground">{t('Reseller')}</Label>
                        <Select value={filters.reseller ?? 'any'} onValueChange={(v) => applyFilters({ reseller: v === 'any' ? null : v }, filters)}>
                            <SelectTrigger className="h-9 w-44">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="any">{t('Any')}</SelectItem>
                                <SelectItem value="direct">{t('Direct')}</SelectItem>
                                {resellers.map((r) => (
                                    <SelectItem key={r.id} value={String(r.id)}>
                                        {r.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1">
                        <Label className="text-xs text-muted-foreground">{t('Plan')}</Label>
                        <Select value={filters.plan ?? 'any'} onValueChange={(v) => applyFilters({ plan: v === 'any' ? null : v }, filters)}>
                            <SelectTrigger className="h-9 w-44">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="any">{t('Any')}</SelectItem>
                                <SelectItem value="none">{t('No plan')}</SelectItem>
                                {plans.map((p) => (
                                    <SelectItem key={p.id} value={String(p.id)}>
                                        {p.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="from" className="text-xs text-muted-foreground">
                            {t('Signed up from')}
                        </Label>
                        <Input id="from" type="date" className="h-9 w-40" value={filters.from ?? ''} onChange={(e) => applyFilters({ from: e.target.value || null }, filters)} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="to" className="text-xs text-muted-foreground">
                            {t('to')}
                        </Label>
                        <Input id="to" type="date" className="h-9 w-40" value={filters.to ?? ''} onChange={(e) => applyFilters({ to: e.target.value || null }, filters)} />
                    </div>
                </div>
                <DataTable
                    id="admin-users"
                    exportName="users"
                    labels={tableLabels.labels}
                    label={t('Users')}
                    rows={users.data}
                    dense
                    onRowOpen={(u) => setPeek(u)}
                    selectable
                    selectLabel={t('Select row')}
                    selectAllLabel={t('Select all')}
                    selectedLabel={(n) => t(':count selected', { count: n })}
                    empty={<EmptyState illustration="contacts" title={t('No users found')} />}
                    bulkActions={(ids, clear) => (
                        <>
                            <Button size="sm" variant="outline" onClick={() => bulk(ids, 'verify', clear)}>
                                <BadgeCheck className="size-3.5" />
                                {t('Mark verified')}
                            </Button>
                            <Button size="sm" variant="outline" onClick={() => bulk(ids, 'unsuspend', clear)}>
                                <UserCheck className="size-3.5" />
                                {t('Unsuspend')}
                            </Button>
                            <Button size="sm" variant="destructive" onClick={() => ask(t('Suspend :count users? They will be signed out.', { count: ids.length }), () => bulk(ids, 'suspend', clear))}>
                                <Ban className="size-3.5" />
                                {t('Suspend')}
                            </Button>
                        </>
                    )}
                    columns={[
                        {
                            key: 'user', value: (u) => u.email, label: t('User'), sortable: true,
                            header: t('User'),
                            cell: (u) => (
                                <Link href={`/admin/users/${u.id}`} className="block hover:opacity-80">
                                    <UserCell
                                        name={u.name}
                                        email={u.email}
                                        extra={
                                            u.is_super_admin && (
                                                <Badge variant="ai" className="gap-1">
                                                    <ShieldCheck className="size-3" />
                                                    {t('Super admin')}
                                                </Badge>
                                            )
                                        }
                                    />
                                </Link>
                            ),
                        },
                        {
                            key: 'email_status', value: (u) => (u.verified ? 'verified' : 'unverified'), label: t('Email'),
                            header: t('Email'),
                            cell: (u) => (u.verified ? <Badge variant="success">{t('Verified')}</Badge> : <Badge variant="warning">{t('Unverified')}</Badge>),
                        },
                        { key: 'plan', value: (u) => u.plan ?? '', label: t('Plan'), sortable: true, header: t('Plan'), className: 'hidden md:table-cell', cell: (u) => u.plan ?? <span className="text-muted-foreground">{t('Free')}</span> },
                        { key: 'expiry', value: (u) => u.plan_expires_at ?? '', label: t('Expiry date (IST)'), sortable: true, header: t('Expiry date (IST)'), className: 'hidden md:table-cell tabular', cell: (u) => (u.plan_expires_at ? shortDate(u.plan_expires_at, locale, true) : '—') },
                        { key: 'days_left', value: (u) => u.days_left ?? -99999, label: t('Days left'), sortable: true, header: t('Days left'), className: 'tabular', cell: (u) => <span className={cn('font-medium', expiryTone(u.days_left))}>{daysLeftText(t, u.days_left)}</span> },
                        { key: 'reseller', value: (u) => u.reseller ?? '', label: t('Reseller'), header: t('Reseller'), className: 'hidden lg:table-cell', cell: (u) => u.reseller ?? <span className="text-muted-foreground">{t('Direct')}</span> },
                        { key: 'status', value: (u) => (u.suspended ? 'suspended' : 'active'), label: t('Status'), sortable: true, header: t('Status'), cell: (u) => <StatusBadge status={u.suspended ? 'suspended' : 'active'} /> },
                        { key: 'joined', value: (u) => u.created_at, label: t('Joined'), sortable: true, header: t('Joined'), className: 'hidden lg:table-cell text-muted-foreground', cell: (u) => date(u.created_at) },
                        {
                            key: 'actions',
                            header: <span className="sr-only">{t('Actions')}</span>,
                            className: 'w-12',
                            cell: (u) => (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="ghost" size="icon" className="size-8" aria-label={t('Actions')}>
                                            <MoreHorizontal className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem asChild>
                                            <Link href={`/admin/users/${u.id}`}>{t('Open')}</Link>
                                        </DropdownMenuItem>
                                        {!u.verified && <DropdownMenuItem onSelect={() => router.post(`/admin/users/${u.id}/verify-email`, {}, { preserveScroll: true })}>{t('Mark email verified')}</DropdownMenuItem>}
                                        {u.can_act && !u.suspended && (
                                            <DropdownMenuItem onSelect={async () => {
                                                const r = await askConfirm({ title: t('Sign in as :name?', { name: u.name }), description: t('You will see the app exactly as they do. Everything you do is logged with your name. A banner lets you stop at any time.'), confirmLabel: t('Impersonate'), reason: { label: t('Reason (required, saved in the audit log)'), required: true } });
                                                if (r.ok) router.post(`/admin/users/${u.id}/impersonate`, { reason: r.reason });
                                            }}>{t('Impersonate')}</DropdownMenuItem>
                                        )}
                                        {u.can_act && (
                                            <>
                                                <DropdownMenuSeparator />
                                                {u.suspended ? (
                                                    <DropdownMenuItem onSelect={() => router.post(`/admin/users/${u.id}/unsuspend`, {}, { preserveScroll: true })}>{t('Unsuspend')}</DropdownMenuItem>
                                                ) : (
                                                    <DropdownMenuItem
                                                        className="text-destructive-foreground"
                                                        onSelect={() => ask(t('Suspend :name? They will be signed out.', { name: u.name }), () => router.post(`/admin/users/${u.id}/suspend`, {}, { preserveScroll: true }))}
                                                    >
                                                        {t('Suspend')}
                                                    </DropdownMenuItem>
                                                )}
                                            </>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            ),
                        },
                    ]}
                />
                <Pagination page={users} />
            </PageBody>
            <DetailDrawer open={!!peek} onClose={() => setPeek(null)} title={peek?.name} description={peek?.email}
                actions={peek && <Button size="sm" asChild><Link href={`/admin/users/${peek.id}`}>{t('Open full page')}</Link></Button>}>
                {peek && (
                    <dl className="grid gap-2 text-sm" data-test="user-peek">
                        {[[t('Phone'), peek.phone ?? '—'], [t('Plan'), peek.plan ?? '—'], [t('Reseller'), peek.reseller ?? t('Direct')], [t('Workspaces'), String(peek.workspaces)], [t('Email'), peek.verified ? t('Verified') : t('Unverified')], [t('2FA'), peek.two_factor ? t('On') : t('Off')], [t('Status'), peek.suspended ? t('Suspended') : t('Active')]].map(([k, v]) => (
                            <div key={k} className="flex justify-between gap-3 border-b pb-1.5 last:border-0"><dt className="text-muted-foreground">{k}</dt><dd>{v}</dd></div>
                        ))}
                        {peek.tags && peek.tags.length > 0 && <div className="flex flex-wrap gap-1">{peek.tags.map((tg) => <Badge key={tg} variant="brand">{tg}</Badge>)}</div>}
                    </dl>
                )}
            </DetailDrawer>
            <CreateUserDialog open={creating} onOpenChange={setCreating} plans={plans} />
        </>
    );
}

AdminUsers.layout = { breadcrumbs: [{ title: 'Users', href: '/admin/users' }] };
