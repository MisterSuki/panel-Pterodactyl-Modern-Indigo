import { skin, type PrimitiveState, type ThemeSkins } from '@pterodactyl/sdk/theme';
import Footer from './views/Footer';

// #region button
type ButtonState = PrimitiveState<'Button'>;

const fills: Record<ButtonState['color'], string> = {
    primary: 'bg-primary text-primary-foreground hover:not-disabled:brightness-110',
    grey: 'mi-glass text-foreground hover:not-disabled:bg-secondary',
    green: 'bg-success text-success-foreground hover:not-disabled:brightness-110',
    red: 'bg-destructive text-destructive-foreground hover:not-disabled:brightness-110',
    orange: 'bg-caution text-caution-foreground hover:not-disabled:brightness-110',
};
const sizes: Record<ButtonState['size'], string> = {
    xsmall: 'h-7 px-3 text-xs',
    small: 'h-9 px-4 text-sm',
    large: 'h-11 px-6 text-sm',
    xlarge: 'h-11 w-full px-6 text-sm',
};

/** Rounded buttons, as on 1.x. Only `root` is replaced; `spinner` and `label` keep classic's recipes. */
const button = skin('Button', {
    root: ({ color, size, secondary }) =>
        [
            'relative inline-flex items-center justify-center gap-2 rounded-xl font-medium transition active:scale-[0.98] disabled:opacity-50',
            sizes[size],
            secondary ? 'bg-transparent text-foreground ring-1 ring-border hover:not-disabled:bg-secondary' : fills[color],
        ].join(' '),
});
// #endregion button

// #region glass
/** The frosted surfaces of Modern Indigo. Each recipe replaces classic's for that part. */
const glass = {
    Card: skin('Card', {
        root: {
            base: 'mi-glass rounded-3xl shadow-lg',
            variants: { titled: { false: 'p-5' }, loading: { true: 'relative' } },
        },
        header: 'flex items-center gap-3 border-b border-(--mi-edge) px-5 py-3.5',
        title: 'text-sm font-semibold text-foreground',
        body: 'p-5',
    }),
    ListRow: skin('ListRow', {
        root: {
            base: 'mi-glass flex items-center rounded-2xl p-4 text-foreground no-underline',
            variants: {
                interactive: { true: 'transition hover:-translate-y-0.5 hover:border-(--mi-accent)/40 hover:shadow-lg' },
            },
        },
    }),
    DropdownMenu: skin('DropdownMenu', {
        root: [
            'mi-glass min-w-56 rounded-2xl bg-popover/90 p-1.5 text-sm text-popover-foreground shadow-xl outline-hidden',
            'origin-(--transform-origin) transition duration-100',
            'data-starting-style:scale-95 data-starting-style:opacity-0 data-ending-style:scale-95 data-ending-style:opacity-0',
        ].join(' '),
    }),
    Tooltip: skin('Tooltip', { root: 'mi-glass z-9999 rounded-lg bg-popover/90 px-2.5 py-1.5 text-xs text-foreground' }),
} satisfies ThemeSkins;
// #endregion glass

// #region extend
/** On top of the recipes below: rounder dialogs on a blurred page. */
const dialog = skin('Dialog', {
    backdrop: (state, below) => below('backdrop-blur-sm'),
    description: (state, below) => below('text-balance'),
});

/**
 * The list of a select: opaque. It is drawn over the page without a blur, and --card is see-through in this theme,
 * so the texts below showed through the options. Its highlighted option then needs another colour than the list.
 */
const select = skin('Select', {
    popup: (state, below) => below('bg-popover rounded-xl shadow-xl'),
    item: (state, below) => below('data-highlighted:bg-muted'),
});

/** Stat values in tabular figures, so they do not jump while they change. */
const stat = skin('Stat', {
    value: (state, below) => below('tabular-nums'),
});
// #endregion extend

// The line under each page: the theme and its author, with its GitHub, in place of the copyright of Pterodactyl.
export const skins: ThemeSkins = { Button: button, Dialog: dialog, Select: select, Stat: stat, ...glass, PageFooter: Footer };
