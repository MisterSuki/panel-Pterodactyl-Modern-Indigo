import { Select } from '@pterodactyl/sdk';
import { cleanup, render } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, expect, test } from 'vitest';
import { Translator } from './translator';

const OPTIONS = [
    { value: '24h', label: 'Every day' },
    { value: '7d', label: 'Every week' },
];

function Frequency() {
    const [value, setValue] = useState('24h');

    return <Select id='frequency' value={value} onChange={(next) => setValue(String(next))} options={OPTIONS} />;
}

function Fixed({ value }: { value: string }) {
    return <Select id='frequency' value={value} onChange={() => undefined} options={OPTIONS} />;
}

afterEach(() => cleanup());

test('the value shown in a select of the panel is translated, and given back to the select when it is used', async () => {
    const translator = new Translator({ 'Every day': 'Tous les jours', 'Every week': 'Toutes les semaines' });
    const { rerender } = render(<Fixed value='24h' />);
    const input = document.querySelector<HTMLInputElement>('input[role="combobox"]')!;
    expect(input.value).toBe('Every day');

    translator.translateFields();
    expect(input.value).toBe('Tous les jours');
    // Clicked: the select gets its own text back first, so searching in its list works.
    translator.restoreField(input);
    expect(input.value).toBe('Every day');

    // Another option set by the form: shown translated in turn.
    translator.translateFields();
    rerender(<Fixed value='7d' />);
    expect(input.value).toBe('Every week');
    translator.translateFields();
    expect(input.value).toBe('Toutes les semaines');
});

test('a field being typed in is left alone', () => {
    const translator = new Translator({ 'Every day': 'Tous les jours' });
    render(<Frequency />);
    const input = document.querySelector<HTMLInputElement>('input[role="combobox"]')!;
    input.focus();
    translator.translateFields();
    expect(input.value).toBe('Every day');
});
