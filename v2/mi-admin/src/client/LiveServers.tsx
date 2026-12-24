import { Badge, Button, Card, Input, PageContentBlock, PanelLink, httpErrorToHuman, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Activity, Ban, Check, Play, RotateCw, Square } from 'lucide-react';
import { useMemo, useState } from 'react';
import { bulkPower, bulkSuspension, getLive, type BulkResult, type LiveServer } from './api';

const key = ['mi-admin', 'live'] as const;

const TONES: Record<LiveServer['state'], 'success' | 'warning' | 'neutral' | 'danger' | 'info'> = {
    running: 'success',
    starting: 'warning',
    stopping: 'warning',
    offline: 'neutral',
    suspended: 'danger',
    installing: 'info',
    unreachable: 'danger',
    unknown: 'neutral',
};

const LABELS: Record<LiveServer['state'], string> = {
    running: 'Running',
    starting: 'Starting',
    stopping: 'Stopping',
    offline: 'Offline',
    suspended: 'Suspended',
    installing: 'Installing',
    unreachable: 'Node offline',
    unknown: 'Unknown',
};

const bytes = (value: number): string => (value >= 1073741824 ? `${(value / 1073741824).toFixed(1)} GiB` : `${Math.round(value / 1048576)} MiB`);

function Meter({ value, limit, text }: { value: number; limit: number; text: string }) {
    const percent = limit > 0 ? Math.min(100, (value / limit) * 100) : null;
    const tone = percent !== null && percent >= 90 ? 'madm:bg-destructive' : percent !== null && percent >= 75 ? 'madm:bg-warning' : 'madm:bg-primary';
    return (
        <div className='madm:min-w-24'>
            <div className='madm:text-xs madm:tabular-nums'>{text}</div>
            <div className='madm:mt-1 madm:h-1 madm:rounded-full madm:bg-muted'>
                <div className={`madm:h-full madm:rounded-full ${tone}`} style={{ width: `${Math.max(2, percent ?? 0)}%` }} />
            </div>
        </div>
    );
}

/** Admin > Live servers, as on 1.x: every server with its state and use, refreshed every few seconds, and actions on several at once. */
export default function LiveServers(_props: ScreenComponentProps) {
    const client = useQueryClient();
    const query = useQuery({ queryKey: key, queryFn: getLive, refetchInterval: 5000 });
    const [filter, setFilter] = useState('');
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [busy, setBusy] = useState(false);

    const servers = useMemo(() => {
        const words = filter.trim().toLowerCase();
        return (query.data ?? []).filter((server) => words === '' || [server.name, server.owner, server.node, server.uuid, LABELS[server.state]].some((value) => value?.toLowerCase().includes(words)));
    }, [query.data, filter]);
    const running = (query.data ?? []).filter((server) => server.state === 'running').length;
    const allShown = servers.length > 0 && servers.every((server) => selected.has(server.id));

    const toggle = (id: number) =>
        setSelected((current) => {
            const next = new Set(current);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });

    const run = async (action: () => Promise<BulkResult>) => {
        setBusy(true);
        try {
            const result = await action();
            if (result.done > 0) toast.success(`Done for ${result.done} server(s).`);
            result.errors.slice(0, 5).forEach((error) => toast.error(error));
            setSelected(new Set());
            await client.invalidateQueries({ queryKey: key });
        } catch (error) {
            toast.error(httpErrorToHuman(error));
        } finally {
            setBusy(false);
        }
    };
    const ids = [...selected];

    return (
        <PageContentBlock title='Live servers'>
            <Card title={`Live servers (${running} running / ${query.data?.length ?? 0})`} icon={Activity} loading={query.isLoading}>
                <div className='madm:mb-4 madm:flex madm:flex-wrap madm:items-center madm:gap-2'>
                    <div className='madm:min-w-56 madm:flex-1'>
                        <Input value={filter} placeholder='Filter: name, owner, node, state…' onChange={(event) => setFilter(event.currentTarget.value)} />
                    </div>
                    {ids.length > 0 && (
                        <div className='madm:flex madm:flex-wrap madm:items-center madm:gap-2'>
                            <span className='madm:text-sm madm:text-muted-foreground'>{ids.length} selected</span>
                            <Button size='small' disabled={busy} onClick={() => void run(() => bulkPower(ids, 'start'))}>
                                <Play className='madm:mr-1 madm:size-4' /> Start
                            </Button>
                            <Button size='small' isSecondary disabled={busy} onClick={() => void run(() => bulkPower(ids, 'restart'))}>
                                <RotateCw className='madm:mr-1 madm:size-4' /> Restart
                            </Button>
                            <Button size='small' isSecondary disabled={busy} onClick={() => void run(() => bulkPower(ids, 'stop'))}>
                                <Square className='madm:mr-1 madm:size-4' /> Stop
                            </Button>
                            <Button.Danger size='small' disabled={busy} onClick={() => window.confirm(`Suspend ${ids.length} server(s)?`) && void run(() => bulkSuspension(ids, 'suspend'))}>
                                <Ban className='madm:mr-1 madm:size-4' /> Suspend
                            </Button.Danger>
                            <Button.Text size='small' disabled={busy} onClick={() => void run(() => bulkSuspension(ids, 'unsuspend'))}>
                                <Check className='madm:mr-1 madm:size-4' /> Unsuspend
                            </Button.Text>
                            <Button.Text size='small' disabled={busy} onClick={() => setSelected(new Set())}>
                                Clear
                            </Button.Text>
                        </div>
                    )}
                </div>
                <div className='madm:overflow-x-auto'>
                    <table className='madm:w-full madm:text-sm'>
                        <thead>
                            <tr className='madm:border-b madm:border-border madm:text-left madm:text-xs madm:uppercase madm:text-muted-foreground'>
                                <th className='madm:w-8 madm:py-2'>
                                    <input
                                        type='checkbox'
                                        aria-label='Select all'
                                        checked={allShown}
                                        onChange={() => setSelected(allShown ? new Set() : new Set(servers.map((server) => server.id)))}
                                    />
                                </th>
                                <th className='madm:py-2'>Server</th>
                                <th className='madm:py-2'>State</th>
                                <th className='madm:py-2'>CPU</th>
                                <th className='madm:py-2'>Memory</th>
                                <th className='madm:py-2'>Node</th>
                            </tr>
                        </thead>
                        <tbody>
                            {servers.map((server) => (
                                <tr key={server.id} className='madm:border-b madm:border-border/60 madm:hover:bg-muted/40'>
                                    <td className='madm:py-2'>
                                        <input type='checkbox' aria-label={server.name} checked={selected.has(server.id)} onChange={() => toggle(server.id)} />
                                    </td>
                                    <td className='madm:py-2'>
                                        <PanelLink destination={{ to: '/panel/servers/$id', params: { id: String(server.id) } }} className='madm:font-medium madm:hover:underline'>
                                            {server.name}
                                        </PanelLink>
                                        {server.owner && <div className='madm:text-xs madm:text-muted-foreground'>{server.owner}</div>}
                                    </td>
                                    <td className='madm:py-2'>
                                        <Badge tone={TONES[server.state] ?? 'neutral'} size='sm' variant='soft'>
                                            {LABELS[server.state] ?? server.state}
                                        </Badge>
                                    </td>
                                    <td className='madm:py-2'>
                                        {server.cpu !== undefined && server.state !== 'offline' ? (
                                            <Meter value={server.cpu} limit={server.cpu_limit ?? 0} text={`${server.cpu}%${server.cpu_limit ? ` / ${server.cpu_limit}%` : ''}`} />
                                        ) : (
                                            <span className='madm:text-muted-foreground'>—</span>
                                        )}
                                    </td>
                                    <td className='madm:py-2'>
                                        {server.memory !== undefined && server.state !== 'offline' ? (
                                            <Meter value={server.memory} limit={server.memory_limit ?? 0} text={`${bytes(server.memory)}${server.memory_limit ? ` / ${bytes(server.memory_limit)}` : ''}`} />
                                        ) : (
                                            <span className='madm:text-muted-foreground'>—</span>
                                        )}
                                    </td>
                                    <td className='madm:py-2 madm:text-muted-foreground'>{server.node ?? '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!query.isLoading && servers.length === 0 && <p className='madm:py-6 madm:text-center madm:text-sm madm:text-muted-foreground'>No server.</p>}
                </div>
            </Card>
        </PageContentBlock>
    );
}

