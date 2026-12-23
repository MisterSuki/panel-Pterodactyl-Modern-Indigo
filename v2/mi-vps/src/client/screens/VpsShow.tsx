import { Alert, Badge, Button, Card, Checkbox, Input, PageContentBlock, PanelLink, http, toast, usePanelNavigate, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Copy, Eye, EyeOff, LineChart, Power, Users } from 'lucide-react';
import { useState } from 'react';
import { CLIENT, PERMISSIONS, getHistory, getUsers, getVps, keys, power, type VpsAction, type VpsDetails, type VpsPermission } from '../api';
import Screen from '../Screen';
import { Field, SimpleTable, Sparkline, StatusBadge, bytes, cell, duration, errorToast, useT } from '../shared';

/** A VPS: its power, its figures, its addresses, its screen, its history and the people it is shared with. */
export default function VpsShow({ data: { params } }: ScreenComponentProps) {
    const { t, locale } = useT();
    const uuid = String(params.vps ?? '');
    const client = useQueryClient();
    const query = useQuery({ queryKey: keys.one(uuid), queryFn: () => getVps(uuid), refetchInterval: (q) => (q.state.data && q.state.data.state !== 'ready' ? 3000 : 5000), enabled: uuid !== '' });
    const vps = query.data;
    const [busy, setBusy] = useState<VpsAction | null>(null);
    const [showPassword, setShowPassword] = useState(false);

    const send = async (action: VpsAction) => {
        setBusy(action);
        try {
            await power(uuid, action);
            toast.success(t(`ui.power.sent.${action}`));
            window.setTimeout(() => void client.invalidateQueries({ queryKey: keys.one(uuid) }), 1500);
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    const can = (permission: string) => vps?.permissions.includes(permission) ?? false;
    const ready = vps?.state === 'ready';
    const running = ready && vps?.status === 'running';

    return (
        <PageContentBlock title={vps?.name ?? t('ui.title')}>
            <div className='mvps:mb-4'>
                <PanelLink destination={{ extension: 'mi-vps', screen: 'vps' }} className='mvps:inline-flex mvps:items-center mvps:gap-2 mvps:text-sm mvps:text-muted-foreground mvps:no-underline mvps:hover:text-foreground'>
                    <ArrowLeft className='mvps:size-4' /> {t('ui.back')}
                </PanelLink>
            </div>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            {vps && (
                <div className='mvps:space-y-6'>
                    {vps.error && <Alert type={vps.state === 'failed' ? 'danger' : 'warning'}>{vps.error}</Alert>}
                    {vps.state === 'creating' && <Alert type='info'>{t('ui.creating')}</Alert>}
                    <Card
                        title={vps.name}
                        icon={Power}
                        actions={<StatusBadge state={vps.state} status={vps.status} />}
                    >
                        <div className='mvps:space-y-4'>
                            {can('power') && ready && (
                                <div className='mvps:flex mvps:flex-wrap mvps:gap-2'>
                                    <Button size='small' disabled={running || busy !== null} isLoading={busy === 'start'} onClick={() => send('start')}>
                                        {t('ui.power.start')}
                                    </Button>
                                    <Button size='small' isSecondary disabled={!running || busy !== null} isLoading={busy === 'reboot'} onClick={() => send('reboot')}>
                                        {t('ui.power.reboot')}
                                    </Button>
                                    <Button size='small' isSecondary disabled={!running || busy !== null} isLoading={busy === 'shutdown'} onClick={() => send('shutdown')}>
                                        {t('ui.power.shutdown')}
                                    </Button>
                                    <Button.Danger size='small' isSecondary disabled={!running || busy !== null} isLoading={busy === 'stop'} onClick={() => window.confirm(t('ui.power.stop_confirm')) && send('stop')}>
                                        {t('ui.power.stop')}
                                    </Button.Danger>
                                </div>
                            )}
                            <dl className='mvps:grid mvps:grid-cols-2 mvps:gap-3 mvps:text-sm mvps:md:grid-cols-4'>
                                <Stat label='CPU' value={vps.cpu != null ? `${vps.cpu} %` : '—'} hint={vps.cores ? t('ui.cores', { count: vps.cores }) : undefined} />
                                <Stat label={t('ui.memory')} value={`${bytes(vps.memory, locale)} / ${bytes(vps.max_memory, locale)}`} />
                                <Stat label={t('ui.disk')} value={bytes(vps.max_disk, locale)} />
                                <Stat label={t('ui.uptime')} value={running ? duration(vps.uptime) : '—'} />
                            </dl>
                            <div className='mvps:grid mvps:gap-3 mvps:text-sm mvps:md:grid-cols-2'>
                                <div>
                                    <p className='mvps:text-xs mvps:text-muted-foreground'>{t('ui.addresses')}</p>
                                    {vps.addresses.length > 0 ? (
                                        <div className='mvps:mt-1 mvps:flex mvps:flex-wrap mvps:gap-2'>
                                            {vps.addresses.map((address) => (
                                                <code key={address} className='mvps:rounded mvps:bg-muted mvps:px-2 mvps:py-0.5'>
                                                    {address}
                                                </code>
                                            ))}
                                        </div>
                                    ) : (
                                        <p className='mvps:mt-1 mvps:text-muted-foreground'>{vps.agent ? '—' : t('ui.no_agent')}</p>
                                    )}
                                </div>
                                {vps.root_password && (
                                    <div>
                                        <p className='mvps:text-xs mvps:text-muted-foreground'>{t('ui.root_password')}</p>
                                        <div className='mvps:mt-1 mvps:flex mvps:items-center mvps:gap-1'>
                                            <code className='mvps:rounded mvps:bg-muted mvps:px-2 mvps:py-0.5'>{showPassword ? vps.root_password : '••••••••••••'}</code>
                                            <Button.Text size='xsmall' aria-label={t('ui.show')} onClick={() => setShowPassword((value) => !value)}>
                                                {showPassword ? <EyeOff className='mvps:size-3.5' /> : <Eye className='mvps:size-3.5' />}
                                            </Button.Text>
                                            <Button.Text size='xsmall' aria-label={t('ui.copy')} onClick={() => navigator.clipboard?.writeText(vps.root_password ?? '').then(() => toast.success(t('ui.copied')))}>
                                                <Copy className='mvps:size-3.5' />
                                            </Button.Text>
                                        </div>
                                        <p className='mvps:mt-1 mvps:text-xs mvps:text-muted-foreground'>{t('ui.root_password_help')}</p>
                                    </div>
                                )}
                            </div>
                        </div>
                    </Card>

                    {can('console') && ready && (vps.console ? <Screen uuid={uuid} active={running} height='480px' embedded /> : <Alert type='info'>{t('ui.console.missing')}</Alert>)}
                    {ready && <HistoryCard vps={vps} />}
                    {can('owner') && <UsersCard uuid={uuid} />}
                    {!can('owner') && vps.subuser_id !== null && <LeaveCard uuid={uuid} id={vps.subuser_id} />}
                </div>
            )}
        </PageContentBlock>
    );
}

function Stat({ label, value, hint }: { label: string; value: string; hint?: string }) {
    return (
        <div className='mvps:rounded-lg mvps:border mvps:border-border mvps:p-3'>
            <dt className='mvps:text-xs mvps:text-muted-foreground'>{label}</dt>
            <dd className='mvps:mt-1 mvps:font-semibold'>{value}</dd>
            {hint && <dd className='mvps:text-xs mvps:text-muted-foreground'>{hint}</dd>}
        </div>
    );
}

function HistoryCard({ vps }: { vps: VpsDetails }) {
    const { t, locale } = useT();
    const [range, setRange] = useState<'hour' | 'day' | 'week'>('hour');
    const query = useQuery({ queryKey: keys.history(vps.uuid, range), queryFn: () => getHistory(vps.uuid, range), refetchInterval: range === 'hour' ? 60_000 : false });
    const points = query.data ?? [];
    const last = <K extends 'cpu' | 'memory' | 'net_in' | 'net_out'>(key: K) => [...points].reverse().find((point) => point[key] != null)?.[key] ?? null;

    return (
        <Card
            title={t('ui.history.title')}
            icon={LineChart}
            loading={query.isLoading}
            actions={
                <div className='mvps:flex mvps:gap-1'>
                    {(['hour', 'day', 'week'] as const).map((value) => (
                        <Button key={value} size='xsmall' isSecondary={range !== value} onClick={() => setRange(value)}>
                            {t(`ui.history.${value}`)}
                        </Button>
                    ))}
                </div>
            }
        >
            <div className='mvps:grid mvps:gap-4 mvps:md:grid-cols-3'>
                <Chart label='CPU' value={last('cpu') != null ? `${last('cpu')} %` : '—'} values={points.map((point) => point.cpu)} max={100} />
                <Chart label={t('ui.memory')} value={bytes(last('memory'), locale)} values={points.map((point) => point.memory)} max={vps.max_memory ?? undefined} />
                <Chart label={t('ui.history.network')} value={`↓ ${bytes(last('net_in'), locale)}/s · ↑ ${bytes(last('net_out'), locale)}/s`} values={points.map((point) => (point.net_in ?? 0) + (point.net_out ?? 0))} />
            </div>
        </Card>
    );
}

function Chart({ label, value, values, max }: { label: string; value: string; values: (number | null)[]; max?: number }) {
    return (
        <div className='mvps:rounded-lg mvps:border mvps:border-border mvps:p-3'>
            <div className='mvps:flex mvps:items-baseline mvps:justify-between mvps:gap-2'>
                <span className='mvps:text-xs mvps:text-muted-foreground'>{label}</span>
                <span className='mvps:truncate mvps:text-sm mvps:font-semibold'>{value}</span>
            </div>
            <div className='mvps:mt-2 mvps:text-primary'>
                <Sparkline values={values} max={max} />
            </div>
        </div>
    );
}

function UsersCard({ uuid }: { uuid: string }) {
    const { t } = useT();
    const client = useQueryClient();
    const query = useQuery({ queryKey: keys.users(uuid), queryFn: () => getUsers(uuid) });
    const [email, setEmail] = useState('');
    const [chosen, setChosen] = useState<VpsPermission[]>(['power', 'console']);
    const [busy, setBusy] = useState<string | null>(null);

    const run = async (id: string, call: () => Promise<unknown>, success?: string) => {
        setBusy(id);
        try {
            await call();
            await client.invalidateQueries({ queryKey: keys.users(uuid) });
            if (success) toast.success(success);
            return true;
        } catch (error) {
            errorToast(error);
            return false;
        } finally {
            setBusy(null);
        }
    };
    const toggle = (list: VpsPermission[], permission: VpsPermission) => (list.includes(permission) ? list.filter((item) => item !== permission) : [...list, permission]);

    return (
        <Card title={t('ui.users.title')} icon={Users} loading={query.isLoading}>
            <div className='mvps:space-y-4'>
                <p className='mvps:text-sm mvps:text-muted-foreground'>{t('ui.users.help')}</p>
                <div className='mvps:grid mvps:items-end mvps:gap-3 mvps:md:grid-cols-[1fr_auto_auto]'>
                    <Field label={t('ui.users.email')}>
                        <Input type='email' value={email} onChange={(event) => setEmail(event.target.value)} />
                    </Field>
                    <div className='mvps:flex mvps:flex-wrap mvps:gap-3 mvps:pb-2'>
                        {PERMISSIONS.map((permission) => (
                            <label key={permission} className='mvps:inline-flex mvps:items-center mvps:gap-1.5 mvps:text-sm'>
                                <Checkbox checked={chosen.includes(permission)} onChange={() => setChosen(toggle(chosen, permission))} />
                                {t(`ui.users.permissions.${permission}`)}
                            </label>
                        ))}
                    </div>
                    <Button
                        isLoading={busy === 'add'}
                        disabled={email.trim() === ''}
                        onClick={async () => {
                            if (await run('add', () => http.post(`${CLIENT}/vps/${uuid}/users`, { email, permissions: chosen }), t('ui.users.added'))) {
                                setEmail('');
                            }
                        }}
                    >
                        {t('ui.add')}
                    </Button>
                </div>
                {(query.data ?? []).length > 0 && (
                    <SimpleTable head={[t('ui.users.person'), t('ui.users.rights'), '']}>
                        {(query.data ?? []).map((subuser) => (
                            <tr key={subuser.id}>
                                <td className={cell}>
                                    <span className='mvps:font-medium'>{subuser.username}</span> <span className='mvps:text-xs mvps:text-muted-foreground'>{subuser.email}</span>
                                </td>
                                <td className={cell}>
                                    <div className='mvps:flex mvps:flex-wrap mvps:gap-3'>
                                        {PERMISSIONS.map((permission) => (
                                            <label key={permission} className='mvps:inline-flex mvps:items-center mvps:gap-1.5 mvps:text-sm'>
                                                <Checkbox
                                                    checked={subuser.permissions.includes(permission)}
                                                    onChange={() => void run(`up-${subuser.id}`, () => http.post(`${CLIENT}/vps/${uuid}/users/${subuser.id}`, { permissions: toggle(subuser.permissions, permission) }))}
                                                />
                                                {t(`ui.users.permissions.${permission}`)}
                                            </label>
                                        ))}
                                    </div>
                                </td>
                                <td className={cell + ' mvps:text-right'}>
                                    <Button.Danger size='xsmall' isSecondary isLoading={busy === `del-${subuser.id}`} onClick={() => run(`del-${subuser.id}`, () => http.delete(`${CLIENT}/vps/${uuid}/users/${subuser.id}`))}>
                                        {t('ui.users.remove')}
                                    </Button.Danger>
                                </td>
                            </tr>
                        ))}
                    </SimpleTable>
                )}
            </div>
        </Card>
    );
}

function LeaveCard({ uuid, id }: { uuid: string; id: number }) {
    const { t } = useT();
    const navigate = usePanelNavigate();
    const client = useQueryClient();
    return (
        <Card title={t('ui.users.shared')} icon={Users} actions={<Badge size='sm' tone='neutral'>{t('ui.users.subuser')}</Badge>}>
            <Button.Danger
                isSecondary
                size='small'
                onClick={async () => {
                    if (!window.confirm(t('ui.users.leave_confirm'))) return;
                    try {
                        await http.delete(`${CLIENT}/vps/${uuid}/users/${id}`);
                        await client.invalidateQueries({ queryKey: keys.list });
                        navigate({ extension: 'mi-vps', screen: 'vps' });
                    } catch (error) {
                        errorToast(error);
                    }
                }}
            >
                {t('ui.users.leave')}
            </Button.Danger>
        </Card>
    );
}
