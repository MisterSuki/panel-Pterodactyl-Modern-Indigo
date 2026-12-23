import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('files', () => import('./screens/MyFiles'));
        screens.register('admin-files', () => import('./admin/FileHosting'));
    },
});
