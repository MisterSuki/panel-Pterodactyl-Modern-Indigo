import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { NumberField } from '@base-ui/react/number-field';
import { useState } from 'react';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enhanceAll, toGb, toMib } from './GbFields';

let seen: (number | null)[] = [];

function Form({ start, label = 'Memory (MiB)', id = 'memory' }: { start: number; label?: string; id?: string }) {
    const [value, setValue] = useState<number | null>(start);
    seen.push(value);

    return (
        <div>
            <label htmlFor={id}>{label}</label>
            <NumberField.Root value={value} onValueChange={setValue} format={{ useGrouping: false }}>
                <NumberField.Input id={id} />
            </NumberField.Root>
            <output data-testid='state'>{String(value)}</output>
        </div>
    );
}

afterEach(() => {
    cleanup();
    seen = [];
    vi.useRealTimers();
});

describe('GB fields', () => {
    test('converts both ways, rounding to whole MiB and keeping -1', () => {
        expect(toGb('2048')).toBe('2');
        expect(toGb('1500')).toBe('1.465');
        expect(toGb('0')).toBe('0');
        expect(toGb('-1')).toBe('-1');
        expect(toMib('2')).toBe('2048');
        expect(toMib('1,5')).toBe('1536');
        expect(toMib('-1')).toBe('-1');
        expect(toMib('')).toBe('');
    });

    test('shows the MiB field of the panel in GB, and typing GB gives MiB to the form', () => {
        render(<Form start={4096} />);
        enhanceAll();

        const shown = document.querySelector('[data-mi-gb="shown"]') as HTMLInputElement;
        expect(shown.value).toBe('4');
        expect(shown.getAttribute('aria-label')).toBe('Memory (GB)');
        expect((document.getElementById('memory') as HTMLInputElement).style.display).toBe('none');

        act(() => {
            fireEvent.input(shown, { target: { value: '6' } });
        });
        fireEvent.blur(shown);
        expect(screen.getByTestId('state').textContent).toBe('6144');
        expect(document.querySelector('[data-mi-gb="hint"]')?.textContent).toContain('6');
    });

    test('a value the form sets by itself is shown in GB', () => {
        vi.useFakeTimers();
        render(<Form start={1024} />);
        enhanceAll();
        const real = document.getElementById('memory') as HTMLInputElement;
        const shown = document.querySelector('[data-mi-gb="shown"]') as HTMLInputElement;
        expect(shown.value).toBe('1');
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(real, '3072');
        act(() => {
            vi.advanceTimersByTime(500);
        });
        expect(shown.value).toBe('3');
    });

    test('leaves the other fields alone (upload size, CPU, a label in MB)', () => {
        render(
            <>
                <Form start={100} id='upload_size' label='Upload Size Limit (MiB)' />
                <Form start={100} id='cpu' label='CPU Limit (%)' />
            </>
        );
        enhanceAll();
        expect(document.querySelectorAll('[data-mi-gb="shown"]').length).toBe(0);
    });
});
