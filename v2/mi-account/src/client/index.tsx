import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import OnlineNow from './admin/OnlineNow';
import AppearanceCard from './slots/AppearanceCard';
import Heartbeat from './slots/Heartbeat';
import Impersonating from './slots/Impersonating';
import StaffLink from './slots/StaffLink';
import { makeLoginExtras } from './slots/LoginExtras';
import { makePasskeysCard } from './slots/PasskeysCard';
import UserPresence from './slots/UserPresence';

export default definePterodactylExtension({
    setup({ screens, slots, config }) {
        screens.register('admin-staff', () => import('./admin/Staff'));
        screens.register('staff', () => import('./screens/StaffHome'));
        const passkeys = config.passkeys !== false;
        slots.register('auth.login.after', makeLoginExtras(passkeys, config.registration === true));
        slots.register('account.overview.after', makePasskeysCard(passkeys));
        slots.register('account.overview.after', AppearanceCard);
        slots.register('nav.items.before', Impersonating);
        slots.register('nav.items.before', StaffLink);
        slots.register('nav.items.after', Heartbeat);
        slots.register('panel.users.detail.actions', UserPresence);
        slots.register('panel.overview.after', OnlineNow);
    },
});
