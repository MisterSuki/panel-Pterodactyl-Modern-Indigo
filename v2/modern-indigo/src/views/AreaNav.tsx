import { Badge, NamedIcon } from '@pterodactyl/sdk';
import {
    Navigation,
    NavigationLink,
    Slot,
    type AccountArea,
    type AdminArea,
    type AppArea,
    type ServerArea,
} from '@pterodactyl/sdk/theme';
import { itemClass } from './classes';

type Area = AccountArea | ServerArea | AdminArea;

/** The slots of the area's navigation, which its own layout would render if it drew the navigation. */
function AreaSlot({ area, at }: { area: Area; at: 'before' | 'after' }) {
    if (area.kind === 'server') return <Slot name={`server.navigation.${at}`} data={area.server} />;
    if (area.kind === 'account') return <Slot name={`account.navigation.${at}`} />;
    return <Slot name={`panel.navigation.${at}`} />;
}

const STATE_TONE = { running: 'success', starting: 'warning', stopping: 'warning' } as const;

/** The pages of the area the user is in, under a small heading, as the sections of the 1.x sidebar. */
export default function AreaNav({ area }: { area: AppArea }) {
    if (area.kind === 'dashboard') return null;

    const items = area.kind === 'server' && area.adminLink ? [...area.nav.items, area.adminLink] : area.nav.items;
    const label = { server: 'Server', account: 'Account', admin: 'Administration' }[area.kind];
    const tone = area.kind === 'server' && area.state ? (STATE_TONE[area.state as keyof typeof STATE_TONE] ?? 'neutral') : 'neutral';

    return (
        <nav aria-label={label} className='flex min-w-0 flex-col gap-0.5'>
            <p className='px-3 pb-1 text-[0.6875rem] font-semibold tracking-wider text-muted-foreground uppercase'>{label}</p>
            {area.kind === 'server' && (
                <p className='flex items-center gap-2 px-3 pb-2 text-sm font-semibold'>
                    <span className='min-w-0 flex-1 truncate'>{area.name}</span>
                    <Badge size='sm' tone={tone}>
                        {area.state ?? 'unknown'}
                    </Badge>
                </p>
            )}
            <AreaSlot area={area} at='before' />
            <Navigation items={items}>
                {(item, { badge }) => (
                    <NavigationLink item={item} className={itemClass}>
                        {item.icon && <NamedIcon name={item.icon} size={16} aria-hidden />}
                        <span className='min-w-0 flex-1 truncate'>{item.label}</span>
                        {badge}
                    </NavigationLink>
                )}
            </Navigation>
            <AreaSlot area={area} at='after' />
        </nav>
    );
}
