import { describe, expect, test } from 'vitest';
import manifest from '../../extension.json';
import extension from './index';

describe('mi-assistant setup', () => {
    test('registers every screen of the manifest, and only those', () => {
        const screens: string[] = [];
        const visible: string[] = [];
        extension.setup({
            config: {},
            screens: {
                register: (id: string, _importer: unknown, options?: { visible?: unknown }) => {
                    screens.push(id);
                    if (options?.visible) visible.push(id);
                },
            },
            slots: { register: () => undefined },
        } as never);

        expect(screens.sort()).toEqual(manifest.ui.screens.map((screen) => screen.id).sort());
        for (const id of visible) {
            const screen = manifest.ui.screens.find((item) => item.id === id) as { when?: { runtime?: boolean } } | undefined;
            expect(screen?.when?.runtime, id).toBe(true);
        }
    });
});
