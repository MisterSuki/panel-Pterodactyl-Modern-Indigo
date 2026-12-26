import { describe, expect, test } from 'vitest';
import type { NavItem } from '@pterodactyl/sdk/theme';
import { serverTabs } from './ServerLayout';

const item = (id: string, extensionId?: string): NavItem => ({ id, label: id, destination: { to: '/' } as never, icon: null, group: null, order: 0, exact: false, extensionId });

const ITEMS = [
    item('index'),
    item('files'),
    item('databases'),
    item('schedules'),
    item('users'),
    item('backups'),
    item('network'),
    item('startup'),
    item('settings'),
    item('activity'),
    item('statistics', 'mi-game'),
    item('subdomains', 'mi-web'),
    item('website', 'mi-web'),
    item('mail', 'mi-web'),
    item('alerts', 'mi-notify'),
];
const ids = (items: NavItem[]) => items.map((entry) => (entry.extensionId ? `${entry.extensionId}:${entry.id}` : entry.id));

describe('the tabs of a server', () => {
    test('a game server keeps every tab, in the order of the panel', () => {
        expect(ids(serverTabs(ITEMS, ['eula']))).toEqual(ids(ITEMS));
        expect(ids(serverTabs(ITEMS, null))).toEqual(ids(ITEMS));
    });

    test('a website has the tabs of 1.x: Website and Email after the console, no schedules, network or activity', () => {
        expect(ids(serverTabs(ITEMS, ['web']))).toEqual([
            'index',
            'mi-web:website',
            'mi-web:mail',
            'files',
            'databases',
            'users',
            'backups',
            'startup',
            'settings',
            'mi-notify:alerts',
        ]);
    });
});
