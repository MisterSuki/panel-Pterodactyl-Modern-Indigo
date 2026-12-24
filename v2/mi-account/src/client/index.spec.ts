import { describe, expect, test } from 'vitest';
import { ago, pageName, toBuffer, toText } from './api';
import extension from './index';

describe('mi-account', () => {
    test('registers its slots', () => {
        const slots: string[] = [];
        extension.setup({ config: { registration: true }, screens: { register: () => undefined }, slots: { register: (name: string) => slots.push(name) } } as never);
        expect(slots.sort()).toEqual(['account.overview.after', 'account.overview.after', 'auth.login.after', 'nav.items.after', 'nav.items.before', 'nav.items.before', 'panel.overview.after', 'panel.users.detail.actions']);
    });

    test('base64url both ways, as the panel reads it', () => {
        const bytes = new Uint8Array([0, 1, 250, 251, 252, 253, 254, 255]);
        const text = toText(bytes.buffer);
        expect(text).toBe('AAH6-_z9_v8');
        expect(new Uint8Array(toBuffer(text))).toEqual(bytes);
    });

    test('pages in words', () => {
        expect(pageName('files', null)).toBe('My files');
        expect(pageName('files', 'Survie')).toBe('Files');
        expect(pageName('nope', null)).toBe('Panel');
        expect(ago(5)).toBe('5 s');
        expect(ago(125)).toBe('2 min');
    });
});
