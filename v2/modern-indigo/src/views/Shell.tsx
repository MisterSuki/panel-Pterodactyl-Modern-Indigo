import { useEffect, useState } from 'react';
import { LogOut, Menu, Moon, Sun, X } from 'lucide-react';
import { Avatar, NamedIcon, PanelLink, SpinnerOverlay, usePanelLocation } from '@pterodactyl/sdk';
import { Main, Slot, View, cn, type AppLayoutModel, type ViewProps } from '@pterodactyl/sdk/theme';
import Background from '../Background';
import AreaNav from './AreaNav';
import { itemClass } from './classes';

/** The logo set on Admin > Themes (or in the settings of the panel), or the name of the panel. */
function Brand({ brand }: { brand: AppLayoutModel['brand'] }) {
    return (
        <PanelLink destination={{ to: '/' }} className='flex h-11 min-w-0 items-center gap-2 px-3 text-base font-semibold no-underline'>
            {brand.logoUrl ? (
                <img src={brand.logoUrl} alt={brand.name} className='h-8 w-auto max-w-full object-contain' />
            ) : (
                <span className='truncate'>{brand.name}</span>
            )}
        </PanelLink>
    );
}

/** The person signed in, at the top of the sidebar as on 1.x: their picture, their name and what they are. */
function Person({ user }: { user: AppLayoutModel['user'] }) {
    return (
        <PanelLink
            destination={{ to: '/account' }}
            className='mi-glass flex min-w-0 items-center gap-3 rounded-2xl px-3 py-2.5 text-foreground no-underline transition hover:bg-secondary'
        >
            <Avatar name={user.uuid} image={user.avatar} size={36} />
            <span className='flex min-w-0 flex-col'>
                <span className='truncate text-sm font-semibold'>{user.username}</span>
                <span className='truncate text-xs text-primary'>{user.rootAdmin ? 'Administrator' : 'Member'}</span>
            </span>
        </PanelLink>
    );
}

/**
 * Modern Indigo's frame of every signed-in page: a glass sidebar with the brand, the person, the panel's links and the
 * pages of the area, beside the page on large screens and a drawer below them; the chosen background behind it all.
 */
export default function Shell({ model, className, children }: ViewProps<'layout.app'>) {
    const { scheme, setScheme } = model;
    const [open, setOpen] = useState(false);
    const { pathname } = usePanelLocation();

    // A link of the drawer that navigates closes it.
    useEffect(() => setOpen(false), [pathname]);

    return (
        <div className={cn('min-h-dvh lg:flex', className)} data-mi-layout>
            <Background />
            <SpinnerOverlay visible={model.signingOut} fixed />
            <div className='flex items-center gap-2 border-b border-sidebar-border bg-sidebar px-3 py-2 backdrop-blur-xl lg:hidden'>
                <button
                    type='button'
                    aria-expanded={open}
                    aria-controls='mi-sidebar'
                    onClick={() => setOpen(!open)}
                    className={cn(itemClass, 'px-2.5')}
                >
                    {open ? <X className='size-5' aria-hidden /> : <Menu className='size-5' aria-hidden />}
                    <span className='sr-only'>Menu</span>
                </button>
                <Brand brand={model.brand} />
            </div>
            <aside
                id='mi-sidebar'
                className={cn(
                    'flex-col gap-5 border-r border-sidebar-border bg-sidebar p-4 backdrop-blur-2xl backdrop-saturate-150',
                    'lg:sticky lg:top-0 lg:flex lg:h-dvh lg:w-sidebar lg:shrink-0 lg:overflow-y-auto',
                    open ? 'flex' : 'hidden'
                )}
            >
                <div className='hidden lg:block'>
                    <Brand brand={model.brand} />
                </div>
                <Person user={model.user} />
                <nav aria-label='Main' className='flex flex-col gap-0.5'>
                    <Slot name='nav.items.before' />
                    {model.links.map((link) => (
                        <PanelLink key={link.id} destination={link.destination} exact={link.exact} className={itemClass}>
                            <NamedIcon name={link.icon} size={16} aria-hidden />
                            {link.label}
                        </PanelLink>
                    ))}
                    <Slot name='nav.items.after' />
                </nav>
                <AreaNav area={model.area} />
                <div className='mt-auto flex flex-col gap-1 border-t border-sidebar-border pt-3'>
                    <View name='app.search' className={itemClass} />
                    {/* The panel gives setScheme only when the theme offers both schemes. */}
                    {setScheme && (
                        <button type='button' onClick={() => setScheme(scheme === 'dark' ? 'light' : 'dark')} className={itemClass}>
                            {scheme === 'dark' ? <Sun className='size-4' aria-hidden /> : <Moon className='size-4' aria-hidden />}
                            {scheme === 'dark' ? 'Use the light scheme' : 'Use the dark scheme'}
                        </button>
                    )}
                    <button type='button' onClick={model.signOut} className={itemClass}>
                        <LogOut className='size-4' aria-hidden />
                        Sign out
                    </button>
                </div>
            </aside>
            <Main className='min-w-0 flex-1'>{children}</Main>
        </div>
    );
}
