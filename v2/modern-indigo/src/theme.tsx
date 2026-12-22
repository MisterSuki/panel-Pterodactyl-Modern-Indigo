import type { ReactNode } from 'react';
import { Main, defineTheme, lazyView } from '@pterodactyl/sdk/theme';
import { skins } from './skins';
import AuthLayout from './views/AuthLayout';

/** The shell draws the navigation of every area in its sidebar, so an area's layout only places its pages. */
function AreaLayout({ children }: { children?: ReactNode }) {
    return <Main>{children}</Main>;
}

export default defineTheme({
    ui: skins,
    views: {
        // The sign-in screen renders without waiting for a chunk.
        'layout.auth': AuthLayout,
        'layout.app': lazyView(() => import('./views/Shell')),
        'layout.server': AreaLayout,
        'layout.account': AreaLayout,
        'layout.admin': AreaLayout,
    },
});
