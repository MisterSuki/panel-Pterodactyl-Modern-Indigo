import { Alert, Button, Card, ServerContentBlock, http, toast, useCurrentServerUuid, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { SlidersHorizontal } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { getServerResources, serverApi } from '../api';
import { money } from '../format';
import { errorToast, useT } from '../shared';

/** A server bought in the shop: its resources, raised or lowered by its owner and billed monthly. */
export default function ResourcesScreen(_: ScreenComponentProps) {
    const { t, locale } = useT();
    const uuid = useCurrentServerUuid() ?? '';
    const client = useQueryClient();
    const query = useQuery({ queryKey: ['mi-shop', 'resources', uuid], queryFn: () => getServerResources(uuid), enabled: Boolean(uuid) });
    const [values, setValues] = useState<Record<string, number>>({});
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (query.data) setValues(Object.fromEntries(query.data.items.map((item) => [item.key, item.current])));
    }, [query.data]);

    const data = query.data;
    const monthly = useMemo(
        () => (data ? data.items.reduce((sum, item) => sum + Math.max(0, (values[item.key] ?? item.current) - item.billed_from) * item.price_cents, 0) : 0),
        [data, values],
    );
    const changed = data?.items.some((item) => (values[item.key] ?? item.current) !== item.current) ?? false;

    const save = async () => {
        setBusy(true);
        try {
            await http.put(`${serverApi(uuid)}/resources`, { resources: values });
            toast.success(t('ui.server.saved'));
            await client.invalidateQueries({ queryKey: ['mi-shop'] });
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    return (
        <ServerContentBlock title={t('ui.server.title')}>
            {query.isError ? (
                <Alert type='warning'>{t('ui.server.unavailable')}</Alert>
            ) : (
                <Card title={t('ui.server.title')} icon={SlidersHorizontal} loading={!data}>
                    {data && (
                        <div className='mshop:grid mshop:gap-6 mshop:lg:grid-cols-[1fr_16rem]'>
                            <div className='mshop:space-y-4'>
                                <p className='mshop:text-sm mshop:text-muted-foreground'>{t(data.custom ? 'ui.server.intro_custom' : 'ui.server.intro')}</p>
                                {data.items.map((item) => {
                                    const value = values[item.key] ?? item.current;
                                    return (
                                        <label key={item.key} className='mshop:block mshop:space-y-1'>
                                            <span className='mshop:flex mshop:justify-between mshop:text-sm'>
                                                <span className='mshop:font-medium'>{t(`ui.resources.${item.key}`)}</span>
                                                <span>
                                                    {item.key === 'ram' || item.key === 'disk' ? `${value} GB` : item.key === 'cpu' ? t('ui.units.cores', { count: value }) : value}
                                                    {' · '}
                                                    {money(item.price_cents, data.currency, locale)} {t('ui.custom.per_unit')}
                                                </span>
                                            </span>
                                            <input
                                                type='range'
                                                className='mshop:w-full mshop:accent-primary'
                                                min={item.min}
                                                max={item.max}
                                                value={value}
                                                onChange={(event) => setValues({ ...values, [item.key]: Number(event.target.value) })}
                                            />
                                        </label>
                                    );
                                })}
                            </div>
                            <div className='mshop:space-y-3 mshop:self-start mshop:rounded-lg mshop:bg-muted mshop:p-4'>
                                <div className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.custom.monthly')}</div>
                                <div className='mshop:text-3xl mshop:font-bold'>{money(monthly, data.currency, locale)}</div>
                                <p className='mshop:text-xs mshop:text-muted-foreground'>{t('ui.server.prorata')}</p>
                                <Button className='mshop:w-full' disabled={!changed} isLoading={busy} onClick={save}>
                                    {t('ui.server.apply')}
                                </Button>
                            </div>
                        </div>
                    )}
                </Card>
            )}
        </ServerContentBlock>
    );
}
