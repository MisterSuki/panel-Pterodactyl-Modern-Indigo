import { Badge, type SlotComponentProps, type SlotData } from '@pterodactyl/sdk';
import { useShopServers } from './servers';
import { shortDate } from './format';
import { useT } from './shared';

const SOON = 5 * 24 * 3600 * 1000;

/** On the dashboard, under a server bought in the shop: when its paid time ends, once it is near or past. */
export default function ServerExpiry({ data }: SlotComponentProps<SlotData<'dashboard.serverRow.metrics.after'>>) {
    const { t, locale } = useT();
    const { data: servers } = useShopServers();
    const item = servers?.find((server) => server.uuid === data.attributes.uuid);
    if (!item || item.custom || !item.expires_at) return null;

    const left = new Date(item.expires_at).getTime() - Date.now();
    if (item.status === 'expired' || left <= 0) {
        return (
            <Badge tone='danger' size='sm'>
                {t('ui.dashboard.expired')}
            </Badge>
        );
    }
    if (left > SOON) return null;

    return (
        <Badge tone='warning' size='sm'>
            {t('ui.dashboard.expires', { date: shortDate(item.expires_at, locale) })}
        </Badge>
    );
}
