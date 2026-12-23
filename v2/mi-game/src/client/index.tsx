import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import AutoBackups from './slots/AutoBackups';
import ConsolePlayers from './slots/ConsolePlayers';
import RowPlayers from './slots/RowPlayers';

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('statistics', () => import('./screens/Statistics'));
        slots.register('server.console.before', ConsolePlayers);
        slots.register('dashboard.serverRow.metrics.after', RowPlayers);
        slots.register('server.backups.before', AutoBackups);
    },
});
