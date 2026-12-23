import { Alert, Card, PageContentBlock, PanelLink, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Server, Terminal } from 'lucide-react';
import { getList, keys } from '../api';
import { StatusBadge, bytes, useT } from '../shared';

/** The VPS of the person (Proxmox machines) and their Mini VPS. */
export default function VpsList(_props: ScreenComponentProps) {
    const { t, locale } = useT();
    const query = useQuery({ queryKey: keys.list, queryFn: getList, refetchInterval: 10_000 });
    const data = query.data;

    return (
        <PageContentBlock title={t('ui.title')}>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <div className='mvps:space-y-6'>
                <Card title={t('ui.title')} icon={Server} loading={query.isLoading}>
                    {data &&
                        (data.data.length === 0 ? (
                            <p className='mvps:text-sm mvps:text-muted-foreground'>{t('ui.empty')}</p>
                        ) : (
                            <div className='mvps:grid mvps:gap-3 md:mvps:grid-cols-2 xl:mvps:grid-cols-3'>
                                {data.data.map((vps) => (
                                    <PanelLink
                                        key={vps.uuid}
                                        destination={{ extension: 'mi-vps', screen: 'vps-show', params: { vps: vps.uuid } }}
                                        className='mvps:block mvps:rounded-lg mvps:border mvps:border-border mvps:p-4 mvps:no-underline hover:mvps:border-primary'
                                    >
                                        <div className='mvps:flex mvps:items-center mvps:justify-between mvps:gap-2'>
                                            <span className='mvps:truncate mvps:font-semibold'>{vps.name}</span>
                                            <StatusBadge state={vps.state} status={vps.status} />
                                        </div>
                                        <div className='mvps:mt-2 mvps:grid mvps:grid-cols-3 mvps:gap-2 mvps:text-xs mvps:text-muted-foreground'>
                                            <span>CPU {vps.cpu != null ? `${vps.cpu} %` : '—'}</span>
                                            <span>RAM {bytes(vps.memory, locale)}</span>
                                            <span>{vps.cores != null ? t('ui.cores', { count: vps.cores }) : '—'}</span>
                                        </div>
                                        {vps.owner === false && <p className='mvps:mt-2 mvps:text-xs mvps:text-muted-foreground'>{t('ui.shared_by', { name: vps.owner_name ?? '' })}</p>}
                                    </PanelLink>
                                ))}
                            </div>
                        ))}
                </Card>

                {data && data.mini.length > 0 && (
                    <Card title={t('ui.mini.title')} icon={Terminal}>
                        <p className='mvps:mb-3 mvps:text-sm mvps:text-muted-foreground'>{t('ui.mini.help')}</p>
                        <div className='mvps:grid mvps:gap-3 md:mvps:grid-cols-2 xl:mvps:grid-cols-3'>
                            {data.mini.map((server) => (
                                <PanelLink
                                    key={server.uuid}
                                    destination={{ to: '/server/$id', params: { id: server.identifier } }}
                                    className='mvps:flex mvps:items-center mvps:justify-between mvps:rounded-lg mvps:border mvps:border-border mvps:p-4 mvps:no-underline hover:mvps:border-primary'
                                >
                                    <span className='mvps:truncate mvps:font-semibold'>{server.name}</span>
                                    <code className='mvps:text-xs mvps:text-muted-foreground'>{server.identifier}</code>
                                </PanelLink>
                            ))}
                        </div>
                    </Card>
                )}
            </div>
        </PageContentBlock>
    );
}
