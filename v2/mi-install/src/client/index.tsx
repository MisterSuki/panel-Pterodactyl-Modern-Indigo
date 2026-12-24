import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import DatabaseHostInstall from './slots/DatabaseHostInstall';

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('wings', () => import('./screens/Wings'));
        slots.register('panel.databaseHosts.before', DatabaseHostInstall);
    },
});
