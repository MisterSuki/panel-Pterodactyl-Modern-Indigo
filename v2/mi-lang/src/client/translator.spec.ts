import { afterEach, describe, expect, test } from 'vitest';
import { Translator, compilePatterns } from './translator';

const words = {
    Servers: 'Serveurs',
    'Create Backup': 'Créer une sauvegarde',
    Search: 'Rechercher',
    create: 'créer',
    '§{0} servers': '{0} serveurs',
    '§Unable to {0} {1}': 'Impossible de {0} {1}',
    '§{0} of {1} backups have been created for this server.': '{0} sur {1} sauvegardes ont été créées pour ce serveur.',
};

afterEach(() => {
    document.body.innerHTML = '';
});

describe('lookup', () => {
    const translator = new Translator(words);

    test('translates whole texts and keeps the spaces around them', () => {
        expect(translator.lookup('Servers')).toBe('Serveurs');
        expect(translator.lookup('  Create   Backup ')).toBe('  Créer une sauvegarde ');
    });

    test('fills patterns with the values of the page', () => {
        expect(translator.lookup('3 servers')).toBe('3 serveurs');
        expect(translator.lookup('2 of 5 backups have been created for this server.')).toBe('2 sur 5 sauvegardes ont été créées pour ce serveur.');
        expect(translator.lookup('Unable to create backup')).toBe('Impossible de créer backup');
    });

    test('leaves alone what it does not know, numbers and the keys of patterns', () => {
        expect(translator.lookup('My survival world')).toBeNull();
        expect(translator.lookup('42')).toBeNull();
        expect(translator.lookup('§{0} servers')).toBeNull();
    });

    test('tries the most precise pattern first', () => {
        const patterns = compilePatterns(words);
        expect(patterns[0]!.test.source).toContain('backups');
    });
});

describe('the page', () => {
    test('translates texts and attributes, but not the console, the editor or fields', async () => {
        document.body.innerHTML = `
            <h1>Servers</h1>
            <input placeholder="Search" value="Servers">
            <div class="xterm">Servers</div>
            <div data-no-translate>Servers</div>
            <button title="Search">Create Backup</button>`;
        new Translator(words).watch(document.body);

        expect(document.querySelector('h1')!.textContent).toBe('Serveurs');
        expect(document.querySelector('input')!.getAttribute('placeholder')).toBe('Rechercher');
        expect(document.querySelector('input')!.value).toBe('Servers');
        expect(document.querySelector('.xterm')!.textContent).toBe('Servers');
        expect(document.querySelector('[data-no-translate]')!.textContent).toBe('Servers');
        expect(document.querySelector('button')!.textContent).toBe('Créer une sauvegarde');
        expect(document.querySelector('button')!.getAttribute('title')).toBe('Rechercher');
    });

    test('translates what React draws later', async () => {
        new Translator(words).watch(document.body);
        const later = document.createElement('p');
        later.textContent = '7 servers';
        document.body.append(later);
        await new Promise((resolve) => setTimeout(resolve, 50));

        expect(later.textContent).toBe('7 serveurs');
    });
});
