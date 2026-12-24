import { expect, test } from 'vitest';
import { applyPersonal } from './personal';

test('puts the colour and the background of the person on <html>, and goes back to the site ones', () => {
    const root = document.documentElement;
    root.setAttribute('data-mi-accent', 'blue');
    root.setAttribute('data-mi-background', 'gradient');
    root.setAttribute('data-mi-gradient', 'liquid');

    applyPersonal({ accent: 'pink', mode: 'gradient', gradient: 'sunset', effect: 'aurora', motion: false });
    expect(root.getAttribute('data-mi-accent')).toBe('pink');
    expect(root.getAttribute('data-mi-gradient')).toBe('sunset');
    expect(root.getAttribute('data-mi-motion')).toBe('off');

    applyPersonal({ accent: 'default', mode: 'default', gradient: 'sunset', effect: 'stars', motion: true });
    expect(root.getAttribute('data-mi-accent')).toBe('blue');
    expect(root.getAttribute('data-mi-background')).toBe('gradient');
    expect(root.getAttribute('data-mi-gradient')).toBe('liquid');
    expect(root.hasAttribute('data-mi-motion')).toBe(false);
});
