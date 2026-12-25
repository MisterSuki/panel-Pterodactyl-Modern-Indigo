import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import AdminSearch from './AdminSearch';
import GbFields from './GbFields';
import LiveServersLink from './LiveServersLink';
import OverviewPanels from './OverviewPanels';
import PanelErrors from './PanelErrors';
import UpdateCard from './UpdateCard';

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('live-servers', () => import('./LiveServers'));
        slots.register('panel.overview.before', UpdateCard);
        slots.register('panel.overview.after', OverviewPanels);
        slots.register('panel.overview.after', PanelErrors);
        slots.register('nav.items.after', AdminSearch);
        slots.register('panel.servers.before', LiveServersLink);
        // Memory, swap and disk in GB on the forms of servers and nodes, as on 1.x.
        for (const slot of ['panel.servers.create.before', 'panel.servers.detail.build.before', 'panel.nodes.create.before', 'panel.nodes.detail.settings.before'] as const) {
            slots.register(slot, GbFields);
        }
    },
});
