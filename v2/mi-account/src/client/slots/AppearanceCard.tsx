import { Card, Select, Switch } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Palette } from 'lucide-react';
import { useState } from 'react';
import { APPEARANCE_EVENT, errorToast, getAppearance, keys, saveAppearance, type Appearance } from '../api';

const ACCENTS: [string, string][] = [
    ['blue', '#0a84ff'],
    ['indigo', '#5e5ce6'],
    ['purple', '#bf5af2'],
    ['pink', '#ff375f'],
    ['red', '#ff453a'],
    ['orange', '#ff9f0a'],
    ['green', '#30d158'],
    ['teal', '#30b0c7'],
    ['graphite', '#8e8e93'],
];

const MODES = [
    { value: 'default', label: 'Like the site' },
    { value: 'gradient', label: 'Gradient' },
    { value: 'animated', label: 'Animated effect' },
    { value: 'image', label: 'Picture of the site' },
];

const GRADIENTS = [
    { value: 'liquid', label: 'Liquid' },
    { value: 'midnight', label: 'Midnight' },
    { value: 'ocean', label: 'Ocean' },
    { value: 'sunset', label: 'Sunset' },
    { value: 'forest', label: 'Forest' },
];

const EFFECTS = ['aurora', 'silk', 'plasma', 'waves', 'lines', 'glow', 'beams', 'stars', 'bubbles'].map((value) => ({ value, label: value[0].toUpperCase() + value.slice(1) }));

/** My appearance, on the account page as on 1.x: an accent colour and a background of my own, and the animations off. */
export default function AppearanceCard() {
    const client = useQueryClient();
    const query = useQuery({ queryKey: keys.appearance, queryFn: getAppearance });
    const [busy, setBusy] = useState(false);
    const value = query.data;

    const change = async (values: Partial<Appearance>) => {
        if (!value) return;
        const next = { ...value, ...values };
        client.setQueryData(keys.appearance, next);
        window.dispatchEvent(new CustomEvent(APPEARANCE_EVENT, { detail: next }));
        setBusy(true);
        try {
            const saved = await saveAppearance(values);
            client.setQueryData(keys.appearance, saved);
        } catch (error) {
            errorToast(error);
            client.setQueryData(keys.appearance, value);
            window.dispatchEvent(new CustomEvent(APPEARANCE_EVENT, { detail: value }));
        } finally {
            setBusy(false);
        }
    };

    const swatch = (name: string, colour: string | null, label: string) => (
        <button
            key={name}
            type='button'
            title={label}
            aria-label={label}
            aria-pressed={value?.accent === name}
            disabled={busy}
            onClick={() => void change({ accent: name })}
            className='macc:flex macc:size-8 macc:items-center macc:justify-center macc:rounded-full macc:border macc:border-border macc:text-white macc:transition macc:hover:scale-110'
            style={colour ? { background: colour } : { background: 'conic-gradient(#0a84ff, #bf5af2, #ff375f, #ff9f0a, #30d158, #0a84ff)' }}
        >
            {value?.accent === name && <Check className='macc:size-4' />}
        </button>
    );

    return (
        <Card title='My appearance' icon={Palette} loading={query.isLoading}>
            {value && (
                <div className='macc:space-y-4'>
                    <p className='macc:text-sm macc:text-muted-foreground'>Only for you: the colour and the background of the panel when you are signed in.</p>
                    <div>
                        <div className='macc:mb-2 macc:text-sm macc:font-medium'>Accent colour</div>
                        <div className='macc:flex macc:flex-wrap macc:gap-2'>
                            {swatch('default', null, 'Like the site')}
                            {ACCENTS.map(([name, colour]) => swatch(name, colour, name[0].toUpperCase() + name.slice(1)))}
                        </div>
                    </div>
                    <div className='macc:grid macc:gap-3 macc:sm:grid-cols-2'>
                        <label className='macc:block macc:text-sm'>
                            <span className='macc:mb-1 macc:block macc:font-medium'>Background</span>
                            <Select value={value.mode} onChange={(mode) => void change({ mode: String(mode) })} options={MODES} />
                        </label>
                        {value.mode === 'gradient' && (
                            <label className='macc:block macc:text-sm'>
                                <span className='macc:mb-1 macc:block macc:font-medium'>Gradient</span>
                                <Select value={value.gradient} onChange={(gradient) => void change({ gradient: String(gradient) })} options={GRADIENTS} />
                            </label>
                        )}
                        {value.mode === 'animated' && (
                            <label className='macc:block macc:text-sm'>
                                <span className='macc:mb-1 macc:block macc:font-medium'>Animated effect</span>
                                <Select value={value.effect} onChange={(effect) => void change({ effect: String(effect) })} options={EFFECTS} />
                            </label>
                        )}
                    </div>
                    <Switch
                        checked={value.motion}
                        onChange={(motion) => void change({ motion })}
                        label='Animations'
                        description='Turned off, the animated backgrounds stand still.'
                    />
                </div>
            )}
        </Card>
    );
}
