import './styles.css';
import { definePterodactylExtension, type ScreenContext } from '@pterodactyl/sdk';
import ServerExpiry from './ServerExpiry';
import { useShopServers } from './servers';

/** "Resources" shows only on a server bought in the shop whose resources can be changed. */
function useResourcesVisible({ server }: ScreenContext): boolean {
    const { data } = useShopServers();
    const uuid = server?.attributes.uuid;
    return Boolean(uuid && data?.some((item) => item.uuid === uuid && item.changeable));
}

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('shop', () => import('./screens/Shop'));
        screens.register('resources', () => import('./screens/Resources'), { visible: useResourcesVisible });
        screens.register('admin-offers', () => import('./admin/Offers'));
        screens.register('admin-generator', () => import('./admin/Generator'));
        screens.register('admin-orders', () => import('./admin/Orders'));
        screens.register('admin-credit', () => import('./admin/Credit'));
        screens.register('admin-resources', () => import('./admin/Resources'));
        // The same pages for the staff whose role gives the shop (mi-account > Staff).
        screens.register('staff-offers', () => import('./admin/Offers'));
        screens.register('staff-generator', () => import('./admin/Generator'));
        screens.register('staff-orders', () => import('./admin/Orders'));
        screens.register('staff-credit', () => import('./admin/Credit'));

        slots.register('dashboard.serverRow.metrics.after', ServerExpiry);
    },
});
