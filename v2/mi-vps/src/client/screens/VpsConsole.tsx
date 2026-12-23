import { PageContentBlock, PanelLink, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft } from 'lucide-react';
import { getVps, keys } from '../api';
import Screen from '../Screen';
import { StatusBadge, useT } from '../shared';

/** The screen of a VPS, large, on a page of its own. */
export default function VpsConsole({ data: { params } }: ScreenComponentProps) {
    const { t } = useT();
    const uuid = String(params.vps ?? '');
    const { data: vps } = useQuery({ queryKey: keys.one(uuid), queryFn: () => getVps(uuid), refetchInterval: 10_000, enabled: uuid !== '' });
    const active = !vps || (vps.state === 'ready' && vps.status === 'running');

    return (
        <PageContentBlock title={vps ? `${vps.name} · ${t('ui.console.title')}` : t('ui.console.title')}>
            <div className='mvps:mb-4 mvps:flex mvps:min-w-0 mvps:items-center mvps:gap-4'>
                <PanelLink destination={{ extension: 'mi-vps', screen: 'vps-show', params: { vps: uuid } }} className='mvps:inline-flex mvps:items-center mvps:gap-2 mvps:text-sm mvps:text-muted-foreground mvps:no-underline hover:mvps:text-foreground'>
                    <ArrowLeft className='mvps:size-4' /> {t('ui.back')}
                </PanelLink>
                {vps && (
                    <span className='mvps:flex mvps:min-w-0 mvps:items-center mvps:gap-3'>
                        <span className='mvps:truncate mvps:text-sm mvps:font-semibold'>{vps.name}</span>
                        <StatusBadge state={vps.state} status={vps.status} />
                    </span>
                )}
            </div>
            <Screen uuid={uuid} active={active} height='calc(100vh - 230px)' />
        </PageContentBlock>
    );
}
