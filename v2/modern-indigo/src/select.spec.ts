import { describe, expect, test } from 'vitest';
import { skins } from './skins';

type Recipe = (state: unknown, below: (extra?: string) => string) => string;

describe('the list of a select', () => {
    test('is opaque, with a highlighted option that stands out', () => {
        const select = skins.Select as unknown as { popup: Recipe; item: Recipe };
        // The classic classes below, merged as the panel does: the class of the theme replaces the one it conflicts with.
        const popup = select.popup({}, (extra) => `border shadow-lg ${extra?.includes('bg-') ? '' : 'bg-card '}${extra ?? ''}`);
        expect(popup).toContain('bg-popover');
        expect(popup).not.toContain('bg-card');
        expect(select.item({}, (extra) => `px-3 ${extra ?? ''}`)).toContain('data-highlighted:bg-muted');
    });
});
