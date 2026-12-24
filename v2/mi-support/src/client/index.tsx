import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { getUnread, keys } from './api';
import UserScreen from './admin/ScreenViewer';
import AccountDiscord from './slots/AccountDiscord';
import { makeLoginDiscord } from './slots/LoginDiscord';
import ScreenShare from './slots/ScreenShare';

/** The number of tickets with an answer not read yet, on the "Support" link. */
function useUnreadBadge(): number | null {
    const { data } = useQuery({ queryKey: keys.unread, queryFn: getUnread, refetchInterval: 60_000, staleTime: 30_000 });
    return data ? data : null;
}

export default definePterodactylExtension({
    setup({ screens, slots, config }) {
        screens.register('support', () => import('./screens/Support'), { badge: useUnreadBadge });
        screens.register('ticket', () => import('./screens/Ticket'));
        screens.register('admin-tickets', () => import('./admin/Tickets'));
        screens.register('admin-ticket', () => import('./admin/Ticket'));
        screens.register('admin-discord', () => import('./admin/Discord'));
        // The same pages for the staff whose role gives the tickets (mi-account > Staff).
        screens.register('staff-tickets', () => import('./admin/Tickets'));
        screens.register('staff-ticket', () => import('./admin/Ticket'));

        slots.register('auth.login.after', makeLoginDiscord(config.login_enabled === true));
        slots.register('account.overview.after', AccountDiscord);
        slots.register('nav.items.after', ScreenShare);
        slots.register('panel.users.detail.actions', UserScreen);
    },
});
