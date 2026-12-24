import { Alert, Badge, Button, Card, Input, PageContentBlock, Select, Switch, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { WandSparkles } from 'lucide-react';
import { useState } from 'react';
import { shopBase } from '../api';
import { money, parseCents, size } from '../format';
import { errorToast, useT } from '../shared';
import { Field, SimpleTable, cell, useLookups } from './common';

interface PlanRow {
    egg_id: number;
    offer: string;
    category: string;
    memory: number;
    disk: number;
    cpu: number;
    databases: number;
    backups: number;
    ports: number;
    price_cents: number;
    featured: boolean;
    exists: boolean;
}

/** Makes 3 or 4 offers for each chosen game in one go, shown first and made only once confirmed. */
export default function GeneratorScreen(_: ScreenComponentProps) {
    const { t, locale } = useT();
    const client = useQueryClient();
    const lookups = useLookups();
    const [eggs, setEggs] = useState<number[]>([]);
    const [locationId, setLocationId] = useState<number | null>(null);
    const [tiers, setTiers] = useState(4);
    const [perGb, setPerGb] = useState('2');
    const [minimum, setMinimum] = useState('2.99');
    const [days, setDays] = useState('30');
    const [categories, setCategories] = useState(true);
    const [enable, setEnable] = useState(false);
    const [plan, setPlan] = useState<PlanRow[] | null>(null);
    const [busy, setBusy] = useState(false);

    const data = lookups.data;
    const location = locationId ?? data?.locations[0]?.id ?? null;
    const usable = data?.eggs.filter((egg) => egg.required.length === 0) ?? [];
    const skipped = data?.eggs.filter((egg) => egg.required.length > 0) ?? [];

    const run = async (confirm: boolean) => {
        setBusy(true);
        try {
            const { data: result } = await http.post(`${shopBase()}/generate`, {
                eggs,
                location_id: location,
                tiers,
                price_per_gb_cents: parseCents(perGb),
                minimum_cents: parseCents(minimum),
                duration_days: Number.parseInt(days, 10),
                categories,
                enable,
                confirm,
            });
            if (confirm) {
                toast.success(t('ui.generator.made', { made: result.made, skipped: result.skipped }));
                setPlan(null);
                await client.invalidateQueries({ queryKey: ['mi-shop', 'admin'] });
            } else {
                setPlan(result.plan);
            }
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    return (
        <PageContentBlock title={t('ui.admin.generator')}>
            <div className='mshop:space-y-6'>
                <Card title={t('ui.admin.generator')} icon={WandSparkles} loading={lookups.isLoading}>
                    {data && (
                        <div className='mshop:space-y-4'>
                            <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.generator.intro')}</p>
                            <Field label={t('ui.generator.games')}>
                                <Select multiple value={eggs} onChange={(value) => setEggs(value.map(Number))} options={usable.map((egg) => ({ value: egg.id, label: egg.offers > 0 ? `${egg.name} (${egg.offers})` : egg.name }))} />
                            </Field>
                            {skipped.length > 0 && <Alert type='info'>{t('ui.generator.skipped', { names: skipped.map((egg) => egg.name).join(', ') })}</Alert>}
                            <div className='mshop:grid mshop:gap-3 mshop:sm:grid-cols-3'>
                                <Field label={t('ui.admin.location')}>
                                    <Select value={location} onChange={(value) => setLocationId(Number(value))} options={data.locations.map((item) => ({ value: item.id, label: item.name }))} />
                                </Field>
                                <Field label={t('ui.generator.tiers')}>
                                    <Select value={tiers} onChange={(value) => setTiers(Number(value))} options={[{ value: 3, label: '3' }, { value: 4, label: '4' }]} />
                                </Field>
                                <Field label={t('ui.admin.duration')}>
                                    <Input inputMode='numeric' value={days} onChange={(event) => setDays(event.target.value)} />
                                </Field>
                                <Field label={t('ui.generator.per_gb', { currency: data.currency })}>
                                    <Input inputMode='decimal' value={perGb} onChange={(event) => setPerGb(event.target.value)} />
                                </Field>
                                <Field label={t('ui.generator.minimum', { currency: data.currency })}>
                                    <Input inputMode='decimal' value={minimum} onChange={(event) => setMinimum(event.target.value)} />
                                </Field>
                            </div>
                            <div className='mshop:flex mshop:flex-wrap mshop:gap-6'>
                                <Switch checked={categories} onChange={setCategories} label={t('ui.generator.categories')} />
                                <Switch checked={enable} onChange={setEnable} label={t('ui.generator.enable')} />
                            </div>
                            <Button isLoading={busy && plan === null} disabled={eggs.length === 0 || location === null} onClick={() => run(false)}>
                                {t('ui.generator.preview')}
                            </Button>
                        </div>
                    )}
                </Card>
                {plan && data && (
                    <Card
                        title={t('ui.generator.plan', { count: plan.filter((row) => !row.exists).length })}
                        actions={
                            <Button isLoading={busy} disabled={plan.every((row) => row.exists)} onClick={() => run(true)}>
                                {t('ui.generator.confirm')}
                            </Button>
                        }
                    >
                        <SimpleTable head={[t('ui.admin.name'), t('ui.admin.category'), t('ui.admin.resources'), t('ui.admin.price'), '']}>
                            {plan.map((row, index) => (
                                <tr key={index} className={row.exists ? 'mshop:opacity-50' : undefined}>
                                    <td className={cell}>{row.offer}</td>
                                    <td className={cell}>{categories ? row.category : '—'}</td>
                                    <td className={cell}>
                                        {size(row.memory)} · {size(row.disk)} · {row.cpu}%
                                    </td>
                                    <td className={cell}>{money(row.price_cents, data.currency, locale)}</td>
                                    <td className={cell}>
                                        {row.exists ? (
                                            <Badge tone='neutral' size='sm'>
                                                {t('ui.generator.exists')}
                                            </Badge>
                                        ) : (
                                            row.featured && (
                                                <Badge tone='accent' size='sm'>
                                                    {t('ui.offers.popular')}
                                                </Badge>
                                            )
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </SimpleTable>
                    </Card>
                )}
            </div>
        </PageContentBlock>
    );
}
