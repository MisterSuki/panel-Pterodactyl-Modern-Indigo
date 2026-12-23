import { cn } from '@pterodactyl/sdk/theme';

/** A link of the top bar, as on 1.x: quiet at rest, a soft pill of the accent colour while it is the page on show. */
export const linkClass = cn(
    'flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium whitespace-nowrap text-muted-foreground no-underline transition',
    'hover:bg-(--mi-glass-strong) hover:text-foreground',
    'data-[status=active]:bg-[color-mix(in_oklab,var(--mi-accent)_20%,transparent)] data-[status=active]:text-foreground',
    'data-[status=active]:shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--mi-accent)_45%,transparent)]'
);

/** A round tool of the top bar (search, scheme, sign out). */
export const toolClass = cn(
    'flex size-9 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition',
    'hover:bg-(--mi-glass-strong) hover:text-foreground'
);

/** A line of a side navigation (kept for the views that still list items in a column). */
export const itemClass = cn(
    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm text-muted-foreground no-underline transition',
    'hover:bg-sidebar-accent hover:text-foreground',
    'data-[status=active]:bg-sidebar-primary data-[status=active]:font-medium data-[status=active]:text-sidebar-primary-foreground'
);
