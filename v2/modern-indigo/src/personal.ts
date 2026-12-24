import { http } from '@pterodactyl/sdk';
import { useEffect, useSyncExternalStore } from 'react';

/**
 * The look the person who is signed in chose for themselves on their account page (mi-account), as on 1.x: an accent
 * colour and a background that replace the ones of the site, "default" keeping them, and the animations turned off.
 * Without mi-account there is nothing to read, and the site's look stays.
 */
export interface Personal {
    accent: string;
    mode: string;
    gradient: string;
    effect: string;
    motion: boolean;
}

export const PERSONAL_EVENT = 'mi:appearance';

const URL = '/api/client/extensions/mi-account/appearance';

// The attributes of <html> the site's settings wrote, kept to go back to them.
const ATTRIBUTES = { accent: 'data-mi-accent', mode: 'data-mi-background', gradient: 'data-mi-gradient', effect: 'data-mi-effect' } as const;

let current: Personal | null = null;
let loading = false;
const site: Partial<Record<keyof typeof ATTRIBUTES, string | null>> = {};
const listeners = new Set<() => void>();

const set = (name: string, value: string | null) => {
    const root = document.documentElement;
    if (value === null) {
        if (root.hasAttribute(name)) root.removeAttribute(name);
    } else if (root.getAttribute(name) !== value) {
        root.setAttribute(name, value);
    }
};

/** Writes the choice on <html>, where the stylesheet of the theme reads the accent and the gradient. */
export function applyPersonal(value: Personal | null): void {
    if (typeof document === 'undefined') return;
    for (const key of Object.keys(ATTRIBUTES) as (keyof typeof ATTRIBUTES)[]) {
        if (!(key in site)) site[key] = document.documentElement.getAttribute(ATTRIBUTES[key]);
    }
    const own = value !== null && value.mode !== 'default';
    set(ATTRIBUTES.accent, value !== null && value.accent !== 'default' ? value.accent : (site.accent ?? null));
    set(ATTRIBUTES.mode, own ? value.mode : (site.mode ?? null));
    set(ATTRIBUTES.gradient, own ? value.gradient : (site.gradient ?? null));
    set(ATTRIBUTES.effect, own ? value.effect : (site.effect ?? null));
    set('data-mi-motion', value !== null && !value.motion ? 'off' : null);
}

const publish = (value: Personal | null) => {
    current = value;
    applyPersonal(value);
    listeners.forEach((listener) => listener());
};

const subscribe = (listener: () => void) => {
    listeners.add(listener);
    return () => listeners.delete(listener);
};

/** The person's choice, null until it is read (or with no mi-account). */
export function usePersonal(): Personal | null {
    return useSyncExternalStore(subscribe, () => current, () => null);
}

/** Read once in the frame of the signed-in pages, then kept up to date by the account page. */
export function useLoadPersonal(): void {
    useEffect(() => {
        const onChange = (event: Event) => publish((event as CustomEvent<Personal>).detail ?? null);
        window.addEventListener(PERSONAL_EVENT, onChange);
        if (current === null && !loading) {
            loading = true;
            http.get(URL)
                .then((response) => {
                    const value = response.data?.appearance;
                    if (value && typeof value === 'object') publish(value as Personal);
                })
                .catch(() => undefined)
                .finally(() => {
                    loading = false;
                });
        }

        return () => window.removeEventListener(PERSONAL_EVENT, onChange);
    }, []);
}
