import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import AdminSearch from './AdminSearch';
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
    },
});
