import { describe, expect, test } from 'vitest';
import manifest from '../../extension.json';
import extension from './index';

describe('mi-landing setup', () => {
    test('registers every screen of the manifest, and only those', () => {
        const screens: string[] = [];
        extension.setup({ config: {}, screens: { register: (id: string) => screens.push(id) }, slots: { register: () => undefined } } as never);

        expect(screens.sort()).toEqual(manifest.ui.screens.map((screen) => screen.id).sort());
    });
});
