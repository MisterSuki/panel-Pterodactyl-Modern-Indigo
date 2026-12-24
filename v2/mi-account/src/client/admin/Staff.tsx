import { Button, Card, Checkbox, Input, PageContentBlock, Select, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ShieldCheck, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { addStaffMember, deleteStaffRole, errorToast, getStaffAdmin, keys, removeStaffMember, saveStaffRole, type StaffRole } from '../api';

const SECTIONS: Record<string, string> = { tickets: 'Support tickets', shop: 'Shop' };
const ABILITIES: Record<string, string> = { view: 'See', manage: 'Manage' };

interface Draft {
    id?: number;
    name: string;
    description: string;
    permissions: string[];
}

const empty: Draft = { name: '', description: '', permissions: [] };

/**
 * Admin > Staff, as the roles of 1.x: a role opens the support tickets or the shop to people who are not root
 * administrators, on their own "Staff" page. Pterodactyl 2.0 keeps its admin area for the root administrators.
 */
export default function Staff(_props: ScreenComponentProps) {
    const query = useQuery({ queryKey: keys.staffAdmin, queryFn: getStaffAdmin });
    const [draft, setDraft] = useState<Draft | null>(null);
    const [user, setUser] = useState('');
    const [roleId, setRoleId] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const data = query.data;

    const run = async (action: () => Promise<void>, done: string) => {
        setBusy(true);
        try {
            await action();
            toast.success(done);
            await query.refetch();
            return true;
        } catch (error) {
            errorToast(error);
            return false;
        } finally {
            setBusy(false);
        }
    };

    const toggle = (permission: string) => {
        if (!draft) return;
        const has = draft.permissions.includes(permission);
        let next = has ? draft.permissions.filter((p) => p !== permission) : [...draft.permissions, permission];
        const [section, ability] = permission.split('.');
        if (!has && ability === 'manage') next = [...new Set([...next, `${section}.view`])];
        if (has && ability === 'view') next = next.filter((p) => p !== `${section}.manage`);
        setDraft({ ...draft, permissions: next });
    };

    const edit = (role: StaffRole) => setDraft({ id: role.id, name: role.name, description: role.description ?? '', permissions: role.permissions });
    const roles = data?.roles ?? [];
    const chosenRole = roleId ?? roles[0]?.id ?? null;

    return (
        <PageContentBlock title='Staff'>
            <div className='macc:space-y-6'>
                <Card title='Staff roles' icon={ShieldCheck} loading={query.isLoading}>
                    <p className='macc:mb-4 macc:text-sm macc:text-muted-foreground'>
                        A role opens the support tickets or the shop to people who are not administrators: they find them on the "Staff" page of the top bar. Pterodactyl 2.0 keeps
                        the rest of the administration (servers, users, nodes, settings) for the root administrators.
                    </p>
                    <div className='macc:space-y-2'>
                        {roles.map((role) => (
                            <div key={role.id} className='macc:flex macc:flex-wrap macc:items-center macc:justify-between macc:gap-2 macc:rounded-md macc:border macc:border-border macc:p-3'>
                                <div className='macc:min-w-0'>
                                    <strong className='macc:block'>{role.name}</strong>
                                    <small className='macc:text-muted-foreground'>
                                        {role.permissions.length === 0 ? 'No permission' : role.permissions.map((p) => `${SECTIONS[p.split('.')[0]] ?? p}: ${ABILITIES[p.split('.')[1]] ?? p}`).join(' · ')} — {role.members} member(s)
                                    </small>
                                </div>
                                <div className='macc:flex macc:gap-2'>
                                    <Button size='small' isSecondary disabled={busy} onClick={() => edit(role)}>
                                        Edit
                                    </Button>
                                    <Button.Danger size='small' disabled={busy} onClick={() => window.confirm(`Delete the role "${role.name}"? Its members lose it.`) && void run(() => deleteStaffRole(role.id), 'The role was deleted.')}>
                                        <Trash2 className='macc:size-4' />
                                    </Button.Danger>
                                </div>
                            </div>
                        ))}
                        {!query.isLoading && roles.length === 0 && <p className='macc:text-sm macc:text-muted-foreground'>No role yet.</p>}
                    </div>
                    {draft ? (
                        <div className='macc:mt-4 macc:space-y-3 macc:rounded-md macc:border macc:border-border macc:p-4'>
                            <div className='macc:grid macc:gap-3 macc:sm:grid-cols-2'>
                                <Input value={draft.name} maxLength={64} placeholder='Name of the role' aria-label='Name of the role' onChange={(e) => setDraft({ ...draft, name: e.currentTarget.value })} />
                                <Input value={draft.description} maxLength={191} placeholder='Description (optional)' aria-label='Description' onChange={(e) => setDraft({ ...draft, description: e.currentTarget.value })} />
                            </div>
                            {Object.entries(data?.catalog ?? {}).map(([section, abilities]) => (
                                <div key={section}>
                                    <div className='macc:mb-1 macc:text-sm macc:font-medium'>{SECTIONS[section] ?? section}</div>
                                    {Object.entries(abilities).map(([ability, help]) => (
                                        <label key={ability} className='macc:flex macc:items-start macc:gap-2 macc:py-1 macc:text-sm'>
                                            <Checkbox checked={draft.permissions.includes(`${section}.${ability}`)} onChange={() => toggle(`${section}.${ability}`)} />
                                            <span>
                                                <strong>{ABILITIES[ability] ?? ability}</strong> <span className='macc:text-muted-foreground'>{help}</span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                            ))}
                            <div className='macc:flex macc:gap-2'>
                                <Button
                                    disabled={busy || draft.name.trim() === ''}
                                    onClick={() =>
                                        void run(() => saveStaffRole({ id: draft.id, name: draft.name.trim(), description: draft.description.trim() || null, permissions: draft.permissions }), 'The role was saved.').then(
                                            (ok) => ok && setDraft(null),
                                        )
                                    }
                                >
                                    Save the role
                                </Button>
                                <Button.Text disabled={busy} onClick={() => setDraft(null)}>
                                    Cancel
                                </Button.Text>
                            </div>
                        </div>
                    ) : (
                        <div className='macc:mt-4'>
                            <Button size='small' onClick={() => setDraft(empty)}>
                                New role
                            </Button>
                        </div>
                    )}
                </Card>

                <Card title='Staff members' icon={UserPlus} loading={query.isLoading}>
                    <div className='macc:space-y-2'>
                        {(data?.members ?? []).map((member) => (
                            <div key={member.id} className='macc:flex macc:items-center macc:justify-between macc:gap-2 macc:text-sm'>
                                <span className='macc:min-w-0'>
                                    <strong>{member.username}</strong> <span className='macc:text-muted-foreground'>{member.email}</span>
                                </span>
                                <span className='macc:flex macc:items-center macc:gap-2'>
                                    <span className='macc:text-muted-foreground'>{roles.find((role) => role.id === member.role_id)?.name}</span>
                                    <Button.Danger size='small' disabled={busy} onClick={() => void run(() => removeStaffMember(member.id), 'The person is no longer staff.')}>
                                        <Trash2 className='macc:size-4' />
                                    </Button.Danger>
                                </span>
                            </div>
                        ))}
                        {!query.isLoading && (data?.members ?? []).length === 0 && <p className='macc:text-sm macc:text-muted-foreground'>Nobody has a role.</p>}
                    </div>
                    {roles.length > 0 && chosenRole !== null && (
                        <div className='macc:mt-4 macc:grid macc:gap-2 macc:sm:grid-cols-[1fr_12rem_auto]'>
                            <Input value={user} placeholder='Username or email address' aria-label='Username or email address' onChange={(e) => setUser(e.currentTarget.value)} />
                            <Select value={chosenRole} onChange={(value) => setRoleId(Number(value))} options={roles.map((role) => ({ value: role.id, label: role.name }))} />
                            <Button disabled={busy || user.trim() === ''} onClick={() => void run(() => addStaffMember(user.trim(), chosenRole), 'The role was given.').then((ok) => ok && setUser(''))}>
                                Give the role
                            </Button>
                        </div>
                    )}
                </Card>
            </div>
        </PageContentBlock>
    );
}
