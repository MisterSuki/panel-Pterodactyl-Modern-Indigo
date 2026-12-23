import { Card, PanelLink } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { getOverview, keys, type Usage } from './api';

const date = (value: string | null): string => (value ? new Date(value).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '');

function mib(value: number): string {
    return value >= 1024 ? `${(value / 1024).toFixed(1)} GiB` : `${value} MiB`;
}

function Bar({ label, usage }: { label: string; usage: Usage }) {
    const percent = usage.percent;
    const tone = percent === null ? 'madm:bg-(--mi-accent,var(--primary))' : percent >= 90 ? 'madm:bg-red-500' : percent >= 75 ? 'madm:bg-amber-400' : 'madm:bg-(--mi-accent,var(--primary))';

    return (
        <div className='madm:min-w-0'>
            <div className='madm:flex madm:justify-between madm:text-xs madm:text-muted-foreground'>
                <span>{label}</span>
                <span data-no-translate>
                    {mib(usage.allocated)} / {usage.total > 0 ? mib(usage.total) : '∞'}
                    {percent !== null ? ` · ${percent} %` : ''}
                </span>
            </div>
            <div className='madm:mt-1 madm:h-1.5 madm:overflow-hidden madm:rounded-full madm:bg-white/10'>
                <div className={`madm:h-full madm:rounded-full ${tone}`} style={{ width: `${Math.min(100, Math.max(2, percent ?? 0))}%` }} />
            </div>
        </div>
    );
}

function Figure({ label, value, detail }: { label: string; value: number; detail?: string }) {
    return (
        <Card>
            <p className='madm:text-xs madm:font-semibold madm:tracking-wider madm:text-muted-foreground madm:uppercase'>{label}</p>
            <p className='madm:mt-1 madm:text-3xl madm:font-semibold'>{value}</p>
            {detail && <p className='madm:mt-1 madm:text-xs madm:text-muted-foreground'>{detail}</p>}
        </Card>
    );
}

/** Under the panel's overview, as on 1.x: the figures, how full the nodes are, the latest servers and users. */
export default function OverviewPanels() {
    const { data } = useQuery({ queryKey: keys.overview, queryFn: getOverview, refetchInterval: 60_000 });
    if (!data) {
        return null;
    }
    const { counts } = data;

    return (
        <div className='madm:mt-6 madm:space-y-6'>
            <div className='madm:grid madm:gap-4 madm:sm:grid-cols-3'>
                <Figure
                    label='Servers'
                    value={counts.servers.total}
                    detail={[counts.servers.suspended > 0 ? `${counts.servers.suspended} suspended` : '', counts.servers.attention > 0 ? `${counts.servers.attention} to check` : '']
                        .filter(Boolean)
                        .join(' · ')}
                />
                <Figure label='Users' value={counts.users.total} detail={`${counts.users.admins} administrators`} />
                <Figure label='Nodes' value={counts.nodes.total} detail={counts.nodes.maintenance > 0 ? `${counts.nodes.maintenance} in maintenance` : undefined} />
            </div>

            {data.nodes.length > 0 && (
                <Card title='Node capacity'>
                    <div className='madm:space-y-4'>
                        {data.nodes.map((node) => (
                            <div key={node.id} className='madm:grid madm:items-center madm:gap-3 madm:md:grid-cols-[12rem_1fr_1fr]'>
                                <PanelLink destination={{ to: '/panel/nodes/$id', params: { id: String(node.id) } }} className='madm:min-w-0 madm:truncate madm:font-medium madm:text-foreground madm:no-underline'>
                                    <span data-no-translate>{node.name}</span>
                                    <span className='madm:ml-2 madm:text-xs madm:text-muted-foreground'>{`${node.servers} servers`}</span>
                                </PanelLink>
                                <Bar label='Memory' usage={node.memory} />
                                <Bar label='Disk' usage={node.disk} />
                            </div>
                        ))}
                    </div>
                </Card>
            )}

            <div className='madm:grid madm:gap-6 madm:lg:grid-cols-2'>
                <Card title='Latest servers'>
                    <ul className='madm:divide-y madm:divide-white/5'>
                        {data.servers.map((server) => (
                            <li key={server.id}>
                                <PanelLink
                                    destination={{ to: '/panel/servers/$id', params: { id: String(server.id) } }}
                                    className='madm:flex madm:items-center madm:justify-between madm:gap-3 madm:py-2 madm:text-sm madm:text-foreground madm:no-underline'
                                >
                                    <span className='madm:min-w-0 madm:truncate' data-no-translate>
                                        {server.name}
                                        <span className='madm:ml-2 madm:text-xs madm:text-muted-foreground'>{[server.owner, server.node].filter(Boolean).join(' · ')}</span>
                                    </span>
                                    <span className='madm:shrink-0 madm:text-xs madm:text-muted-foreground' data-no-translate>
                                        {date(server.created_at)}
                                    </span>
                                </PanelLink>
                            </li>
                        ))}
                    </ul>
                </Card>
                <Card title='Latest users'>
                    <ul className='madm:divide-y madm:divide-white/5'>
                        {data.users.map((user) => (
                            <li key={user.id}>
                                <PanelLink
                                    destination={{ to: '/panel/users/$id', params: { id: String(user.id) } }}
                                    className='madm:flex madm:items-center madm:justify-between madm:gap-3 madm:py-2 madm:text-sm madm:text-foreground madm:no-underline'
                                >
                                    <span className='madm:min-w-0 madm:truncate'>
                                        <span data-no-translate>{user.username}</span>
                                        {user.admin && <span className='madm:ml-2 madm:text-xs madm:text-primary'>Administrator</span>}
                                    </span>
                                    <span className='madm:shrink-0 madm:text-xs madm:text-muted-foreground' data-no-translate>
                                        {date(user.created_at)}
                                    </span>
                                </PanelLink>
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
        </div>
    );
}
