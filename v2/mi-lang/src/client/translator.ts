/*
 * Shows the panel in the language of the person using it, as public/js/translator.js did on 1.x.
 *
 * Pterodactyl 2 writes its pages in English. For French, a dictionary maps each English text to its translation, and
 * the texts of the page, and of the pages drawn later, are swapped in place. Only whole texts found in the dictionary
 * change, so names and values typed by people are left alone, as are the console, the code editor and form fields.
 * A key that starts with § is a pattern: {0}, {1}… stand for any text, kept as is in the translation.
 *
 * The language is, in this order: the one of the signed-in account, the one a visitor picked, the panel's default.
 */

export type Dictionary = Record<string, string>;

const STORAGE_LANGUAGE = 'pd_lang';
const STORAGE_DICTIONARY = 'mi_lang_dict:';
const SKIPPED_TAGS = new Set(['SCRIPT', 'STYLE', 'TEXTAREA', 'INPUT', 'CODE', 'PRE', 'NOSCRIPT', 'IFRAME', 'SVG']);
const SKIPPED_ANCESTORS = '.xterm, .cm-editor, .CodeMirror, .ace_editor, [contenteditable="true"], [data-no-translate]';
const ATTRIBUTES = ['placeholder', 'title', 'aria-label', 'alt'];
const LANGUAGES = ['en', 'fr'];

interface PanelWindow extends Window {
    PterodactylUser?: { language?: string };
    SiteConfiguration?: { locale?: string };
}

function read(key: string): string | null {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function write(key: string, value: string): void {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        /* private mode or full storage: it is simply not remembered */
    }
}

/** The language the panel shows: the account's, the one a visitor picked, or the panel's default. */
export function currentLanguage(): string {
    const panel = window as PanelWindow;
    const language = panel.PterodactylUser?.language || read(STORAGE_LANGUAGE) || panel.SiteConfiguration?.locale || 'en';

    return LANGUAGES.includes(language) ? language : 'en';
}

/** Picks the language of a visitor who is not signed in, and shows the page in it. */
export function setVisitorLanguage(language: string): void {
    if (LANGUAGES.includes(language)) {
        write(STORAGE_LANGUAGE, language);
        window.location.reload();
    }
}

/** One space between words and none around, whatever the markup did. */
const normalize = (text: string): string => text.replace(/\s+/g, ' ').trim();

interface Pattern {
    test: RegExp;
    replacement: string;
}

/** Turns the § keys into patterns, the longest (most precise) first. */
export function compilePatterns(words: Dictionary): Pattern[] {
    return Object.keys(words)
        .filter((key) => key.startsWith('§'))
        .sort((a, b) => b.replace(/\{\d\}/g, '').length - a.replace(/\{\d\}/g, '').length)
        .map((key) => {
            const source = key
                .slice(1)
                .split(/(\{\d\})/)
                .map((part) => (/^\{\d\}$/.test(part) ? '(.+?)' : part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')))
                .join('');

            return { test: new RegExp(`^${source}$`), replacement: words[key]! };
        });
}

/** Writes a field without an input event: nothing in the form changes, only what is shown. */
function setFieldValue(input: HTMLInputElement, value: string): void {
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (setter) {
        setter.call(input, value);
    } else {
        input.value = value;
    }
}

export class Translator {
    private patterns: Pattern[];

    constructor(private readonly words: Dictionary) {
        this.patterns = compilePatterns(words);
    }

    /** The translation of a text, with the spaces around it kept, or null when there is none. */
    lookup(text: string | null): string | null {
        if (!text) {
            return null;
        }
        const match = /^(\s*)([\s\S]*?)(\s*)$/.exec(text);
        const core = match ? normalize(match[2]!) : '';
        if (!match || core === '' || !/[A-Za-z]/.test(core) || core.startsWith('§')) {
            return null;
        }
        const exact = this.words[core];
        if (typeof exact === 'string' && exact !== '') {
            return match[1] + exact + match[3];
        }
        if (core.length > 300) {
            return null;
        }
        for (const pattern of this.patterns) {
            const found = pattern.test.exec(core);
            if (found) {
                const translated = pattern.replacement.replace(/\{(\d)\}/g, (_, index: string) => {
                    const value = found[Number(index) + 1] ?? '';
                    // A value that is itself a known text is translated too ("Unable to {0} {1}").
                    return this.words[value] ?? value;
                });

                return match[1] + translated + match[3];
            }
        }

        return null;
    }

    private insideSkippedArea(element: Element | null): boolean {
        return !!element && element.closest(SKIPPED_ANCESTORS) !== null;
    }

    private skipped(element: Element | null): boolean {
        return !element || SKIPPED_TAGS.has(element.tagName.toUpperCase()) || this.insideSkippedArea(element);
    }

    translateText(node: Text): void {
        if (this.skipped(node.parentElement)) {
            return;
        }
        const translated = this.lookup(node.nodeValue);
        if (translated !== null && translated !== node.nodeValue) {
            node.nodeValue = translated;
        }
    }

    translateAttributes(element: Element): void {
        if (this.insideSkippedArea(element)) {
            return;
        }
        for (const name of ATTRIBUTES) {
            const value = element.getAttribute(name);
            const translated = this.lookup(value);
            if (translated !== null && translated !== value) {
                element.setAttribute(name, translated);
            }
        }
        if (element instanceof HTMLInputElement && /^(submit|button|reset)$/i.test(element.type)) {
            const label = this.lookup(element.value);
            if (label !== null) {
                element.value = label;
            }
        }
    }

    translateTree(root: Node): void {
        if (root.nodeType === Node.TEXT_NODE) {
            this.translateText(root as Text);

            return;
        }
        if (root.nodeType !== Node.ELEMENT_NODE) {
            return;
        }
        const element = root as Element;
        if (this.insideSkippedArea(element)) {
            return;
        }
        this.translateAttributes(element);
        if (this.skipped(element)) {
            return;
        }
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
            acceptNode: (node) => {
                if (node.nodeType === Node.ELEMENT_NODE && this.skipped(node as Element)) {
                    // Nothing inside is read, but a field can still have a placeholder to translate.
                    this.translateAttributes(node as Element);

                    return NodeFilter.FILTER_REJECT;
                }

                return NodeFilter.FILTER_ACCEPT;
            },
        });
        for (let node = walker.nextNode(); node; node = walker.nextNode()) {
            if (node.nodeType === Node.TEXT_NODE) {
                this.translateText(node as Text);
            } else {
                this.translateAttributes(node as Element);
            }
        }
    }

    /**
     * The value shown in a select of the panel (a combobox: the chosen option is written in its text field), which is a
     * field and so not read with the rest. It is shown translated while the field is not being typed in, and given back
     * as it was the moment it gets the focus, so searching in the list works on the texts the select knows.
     */
    private readonly shownFields = new WeakMap<HTMLInputElement, { original: string; shown: string }>();

    translateFields(root: ParentNode = document): void {
        for (const input of Array.from(root.querySelectorAll<HTMLInputElement>('input[role="combobox"]'))) {
            if (input === document.activeElement || this.insideSkippedArea(input)) {
                continue;
            }
            const known = this.shownFields.get(input);
            // The select wrote another value (an other option, or the same one again in English).
            const original = known && input.value === known.shown ? known.original : input.value;
            const translated = this.lookup(original);
            if (translated === null || translated === original) {
                this.shownFields.delete(input);
                continue;
            }
            this.shownFields.set(input, { original, shown: translated });
            if (input.value !== translated) {
                setFieldValue(input, translated);
            }
        }
    }

    /** Gives a field its own text back before anything reads it for typing. */
    restoreField(input: EventTarget | null): void {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }
        const known = this.shownFields.get(input);
        if (known && input.value === known.shown) {
            setFieldValue(input, known.original);
        }
        this.shownFields.delete(input);
    }

    /** Translates the page now and every change of it from then on. */
    watch(target: Node = document.documentElement): MutationObserver {
        // Before the select reacts to the focus (React listens lower in the page), its value is its own again.
        document.addEventListener('focusin', (event) => this.restoreField(event.target), true);
        document.addEventListener('pointerdown', (event) => this.restoreField(event.target), true);
        window.setInterval(() => this.translateFields(), 300);
        let pending: MutationRecord[] = [];
        let scheduled = false;
        const flush = () => {
            scheduled = false;
            const work = pending;
            pending = [];
            for (const mutation of work) {
                if (mutation.type === 'childList') {
                    mutation.addedNodes.forEach((node) => this.translateTree(node));
                } else if (mutation.type === 'characterData') {
                    this.translateText(mutation.target as Text);
                } else {
                    this.translateAttributes(mutation.target as Element);
                }
            }
        };
        const observer = new MutationObserver((mutations) => {
            pending.push(...mutations);
            if (!scheduled) {
                scheduled = true;
                window.requestAnimationFrame(flush);
            }
        });
        observer.observe(target, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRIBUTES });
        this.translateTree(target);

        return observer;
    }
}

let started = false;

/** Starts the translation of the panel when its language is not English. */
export function startTranslator(load: () => Promise<Dictionary>, version: string): void {
    const language = currentLanguage();
    if (started || language === 'en' || typeof document === 'undefined') {
        return;
    }
    started = true;
    document.documentElement.setAttribute('lang', language);

    // What was loaded last time is used at once, so the page does not show in English first.
    const key = `${STORAGE_DICTIONARY}${language}`;
    const cached = read(key);
    if (cached) {
        try {
            const saved = JSON.parse(cached) as { version: string; words: Dictionary };
            if (saved.version === version) {
                new Translator(saved.words).watch();

                return;
            }
        } catch {
            /* a damaged copy is replaced below */
        }
    }

    void load().then((words) => {
        write(key, JSON.stringify({ version, words }));
        new Translator(words).watch();
    });
}
