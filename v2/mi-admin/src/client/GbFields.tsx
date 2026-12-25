import { useEffect } from 'react';

/**
 * Memory, swap and disk in GB, as on 1.x. The panel keeps them in MiB, but people think in GB: on the forms of a server
 * (create, Build) and of a node (create, Settings), the MiB field is hidden and a GB field stands in its place. Typing
 * in it fills the real field (1 GB = 1024 MiB), so the form of the panel still sends MiB and keeps its own validation.
 * The real value is only rewritten when the GB field is edited: a server with 1500 MiB is not changed by saving.
 */

const FIELD = /(^|[-_:])(memory|swap|disk)$/;
const MARK = 'data-mi-gb';

const setNative = (input: HTMLInputElement, value: string) => {
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    setter?.call(input, value);
    input.dispatchEvent(new Event('input', { bubbles: true }));
};

const labelFor = (id: string): HTMLLabelElement | null =>
    id === '' ? null : (Array.from(document.getElementsByTagName('label')).find((label) => label.htmlFor === id) ?? null);

/** MiB as typed in the real field, as GB for the field shown: up to 3 decimals, -1 (unlimited swap) kept. */
export function toGb(mib: string): string {
    const value = mib.trim().replace(/\s/g, '');
    if (!/^-?\d+(\.\d+)?$/.test(value)) return value;
    const number = Number(value);
    if (number < 0) return '-1';

    return String(Number((number / 1024).toFixed(3)));
}

/** GB typed in the field shown, as MiB for the real field; something that is not a number is passed as typed. */
export function toMib(gb: string): string {
    const value = gb.trim().replace(',', '.');
    if (value === '') return '';
    if (/^-\d+(\.\d+)?$/.test(value)) return '-1';
    if (!/^\d+(\.\d+)?$/.test(value)) return value;

    return String(Math.round(Number(value) * 1024));
}

function hint(mib: string): string {
    const value = mib.trim();
    if (value === '0') return 'Unlimited';
    if (value === '-1') return 'Unlimited';
    if (/^\d+$/.test(value)) return `= ${Number(value).toLocaleString('fr-FR')} MiB`;

    return '';
}

/** Puts a GB field in front of one MiB field. Returns nothing when it was done already. */
export function enhance(real: HTMLInputElement): void {
    if (real.hasAttribute(MARK)) return;
    real.setAttribute(MARK, 'real');

    const shown = document.createElement('input');
    shown.type = 'text';
    shown.inputMode = 'decimal';
    shown.className = real.className;
    shown.setAttribute(MARK, 'shown');
    shown.value = toGb(real.value);
    const note = document.createElement('p');
    note.setAttribute(MARK, 'hint');
    note.style.cssText = 'margin:4px 0 0;font-size:12px;opacity:.7';
    note.textContent = hint(real.value);

    real.style.display = 'none';
    real.after(shown, note);

    // The label points to the field shown, and says GB.
    const label = labelFor(real.id);
    const relabel = () => {
        if (!label) return;
        for (const node of Array.from(label.childNodes)) {
            if (node.nodeType === Node.TEXT_NODE && node.textContent && /MiB|Mio/.test(node.textContent)) {
                node.textContent = node.textContent.replace('MiB', 'GB').replace('Mio', 'Go');
            }
        }
    };
    relabel();
    shown.setAttribute('aria-label', label?.textContent?.trim() || `${real.id} (GB)`);
    label?.addEventListener('click', (event) => {
        event.preventDefault();
        shown.focus();
    });

    let last = real.value;
    shown.addEventListener('input', () => {
        const mib = toMib(shown.value);
        setNative(real, mib);
        last = real.value;
        note.textContent = hint(real.value);
    });
    shown.addEventListener('blur', () => {
        real.dispatchEvent(new FocusEvent('blur', { bubbles: false }));
        real.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    });

    // The form can change the real field by itself (loaded, reset after saving): the GB field follows, unless typed in.
    const follow = window.setInterval(() => {
        if (!real.isConnected) {
            window.clearInterval(follow);
            shown.remove();
            note.remove();
            return;
        }
        relabel();
        shown.className = real.className;
        shown.disabled = real.disabled;
        if (real.value !== last && document.activeElement !== shown) {
            last = real.value;
            shown.value = toGb(real.value);
            note.textContent = hint(real.value);
        }
    }, 400);
}

/** Finds the memory, swap and disk fields of the page (by their id) that are in MiB (by their label). */
export function enhanceAll(root: ParentNode = document): void {
    for (const input of Array.from(root.querySelectorAll<HTMLInputElement>('input[id]'))) {
        if (input.hasAttribute(MARK) || !FIELD.test(input.id)) continue;
        const label = labelFor(input.id);
        if (!label || !/MiB|Mio/.test(label.textContent ?? '')) continue;
        enhance(input);
    }
}

/** Rendered on the forms of servers and nodes: draws nothing, keeps the MiB fields of the page in GB. */
export default function GbFields() {
    useEffect(() => {
        enhanceAll();
        const timer = window.setInterval(() => enhanceAll(), 500);

        return () => window.clearInterval(timer);
    }, []);

    return null;
}
