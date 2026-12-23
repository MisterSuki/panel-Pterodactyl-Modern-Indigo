import { describe, expect, test } from 'vitest';
import manifest from '../../extension.json';
import extension from './index';

describe('mi-web setup', () => {
    test('registers every screen of the manifest, and only those', () => {
        const screens: { id: string; options?: { visible?: unknown } }[] = [];
        extension.setup({
            config: {},
            screens: { register: (id: string, _importer: unknown, options?: { visible?: unknown }) => screens.push({ id, options }) },
            slots: { register: () => undefined },
        } as never);

        expect(screens.map((screen) => screen.id).sort()).toEqual(manifest.ui.screens.map((screen) => screen.id).sort());
    });

    test('a screen hidden at runtime asks for when.runtime in the manifest', () => {
        const visible: string[] = [];
        extension.setup({
            config: {},
            screens: { register: (id: string, _importer: unknown, options?: { visible?: unknown }) => options?.visible && visible.push(id) },
            slots: { register: () => undefined },
        } as never);

        for (const id of visible) {
            const screen = manifest.ui.screens.find((item) => item.id === id) as { when?: { runtime?: boolean } } | undefined;
            expect(screen?.when?.runtime, id).toBe(true);
        }
        expect(visible.sort()).toEqual(['mail', 'sites', 'subdomains']);
    });
});
