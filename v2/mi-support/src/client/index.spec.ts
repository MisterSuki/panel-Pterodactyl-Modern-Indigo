import { describe, expect, test } from 'vitest';
import manifest from '../../extension.json';
import extension from './index';

describe('mi-support setup', () => {
    test('registers every screen of the manifest, and only those', () => {
        const screens: string[] = [];
        const slots: string[] = [];
        extension.setup({
            config: { login_enabled: true },
            screens: { register: (id: string) => screens.push(id) },
            slots: { register: (name: string) => slots.push(name) },
        } as never);

        expect(screens.sort()).toEqual(manifest.ui.screens.map((screen) => screen.id).sort());
        expect(slots.sort()).toEqual(['account.overview.after', 'auth.login.after', 'nav.items.after', 'panel.users.detail.actions']);
    });
});
