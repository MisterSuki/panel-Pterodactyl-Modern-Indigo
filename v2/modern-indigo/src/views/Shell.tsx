import { LogOut, Moon, Server, ShieldCheck, Sun } from 'lucide-react';
import { Avatar, NamedIcon, PanelLink, SpinnerOverlay, usePanelLocation } from '@pterodactyl/sdk';
import {
    Main,
    Navigation,
    NavigationLink,
    Slot,
    View,
    cn,
    useNavigation,
    type AppLayoutModel,
    type NavItem,
    type ViewProps,
} from '@pterodactyl/sdk/theme';
import Background from '../Background';
import { useLoadPersonal } from '../personal';
import { linkClass, toolClass } from './classes';

/** The logo set on Admin > Themes (or in the settings of the panel), or the name of the panel, as on 1.x. */
function Brand({ brand }: { brand: AppLayoutModel['brand'] }) {
    return (
        <PanelLink destination={{ to: '/' }} className='flex min-w-0 items-center gap-2.5 text-base font-semibold text-foreground no-underline'>
            {brand.logoUrl ? (
                <img src={brand.logoUrl} alt={brand.name} className='h-7 w-auto max-w-40 object-contain' />
            ) : (
                <span className='truncate'>{brand.name}</span>
            )}
        </PanelLink>
    );
}

/**
 * The pages extensions add to the account (the shop, the support, the VPS, Claude…) are links of the bar, as the
 * pages of 1.x were, instead of being hidden in the account settings. Each one keeps its own rule to show (the VPS
 * link only for someone who has one) and its badge (the unread replies of the support).
 */
function ExtensionLinks() {
    const { items } = useNavigation('account');
    const extensionItems: NavItem[] = items.filter((item) => item.extensionId !== undefined);

    return (
        <Navigation items={extensionItems}>
            {(item, { badge }) => (
                <NavigationLink item={item} className={linkClass}>
                    {item.icon && <NamedIcon name={item.icon} size={15} aria-hidden />}
                    <span>{item.label}</span>
                    {badge}
                </NavigationLink>
            )}
        </Navigation>
    );
}

/** The links of the bar: the servers (also lit on the page of a server), the pages of the extensions, the admin. */
function Links({ model }: { model: AppLayoutModel }) {
    const { pathname } = usePanelLocation();
    const admin = model.links.find((link) => link.id === 'admin');
    const onServers = pathname === '/' || pathname.startsWith('/server/');

    return (
        <>
            <PanelLink destination={{ to: '/' }} exact className={linkClass} data-status={onServers ? 'active' : undefined}>
                <Server className='size-[15px]' aria-hidden />
                <span>Servers</span>
            </PanelLink>
            <ExtensionLinks />
            {admin && (
                <PanelLink destination={admin.destination} exact={admin.exact} className={linkClass}>
                    <ShieldCheck className='size-[15px]' aria-hidden />
                    <span>{admin.label}</span>
                </PanelLink>
            )}
        </>
    );
}

/**
 * Modern Indigo's frame of every signed-in page, as on 1.x: a glass bar at the top with the brand, the links, the
 * search, the person and signing out; under it the page, whose area (a server, the account, the admin) draws its own
 * navigation. The chosen background is behind it all.
 */
export default function Shell({ model, className, children }: ViewProps<'layout.app'>) {
    const { scheme, setScheme } = model;
    useLoadPersonal();
    const account = model.links.find((link) => link.id === 'account');
    const isAdmin = model.links.some((link) => link.id === 'admin');

    return (
        <div className={cn('min-h-dvh', className)} data-mi-layout>
            <Background />
            <SpinnerOverlay visible={model.signingOut} fixed />
            <header className='mi-bar sticky top-0 z-40 border-b border-(--mi-edge)'>
                <div className='mx-auto flex h-14 w-full max-w-[1280px] items-center gap-x-3 px-4 sm:px-6 md:gap-x-6'>
                    <div className='min-w-0 flex-1 md:flex-none'>
                        <Brand brand={model.brand} />
                    </div>
                    <nav aria-label='Main' className='hidden min-w-0 items-center gap-1 overflow-x-auto md:flex'>
                        <Slot name='nav.items.before' />
                        <Links model={model} />
                    </nav>
                    <div className='hidden flex-1 md:block' />
                    <div className='flex shrink-0 items-center gap-0.5 sm:gap-1'>
                        {/* A root administrator has the quick search of mi-admin (servers, people, nodes): one magnifier. */}
                        {!isAdmin && <View name='app.search' className={toolClass} />}
                        <Slot name='nav.items.after' />
                        {setScheme && (
                            <button
                                type='button'
                                onClick={() => setScheme(scheme === 'dark' ? 'light' : 'dark')}
                                className={toolClass}
                                aria-label={scheme === 'dark' ? 'Use the light scheme' : 'Use the dark scheme'}
                            >
                                {scheme === 'dark' ? <Sun className='size-4' aria-hidden /> : <Moon className='size-4' aria-hidden />}
                            </button>
                        )}
                        <span className='mx-1 hidden h-6 w-px bg-(--mi-edge) sm:block' />
                        <PanelLink
                            destination={account?.destination ?? { to: '/account' }}
                            className='flex min-w-0 items-center gap-2 rounded-full py-1 pr-3 pl-1 text-sm text-foreground no-underline transition hover:bg-(--mi-glass-strong) data-[status=active]:bg-(--mi-glass-strong)'
                            title='Account'
                        >
                            <Avatar name={model.user.uuid} image={model.user.avatar} size={28} />
                            <span className='hidden max-w-32 truncate font-medium sm:block'>{model.user.username}</span>
                        </PanelLink>
                        <button type='button' onClick={model.signOut} className={toolClass} aria-label='Sign out' title='Sign out'>
                            <LogOut className='size-4' aria-hidden />
                        </button>
                    </div>
                </div>
                {/* On a phone, the links get their own row under the brand and the tools, as on 1.x. */}
                <nav aria-label='Main (phone)' className='flex items-center gap-1 overflow-x-auto px-2 pb-2 md:hidden'>
                    <Links model={model} />
                </nav>
            </header>
            <Main className='min-w-0'>{children}</Main>
        </div>
    );
}
