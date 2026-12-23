import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import Bell from './slots/Bell';
import PushCard from './slots/PushCard';

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('alerts', () => import('./screens/Alerts'));
        screens.register('admin-announcements', () => import('./admin/Announcements'));
        screens.register('admin-status', () => import('./admin/StatusSettings'));

        slots.register('nav.items.after', Bell);
        slots.register('account.overview.after', PushCard);
    },
});
