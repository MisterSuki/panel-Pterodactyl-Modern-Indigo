import { Button, Card, Input, PageContentBlock, Select, Switch, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Server, SlidersHorizontal } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ADMIN, type ResourceKey } from '../api';
import { parseCents } from '../format';
import { errorToast, useT } from '../shared';
import { Field, SimpleTable, cell, useLookups } from './common';

interface Settings {
    enabled: boolean;
    due_days: number;
    items: { key: ResourceKey; price_cents: number; max: number; cmin: number; cmax: number }[];
    custom: { enabled: boolean; max_per_user: number; eggs: number[]; locations: number[] };
}

interface Row {
    key: ResourceKey;
    price: string;
    max: string;
    cmin: string;
    cmax: string;
}

/** The price of each resource a client can add, and the servers clients build themselves. */
export default function ResourcesAdminScreen(_: ScreenComponentProps) {
    const { t } = useT();
    const client = useQueryClient();
    const lookups = useLookups();
    const query = useQuery({ queryKey: ['mi-shop', 'admin', 'resources'], queryFn: async (): Promise<Settings> => (await http.get(`${ADMIN}/resources`)).data });
    const [enabled, setEnabled] = useState(false);
    const [dueDays, setDueDays] = useState('7');
    const [rows, setRows] = useState<Row[]>([]);
    const [custom, setCustom] = useState({ enabled: false, max_per_user: '0', eggs: [] as number[], locations: [] as number[] });
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const data = query.data;
        if (!data) return;
        setEnabled(data.enabled);
        setDueDays(String(data.due_days));
        setRows(data.items.map((item) => ({ key: item.key, price: String(item.price_cents / 100), max: String(item.max), cmin: String(item.cmin), cmax: String(item.cmax) })));
        setCustom({ enabled: data.custom.enabled, max_per_user: String(data.custom.max_per_user), eggs: data.custom.eggs, locations: data.custom.locations });
    }, [query.data]);

    const setRow = (key: ResourceKey, patch: Partial<Row>) => setRows(rows.map((row) => (row.key === key ? { ...row, ...patch } : row)));
    const int = (value: string) => Math.max(0, Number.parseInt(value, 10) || 0);

    const save = async () => {
        setBusy(true);
        try {
            await http.put(`${ADMIN}/resources`, {
                enabled,
                due_days: int(dueDays) || 7,
                items: rows.map((row) => ({ key: row.key, price_cents: Math.max(0, parseCents(row.price) ?? 0), max: int(row.max), cmin: int(row.cmin), cmax: int(row.cmax) })),
                custom: { enabled: custom.enabled, max_per_user: int(custom.max_per_user), eggs: custom.eggs, locations: custom.locations },
            });
            toast.success(t('ui.admin.saved'));
            await client.invalidateQueries({ queryKey: ['mi-shop'] });
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const currency = lookups.data?.currency ?? 'EUR';

    return (
        <PageContentBlock title={t('ui.admin.resources_page')}>
            <div className='mshop:space-y-6'>
                <Card title={t('ui.resources_admin.prices')} icon={SlidersHorizontal} loading={query.isLoading}>
                    <div className='mshop:space-y-4'>
                        <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.resources_admin.intro')}</p>
                        <div className='mshop:flex mshop:flex-wrap mshop:items-end mshop:gap-6'>
                            <Switch checked={enabled} onChange={setEnabled} label={t('ui.resources_admin.enabled')} />
                            <div className='mshop:w-48'>
                                <Field label={t('ui.resources_admin.due_days')}>
                                    <Input inputMode='numeric' value={dueDays} onChange={(event) => setDueDays(event.target.value)} />
                                </Field>
                            </div>
                        </div>
                        <SimpleTable
                            head={[
                                t('ui.resources_admin.resource'),
                                t('ui.resources_admin.price', { currency }),
                                t('ui.resources_admin.max_extra'),
                                t('ui.resources_admin.custom_min'),
                                t('ui.resources_admin.custom_max'),
                            ]}
                        >
                            {rows.map((row) => (
                                <tr key={row.key}>
                                    <td className={cell}>
                                        {t(`ui.resources.${row.key}`)}
                                        <div className='mshop:text-xs mshop:text-muted-foreground'>{t(`ui.resources_admin.unit_${row.key}`)}</div>
                                    </td>
                                    {(['price', 'max', 'cmin', 'cmax'] as const).map((field) => (
                                        <td key={field} className={cell}>
                                            <Input
                                                className='mshop:w-24'
                                                inputMode={field === 'price' ? 'decimal' : 'numeric'}
                                                aria-label={`${row.key} ${field}`}
                                                value={row[field]}
                                                onChange={(event) => setRow(row.key, { [field]: event.target.value })}
                                            />
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </SimpleTable>
                    </div>
                </Card>
                <Card title={t('ui.resources_admin.custom')} icon={Server}>
                    <div className='mshop:space-y-4'>
                        <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.resources_admin.custom_intro')}</p>
                        <Switch checked={custom.enabled} onChange={(value) => setCustom({ ...custom, enabled: value })} label={t('ui.resources_admin.custom_enabled')} />
                        <Field label={t('ui.resources_admin.custom_eggs')}>
                            <Select
                                multiple
                                value={custom.eggs}
                                onChange={(value) => setCustom({ ...custom, eggs: value.map(Number) })}
                                options={(lookups.data?.eggs ?? []).map((egg) => ({ value: egg.id, label: egg.name }))}
                            />
                        </Field>
                        <Field label={t('ui.resources_admin.custom_locations')} hint={t('ui.resources_admin.custom_locations_hint')}>
                            <Select
                                multiple
                                value={custom.locations}
                                onChange={(value) => setCustom({ ...custom, locations: value.map(Number) })}
                                options={(lookups.data?.locations ?? []).map((item) => ({ value: item.id, label: item.name }))}
                            />
                        </Field>
                        <div className='mshop:w-48'>
                            <Field label={t('ui.resources_admin.max_per_user')} hint={t('ui.resources_admin.max_per_user_hint')}>
                                <Input inputMode='numeric' value={custom.max_per_user} onChange={(event) => setCustom({ ...custom, max_per_user: event.target.value })} />
                            </Field>
                        </div>
                    </div>
                </Card>
                <div className='mshop:flex mshop:justify-end'>
                    <Button isLoading={busy} onClick={save}>
                        {t('ui.admin.save')}
                    </Button>
                </div>
            </div>
        </PageContentBlock>
    );
}
