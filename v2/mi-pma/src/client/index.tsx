import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import AdminStatus from './slots/AdminStatus';
import OpenDatabases from './slots/OpenDatabases';

export default definePterodactylExtension({
    setup({ slots }) {
        slots.register('server.databases.before', OpenDatabases);
        slots.register('panel.databaseHosts.before', AdminStatus);
    },
});
