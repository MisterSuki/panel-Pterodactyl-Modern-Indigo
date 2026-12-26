import { defineTheme, lazyView } from '@pterodactyl/sdk/theme';
import { skins } from './skins';
import AuthLayout from './views/AuthLayout';

/**
 * The frame of 1.x: a bar at the top for every signed-in page. The pages of a server and of the account keep the
 * tabs the panel draws under it, and the admin area its own sidebar; the skins give them the glass of the theme.
 */
export default defineTheme({
    ui: skins,
    views: {
        // The sign-in screen renders without waiting for a chunk.
        'layout.auth': AuthLayout,
        'layout.app': lazyView(() => import('./views/Shell')),
        'dashboard.serverList': lazyView(() => import('./views/ServerList')),
        // A website gets the tabs of 1.x (Website and Email after the console, no schedules, network or activity).
        'layout.server': lazyView(() => import('./views/ServerLayout')),
    },
});
