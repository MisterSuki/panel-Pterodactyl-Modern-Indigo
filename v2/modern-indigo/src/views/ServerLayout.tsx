import { Icon, NavigationLabel, SubNavigation, SubNavigationLayout, type SubNavigationItemState } from '@pterodactyl/sdk';
import { Main, Slot, type NavItem, type ViewProps } from '@pterodactyl/sdk/theme';
import { ExternalLink } from 'lucide-react';

/**
 * As on 1.x, a website (an egg with the "web" feature) gets its own tabs: no schedules, network, activity,
 * statistics or game subdomains (its domains are in the Website tab), and Website then Email just after the console.
 */
const HIDDEN_FOR_WEBSITES = new Set(['schedules', 'network', 'activity', 'mi-game:statistics', 'mi-web:subdomains']);
const FIRST_FOR_WEBSITES = ['index', 'mi-web:website', 'mi-web:mail'];

const itemKey = (item: NavItem) => (item.extensionId ? `${item.extensionId}:${item.id}` : item.id);

/** The tabs of a server: all of them, or those of a website in its order. */
export function serverTabs(items: readonly NavItem[], features: readonly string[] | null | undefined): NavItem[] {
    if (!(features ?? []).includes('web')) {
        return [...items];
    }
    const kept = items.filter((item) => !HIDDEN_FOR_WEBSITES.has(itemKey(item)));
    const rank = (item: NavItem) => {
        const index = FIRST_FOR_WEBSITES.indexOf(itemKey(item));

        return index === -1 ? FIRST_FOR_WEBSITES.length : index;
    };

    // Stable: the other tabs keep the order of the panel.
    return kept.map((item, index) => ({ item, index })).sort((a, b) => rank(a.item) - rank(b.item) || a.index - b.index).map(({ item }) => item);
}

/** An icon in the row; it is named once the navigation collapses or moves it into the menu. */
function AdminLinkLabel({ placement }: { placement: 'row' | 'menu' }) {
    return (
        <span className='inline-flex items-center gap-2 align-top' title='Open server administration'>
            <Icon icon={ExternalLink} aria-hidden />
            <span className={placement === 'row' ? 'sr-only in-data-collapsed:not-sr-only' : undefined}>Open Admin Area</span>
        </span>
    );
}

const tabLabel = (item: NavItem, state: SubNavigationItemState) => (
    <NavigationLabel label={item.label} group={item.group} icon={item.extensionId === undefined ? null : item.icon} badge={state.badge} />
);

/** The server area of the panel (the classic layout), with the tabs of a website as on 1.x. */
export default function ServerLayout({ model, className, children }: ViewProps<'layout.server'>) {
    const { adminLink } = model;
    const isWebsite = (model.server.attributes.egg_features ?? []).includes('web');
    const tabs = serverTabs(model.nav.items, model.server.attributes.egg_features);
    const items: readonly NavItem[] = adminLink ? [...tabs, adminLink] : tabs;
    // The tabs of a website are few: Website and Email stay in the row instead of going into "More".
    const pinned = new Set(isWebsite ? tabs.filter((item) => FIRST_FOR_WEBSITES.includes(itemKey(item))) : []);

    return (
        <SubNavigationLayout
            className={className}
            navigation={
                <SubNavigation
                    items={items}
                    canOverflow={(item) => (item.extensionId !== undefined && !pinned.has(item)) || item === adminLink}
                    renderItem={(item, state) => (item === adminLink ? <AdminLinkLabel placement={state.placement} /> : tabLabel(item, state))}
                    before={<Slot name='server.navigation.before' data={model.server} />}
                    after={<Slot name='server.navigation.after' data={model.server} />}
                />
            }
        >
            <Main>{children}</Main>
        </SubNavigationLayout>
    );
}
