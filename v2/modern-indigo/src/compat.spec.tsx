import { afterEach, beforeAll, describe, expect, test } from 'vitest';
import views from '@pterodactyl/sdk/views.json';
import { preloadTheme, renderView, type RenderedView } from '@pterodactyl/sdk/testing';
import theme from './theme';

type Entry = { kind: string; fixtures?: string[] };

const catalogue = Object.entries(views as unknown as Record<string, Entry>);
const themes = [theme];
let rendered: RenderedView | undefined;

beforeAll(() => preloadTheme(themes));
afterEach(() => {
    rendered?.unmount();
    rendered = undefined;
});

function render(name: string, fixture: string, layers: unknown[]) {
    return renderView(name as never, { themes: layers, ...(fixture === '(first)' ? {} : { fixture }) } as never);
}

/**
 * Every view of the panel, from every fixture it ships, with Modern Indigo over classic. renderView is strict: a skin
 * or a view of the theme that throws, or a slot of classic that the theme leaves out, fails the test. A view that
 * classic itself cannot draw from a fixture alone (it needs the inputs of the page placing it) is skipped.
 */
describe.each(catalogue)('%s', (name, entry) => {
    test.for(entry.fixtures?.length ? entry.fixtures : ['(first)'])('renders from %s', (fixture, context) => {
        let drawn = 0;
        try {
            const classic = render(name, fixture, []);
            // A dialog draws in a portal, and a view the user may not use draws nothing: the theme does the same.
            drawn = classic.container.childElementCount;
            classic.unmount();
        } catch {
            context.skip();
        }

        rendered = render(name, fixture, themes);
        expect(rendered.container.childElementCount > 0).toBe(drawn > 0);
    });
});
