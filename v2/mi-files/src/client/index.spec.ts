import { describe, expect, test } from 'vitest';
import { targets, within } from './api';
import extension from './index';

describe('mi-files', () => {
    test('registers the screens of the manifest', () => {
        const screens: string[] = [];
        extension.setup({ config: {}, screens: { register: (id: string) => screens.push(id) }, slots: { register: () => undefined } } as never);
        expect(screens.sort()).toEqual(['admin-files', 'files']);
    });

    test('offers the formats of the panel, without the one the file already has', () => {
        expect(targets('image/png', true)).toEqual(['jpg', 'webp', 'gif']);
        expect(targets('video/mp4', true)).toEqual(['webm', 'gif', 'mp3']);
        expect(targets('audio/x-wav', true)).toEqual(['mp3', 'ogg', 'm4a', 'flac']);
        expect(targets('application/pdf', true)).toEqual([]);
        expect(targets('image/png', false)).toEqual([]);
    });

    test('a folder is within its parents only', () => {
        expect(within('A/B', 'A')).toBe(true);
        expect(within('AB', 'A')).toBe(false);
        expect(within('A', '')).toBe(true);
    });
});
