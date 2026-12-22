import { cn } from '@pterodactyl/sdk/theme';

/** A line of the sidebar: quiet at rest, a soft pill of the accent colour while it is the page on show. */
export const itemClass = cn(
    'flex items-center gap-3 rounded-xl px-3 py-2 text-sm text-muted-foreground no-underline transition',
    'hover:bg-sidebar-accent hover:text-foreground',
    'data-[status=active]:bg-sidebar-primary data-[status=active]:font-medium data-[status=active]:text-sidebar-primary-foreground',
    'data-[status=active]:shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--mi-accent)_45%,transparent)]'
);
