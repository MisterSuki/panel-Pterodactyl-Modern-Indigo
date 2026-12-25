import { describe, expect, test } from 'vitest';
import extension from './index';

describe('mi-admin setup', () => {
    test('puts the update at the top of the overview and the figures under it', () => {
        const slots: string[] = [];
        const screens: string[] = [];
        extension.setup({ config: {}, screens: { register: (id: string) => screens.push(id) }, slots: { register: (name: string) => slots.push(name) } } as never);

        expect(slots.sort()).toEqual(['nav.items.after', 'panel.overview.after', 'panel.overview.after', 'panel.overview.before', 'panel.servers.before']);
        expect(screens).toEqual(['live-servers']);
    });
});
