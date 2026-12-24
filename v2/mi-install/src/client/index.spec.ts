import { describe, expect, test } from 'vitest';
import manifest from '../../extension.json';
import extension from './index';

describe('mi-install setup', () => {
    test('registers every screen of the manifest and the database host card', () => {
        const screens: string[] = [];
        const slots: string[] = [];
        extension.setup({ config: {}, screens: { register: (id: string) => screens.push(id) }, slots: { register: (name: string) => slots.push(name) } } as never);

        expect(screens.sort()).toEqual(manifest.ui.screens.map((screen) => screen.id).sort());
        expect(slots).toEqual(['panel.databaseHosts.before']);
    });
});
