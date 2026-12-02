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

type Member = {
    id: number;
    name: string;
    email: string;
    role: WorkspaceRole;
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
};

function InviteDialog({ roles }: { roles: WorkspaceRole[] }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(() => typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('invite'));
    const [role, setRole] = useState<WorkspaceRole>(roles.includes('agent') ? 'agent' : roles[0]);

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
                                        : role === 'viewer'
                                          ? t('Viewers can look at everything they are allowed to see but cannot change anything.')
                                          : t('Agents use the modules but cannot change settings or members.')}
                                </p>
                                <InputError message={errors.role} />
                            </div>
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
                columns={(['owner', 'admin', 'agent', 'viewer'] as const).map((r) => ({ key: r, label: t(`role.${r}`) }))}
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

export default function Members({ members, invitations, canInvite, invitableRoles, canLeave, workspaceId, modules, roleMatrix, canEditRoles }: Props) {
    const { t, locale } = useTrans();
    const date = (iso: string | null) =>
        iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso)) : '';

    return (
        <>
            <Head title={t('Members')} />
            <div className="space-y-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading variant="small" title="Members" description="People who can use this workspace" />
                    {canInvite && <InviteDialog roles={invitableRoles} />}
                </div>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Name')}</TableHead>
                                <TableHead>{t('Role')}</TableHead>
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

                <RolePermissions modules={modules} roleMatrix={roleMatrix} canEdit={canEditRoles} />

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
