import { Bot, Box, Car, ChevronLeft, ChevronRight, Code, Gamepad2, Globe, Server, Terminal, Tractor, Truck, type LucideIcon } from 'lucide-react';
import { PageHeading, PanelLink, Switch } from '@pterodactyl/sdk';
import { Slot, cn, type ServerListItem, type ServerListModel, type ViewProps } from '@pterodactyl/sdk/theme';

type ApiServer = ServerListItem['server'];

interface Game {
    name: string;
    icon: LucideIcon;
    /** The two colours of the tile behind the icon. */
    from: string;
    to: string;
}

// The game (or kind of app) of a server, guessed from its image, its start command and its egg, for the icon and the
// label of its card, as on 1.x. Anything not recognised is a plain server.
const GAMES: (Game & { test: RegExp })[] = [
    { test: /fxserver|cfx-server|citizen_dir|fivem/i, name: 'FiveM', icon: Car, from: '#f97316', to: '#ea580c' },
    { test: /fs25|farming/i, name: 'Farming Simulator', icon: Tractor, from: '#84cc16', to: '#4d7c0f' },
    { test: /ets2|eurotruck|american.?truck|ats_server/i, name: 'Truck Simulator', icon: Truck, from: '#38bdf8', to: '#0369a1' },
    { test: /minecraft|paper|spigot|forge|fabric|bungee|velocity|purpur/i, name: 'Minecraft', icon: Box, from: '#4ade80', to: '#15803d' },
    { test: /steamcmd|srcds/i, name: 'Steam', icon: Gamepad2, from: '#818cf8', to: '#4338ca' },
    { test: /python|\.py\b/i, name: 'Python', icon: Bot, from: '#facc15', to: '#2563eb' },
    { test: /node|npm|yarn|bun\b|\.js\b/i, name: 'Node.js', icon: Bot, from: '#4ade80', to: '#166534' },
    { test: /java|golang|php|dotnet/i, name: 'App', icon: Code, from: '#a78bfa', to: '#6d28d9' },
];

export function serverGame(server: ApiServer): Game {
    const attributes = server.attributes;
    const features = attributes.egg_features ?? [];
    if (features.includes('mini_vps')) return { name: 'Mini VPS', icon: Terminal, from: '#64748b', to: '#0f172a' };
    if (features.includes('web')) return { name: 'Website', icon: Globe, from: '#38bdf8', to: '#6366f1' };
    if (features.includes('eula') || features.includes('java_version')) return GAMES.find((game) => game.name === 'Minecraft')!;
    const haystack = `${attributes.egg_tags.join(' ')} ${attributes.docker_image} ${attributes.invocation}`;

    return GAMES.find((game) => game.test.test(haystack)) ?? { name: '', icon: Server, from: 'var(--mi-accent)', to: 'var(--mi-accent-2)' };
}

const STATE_LABEL = { running: 'Online', starting: 'Starting', stopping: 'Stopping', offline: 'Offline' } as const;
const STATE_TONE = { running: 'mi-state-on', starting: 'mi-state-wait', stopping: 'mi-state-wait', offline: 'mi-state-off' } as const;
const UNAVAILABLE: Record<string, string> = {
    suspended: 'Suspended',
    installing: 'Installing',
    install_failed: 'Install failed',
    reinstall_failed: 'Reinstall failed',
    restoring_backup: 'Restoring backup',
    transferring: 'Transferring',
    'node-maintenance': 'Under maintenance',
    'connection-error': 'Unreachable',
    unavailable: 'Unavailable',
};

function bytes(value: number): string {
    if (value <= 0) return '0 B';
    const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
    const index = Math.min(units.length - 1, Math.floor(Math.log(value) / Math.log(1024)));

    return `${(value / 1024 ** index).toFixed(index >= 2 ? 1 : 0)} ${units[index]}`;
}

/** One gauge of a card: the value, and a thin bar against the limit when there is one. */
function Meter({ label, value, ratio, alarm }: { label: string; value: string; ratio: number | null; alarm: 'warning' | 'danger' | null }) {
    return (
        <div className='min-w-0'>
            <p className='text-[0.6875rem] font-semibold tracking-wider text-muted-foreground uppercase'>{label}</p>
            <p className='truncate text-sm font-medium'>{value}</p>
            <div className='mt-1.5 h-1 overflow-hidden rounded-full bg-(--mi-glass-strong)'>
                {ratio !== null && (
                    <div
                        className={cn('h-full rounded-full', alarm === 'danger' ? 'bg-red-500' : alarm === 'warning' ? 'bg-amber-400' : 'bg-(--mi-accent)')}
                        style={{ width: `${Math.max(2, Math.min(100, ratio * 100))}%` }}
                    />
                )}
            </div>
        </div>
    );
}

/** A server, as the cards of 1.x: the game, the name and the state, the description, the address and the usage. */
function ServerCard({ item }: { item: ServerListItem }) {
    const game = serverGame(item.server);
    const GameIcon = game.icon;
    const { state } = item;
    const ready = state.kind === 'ready' ? state : null;
    const power = ready?.power ?? null;

    return (
        <div className='relative h-full'>
            <PanelLink
                destination={{ to: '/server/$id', params: { id: item.identifier } }}
                aria-label={item.name}
                className='mi-card group flex h-full flex-col rounded-2xl p-5 text-foreground no-underline transition hover:-translate-y-0.5'
            >
                <Slot name='dashboard.serverRow.before' data={item.server} />
                <div className='flex items-start gap-3'>
                    <span
                        className='flex size-11 shrink-0 items-center justify-center rounded-xl text-white shadow-md'
                        style={{ backgroundImage: `linear-gradient(135deg, ${game.from}, ${game.to})` }}
                    >
                        <GameIcon className='size-5' aria-hidden />
                    </span>
                    <div className='min-w-0 flex-1'>
                        <p className='truncate text-base font-semibold'>{item.name}</p>
                        {game.name && <p className='truncate text-xs text-muted-foreground'>{game.name}</p>}
                    </div>
                    {power ? (
                        <span className={cn('mi-state', STATE_TONE[power])}>
                            <span className='mi-state-dot' />
                            {STATE_LABEL[power]}
                        </span>
                    ) : state.kind === 'unavailable' ? (
                        <span className='mi-state mi-state-off'>{UNAVAILABLE[state.reason] ?? 'Unavailable'}</span>
                    ) : null}
                </div>

                {item.description && <p className='mt-3 line-clamp-2 text-sm break-words text-muted-foreground'>{item.description}</p>}
                {item.address && <p className='mt-3 truncate font-mono text-xs text-muted-foreground'>{item.address}</p>}

                <div className='mt-auto pt-4'>
                    <div className='border-t border-(--mi-edge) pt-4'>
                        {ready ? (
                            <div className='grid grid-cols-3 gap-4'>
                                <Meter
                                    label='CPU'
                                    value={power === 'offline' ? '—' : `${ready.cpu.value.toFixed(1)} %`}
                                    ratio={power !== 'offline' && ready.cpu.limit > 0 ? ready.cpu.value / ready.cpu.limit : null}
                                    alarm={ready.cpu.alarm}
                                />
                                <Meter
                                    label='Memory'
                                    value={power === 'offline' ? '—' : bytes(ready.memory.value)}
                                    ratio={power !== 'offline' && ready.memory.limit > 0 ? ready.memory.value / ready.memory.limit : null}
                                    alarm={ready.memory.alarm}
                                />
                                <Meter
                                    label='Disk'
                                    value={bytes(ready.disk.value)}
                                    ratio={ready.disk.limit > 0 ? ready.disk.value / ready.disk.limit : null}
                                    alarm={ready.disk.alarm}
                                />
                            </div>
                        ) : state.kind === 'loading' ? (
                            <div className='h-11 animate-pulse rounded-lg bg-(--mi-glass)' />
                        ) : state.kind === 'unavailable' ? (
                            <p className='py-2 text-center text-sm text-muted-foreground'>{UNAVAILABLE[state.reason] ?? 'Unavailable'}</p>
                        ) : null}
                    </div>
                    <Slot name='dashboard.serverRow.metrics.after' data={item.server} />
                </div>
                <Slot name='dashboard.serverRow.after' data={item.server} />
            </PanelLink>
        </div>
    );
}

function Pages({ model }: { model: ServerListModel }) {
    const pagination = model.pagination;
    if (!pagination || pagination.totalPages <= 1) return null;
    const page = pagination.currentPage;

    return (
        <div className='mt-6 flex items-center justify-center gap-2 text-sm'>
            <button
                type='button'
                className='mi-card flex size-9 items-center justify-center rounded-lg disabled:opacity-40'
                disabled={page <= 1}
                onClick={() => model.actions.setPage(page - 1)}
                aria-label='Previous page'
            >
                <ChevronLeft className='size-4' />
            </button>
            <span className='px-2 text-muted-foreground'>
                {page} / {pagination.totalPages}
            </span>
            <button
                type='button'
                className='mi-card flex size-9 items-center justify-center rounded-lg disabled:opacity-40'
                disabled={page >= pagination.totalPages}
                onClick={() => model.actions.setPage(page + 1)}
                aria-label='Next page'
            >
                <ChevronRight className='size-4' />
            </button>
        </div>
    );
}

/**
 * The servers of the dashboard as on 1.x: a short count of what runs, then a grid of cards (three on a wide screen).
 */
export default function ServerList({ model, className }: ViewProps<'dashboard.serverList'>) {
    const others = model.scope === 'others';
    const { totals } = model;

    return (
        <div className={className}>
            <PageHeading
                title='Servers'
                className='mb-2'
                actions={
                    model.canViewOthers && (
                        <Switch
                            checked={others}
                            onChange={() => model.actions.setScope(others ? 'mine' : 'others')}
                            label={others ? "Showing others' servers" : 'Showing your servers'}
                            controlPosition='end'
                            className='gap-2'
                        />
                    )
                }
            />
            {!model.loading && totals.servers > 0 && (
                <p className='mb-5 text-sm text-muted-foreground'>
                    {/* Whole sentences, so the translation of the panel (mi-lang) finds them. */}
                    <span>{`${totals.servers} ${totals.servers > 1 ? 'servers' : 'server'}`}</span>
                    {' · '}
                    <span className='text-emerald-400'>{`${totals.runningOnPage} online`}</span>
                    {' · '}
                    <span>{`${totals.offlineOnPage} offline`}</span>
                </p>
            )}
            <Slot name='dashboard.before' />
            {model.loading ? (
                <div className='grid gap-4 sm:grid-cols-2 xl:grid-cols-3'>
                    {[0, 1, 2].map((index) => (
                        <div key={index} className='mi-card h-52 animate-pulse rounded-2xl' />
                    ))}
                </div>
            ) : model.servers.length === 0 ? (
                <div className='mi-card rounded-2xl p-10 text-center'>
                    <Server className='mx-auto mb-3 size-8 text-muted-foreground' aria-hidden />
                    <p className='font-semibold'>{others ? 'No other servers' : 'No servers yet'}</p>
                    <p className='mt-1 text-sm text-muted-foreground'>
                        {others ? 'There are no servers owned by other users.' : 'Servers you own or are invited to will appear here.'}
                    </p>
                </div>
            ) : (
                <div className='grid gap-4 sm:grid-cols-2 xl:grid-cols-3'>
                    {model.servers.map((item) => (
                        <ServerCard key={item.uuid} item={item} />
                    ))}
                </div>
            )}
            <Pages model={model} />
            <Slot name='dashboard.after' />
        </div>
    );
}
