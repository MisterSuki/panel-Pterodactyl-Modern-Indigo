import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { getSummary, keys } from './api';

/** "VPS" only shows in the menu of someone who has a VPS or a Mini VPS. */
function useVisible(): boolean {
    return useQuery({ queryKey: keys.summary, queryFn: getSummary, staleTime: 5 * 60_000 }).data?.visible ?? false;
}

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('vps', () => import('./screens/VpsList'), { visible: useVisible });
        screens.register('vps-show', () => import('./screens/VpsShow'));
        screens.register('vps-console', () => import('./screens/VpsConsole'));
        screens.register('admin-proxmox', () => import('./admin/Proxmox'));
    },
});
