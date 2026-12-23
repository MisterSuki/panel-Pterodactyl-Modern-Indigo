import { describe, expect, test } from 'vitest';
import manifest from '../../extension.json';
import extension from './index';
import { money, parseCents, size } from './format';

describe('mi-shop setup', () => {
    test('registers every screen of the manifest, and only those', () => {
        const screens: string[] = [];
        const slots: string[] = [];
        extension.setup({
            screens: { register: (id: string) => screens.push(id) },
            slots: { register: (name: string) => slots.push(name) },
        } as never);

        expect(screens.sort()).toEqual(manifest.ui.screens.map((screen) => screen.id).sort());
        expect(slots).toEqual(['dashboard.serverRow.metrics.after']);
    });
});

describe('formatting', () => {
    test('money', () => {
        expect(money(999, 'EUR', 'fr')).toMatch(/9,99/);
        expect(money(-150, 'EUR', 'en')).toMatch(/1\.50/);
    });

    test('typed amounts', () => {
        expect(parseCents('9,99')).toBe(999);
        expect(parseCents('10')).toBe(1000);
        expect(parseCents('abc')).toBeNull();
    });

    test('sizes', () => {
        expect(size(4096)).toBe('4 GB');
        expect(size(512)).toBe('512 MB');
        expect(size(0)).toBe('∞');
    });
});
