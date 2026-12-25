import { PanelLink, useServerResources, type SlotComponentProps, type SlotData } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ExternalLink, Globe } from 'lucide-react';
import { getSiteAddress } from '../api';
import { useT } from '../shared';

const pill = 'mweb:inline-flex mweb:h-8 mweb:items-center mweb:gap-2 mweb:rounded-full mweb:border mweb:pl-2.5 mweb:pr-3 mweb:text-xs mweb:font-semibold mweb:no-underline';

/**
 * Above the console of a website, as on 1.x: the button that opens the site (its domain, or its temporary address),
 * or leads to the Website tab to add a domain. Nothing for the other servers, or for who may not see the domains.
 */
export default function SiteLink({ data }: SlotComponentProps<SlotData<'server.console.before'>>) {
    const { t } = useT();
    const uuid = data.attributes.uuid;
    const isWebsite = (data.attributes.egg_features ?? []).includes('web');
    const state = useServerResources(uuid, (resources) => resources.attributes.current_state);
    const address = useQuery({
        queryKey: ['mi-web', 'site-link', uuid],
        queryFn: () => getSiteAddress(uuid),
        enabled: isWebsite,
        retry: false,
        staleTime: 60_000,
    });
    if (!isWebsite || !address.data) return null;

    const url = address.data.url ?? address.data.preview;
    const up = state.data === 'running' || state.data === 'starting';

    return (
        <div className='mweb:page-width mweb:mt-6 mweb:mb-4 mweb:flex'>
            {url ? (
                <a href={url} target='_blank' rel='noreferrer' title={url} className={`${pill} mweb:border-border mweb:bg-muted mweb:text-foreground`}>
                    <span
                        className='mweb:flex mweb:size-5 mweb:items-center mweb:justify-center mweb:rounded-full mweb:text-white'
                        style={{ background: 'linear-gradient(135deg, #38bdf8, #0284c7)' }}
                    >
                        <Globe className='mweb:size-3' aria-hidden />
                    </span>
                    <span>{t('ui.sites.open')}</span>
                    <span className={`mweb:size-1.5 mweb:rounded-full ${up ? 'mweb:bg-success' : 'mweb:bg-muted-foreground'}`} />
                    <ExternalLink className='mweb:size-3 mweb:opacity-60' aria-hidden />
                </a>
            ) : (
                <PanelLink
                    destination={{ extension: 'mi-web', screen: 'website', params: { id: data.attributes.identifier } }}
                    className={`${pill} mweb:border-warning/30 mweb:bg-warning/10 mweb:text-warning`}
                >
                    <Globe className='mweb:size-3' aria-hidden />
                    <span>{t('ui.sites.add_domain')}</span>
                </PanelLink>
            )}
        </div>
    );
}
