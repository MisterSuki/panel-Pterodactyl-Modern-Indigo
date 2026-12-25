import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import DatabaseHostInstall from './slots/DatabaseHostInstall';
import NodeInstall from './slots/NodeInstall';

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('wings', () => import('./screens/Wings'));
        slots.register('panel.databaseHosts.before', DatabaseHostInstall);
        slots.register('panel.nodes.before', NodeInstall);
    },
});
