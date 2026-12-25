import type { ViewProps } from '@pterodactyl/sdk/theme';
import Background from '../Background';
import Footer from './Footer';

/**
 * The sign-in pages: classic's card, which the skins make glass, over the background chosen on Admin > Themes. It
 * imports only `@pterodactyl/sdk/theme`, so the sign-in screen renders without loading the full SDK first.
 */
export default function AuthLayout({ Default }: ViewProps<'layout.auth'>) {
    return (
        <>
            <Background />
            <Default />
            <Footer />
        </>
    );
}
