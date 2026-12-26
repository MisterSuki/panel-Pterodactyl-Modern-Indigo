import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, test, vi } from 'vitest';

let state = 'running';
vi.mock('@pterodactyl/sdk', async (original) => ({
    ...(await original<typeof import('@pterodactyl/sdk')>()),
    useServerResources: () => ({ data: state }),
    useExtensionTranslation: () => ({ t: (key: string) => key, locale: 'en' }),
}));

const { PreviewCard } = await import('./Website');

afterEach(() => {
    cleanup();
    state = 'running';
});

describe('the preview of the site', () => {
    test('shows the site in the page when it runs', () => {
        render(<PreviewCard url='http://203.0.113.42:25570' temporary={null} uuid='abc' />);
        expect(document.querySelector('iframe')?.getAttribute('src')).toMatch(/^http:\/\/203\.0\.113\.42:25570\/\?preview=\d+$/);
        expect(screen.getByText('ui.web.preview_open')).toBeTruthy();
    });

    test('asks to start the site when it is stopped', () => {
        state = 'offline';
        render(<PreviewCard url='https://monsite.fr' temporary={null} uuid='abc' />);
        expect(document.querySelector('iframe')).toBeNull();
        expect(screen.getByText('ui.web.preview_stopped')).toBeTruthy();
    });

    test('opens an HTTP site in a tab when the panel is in HTTPS', () => {
        const location = window.location;
        Object.defineProperty(window, 'location', { configurable: true, value: { ...location, protocol: 'https:' } });
        try {
            render(<PreviewCard url={null} temporary='http://203.0.113.42:25570' uuid='abc' />);
            expect(document.querySelector('iframe')).toBeNull();
            expect(screen.getByText('ui.web.preview_http')).toBeTruthy();
        } finally {
            Object.defineProperty(window, 'location', { configurable: true, value: location });
        }
    });

    test('shows nothing without an address', () => {
        const { container } = render(<PreviewCard url={null} temporary={null} uuid='abc' />);
        expect(container.innerHTML).toBe('');
    });
});
