import { Alert, Badge, Button, Card, Input, PageContentBlock, Select, Switch, TextArea, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Globe, HardDrive, Plus, Server, Terminal, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ADMIN } from '../api';
import { Field, SimpleTable, bytes, cell, errorToast, useT } from '../shared';

interface PanelVm {
    id: number;
    uuid: string;
    vmid: number;
    node: string;
    name: string;
    state: string;
    error: string | null;
    user: string | null;
    email: string | null;
    ip: string | null;
}

interface HostEntry {
    id: number;
    name: string;
    url: string;
    token_id: string;
    verify_tls: boolean;
    vms: PanelVm[];
    ips: { id: number; address: string; cidr: number; gateway: string; mac: string | null; vm: string | null }[];
}

interface Overview {
    ok: boolean;
    error: string | null;
    version: string | null;
    nodes: { name: string; online: boolean; cpu: number; cores: number; memory: number; max_memory: number; storage: { name: string; used: number; total: number }[] }[];
    vms: { vmid: number; node: string; name: string; status: string; cpu: number; max_memory: number; max_disk: number }[];
    templates: { vmid: number; node: string; name: string; disk: number }[];
}

interface Page {
    console: boolean;
    mini_vps: { id: number; name: string }[];
    hosts: HostEntry[];
}

const PAGE_KEY = ['mi-vps', 'admin'];

/** The Proxmox hosts, their machines and templates, the addresses, the VPS of the clients and the Mini VPS. */
export default function Proxmox(_props: ScreenComponentProps) {
    const { t } = useT();
    const client = useQueryClient();
    const query = useQuery({ queryKey: PAGE_KEY, queryFn: async (): Promise<Page> => (await http.get(`${ADMIN}/proxmox`)).data });
    const [adding, setAdding] = useState(false);
    const [busy, setBusy] = useState(false);

    return (
        <PageContentBlock title={t('ui.admin.title')}>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            {query.data && (
                <div className='mvps:space-y-6'>
                    {!query.data.console && <Alert type='info'>{t('ui.admin.console_missing')}</Alert>}
                    <Card
                        title={t('ui.admin.hosts')}
                        icon={Server}
                        actions={
                            <Button size='small' onClick={() => setAdding((value) => !value)}>
                                {t('ui.admin.add_host')}
                            </Button>
                        }
                    >
                        {adding ? <HostForm onDone={() => setAdding(false)} /> : query.data.hosts.length === 0 && <p className='mvps:text-sm mvps:text-muted-foreground'>{t('ui.admin.no_hosts')}</p>}
                    </Card>
                    {query.data.hosts.map((host) => (
                        <HostCard key={host.id} host={host} />
                    ))}
                    <Card
                        title={t('ui.mini.title')}
                        icon={Terminal}
                        actions={
                            <Button
                                size='small'
                                isSecondary
                                isLoading={busy}
                                onClick={async () => {
                                    setBusy(true);
                                    try {
                                        await http.post(`${ADMIN}/proxmox/mini-vps`);
                                        toast.success(t('ui.admin.mini_done'));
                                        await client.invalidateQueries({ queryKey: PAGE_KEY });
                                    } catch (error) {
                                        errorToast(error);
                                    } finally {
                                        setBusy(false);
                                    }
                                }}
                            >
                                {query.data.mini_vps.length ? t('ui.admin.mini_update') : t('ui.admin.mini_install')}
                            </Button>
                        }
                    >
                        <p className='mvps:text-sm mvps:text-muted-foreground'>{query.data.mini_vps.length ? query.data.mini_vps.map((egg) => egg.name).join(', ') : t('ui.admin.mini_none')}</p>
                    </Card>
                </div>
            )}
        </PageContentBlock>
    );
}

function HostForm({ host, onDone }: { host?: HostEntry; onDone: () => void }) {
    const { t } = useT();
    const client = useQueryClient();
    const [form, setForm] = useState({ name: host?.name ?? '', url: host?.url ?? '', token_id: host?.token_id ?? '', token_secret: '', verify_tls: host?.verify_tls ?? false });
    const [busy, setBusy] = useState(false);

    return (
        <div className='mvps:grid mvps:gap-3 md:mvps:grid-cols-2'>
            <Field label={t('ui.admin.host_name')}>
                <Input value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} />
            </Field>
            <Field label={t('ui.admin.host_url')} hint='https://203.0.113.10:8006'>
                <Input value={form.url} onChange={(event) => setForm({ ...form, url: event.target.value })} />
            </Field>
            <Field label={t('ui.admin.token_id')} hint='root@pam!panel'>
                <Input value={form.token_id} autoComplete='off' onChange={(event) => setForm({ ...form, token_id: event.target.value })} />
            </Field>
            <Field label={t('ui.admin.token_secret')} hint={host ? t('ui.admin.keep_secret') : undefined}>
                <Input type='password' value={form.token_secret} autoComplete='new-password' onChange={(event) => setForm({ ...form, token_secret: event.target.value })} />
            </Field>
            <Switch checked={form.verify_tls} onChange={(checked) => setForm({ ...form, verify_tls: checked })} label={t('ui.admin.verify_tls')} />
            <div className='mvps:flex mvps:gap-2 md:mvps:col-span-2'>
                <Button
                    isLoading={busy}
                    onClick={async () => {
                        setBusy(true);
                        try {
                            const { data } = await http.post(`${ADMIN}/proxmox/hosts${host ? `/${host.id}` : ''}`, form);
                            if (data.error) {
                                toast.error(data.error);
                            } else {
                                toast.success(t('ui.admin.connected', { version: data.version }));
                            }
                            await client.invalidateQueries({ queryKey: PAGE_KEY });
                            onDone();
                        } catch (error) {
                            errorToast(error);
                        } finally {
                            setBusy(false);
                        }
                    }}
                >
                    {t('ui.save')}
                </Button>
                <Button.Text onClick={onDone}>{t('ui.cancel')}</Button.Text>
            </div>
        </div>
    );
}

function HostCard({ host }: { host: HostEntry }) {
    const { t, locale } = useT();
    const client = useQueryClient();
    const overviewKey = ['mi-vps', 'admin', 'overview', host.id];
    const overview = useQuery({ queryKey: overviewKey, queryFn: async (): Promise<Overview> => (await http.get(`${ADMIN}/proxmox/hosts/${host.id}`)).data, refetchInterval: host.vms.some((vm) => !['ready', 'failed'].includes(vm.state)) ? 5000 : 60_000 });
    const [editing, setEditing] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);
    const [create, setCreate] = useState({ user: '', name: '', template: '', cores: '2', memory: '2048', disk: '20', ip: '', ssh_key: '' });
    const [assign, setAssign] = useState({ vmid: '', user: '', name: '' });
    const [ips, setIps] = useState({ addresses: '', cidr: '32', gateway: '' });

    const run = async (id: string, call: () => Promise<unknown>, success?: string, fresh = false) => {
        setBusy(id);
        try {
            await call();
            await client.invalidateQueries({ queryKey: PAGE_KEY });
            if (fresh) await client.invalidateQueries({ queryKey: overviewKey });
            if (success) toast.success(success);
            return true;
        } catch (error) {
            errorToast(error);
            return false;
        } finally {
            setBusy(null);
        }
    };

    const data = overview.data;
    const assigned = new Set(host.vms.map((vm) => vm.vmid));
    const freeIps = host.ips.filter((ip) => ip.vm === null);

    return (
        <Card
            title={host.name}
            icon={HardDrive}
            loading={overview.isLoading}
            actions={
                <div className='mvps:flex mvps:items-center mvps:gap-2'>
                    {data?.ok && <Badge size='sm' tone='success' variant='soft'>{`Proxmox VE ${data.version}`}</Badge>}
                    <Button.Text size='xsmall' isLoading={busy === 'test'} onClick={() => run('test', () => http.post(`${ADMIN}/proxmox/hosts/${host.id}/test`), t('ui.admin.test_ok'), true)}>
                        {t('ui.admin.test')}
                    </Button.Text>
                    <Button.Text size='xsmall' onClick={() => setEditing((value) => !value)}>
                        {t('ui.edit')}
                    </Button.Text>
                    <Button.Danger size='xsmall' isSecondary onClick={() => window.confirm(t('ui.admin.delete_host')) && run('del', () => http.delete(`${ADMIN}/proxmox/hosts/${host.id}`))}>
                        <Trash2 className='mvps:size-4' />
                    </Button.Danger>
                </div>
            }
        >
            <div className='mvps:space-y-6'>
                {editing && <HostForm host={host} onDone={() => setEditing(false)} />}
                {data && !data.ok && <Alert type='danger'>{data.error}</Alert>}

                {data?.ok && data.nodes.length > 0 && (
                    <SimpleTable head={[t('ui.admin.node'), 'CPU', t('ui.memory'), t('ui.admin.storage')]}>
                        {data.nodes.map((node) => (
                            <tr key={node.name}>
                                <td className={cell}>
                                    {node.name}{' '}
                                    <Badge size='sm' variant='soft' tone={node.online ? 'success' : 'danger'}>
                                        {node.online ? t('ui.admin.online') : t('ui.admin.offline')}
                                    </Badge>
                                </td>
                                <td className={cell}>{`${node.cpu} % · ${t('ui.cores', { count: node.cores })}`}</td>
                                <td className={cell}>{`${bytes(node.memory, locale)} / ${bytes(node.max_memory, locale)}`}</td>
                                <td className={cell}>{node.storage.map((store) => `${store.name} ${bytes(store.used, locale)} / ${bytes(store.total, locale)}`).join(' · ') || '—'}</td>
                            </tr>
                        ))}
                    </SimpleTable>
                )}

                <div className='mvps:space-y-2'>
                    <p className='mvps:text-sm mvps:font-medium'>{t('ui.admin.client_vps')}</p>
                    {host.vms.length === 0 ? (
                        <p className='mvps:text-sm mvps:text-muted-foreground'>{t('ui.admin.no_vps')}</p>
                    ) : (
                        <SimpleTable head={['ID', t('ui.admin.vps_name'), t('ui.admin.owner'), 'IP', t('ui.admin.state'), '']}>
                            {host.vms.map((vm) => (
                                <tr key={vm.id}>
                                    <td className={cell}>
                                        <code>{vm.vmid}</code> <span className='mvps:text-xs mvps:text-muted-foreground'>{vm.node}</span>
                                    </td>
                                    <td className={cell}>{vm.name}</td>
                                    <td className={cell}>{vm.user ?? '—'}</td>
                                    <td className={cell}>{vm.ip ?? '—'}</td>
                                    <td className={cell}>
                                        <Badge size='sm' variant='soft' tone={vm.state === 'ready' ? 'success' : vm.state === 'failed' ? 'danger' : 'info'}>
                                            {t(`ui.admin.steps.${vm.state}`, { defaultValue: vm.state })}
                                        </Badge>
                                        {vm.error && <p className='mvps:mt-1 mvps:max-w-xs mvps:text-xs mvps:text-destructive'>{vm.error}</p>}
                                    </td>
                                    <td className={cell + ' mvps:space-x-1 mvps:whitespace-nowrap mvps:text-right'}>
                                        {vm.state === 'failed' && (
                                            <Button.Text size='xsmall' isLoading={busy === `retry-${vm.id}`} onClick={() => run(`retry-${vm.id}`, () => http.post(`${ADMIN}/proxmox/vms/${vm.id}/retry`))}>
                                                {t('ui.admin.retry')}
                                            </Button.Text>
                                        )}
                                        <Button.Text size='xsmall' isLoading={busy === `un-${vm.id}`} onClick={() => window.confirm(t('ui.admin.unassign_confirm')) && run(`un-${vm.id}`, () => http.post(`${ADMIN}/proxmox/vms/${vm.id}/unassign`))}>
                                            {t('ui.admin.unassign')}
                                        </Button.Text>
                                        <Button.Danger size='xsmall' isSecondary isLoading={busy === `rm-${vm.id}`} onClick={() => window.confirm(t('ui.admin.destroy_confirm', { name: vm.name })) && run(`rm-${vm.id}`, () => http.delete(`${ADMIN}/proxmox/vms/${vm.id}`), t('ui.admin.destroying'))}>
                                            {t('ui.admin.destroy')}
                                        </Button.Danger>
                                    </td>
                                </tr>
                            ))}
                        </SimpleTable>
                    )}
                </div>

                {data?.ok && (
                    <div className='mvps:grid mvps:gap-6 lg:mvps:grid-cols-2'>
                        <div className='mvps:space-y-3 mvps:rounded-lg mvps:border mvps:border-border mvps:p-4'>
                            <p className='mvps:flex mvps:items-center mvps:gap-2 mvps:text-sm mvps:font-medium'>
                                <Plus className='mvps:size-4' /> {t('ui.admin.create')}
                            </p>
                            {data.templates.length === 0 ? (
                                <p className='mvps:text-sm mvps:text-muted-foreground'>{t('ui.admin.no_templates')}</p>
                            ) : (
                                <>
                                    <div className='mvps:grid mvps:gap-3 sm:mvps:grid-cols-2'>
                                        <Field label={t('ui.admin.owner')} hint={t('ui.admin.owner_help')}>
                                            <Input value={create.user} onChange={(event) => setCreate({ ...create, user: event.target.value })} />
                                        </Field>
                                        <Field label={t('ui.admin.vps_name')}>
                                            <Input value={create.name} maxLength={63} onChange={(event) => setCreate({ ...create, name: event.target.value })} />
                                        </Field>
                                        <Field label={t('ui.admin.template')}>
                                            <Select
                                                value={create.template || String(data.templates[0]?.vmid ?? '')}
                                                onChange={(value) => setCreate({ ...create, template: String(value) })}
                                                options={data.templates.map((template) => ({ value: String(template.vmid), label: `${template.name} (${template.vmid})` }))}
                                            />
                                        </Field>
                                        <Field label={t('ui.admin.ip')}>
                                            <Select value={create.ip} onChange={(value) => setCreate({ ...create, ip: String(value) })} options={[{ value: '', label: t('ui.admin.dhcp') }, ...freeIps.map((ip) => ({ value: String(ip.id), label: ip.address }))]} />
                                        </Field>
                                        <Field label={t('ui.admin.cores')}>
                                            <Input type='number' min={1} max={64} value={create.cores} onChange={(event) => setCreate({ ...create, cores: event.target.value })} />
                                        </Field>
                                        <Field label={t('ui.admin.memory_mb')}>
                                            <Input type='number' min={256} value={create.memory} onChange={(event) => setCreate({ ...create, memory: event.target.value })} />
                                        </Field>
                                        <Field label={t('ui.admin.disk_gb')}>
                                            <Input type='number' min={1} value={create.disk} onChange={(event) => setCreate({ ...create, disk: event.target.value })} />
                                        </Field>
                                    </div>
                                    <Field label={t('ui.admin.ssh_key')}>
                                        <TextArea rows={2} value={create.ssh_key} placeholder='ssh-ed25519 AAAA…' onChange={(event) => setCreate({ ...create, ssh_key: event.target.value })} />
                                    </Field>
                                    <Button
                                        isLoading={busy === 'create'}
                                        disabled={create.user.trim() === '' || create.name.trim() === ''}
                                        onClick={async () => {
                                            const body = {
                                                ...create,
                                                template: Number(create.template || data.templates[0]?.vmid),
                                                cores: Number(create.cores),
                                                memory: Number(create.memory),
                                                disk: Number(create.disk),
                                                ip: create.ip === '' ? null : Number(create.ip),
                                            };
                                            if (await run('create', () => http.post(`${ADMIN}/proxmox/hosts/${host.id}/vms`, body), t('ui.admin.creating'))) {
                                                setCreate({ ...create, user: '', name: '', ssh_key: '' });
                                            }
                                        }}
                                    >
                                        {t('ui.admin.create_button')}
                                    </Button>
                                </>
                            )}
                        </div>

                        <div className='mvps:space-y-3 mvps:rounded-lg mvps:border mvps:border-border mvps:p-4'>
                            <p className='mvps:text-sm mvps:font-medium'>{t('ui.admin.assign')}</p>
                            <div className='mvps:grid mvps:gap-3 sm:mvps:grid-cols-2'>
                                <Field label={t('ui.admin.machine')}>
                                    <Select
                                        value={assign.vmid}
                                        onChange={(value) => setAssign({ ...assign, vmid: String(value) })}
                                        options={[{ value: '', label: '—' }, ...data.vms.map((vm) => ({ value: String(vm.vmid), label: `${vm.vmid} · ${vm.name || '?'}${assigned.has(vm.vmid) ? ' ✓' : ''}` }))]}
                                    />
                                </Field>
                                <Field label={t('ui.admin.owner')}>
                                    <Input value={assign.user} onChange={(event) => setAssign({ ...assign, user: event.target.value })} />
                                </Field>
                                <Field label={t('ui.admin.vps_name')} hint={t('ui.admin.name_optional')}>
                                    <Input value={assign.name} onChange={(event) => setAssign({ ...assign, name: event.target.value })} />
                                </Field>
                            </div>
                            <Button
                                isSecondary
                                isLoading={busy === 'assign'}
                                disabled={assign.vmid === '' || assign.user.trim() === ''}
                                onClick={async () => {
                                    if (await run('assign', () => http.post(`${ADMIN}/proxmox/hosts/${host.id}/assign`, { ...assign, vmid: Number(assign.vmid) }), t('ui.admin.assigned'))) {
                                        setAssign({ vmid: '', user: '', name: '' });
                                    }
                                }}
                            >
                                {t('ui.admin.assign_button')}
                            </Button>
                        </div>
                    </div>
                )}

                <div className='mvps:space-y-3'>
                    <p className='mvps:flex mvps:items-center mvps:gap-2 mvps:text-sm mvps:font-medium'>
                        <Globe className='mvps:size-4' /> {t('ui.admin.ips')}
                    </p>
                    {host.ips.length > 0 && (
                        <div className='mvps:flex mvps:flex-wrap mvps:gap-2'>
                            {host.ips.map((ip) => (
                                <span key={ip.id} className='mvps:inline-flex mvps:items-center mvps:gap-1 mvps:rounded-md mvps:border mvps:border-border mvps:px-2 mvps:py-1 mvps:text-xs'>
                                    <code>{`${ip.address}/${ip.cidr}`}</code>
                                    {ip.vm ? <span className='mvps:text-muted-foreground'>→ {ip.vm}</span> : (
                                        <button type='button' aria-label={t('ui.admin.remove')} className='mvps:text-muted-foreground hover:mvps:text-destructive' onClick={() => run(`ip-${ip.id}`, () => http.delete(`${ADMIN}/proxmox/ips/${ip.id}`))}>
                                            <Trash2 className='mvps:size-3.5' />
                                        </button>
                                    )}
                                </span>
                            ))}
                        </div>
                    )}
                    <div className='mvps:grid mvps:items-end mvps:gap-3 md:mvps:grid-cols-[1fr_6rem_10rem_auto]'>
                        <Field label={t('ui.admin.ip_lines')} hint={t('ui.admin.ip_lines_help')}>
                            <TextArea rows={2} value={ips.addresses} placeholder={'203.0.113.5\n203.0.113.6 02:00:00:aa:bb:cc'} onChange={(event) => setIps({ ...ips, addresses: event.target.value })} />
                        </Field>
                        <Field label='CIDR'>
                            <Input type='number' min={1} max={32} value={ips.cidr} onChange={(event) => setIps({ ...ips, cidr: event.target.value })} />
                        </Field>
                        <Field label={t('ui.admin.gateway')}>
                            <Input value={ips.gateway} placeholder='203.0.113.1' onChange={(event) => setIps({ ...ips, gateway: event.target.value })} />
                        </Field>
                        <Button
                            isSecondary
                            isLoading={busy === 'ips'}
                            disabled={ips.addresses.trim() === '' || ips.gateway.trim() === ''}
                            onClick={async () => {
                                setBusy('ips');
                                try {
                                    const { data: result } = await http.post(`${ADMIN}/proxmox/hosts/${host.id}/ips`, { ...ips, cidr: Number(ips.cidr) });
                                    if (result.added > 0) toast.success(t('ui.admin.ips_added', { count: result.added }));
                                    if (result.skipped.length > 0) toast.error(t('ui.admin.ips_skipped', { list: result.skipped.join(', ') }));
                                    setIps({ ...ips, addresses: '' });
                                    await client.invalidateQueries({ queryKey: PAGE_KEY });
                                } catch (error) {
                                    errorToast(error);
                                } finally {
                                    setBusy(null);
                                }
                            }}
                        >
                            {t('ui.add')}
                        </Button>
                    </div>
                </div>
            </div>
        </Card>
    );
}
