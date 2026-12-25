import { describe, expect, test } from 'vitest';
import manifest from '../../extension.json';
import extension from './index';

describe('mi-install setup', () => {
    test('registers every screen of the manifest and the cards of the database hosts and the nodes', () => {
        const screens: string[] = [];
        const slots: string[] = [];
        extension.setup({ config: {}, screens: { register: (id: string) => screens.push(id) }, slots: { register: (name: string) => slots.push(name) } } as never);

        expect(screens.sort()).toEqual(manifest.ui.screens.map((screen) => screen.id).sort());
        expect(slots).toEqual(['panel.databaseHosts.before', 'panel.nodes.before']);
    });
});
