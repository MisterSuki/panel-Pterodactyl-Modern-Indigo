import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { getSummary, summaryKey } from './api';
import SiteLink from './slots/SiteLink';

/**
 * "Domains" only shows when the panel has a domain to offer or lets people bring theirs; "Email" when mail is set up;
 * "Websites" in the top bar when the person has a website.
 */
function useSummary() {
    return useQuery({ queryKey: summaryKey, queryFn: getSummary, staleTime: 5 * 60_000 }).data;
}

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('sites', () => import('./screens/Sites'), { visible: () => useSummary()?.websites ?? false });
        screens.register('subdomains', () => import('./screens/Subdomains'), { visible: () => useSummary()?.subdomains ?? false });
        screens.register('website', () => import('./screens/Website'));
        screens.register('mail', () => import('./screens/Mail'), { visible: () => useSummary()?.mail ?? false });
        screens.register('admin-domains', () => import('./admin/Domains'));
        screens.register('admin-websites', () => import('./admin/Websites'));
        screens.register('admin-mail', () => import('./admin/Mail'));
        slots.register('server.console.before', SiteLink);
    },
});
