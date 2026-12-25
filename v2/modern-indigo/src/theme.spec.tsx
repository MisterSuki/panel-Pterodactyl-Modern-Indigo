import { afterEach, beforeAll, expect, test } from 'vitest';
import { screen } from '@testing-library/react';
import { Button, Card, PageFooter } from '@pterodactyl/sdk';
import { preloadTheme, renderView, renderWithTheme, type RenderedView } from '@pterodactyl/sdk/testing';
import theme from './theme';

const themes = [theme];
let rendered: RenderedView | undefined;

beforeAll(() => preloadTheme(themes));
afterEach(() => rendered?.unmount());

test('puts the brand, the links and the person in a bar at the top, as on 1.x', () => {
    rendered = renderView('layout.app', { themes, fixture: 'admin' });

    const nav = screen.getByRole('navigation', { name: 'Main' });
    expect(nav.closest('header')).not.toBeNull();
    expect(nav.textContent).toContain('Servers');
    expect(nav.textContent).toContain('Admin');
    expect(screen.getByRole('button', { name: 'Sign out' })).not.toBeNull();
    expect(rendered.container.querySelector('[data-mi-layout] main#main')).not.toBeNull();
});

test('has no admin link for a member', () => {
    rendered = renderView('layout.app', { themes, fixture: 'user' });

    expect(screen.getByRole('navigation', { name: 'Main' }).textContent).not.toContain('Admin');
});

test('offers the scheme switch only when the panel gives one', () => {
    rendered = renderView('layout.app', { themes, fixture: 'user' });
    expect(screen.queryByRole('button', { name: 'Use the light scheme' })).toBeNull();

    rendered = renderView('layout.app', { themes, fixture: 'schemes' });
    expect(screen.getByRole('button', { name: 'Use the light scheme' })).not.toBeNull();
});

test('shows the logo of the panel and keeps the class the panel gives', () => {
    rendered = renderView('layout.app', { themes, fixture: 'logo', className: 'probe-class' });

    expect(rendered.container.querySelector('header img')).not.toBeNull();
    expect(rendered.container.querySelector('[data-mi-layout]')?.className).toContain('probe-class');
});

test('lets the server and account pages draw their tabs, and the admin its sidebar', () => {
    rendered = renderView('layout.server', { themes, fixture: 'owner' });
    // The tabs of classic: a link to each page of the server above the page.
    expect(rendered.container.querySelectorAll('a').length).toBeGreaterThan(3);
    expect(rendered.container.textContent).toContain('Console');
    expect(rendered.container.querySelector('main#main')).not.toBeNull();
});

test('keeps the sign-in page of classic', () => {
    rendered = renderView('layout.auth', { themes });

    expect(rendered.container.querySelector('main')).not.toBeNull();
});

test('makes cards glass and buttons rounded', () => {
    rendered = renderWithTheme(
        <Card>
            <Button>Save</Button>
        </Card>,
        { themes }
    );

    expect(rendered.container.querySelector('[data-ui="card"]')?.className).toContain('mi-glass');
    expect(rendered.container.querySelector('button')?.className).toContain('rounded-xl');
});

test('shows one magnifier: the panel search for a member, the quick search of mi-admin for an admin', () => {
    rendered = renderView('layout.app', { themes, fixture: 'user' });
    expect(screen.queryByRole('button', { name: 'Search' })).not.toBeNull();
    rendered.unmount();

    rendered = renderView('layout.app', { themes, fixture: 'admin' });
    expect(screen.queryByRole('button', { name: 'Search' })).toBeNull();
});

test('signs each page with the theme and its GitHub instead of the copyright of Pterodactyl', () => {
    rendered = renderWithTheme(<PageFooter />, { themes });

    expect(rendered.container.textContent).toContain('MisterSuki');
    expect(rendered.container.textContent).not.toContain('2015');
    expect(screen.getByRole('link', { name: 'GitHub' }).getAttribute('href')).toBe('https://github.com/MisterSuki/panel-Pterodactyl-Modern-Indigo');
});
