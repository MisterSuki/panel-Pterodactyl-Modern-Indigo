import { Alert, Badge, Card, PageContentBlock, PanelLink, useServerResources, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ExternalLink, FolderOpen, Globe, Settings, SquareTerminal } from 'lucide-react';
import { getSites, sitesKey, type Site } from '../api';
import { useT } from '../shared';

/** The "Websites" page of the top bar, as on 1.x: the websites of the person, apart from the game servers. */
export default function Sites(_props: ScreenComponentProps) {
    const { t } = useT();
    const query = useQuery({ queryKey: sitesKey, queryFn: getSites, staleTime: 30_000 });

    return (
        <PageContentBlock title={t('ui.sites.title')}>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <Card title={t('ui.sites.title')} icon={Globe} loading={query.isLoading}>
                {query.data &&
                    (query.data.length === 0 ? (
                        <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.sites.none')}</p>
                    ) : (
                        <div className='mweb:grid mweb:gap-3 mweb:md:grid-cols-2 mweb:xl:grid-cols-3'>
                            {query.data.map((site) => (
                                <SiteCard key={site.uuid} site={site} />
                            ))}
                        </div>
                    ))}
            </Card>
        </PageContentBlock>
    );
}

const secondary = 'mweb:inline-flex mweb:items-center mweb:gap-1.5 mweb:rounded-md mweb:border mweb:border-border mweb:px-3 mweb:py-1.5 mweb:text-sm mweb:text-foreground mweb:no-underline mweb:hover:bg-muted';

function SiteCard({ site }: { site: Site }) {
    const { t } = useT();
    const state = useServerResources(site.uuid, (resources) => resources.attributes.current_state);
    const up = state.data === 'running' || state.data === 'starting';
    const address = site.url ?? site.preview;

    return (
        <div className='mweb:flex mweb:flex-col mweb:gap-3 mweb:rounded-lg mweb:border mweb:border-border mweb:p-4'>
            <div className='mweb:flex mweb:items-start mweb:gap-3'>
                <span
                    className='mweb:flex mweb:size-10 mweb:shrink-0 mweb:items-center mweb:justify-center mweb:rounded-xl mweb:text-white'
                    style={{ backgroundImage: 'linear-gradient(135deg, #38bdf8, #6366f1)' }}
                >
                    <Globe className='mweb:size-5' aria-hidden />
                </span>
                <div className='mweb:min-w-0 mweb:flex-1'>
                    <PanelLink destination={{ to: '/server/$id', params: { id: site.identifier } }} className='mweb:block mweb:truncate mweb:font-semibold mweb:text-foreground mweb:no-underline mweb:hover:underline'>
                        {site.name}
                    </PanelLink>
                    {site.kind && <p className='mweb:truncate mweb:text-xs mweb:text-muted-foreground'>{site.kind}</p>}
                </div>
                {state.data && (
                    <Badge size='sm' variant='soft' tone={up ? 'success' : 'neutral'}>
                        {up ? t('ui.sites.running') : t('ui.sites.stopped')}
                    </Badge>
                )}
            </div>
            {address ? (
                <a href={address} target='_blank' rel='noreferrer' className='mweb:truncate mweb:font-mono mweb:text-xs mweb:text-primary'>
                    {address.replace(/^https?:\/\//, '')}
                </a>
            ) : (
                <p className='mweb:text-xs mweb:text-muted-foreground'>{t('ui.sites.no_domain')}</p>
            )}
            <div className='mweb:mt-auto mweb:flex mweb:flex-wrap mweb:gap-2'>
                {address && (
                    <a
                        href={address}
                        target='_blank'
                        rel='noreferrer'
                        className='mweb:inline-flex mweb:items-center mweb:gap-1.5 mweb:rounded-md mweb:bg-primary mweb:px-3 mweb:py-1.5 mweb:text-sm mweb:font-medium mweb:text-primary-foreground mweb:no-underline'
                    >
                        <ExternalLink className='mweb:size-3.5' aria-hidden />
                        {t('ui.sites.open')}
                    </a>
                )}
                <PanelLink
                    destination={{ extension: 'mi-web', screen: 'website', params: { id: site.identifier } }}
                    className={secondary}
                >
                    <Settings className='mweb:size-3.5' aria-hidden />
                    {site.url ? t('ui.sites.manage') : t('ui.sites.add_domain')}
                </PanelLink>
                {/* The server of the site, as for a game server: its console (start, logs) and its files. */}
                <PanelLink destination={{ to: '/server/$id', params: { id: site.identifier } }} className={secondary}>
                    <SquareTerminal className='mweb:size-3.5' aria-hidden />
                    {t('ui.sites.console')}
                </PanelLink>
                <PanelLink destination={{ to: '/server/$id/files', params: { id: site.identifier } }} className={secondary}>
                    <FolderOpen className='mweb:size-3.5' aria-hidden />
                    {t('ui.sites.files')}
                </PanelLink>
            </div>
        </div>
    );
}
