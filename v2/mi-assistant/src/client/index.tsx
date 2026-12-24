import './styles.css';
import { definePterodactylExtension, useCurrentServerUuid } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { getInfo, keys } from './api';
import { safeScreen } from './safeScreen';

/** "AI assistant" only shows on a server when the assistant is on and the person may use it there. */
function useAssistantShown(): boolean {
    const uuid = useCurrentServerUuid() ?? '';
    return useQuery({ queryKey: keys.info(uuid), queryFn: () => getInfo(uuid), enabled: uuid !== '', staleTime: 5 * 60_000 }).data?.enabled ?? false;
}

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('assistant', safeScreen(() => import('./screens/Assistant')), { visible: () => useAssistantShown() });
        screens.register('claude', safeScreen(() => import('./screens/Claude')));
        screens.register('admin-assistant', () => import('./admin/Assistant'));
    },
});
