import { Form, Head, router } from '@inertiajs/react';
import { LogOut, MailPlus, Trash2, UserMinus } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTrans } from '@/hooks/use-trans';
import type { Level } from '@/components/permission-matrix';
import { PermissionMatrix } from '@/components/permission-matrix';
import type { WorkspaceRole } from '@/types';

type NumberChoice = { id: number; nickname: string; last4: string; color: string; name: string; branch_id: number | null };
type Branch = { id: number; name: string; number_ids: number[] };
type ExportRow = { id: number; user: string | null; kind: string; details: Record<string, unknown> | null; at: string | null };

type Member = {
    id: number;
    name: string;
    email: string;
    role: WorkspaceRole;
    number_ids: number[] | null;
    branch_id: number | null;
    joined_at: string | null;
    is_you: boolean;
    can_manage: boolean;
};

type Invitation = {
    id: number;
    email: string;
    role: WorkspaceRole;
    expires_at: string;
    expired: boolean;
};

type Props = {
    members: Member[];
    invitations: Invitation[];
    canInvite: boolean;
    invitableRoles: WorkspaceRole[];
    modules: { key: string; label: string }[];
    roleMatrix: Record<WorkspaceRole, Record<string, Level>>;
    canEditRoles: boolean;
    canLeave: boolean;
    workspaceId: number;
    numbers: NumberChoice[];
    branches: Branch[];
    team: { mask_numbers: boolean; manager_export: boolean };
    exportLog: ExportRow[];
};

const LIMITED: WorkspaceRole[] = ['agent', 'viewer'];

function NumberPicker({ numbers, value, onChange }: { numbers: NumberChoice[]; value: number[] | null; onChange: (v: number[] | null) => void }) {
    const { t } = useTrans();
    const all = value === null;

    return (
        <div className="grid gap-2">
            <label className="flex min-h-11 items-center gap-2 text-sm">
                <Checkbox checked={all} onCheckedChange={(c) => onChange(c ? null : [])} data-test="all-numbers" />
                {t('All numbers')}
            </label>
            {!all && (
                <div className="grid max-h-48 gap-1 overflow-y-auto rounded-md border p-2">
                    {numbers.length === 0 && <p className="text-xs text-muted-foreground">{t('No numbers yet.')}</p>}
                    {numbers.map((n) => (
                        <label key={n.id} className="flex min-h-11 items-center gap-2 text-sm">
                            <Checkbox
                                checked={value.includes(n.id)}
                                onCheckedChange={(c) => onChange(c ? [...value, n.id] : value.filter((x) => x !== n.id))}
                            />
                            <span className="size-2.5 rounded-full" style={{ background: n.color }} />
                            {n.nickname} ·{n.last4}
                        </label>
                    ))}
                </div>
            )}
        </div>
    );
}

function BranchSelect({ branches, value, onChange }: { branches: Branch[]; value: number | null; onChange: (v: number | null) => void }) {
    const { t } = useTrans();
    if (branches.length === 0) return null;

    return (
        <div className="grid gap-2">
            <Label>{t('Branch')}</Label>
            <Select value={value ? String(value) : 'none'} onValueChange={(v) => onChange(v === 'none' ? null : Number(v))}>
                <SelectTrigger>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="none">{t('Any branch')}</SelectItem>
                    {branches.map((b) => (
                        <SelectItem key={b.id} value={String(b.id)}>
                            {b.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <p className="text-xs text-muted-foreground">{t('Limited to a branch, they only see that branch\'s numbers.')}</p>
        </div>
    );
}

function AccessDialog({ member, numbers, branches }: { member: Member; numbers: NumberChoice[]; branches: Branch[] }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);
    const [ids, setIds] = useState<number[] | null>(member.number_ids);
    const [branch, setBranch] = useState<number | null>(member.branch_id);
    const label =
        member.number_ids === null
            ? t('All numbers')
            : t(':count numbers', { count: String(member.number_ids.length) });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm" className="h-8" data-test={`access-${member.id}`}>
                    {label}
                    {member.branch_id ? ` · ${branches.find((b) => b.id === member.branch_id)?.name ?? ''}` : ''}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Numbers :name can use', { name: member.name })}</DialogTitle>
                    <DialogDescription>{t('They only see chats, contacts and campaigns of these numbers.')}</DialogDescription>
                </DialogHeader>
                <NumberPicker numbers={numbers} value={ids} onChange={setIds} />
                <BranchSelect branches={branches} value={branch} onChange={setBranch} />
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">{t('Cancel')}</Button>
                    </DialogClose>
                    <Button
                        onClick={() =>
                            router.put(`/settings/members/${member.id}/access`, { all_numbers: ids === null, number_ids: ids ?? [], branch_id: branch }, { preserveScroll: true, onSuccess: () => setOpen(false) })
                        }
                    >
                        {t('Save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function TeamSettings({ team }: { team: Props['team'] }) {
    const { t } = useTrans();
    const save = (patch: Partial<Props['team']>) => router.put('/settings/team', { ...team, ...patch }, { preserveScroll: true });

    return (
        <div className="space-y-3">
            <Heading variant="small" title="Privacy & exports" description="Protect your customer list from misuse." />
            <div className="divide-y rounded-lg border">
                <label className="flex min-h-11 items-center justify-between gap-4 p-3">
                    <span className="grid gap-0.5">
                        <span className="text-sm font-medium">{t('Hide customer numbers from agents')}</span>
                        <span className="text-xs text-muted-foreground">{t('Agents see +91 98XXX XX215 in chats, contacts and the API. Owner, admins and managers see full numbers.')}</span>
                    </span>
                    <Switch checked={team.mask_numbers} onCheckedChange={(v) => save({ mask_numbers: v })} data-test="mask-numbers" />
                </label>
                <label className="flex min-h-11 items-center justify-between gap-4 p-3">
                    <span className="grid gap-0.5">
                        <span className="text-sm font-medium">{t('Managers can export')}</span>
                        <span className="text-xs text-muted-foreground">{t('Only the owner and admins can export contacts, chats and reports. Every export is logged.')}</span>
                    </span>
                    <Switch checked={team.manager_export} onCheckedChange={(v) => save({ manager_export: v })} />
                </label>
            </div>
        </div>
    );
}

function Branches({ branches, numbers }: { branches: Branch[]; numbers: NumberChoice[] }) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<Branch | null>(null);
    const [name, setName] = useState('');
    const [ids, setIds] = useState<number[]>([]);
    const [open, setOpen] = useState(false);
    const start = (b: Branch | null) => {
        setEditing(b);
        setName(b?.name ?? '');
        setIds(b?.number_ids ?? []);
        setOpen(true);
    };
    const submit = () => {
        const opts = { preserveScroll: true, onSuccess: () => setOpen(false) };
        if (editing) router.put(`/settings/branches/${editing.id}`, { name, number_ids: ids }, opts);
        else router.post('/settings/branches', { name, number_ids: ids }, opts);
    };

    return (
        <div className="space-y-3">
            <div className="flex items-start justify-between gap-4">
                <Heading variant="small" title="Branches" description="Optional: group numbers by branch and limit members to one branch." />
                <Button variant="outline" size="sm" onClick={() => start(null)} data-test="add-branch">
                    {t('Add branch')}
                </Button>
            </div>
            {branches.length > 0 && (
                <div className="divide-y rounded-lg border">
                    {branches.map((b) => (
                        <div key={b.id} className="flex min-h-11 items-center gap-3 px-3 py-2">
                            <div className="grid flex-1 gap-0.5">
                                <span className="text-sm font-medium">{b.name}</span>
                                <span className="text-xs text-muted-foreground">
                                    {numbers.filter((n) => b.number_ids.includes(n.id)).map((n) => `${n.nickname} ·${n.last4}`).join(', ') || t('No numbers yet.')}
                                </span>
                            </div>
                            <Button variant="ghost" size="sm" onClick={() => start(b)}>
                                {t('Edit')}
                            </Button>
                            <ConfirmButton
                                icon={Trash2}
                                label={t('Remove')}
                                title={t('Remove branch :name?', { name: b.name })}
                                description={t('Numbers and members in it are kept; they just lose the branch.')}
                                onConfirm={() => router.delete(`/settings/branches/${b.id}`, { preserveScroll: true })}
                            />
                        </div>
                    ))}
                </div>
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editing ? t('Edit branch') : t('Add branch')}</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="branch-name">{t('Name')}</Label>
                        <Input id="branch-name" value={name} onChange={(e) => setName(e.target.value)} placeholder="Ahmedabad" />
                    </div>
                    <NumberPicker numbers={numbers} value={ids} onChange={(v) => setIds(v ?? numbers.map((n) => n.id))} />
                    <DialogFooter>
                        <Button disabled={!name.trim()} onClick={submit}>
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function ExportLog({ rows }: { rows: ExportRow[] }) {
    const { t, locale } = useTrans();
    if (rows.length === 0) return null;
    const when = (iso: string | null) => (iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso)) : '');

    return (
        <div className="space-y-3">
            <Heading variant="small" title="Export log" description="Who exported what, and when (last 50)." />
            <div className="divide-y rounded-lg border text-sm">
                {rows.map((r) => (
                    <div key={r.id} className="flex flex-wrap items-center gap-x-3 gap-y-0.5 px-3 py-2">
                        <span className="font-medium">{r.user ?? t('Unknown')}</span>
                        <span className="text-muted-foreground">{r.kind.replace('.', ' → ')}</span>
                        <span className="ml-auto text-xs text-muted-foreground">{when(r.at)}</span>
                    </div>
                ))}
            </div>
        </div>
    );
}

function InviteDialog({ roles, numbers, branches }: { roles: WorkspaceRole[]; numbers: NumberChoice[]; branches: Branch[] }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(() => typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('invite'));
    const [role, setRole] = useState<WorkspaceRole>(roles.includes('agent') ? 'agent' : roles[0]);
    const [ids, setIds] = useState<number[] | null>(null);
    const [branch, setBranch] = useState<number | null>(null);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" className="gap-1.5" data-test="invite-member">
                    <MailPlus className="size-4" />
                    {t('Invite member')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Invite member')}</DialogTitle>
                    <DialogDescription>{t('They get an email with a link to join this workspace.')}</DialogDescription>
                </DialogHeader>
                <Form
                    action="/settings/invitations"
                    method="post"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    resetOnSuccess
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="invite-email">{t('Email address')}</Label>
                                <Input id="invite-email" name="email" type="email" required autoFocus />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="invite-role">{t('Role')}</Label>
                                <input type="hidden" name="role" value={role} />
                                <Select value={role} onValueChange={(v) => setRole(v as WorkspaceRole)}>
                                    <SelectTrigger id="invite-role">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {roles.map((r) => (
                                            <SelectItem key={r} value={r}>
                                                {t(`role.${r}`)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-xs text-muted-foreground">
                                    {role === 'admin'
                                        ? t('Admins manage settings, members and all modules.')
                                        : role === 'manager'
                                          ? t('Managers use everything except billing and team roles.')
                                          : role === 'viewer'
                                            ? t('Viewers can look at everything they are allowed to see but cannot change anything.')
                                            : t('Agents use Live Chat and contacts on the numbers you choose.')}
                                </p>
                                <InputError message={errors.role} />
                            </div>
                            {LIMITED.includes(role) && (
                                <>
                                    <div className="grid gap-2">
                                        <Label>{t('Numbers they can use')}</Label>
                                        {ids !== null && ids.map((id) => <input key={id} type="hidden" name="number_ids[]" value={id} />)}
                                        <input type="hidden" name="all_numbers" value={ids === null ? '1' : '0'} />
                                        <NumberPicker numbers={numbers} value={ids} onChange={setIds} />
                                    </div>
                                    {branch && <input type="hidden" name="branch_id" value={branch} />}
                                    <BranchSelect branches={branches} value={branch} onChange={setBranch} />
                                </>
                            )}
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {processing && <Spinner />}
                                    {t('Send invitation')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ConfirmButton({
    label,
    title,
    description,
    onConfirm,
    icon: Icon,
}: {
    label: string;
    title: string;
    description: string;
    onConfirm: () => void;
    icon: typeof Trash2;
}) {
    const { t } = useTrans();

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" size="icon" aria-label={label} className="text-muted-foreground hover:text-destructive">
                    <Icon className="size-4" />
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">{t('Cancel')}</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button variant="destructive" onClick={onConfirm}>
                            {label}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function RolePermissions({ modules, roleMatrix, canEdit }: { modules: Props['modules']; roleMatrix: Props['roleMatrix']; canEdit: boolean }) {
    const { t } = useTrans();
    const [matrix, setMatrix] = useState(roleMatrix);
    const [saving, setSaving] = useState(false);
    const dirty = JSON.stringify(matrix) !== JSON.stringify(roleMatrix);
    const save = (reset = false) => {
        setSaving(true);
        router.put('/settings/roles', { matrix, reset }, { preserveScroll: true, onFinish: () => setSaving(false), onSuccess: (page) => setMatrix((page.props as unknown as Props).roleMatrix) });
    };

    return (
        <div className="space-y-3">
            <Heading
                variant="small"
                title="Roles & permissions"
                description={canEdit ? 'What each role may see (View) or change (Manage). Owners always have full access.' : 'What each role may see (View) or change (Manage). Only the owner can change this.'}
            />
            <PermissionMatrix
                modules={modules}
                columns={(['owner', 'admin', 'manager', 'agent', 'viewer'] as const).map((r) => ({ key: r, label: t(`role.${r}`) }))}
                value={matrix}
                readOnly={['owner']}
                onChange={canEdit ? (role, module, level) => setMatrix((m) => ({ ...m, [role]: { ...m[role as WorkspaceRole], [module]: level } })) : undefined}
            />
            {canEdit && (
                <div className="flex justify-end gap-2">
                    <Button variant="ghost" size="sm" disabled={saving} onClick={() => confirm(t('Reset all roles to the default permissions?')) && save(true)}>
                        {t('Reset to defaults')}
                    </Button>
                    <Button variant="gradient" size="sm" disabled={!dirty || saving} onClick={() => save()}>
                        {t('Save permissions')}
                    </Button>
                </div>
            )}
        </div>
    );
}

export default function Members({ members, invitations, canInvite, invitableRoles, canLeave, workspaceId, modules, roleMatrix, canEditRoles, numbers, branches, team, exportLog }: Props) {
    const { t, locale } = useTrans();
    const date = (iso: string | null) =>
        iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso)) : '';

    return (
        <>
            <Head title={t('Members')} />
            <div className="space-y-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading variant="small" title="Members" description="People who can use this workspace" />
                    {canInvite && <InviteDialog roles={invitableRoles} numbers={numbers} branches={branches} />}
                </div>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Name')}</TableHead>
                                <TableHead>{t('Role')}</TableHead>
                                <TableHead>{t('Numbers')}</TableHead>
                                <TableHead className="hidden sm:table-cell">{t('Joined')}</TableHead>
                                <TableHead className="w-12" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {members.map((m) => (
                                <TableRow key={m.id}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {m.name} {m.is_you && <span className="text-xs text-muted-foreground">({t('you')})</span>}
                                        </div>
                                        <div className="text-xs text-muted-foreground">{m.email}</div>
                                    </TableCell>
                                    <TableCell>
                                        {m.can_manage ? (
                                            <Select
                                                value={m.role}
                                                onValueChange={(role) =>
                                                    router.patch(`/settings/members/${m.id}`, { role }, { preserveScroll: true })
                                                }
                                            >
                                                <SelectTrigger className="h-8 w-28" aria-label={t('Role')}>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {invitableRoles.map((r) => (
                                                        <SelectItem key={r} value={r}>
                                                            {t(`role.${r}`)}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        ) : (
                                            <Badge variant={m.role === 'owner' ? 'default' : 'secondary'}>{t(`role.${m.role}`)}</Badge>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {LIMITED.includes(m.role) && m.can_manage ? (
                                            <AccessDialog member={m} numbers={numbers} branches={branches} />
                                        ) : (
                                            <span className="text-xs text-muted-foreground">
                                                {LIMITED.includes(m.role) && m.number_ids !== null ? t(':count numbers', { count: String(m.number_ids.length) }) : t('All numbers')}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="hidden text-sm text-muted-foreground sm:table-cell">{date(m.joined_at)}</TableCell>
                                    <TableCell>
                                        {m.can_manage && (
                                            <ConfirmButton
                                                icon={UserMinus}
                                                label={t('Remove')}
                                                title={t('Remove :name?', { name: m.name })}
                                                description={t('They lose access to this workspace immediately.')}
                                                onConfirm={() => router.delete(`/settings/members/${m.id}`, { preserveScroll: true })}
                                            />
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {invitations.length > 0 && (
                    <div className="space-y-3">
                        <Heading variant="small" title="Pending invitations" />
                        <div className="divide-y rounded-lg border">
                            {invitations.map((i) => (
                                <div key={i.id} className="flex items-center gap-3 px-3 py-2.5">
                                    <div className="grid flex-1 gap-0.5">
                                        <span className="text-sm font-medium">{i.email}</span>
                                        <span className="text-xs text-muted-foreground">
                                            {t(`role.${i.role}`)} ·{' '}
                                            {i.expired ? t('Expired') : t('Expires :date', { date: date(i.expires_at) })}
                                        </span>
                                    </div>
                                    <ConfirmButton
                                        icon={Trash2}
                                        label={t('Revoke')}
                                        title={t('Revoke invitation?')}
                                        description={t('The link in the email will stop working.')}
                                        onConfirm={() => router.delete(`/settings/invitations/${i.id}`, { preserveScroll: true })}
                                    />
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {canInvite && <TeamSettings team={team} />}
                {canInvite && <Branches branches={branches} numbers={numbers} />}

                <RolePermissions modules={modules} roleMatrix={roleMatrix} canEdit={canEditRoles} />

                {canInvite && <ExportLog rows={exportLog} />}

                {canLeave && (
                    <div className="flex items-center justify-between gap-4 rounded-lg border border-destructive/30 p-4">
                        <div>
                            <p className="text-sm font-medium">{t('Leave workspace')}</p>
                            <p className="text-xs text-muted-foreground">{t('You will lose access until someone invites you again.')}</p>
                        </div>
                        <ConfirmButton
                            icon={LogOut}
                            label={t('Leave')}
                            title={t('Leave this workspace?')}
                            description={t('You will lose access until someone invites you again.')}
                            onConfirm={() => router.post(`/workspaces/${workspaceId}/leave`)}
                        />
                    </div>
                )}
            </div>
        </>
    );
}

Members.layout = {
    breadcrumbs: [{ title: 'Settings', href: '/settings/workspace' }],
};
