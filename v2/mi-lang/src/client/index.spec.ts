import { describe, expect, test } from 'vitest';
import extension from './index';
import words from './fr.json';

describe('mi-lang setup', () => {
    test('puts the language choice on the account page and the sign-in page', () => {
        const slots: string[] = [];
        extension.setup({ config: {}, screens: { register: () => undefined }, slots: { register: (name: string) => slots.push(name) } } as never);

        expect(slots.sort()).toEqual(['account.overview.before', 'auth.login.after']);
    });

    test('has the pages of 1.x and of 2.0 in its dictionary', () => {
        const dictionary = words as Record<string, string>;
        expect(dictionary['Servers']).toBe('Serveurs');
        expect(dictionary['Create Backup']).toBe('Créer une sauvegarde');
        expect(dictionary['No servers yet']).toBe("Aucun serveur pour l'instant");
        for (const [key, value] of Object.entries(dictionary)) {
            expect(value.trim(), key).not.toBe('');
            if (key.startsWith('§')) {
                // A pattern keeps every value it is given.
                for (const slot of key.match(/\{\d\}/g) ?? []) expect(value, key).toContain(slot);
            }
        }
    });
});
