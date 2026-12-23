import { describe, expect, test } from 'vitest';
import extension from './index';

describe('mi-notify setup', () => {
    test('registers the screens of the manifest, the bell and the card of the phone notifications', () => {
        const screens: string[] = [];
        const slots: string[] = [];
        extension.setup({
            config: {},
            screens: { register: (id: string) => screens.push(id) },
            slots: { register: (name: string) => slots.push(name) },
        } as never);

        expect(screens.sort()).toEqual(['admin-announcements', 'admin-status', 'alerts']);
        expect(slots.sort()).toEqual(['account.overview.after', 'nav.items.after']);
    });
});
