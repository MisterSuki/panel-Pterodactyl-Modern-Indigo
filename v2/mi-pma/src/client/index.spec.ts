import { describe, expect, test } from 'vitest';
import { serverApi } from './api';
import extension from './index';

describe('mi-pma', () => {
    test('registers its slots', () => {
        const slots: string[] = [];
        extension.setup({ config: {}, screens: { register: () => undefined }, slots: { register: (name: string) => slots.push(name) } } as never);
        expect(slots.sort()).toEqual(['panel.databaseHosts.before', 'server.databases.before']);
    });

    test('the address of a server', () => {
        expect(serverApi('abc')).toBe('/api/client/servers/abc/extensions/mi-pma');
    });
});
