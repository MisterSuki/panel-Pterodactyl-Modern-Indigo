import { describe, expect, test } from 'vitest';
import { mb, playersText } from './api';
import extension from './index';

describe('mi-game', () => {
    test('registers its screen and slots', () => {
        const screens: string[] = [];
        const slots: string[] = [];
        extension.setup({ config: {}, screens: { register: (id: string) => screens.push(id) }, slots: { register: (name: string) => slots.push(name) } } as never);
        expect(screens).toEqual(['statistics']);
        expect(slots.sort()).toEqual(['dashboard.serverRow.metrics.after', 'server.backups.before', 'server.console.before']);
    });

    test('words', () => {
        expect(playersText(3, 20)).toBe('3 / 20');
        expect(playersText(3, null)).toBe('3');
        expect(mb(512)).toBe('512 MB');
        expect(mb(2048)).toBe('2.0 GB');
    });
});
