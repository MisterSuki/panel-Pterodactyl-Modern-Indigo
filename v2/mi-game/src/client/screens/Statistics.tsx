import { Card, ServerContentBlock, Stat, useCurrentServerUuid, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Clock, Cpu, HardDrive, MemoryStick, Power, Radio, TrendingUp, Users } from 'lucide-react';
import { useState } from 'react';
import { getPlayersHistory, getResourcesHistory, keys, mb, playersText, usePlayers, type Range } from '../api';
import { HourBars, LineChart } from './Chart';

const RANGES: { value: Range; label: string }[] = [
    { value: '24h', label: '24 hours' },
    { value: '7d', label: '7 days' },
    { value: '30d', label: '30 days' },
];

const label = (at: string, range: Range) => {
    const date = new Date(at);
    if (range === '24h') return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    if (range === '7d') return date.toLocaleDateString([], { weekday: 'short' }) + ' ' + date.toLocaleTimeString([], { hour: '2-digit' });
    return date.toLocaleDateString([], { day: 'numeric', month: 'short' });
};

/** The statistics of the server, as on 1.x: players and resources, live and over the last 30 days. */
export default function Statistics(_: ScreenComponentProps) {
    const uuid = useCurrentServerUuid() ?? '';
    const [range, setRange] = useState<Range>('24h');
    const live = usePlayers(uuid, 5_000);
    const players = useQuery({ queryKey: keys.playersHistory(uuid, range), queryFn: () => getPlayersHistory(uuid, range), enabled: Boolean(uuid), refetchInterval: 60_000 });
    const resources = useQuery({ queryKey: keys.resourcesHistory(uuid, range), queryFn: () => getResourcesHistory(uuid, range), enabled: Boolean(uuid), refetchInterval: 60_000 });
    const p = players.data;
    const r = resources.data;
    const busiest = p ? p.hours.reduce<number>((best, v, h) => ((v ?? -1) > (p.hours[best] ?? -1) ? h : best), 0) : 0;

    return (
        <ServerContentBlock title='Statistics'>
            <div className='mgam:mb-4 mgam:flex mgam:flex-wrap mgam:items-center mgam:justify-between mgam:gap-3'>
                <p className='mgam:text-sm mgam:text-muted-foreground'>Players and resources, live and over the last 30 days.</p>
                <div role='tablist' className='mgam:flex mgam:gap-1 mgam:rounded-lg mgam:border mgam:border-border mgam:p-1'>
                    {RANGES.map((item) => (
                        <button
                            key={item.value}
                            type='button'
                            role='tab'
                            aria-selected={range === item.value}
                            onClick={() => setRange(item.value)}
                            className={
                                range === item.value
                                    ? 'mgam:rounded-md mgam:bg-primary mgam:px-3 mgam:py-1 mgam:text-sm mgam:text-primary-foreground'
                                    : 'mgam:rounded-md mgam:px-3 mgam:py-1 mgam:text-sm mgam:text-muted-foreground mgam:hover:bg-muted'
                            }
                        >
                            {item.label}
                        </button>
                    ))}
                </div>
            </div>

            <div className='mgam:grid mgam:gap-4 mgam:sm:grid-cols-2 mgam:xl:grid-cols-4'>
                <Stat
                    label='Players right now'
                    icon={Radio}
                    value={live.data?.online && live.data.players !== null ? playersText(live.data.players, live.data.max_players) : 'Server offline'}
                />
                <Stat label='Peak' icon={TrendingUp} value={p ? String(p.peak) : '…'} />
                <Stat label='Average' icon={Users} value={p ? String(p.average) : '…'} />
                <Stat label='Busiest hour' icon={Clock} value={p && p.samples ? `${busiest}h` : '—'} />
            </div>

            <Card title='Players online' icon={Users} loading={players.isLoading} className='mgam:mt-4'>
                {p && p.samples > 0 ? (
                    <LineChart
                        series={[
                            { values: p.points.map((pt) => pt.peak), className: 'mgam:stroke-primary/40' },
                            { values: p.points.map((pt) => pt.players), className: 'mgam:stroke-primary' },
                        ]}
                        labels={p.points.map((pt) => label(pt.at, range))}
                        max={p.max_players ?? undefined}
                        format={(v) => String(Math.round(v))}
                    />
                ) : (
                    <p className='mgam:text-sm mgam:text-muted-foreground'>No data yet.</p>
                )}
                <p className='mgam:mt-2 mgam:text-xs mgam:text-muted-foreground'>Read every 5 minutes while the server runs, kept 30 days.</p>
            </Card>

            {p && p.samples > 0 && (
                <Card title='Busy hours' icon={Clock} className='mgam:mt-4'>
                    <HourBars hours={p.hours} />
                </Card>
            )}

            <h2 className='mgam:mt-8 mgam:mb-3 mgam:text-lg mgam:font-semibold'>Resources</h2>
            <div className='mgam:grid mgam:gap-4 mgam:sm:grid-cols-2 mgam:xl:grid-cols-4'>
                <Stat label='CPU average' icon={Cpu} value={r ? `${r.cpu.average} %` : '…'} />
                <Stat label='Memory average' icon={MemoryStick} value={r ? mb(r.memory.average) : '…'} />
                <Stat label='Disk' icon={HardDrive} value={r ? (r.disk.limit ? `${mb(r.disk.used)} / ${mb(r.disk.limit)}` : mb(r.disk.used)) : '…'} />
                <Stat label='Online' icon={Power} value={r ? `${r.uptime} %` : '…'} />
            </div>
            {r && r.samples > 0 ? (
                <div className='mgam:mt-4 mgam:grid mgam:gap-4 mgam:lg:grid-cols-2'>
                    <Card title='Processor' icon={Cpu}>
                        <LineChart
                            series={[
                                { values: r.points.map((pt) => pt.cpu_peak), className: 'mgam:stroke-amber-500/40' },
                                { values: r.points.map((pt) => pt.cpu), className: 'mgam:stroke-amber-500' },
                            ]}
                            labels={r.points.map((pt) => label(pt.at, range))}
                            max={r.cpu.limit || undefined}
                            format={(v) => `${Math.round(v)} %`}
                        />
                    </Card>
                    <Card title='Memory' icon={MemoryStick}>
                        <LineChart
                            series={[
                                { values: r.points.map((pt) => pt.memory_peak), className: 'mgam:stroke-sky-500/40' },
                                { values: r.points.map((pt) => pt.memory), className: 'mgam:stroke-sky-500' },
                            ]}
                            labels={r.points.map((pt) => label(pt.at, range))}
                            max={r.memory.limit || undefined}
                            format={mb}
                        />
                    </Card>
                </div>
            ) : (
                !resources.isLoading && <p className='mgam:mt-4 mgam:text-sm mgam:text-muted-foreground'>No data yet.</p>
            )}
        </ServerContentBlock>
    );
}
