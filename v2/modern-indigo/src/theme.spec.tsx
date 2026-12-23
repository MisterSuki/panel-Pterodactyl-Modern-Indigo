import { afterEach, beforeAll, expect, test } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { Button, Card } from '@pterodactyl/sdk';
import { preloadTheme, renderView, renderWithTheme, type RenderedView } from '@pterodactyl/sdk/testing';
import theme from './theme';

const themes = [theme];
let rendered: RenderedView | undefined;

beforeAll(() => preloadTheme(themes));
afterEach(() => rendered?.unmount());

test('puts the person, the links and the page in the sidebar shell', () => {
    rendered = renderView('layout.app', { themes, fixture: 'admin' });

    const nav = screen.getByRole('navigation', { name: 'Main' });
    expect(nav.closest('aside')).not.toBeNull();
    expect(nav.textContent).toContain('Admin');
    expect(screen.getByText('Administrator')).not.toBeNull();
    expect(rendered.container.querySelector('[data-mi-layout] main#main')).not.toBeNull();
});

test('opens the sidebar as a drawer from the menu button', () => {
    rendered = renderView('layout.app', { themes, fixture: 'user' });

    const menu = screen.getByRole('button', { name: 'Menu' });
    fireEvent.click(menu);

    expect(menu.getAttribute('aria-expanded')).toBe('true');
    expect(screen.getByText('Member')).not.toBeNull();
});

test('offers the scheme switch only when the panel gives one', () => {
    rendered = renderView('layout.app', { themes, fixture: 'user' });
    expect(screen.queryByRole('button', { name: 'Use the light scheme' })).toBeNull();

    rendered = renderView('layout.app', { themes, fixture: 'schemes' });
    expect(screen.getByRole('button', { name: 'Use the light scheme' })).not.toBeNull();
});

test('shows the logo of the panel and keeps the class the panel gives', () => {
    rendered = renderView('layout.app', { themes, fixture: 'logo', className: 'probe-class' });

    expect(rendered.container.querySelector('aside img')).not.toBeNull();
    expect(rendered.container.querySelector('[data-mi-layout]')?.className).toContain('probe-class');
});

test('draws the server navigation, its state and its slots in the sidebar', () => {
    rendered = renderView('layout.app', {
        themes,
        fixture: 'serverArea',
        slots: { 'server.navigation.after': ({ data }) => <span>Mods for {data.attributes.name}</span> },
    });

    const nav = screen.getByRole('navigation', { name: 'Server' }).textContent;
    expect(nav).toContain('Survival');
    expect(nav).toContain('running');
    expect(nav).toContain('Mods for Survival');
});

test('keeps the slots of the account and admin navigation', () => {
    const probe = () => <span>probe</span>;

    rendered = renderView('layout.app', { themes, fixture: 'accountArea', slots: { 'account.navigation.before': probe } });
    expect(screen.getByRole('navigation', { name: 'Account' }).textContent).toContain('probe');

    rendered = renderView('layout.app', { themes, fixture: 'adminArea', slots: { 'panel.navigation.after': probe } });
    expect(screen.getByRole('navigation', { name: 'Administration' }).textContent).toContain('probe');
});

test('leaves only the page to the area layouts', () => {
    rendered = renderView('layout.server', { themes, fixture: 'owner' });

    expect(screen.queryByRole('navigation')).toBeNull();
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
