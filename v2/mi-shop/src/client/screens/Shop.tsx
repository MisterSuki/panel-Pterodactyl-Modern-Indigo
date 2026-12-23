import {
    Alert,
    Badge,
    Button,
    Card,
    Dialog,
    Input,
    PageContentBlock,
    Select,
    Stat,
    cn,
    http,
    toast,
    usePanelLocation,
    type ScreenComponentProps,
} from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Coins, ShoppingBag, Sparkles, Wrench, Receipt } from 'lucide-react';
import { useMemo, useState } from 'react';
import { CLIENT, getShop, shopQueryKey, type CustomConfig, type ShopIndex, type ShopOffer, type ShopOrder } from '../api';
import { money, parseCents, shortDate, size } from '../format';
import { PayDialog, StatusBadge, errorToast, useT } from '../shared';

type Tab = 'offers' | 'custom' | 'orders' | 'credit';

const KIND_GRADIENT: Record<string, string> = {
    minecraft: 'mshop:from-emerald-500/25',
    fivem: 'mshop:from-orange-500/25',
    survival: 'mshop:from-amber-500/25',
    bot: 'mshop:from-sky-500/25',
    website: 'mshop:from-violet-500/25',
    linux: 'mshop:from-slate-500/25',
    game: 'mshop:from-indigo-500/25',
};

export default function ShopScreen(_: ScreenComponentProps) {
    const { t, locale } = useT();
    const query = useQuery({ queryKey: shopQueryKey, queryFn: getShop });
    const location = usePanelLocation();
    const search = (location.search ?? {}) as Record<string, unknown>;
    const payment = typeof search.payment === 'string' ? search.payment : null;
    const [tab, setTab] = useState<Tab>('offers');

    if (query.isError) {
        return (
            <PageContentBlock title={t('ui.title')}>
                <Alert type='danger'>{t('ui.load_failed')}</Alert>
            </PageContentBlock>
        );
    }
    const shop = query.data;
    if (!shop) {
        return (
            <PageContentBlock title={t('ui.title')}>
                <Card loading>
                    <div className='mshop:h-40' />
                </Card>
            </PageContentBlock>
        );
    }
    if (!shop.enabled) {
        return (
            <PageContentBlock title={t('ui.title')}>
                <Alert type='info'>{t('ui.closed')}</Alert>
            </PageContentBlock>
        );
    }

    const tabs: { id: Tab; label: string; icon: typeof ShoppingBag; hidden?: boolean }[] = [
        { id: 'offers', label: t('ui.tabs.offers'), icon: ShoppingBag },
        { id: 'custom', label: t('ui.tabs.custom'), icon: Wrench, hidden: !shop.custom.enabled },
        { id: 'orders', label: t('ui.tabs.orders'), icon: Receipt },
        { id: 'credit', label: t('ui.tabs.credit'), icon: Coins },
    ];

    return (
        <PageContentBlock title={t('ui.title')}>
            <div className='mshop:space-y-6'>
                {payment && <PaymentBanner status={payment} />}
                <div className='mshop:flex mshop:flex-wrap mshop:items-end mshop:justify-between mshop:gap-4'>
                    <div>
                        <h1 className='mshop:text-2xl mshop:font-semibold'>{t('ui.title')}</h1>
                        <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.subtitle')}</p>
                    </div>
                    <Stat label={t('ui.balance')} value={money(shop.balance_cents, shop.currency, locale)} icon={Coins} variant='inline' />
                </div>
                <div role='tablist' className='mshop:flex mshop:flex-wrap mshop:gap-2'>
                    {tabs
                        .filter((item) => !item.hidden)
                        .map((item) => (
                            <button
                                key={item.id}
                                type='button'
                                role='tab'
                                aria-selected={tab === item.id}
                                onClick={() => setTab(item.id)}
                                className={cn(
                                    'mshop:inline-flex mshop:items-center mshop:gap-2 mshop:rounded-full mshop:border mshop:px-4 mshop:py-1.5 mshop:text-sm mshop:transition-colors',
                                    tab === item.id
                                        ? 'mshop:border-primary mshop:bg-primary mshop:text-primary-foreground'
                                        : 'mshop:border-border mshop:bg-card mshop:text-foreground mshop:hover:bg-muted',
                                )}
                            >
                                <item.icon className='mshop:size-4' aria-hidden />
                                {item.label}
                            </button>
                        ))}
                </div>
                {tab === 'offers' && <OffersTab shop={shop} />}
                {tab === 'custom' && <CustomTab shop={shop} config={shop.custom} />}
                {tab === 'orders' && <OrdersTab shop={shop} />}
                {tab === 'credit' && <CreditTab shop={shop} />}
            </div>
        </PageContentBlock>
    );
}

function PaymentBanner({ status }: { status: string }) {
    const { t } = useT();
    const type = status === 'paid' ? 'success' : status === 'pending' ? 'info' : status === 'cancelled' ? 'warning' : 'danger';
    const key = ['paid', 'pending', 'cancelled'].includes(status) ? status : 'failed';
    return <Alert type={type}>{t(`ui.payment.${key}`)}</Alert>;
}

function useRefresh() {
    const client = useQueryClient();
    return () => client.invalidateQueries({ queryKey: ['mi-shop'] });
}

// ---- offers ---------------------------------------------------------------------------------------------------------

function OffersTab({ shop }: { shop: ShopIndex }) {
    const { t } = useT();
    const [category, setCategory] = useState<number | null>(null);
    const offers = category === null ? shop.offers : shop.offers.filter((offer) => offer.category_id === category);

    if (shop.offers.length === 0) {
        return <Alert type='info'>{t('ui.offers.none')}</Alert>;
    }

    return (
        <div className='mshop:space-y-4'>
            {shop.categories.length > 0 && (
                <div className='mshop:flex mshop:flex-wrap mshop:gap-2'>
                    <Pill active={category === null} onClick={() => setCategory(null)}>
                        {t('ui.offers.all')}
                    </Pill>
                    {shop.categories.map((item) => (
                        <Pill key={item.id} active={category === item.id} onClick={() => setCategory(item.id)}>
                            {item.name}
                        </Pill>
                    ))}
                </div>
            )}
            <div className='mshop:grid mshop:gap-4 mshop:sm:grid-cols-2 mshop:xl:grid-cols-3'>
                {offers.map((offer) => (
                    <OfferCard key={offer.id} offer={offer} shop={shop} />
                ))}
            </div>
        </div>
    );
}

function Pill({ active, onClick, children }: { active: boolean; onClick: () => void; children: React.ReactNode }) {
    return (
        <button
            type='button'
            aria-pressed={active}
            onClick={onClick}
            className={cn(
                'mshop:rounded-full mshop:px-3 mshop:py-1 mshop:text-xs mshop:font-medium',
                active ? 'mshop:bg-accent mshop:text-accent-foreground' : 'mshop:bg-muted mshop:text-muted-foreground mshop:hover:text-foreground',
            )}
        >
            {children}
        </button>
    );
}

function OfferCard({ offer, shop }: { offer: ShopOffer; shop: ShopIndex }) {
    const { t, locale } = useT();
    const refresh = useRefresh();
    const [confirming, setConfirming] = useState(false);
    const [paying, setPaying] = useState(false);
    const [busy, setBusy] = useState(false);
    const missing = Math.max(0, offer.price_cents - shop.balance_cents);

    const buy = async () => {
        setBusy(true);
        try {
            await http.post(`${CLIENT}/buy`, { offer_id: offer.id });
            toast.success(t('ui.offers.bought', { name: offer.name }));
            setConfirming(false);
            await refresh();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div
            className={cn(
                'mshop:relative mshop:flex mshop:flex-col mshop:overflow-hidden mshop:rounded-xl mshop:border mshop:bg-card mshop:p-5 mshop:shadow-sm',
                offer.featured ? 'mshop:border-primary' : 'mshop:border-border',
            )}
        >
            <div className={cn('mshop:pointer-events-none mshop:absolute mshop:inset-x-0 mshop:top-0 mshop:h-24 mshop:bg-gradient-to-b mshop:to-transparent', KIND_GRADIENT[offer.game])} />
            <div className='mshop:relative mshop:flex mshop:items-start mshop:justify-between mshop:gap-2'>
                <h3 className='mshop:text-lg mshop:font-semibold'>{offer.name}</h3>
                {offer.featured && (
                    <Badge tone='accent' size='sm'>
                        <Sparkles className='mshop:mr-1 mshop:inline mshop:size-3' aria-hidden />
                        {t('ui.offers.popular')}
                    </Badge>
                )}
            </div>
            {offer.description && <p className='mshop:relative mshop:mt-1 mshop:text-sm mshop:text-muted-foreground'>{offer.description}</p>}
            <div className='mshop:relative mshop:mt-4 mshop:flex mshop:items-baseline mshop:gap-1'>
                <span className='mshop:text-3xl mshop:font-bold'>{money(offer.price_cents, shop.currency, locale)}</span>
                <span className='mshop:text-sm mshop:text-muted-foreground'>/ {t('ui.offers.days', { days: offer.duration_days })}</span>
            </div>
            <ul className='mshop:relative mshop:mt-4 mshop:space-y-1 mshop:text-sm'>
                <li>{t('ui.spec.memory', { value: size(offer.memory) })}</li>
                <li>{t('ui.spec.disk', { value: size(offer.disk) })}</li>
                <li>{t('ui.spec.cpu', { value: offer.cpu > 0 ? `${offer.cpu}%` : '∞' })}</li>
                <li>{t('ui.spec.databases', { count: offer.databases })}</li>
                <li>{t('ui.spec.backups', { count: offer.backups })}</li>
                {offer.location && <li>{t('ui.spec.location', { value: offer.location })}</li>}
                {offer.stock !== null && <li className='mshop:text-muted-foreground'>{t('ui.offers.stock', { count: offer.stock })}</li>}
            </ul>
            <div className='mshop:relative mshop:mt-auto mshop:pt-5'>
                {!offer.available ? (
                    <Button disabled className='mshop:w-full'>
                        {t('ui.offers.sold_out')}
                    </Button>
                ) : missing > 0 ? (
                    <Button className='mshop:w-full' onClick={() => setPaying(true)}>
                        {t('ui.offers.pay_missing', { amount: money(missing, shop.currency, locale) })}
                    </Button>
                ) : (
                    <Button className='mshop:w-full' onClick={() => setConfirming(true)}>
                        {t('ui.offers.buy')}
                    </Button>
                )}
            </div>
            <Dialog.Confirm
                open={confirming}
                onClose={() => setConfirming(false)}
                title={t('ui.offers.confirm_title', { name: offer.name })}
                confirm={t('ui.offers.buy')}
                pending={busy}
                onConfirmed={buy}
            >
                {t('ui.offers.confirm_body', { amount: money(offer.price_cents, shop.currency, locale), days: offer.duration_days })}
            </Dialog.Confirm>
            <PayDialog
                open={paying}
                onClose={() => setPaying(false)}
                providers={shop.providers}
                title={t('ui.offers.confirm_title', { name: offer.name })}
                body={t('ui.offers.missing_body', { amount: money(missing, shop.currency, locale) })}
                payload={{ offer_id: offer.id }}
            />
        </div>
    );
}

// ---- custom servers --------------------------------------------------------------------------------------------------

function unitLabel(key: string, units: number, t: (key: string, values?: Record<string, string | number>) => string): string {
    switch (key) {
        case 'ram':
        case 'disk':
            return `${units} GB`;
        case 'cpu':
            return t('ui.units.cores', { count: units });
        default:
            return String(units);
    }
}

function CustomTab({ shop, config }: { shop: ShopIndex; config: CustomConfig }) {
    const { t, locale } = useT();
    const refresh = useRefresh();
    const [name, setName] = useState('');
    const [eggId, setEggId] = useState<number | null>(config.eggs[0]?.id ?? null);
    const [locationId, setLocationId] = useState<number | null>(config.locations[0]?.id ?? null);
    const [values, setValues] = useState<Record<string, number>>(() => Object.fromEntries(config.items.map((item) => [item.key, item.default])));
    const [variables, setVariables] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const egg = config.eggs.find((item) => item.id === eggId);
    const monthly = useMemo(() => config.items.reduce((sum, item) => sum + (values[item.key] ?? item.min) * item.price, 0), [config.items, values]);
    const limitReached = config.max_per_user > 0 && config.owned >= config.max_per_user;

    const create = async () => {
        setBusy(true);
        try {
            await http.post(`${CLIENT}/custom`, { name, egg_id: eggId, location_id: locationId, resources: values, variables });
            toast.success(t('ui.custom.created'));
            setName('');
            await refresh();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card title={t('ui.custom.title')} icon={Wrench}>
            <div className='mshop:grid mshop:gap-6 mshop:lg:grid-cols-[1fr_18rem]'>
                <div className='mshop:space-y-4'>
                    <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.custom.intro')}</p>
                    <label className='mshop:block mshop:space-y-1'>
                        <span className='mshop:text-sm mshop:font-medium'>{t('ui.custom.name')}</span>
                        <Input value={name} maxLength={80} onChange={(event) => setName(event.target.value)} />
                    </label>
                    <div className='mshop:grid mshop:gap-4 mshop:sm:grid-cols-2'>
                        <div className='mshop:space-y-1'>
                            <span className='mshop:text-sm mshop:font-medium'>{t('ui.custom.game')}</span>
                            <Select value={eggId} onChange={(value) => setEggId(Number(value))} options={config.eggs.map((item) => ({ value: item.id, label: item.name }))} />
                        </div>
                        {config.locations.length > 0 && (
                            <div className='mshop:space-y-1'>
                                <span className='mshop:text-sm mshop:font-medium'>{t('ui.custom.location')}</span>
                                <Select
                                    value={locationId}
                                    onChange={(value) => setLocationId(Number(value))}
                                    options={config.locations.map((item) => ({ value: item.id, label: item.name }))}
                                />
                            </div>
                        )}
                    </div>
                    {egg?.variables.map((variable) => (
                        <label key={variable.env} className='mshop:block mshop:space-y-1'>
                            <span className='mshop:text-sm mshop:font-medium'>{variable.name}</span>
                            <Input value={variables[variable.env] ?? ''} onChange={(event) => setVariables({ ...variables, [variable.env]: event.target.value })} />
                            {variable.description && <span className='mshop:text-xs mshop:text-muted-foreground'>{variable.description}</span>}
                        </label>
                    ))}
                    {config.items.map((item) => (
                        <label key={item.key} className='mshop:block mshop:space-y-1'>
                            <span className='mshop:flex mshop:justify-between mshop:text-sm'>
                                <span className='mshop:font-medium'>{t(`ui.resources.${item.key}`)}</span>
                                <span>
                                    {unitLabel(item.key, values[item.key] ?? item.min, t)} · {money(item.price, shop.currency, locale)} {t('ui.custom.per_unit')}
                                </span>
                            </span>
                            <input
                                type='range'
                                className='mshop:w-full mshop:accent-primary'
                                min={item.min}
                                max={item.max}
                                value={values[item.key] ?? item.min}
                                onChange={(event) => setValues({ ...values, [item.key]: Number(event.target.value) })}
                            />
                        </label>
                    ))}
                </div>
                <div className='mshop:space-y-3 mshop:rounded-lg mshop:bg-muted mshop:p-4 mshop:self-start'>
                    <div className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.custom.monthly')}</div>
                    <div className='mshop:text-3xl mshop:font-bold'>{money(monthly, shop.currency, locale)}</div>
                    <p className='mshop:text-xs mshop:text-muted-foreground'>{t('ui.custom.prorata')}</p>
                    {limitReached && <Alert type='warning'>{t('ui.custom.limit', { max: config.max_per_user })}</Alert>}
                    <Button className='mshop:w-full' isLoading={busy} disabled={!name.trim() || eggId === null || limitReached} onClick={create}>
                        {t('ui.custom.create')}
                    </Button>
                </div>
            </div>
        </Card>
    );
}

// ---- orders and invoices ---------------------------------------------------------------------------------------------

function OrdersTab({ shop }: { shop: ShopIndex }) {
    const { t, locale } = useT();
    const refresh = useRefresh();
    const [paying, setPaying] = useState<number | null>(null);

    const payInvoice = async (id: number) => {
        setPaying(id);
        try {
            await http.post(`${CLIENT}/invoices/${id}/pay`);
            toast.success(t('ui.invoices.paid_now'));
            await refresh();
        } catch (error) {
            errorToast(error);
        } finally {
            setPaying(null);
        }
    };

    return (
        <div className='mshop:space-y-6'>
            <Card title={t('ui.tabs.orders')} icon={Receipt}>
                {shop.orders.length === 0 ? (
                    <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.orders.none')}</p>
                ) : (
                    <div className='mshop:divide-y mshop:divide-border'>
                        {shop.orders.map((order) => (
                            <OrderRow key={order.id} order={order} shop={shop} />
                        ))}
                    </div>
                )}
            </Card>
            {shop.invoices.length > 0 && (
                <Card title={t('ui.invoices.title')}>
                    <div className='mshop:divide-y mshop:divide-border'>
                        {shop.invoices.map((invoice) => (
                            <div key={invoice.id} className='mshop:flex mshop:flex-wrap mshop:items-center mshop:justify-between mshop:gap-3 mshop:py-3'>
                                <div>
                                    <div className='mshop:font-medium'>{invoice.period}</div>
                                    <div className='mshop:text-xs mshop:text-muted-foreground'>
                                        {t('ui.invoices.due', { date: shortDate(invoice.due_at, locale) })}
                                    </div>
                                </div>
                                <div className='mshop:flex mshop:items-center mshop:gap-3'>
                                    <span className='mshop:font-semibold'>{money(invoice.total_cents, shop.currency, locale)}</span>
                                    {invoice.status === 'open' ? (
                                        <>
                                            {invoice.overdue && <Badge tone='danger' size='sm'>{t('ui.invoices.overdue')}</Badge>}
                                            <Button size='small' isLoading={paying === invoice.id} onClick={() => payInvoice(invoice.id)}>
                                                {t('ui.invoices.pay')}
                                            </Button>
                                        </>
                                    ) : (
                                        <Badge tone={invoice.status === 'paid' ? 'success' : 'neutral'} size='sm'>
                                            {t(`ui.invoices.${invoice.status}`)}
                                        </Badge>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                </Card>
            )}
        </div>
    );
}

function OrderRow({ order, shop }: { order: ShopOrder; shop: ShopIndex }) {
    const { t, locale } = useT();
    const refresh = useRefresh();
    const [dialog, setDialog] = useState<'renew' | 'cancel' | 'pay' | null>(null);
    const [busy, setBusy] = useState(false);
    const live = order.status === 'active' || order.status === 'expired';
    const missing = Math.max(0, order.price_cents - shop.balance_cents);

    const act = async (action: 'renew' | 'cancel') => {
        setBusy(true);
        try {
            await http.post(`${CLIENT}/${action}`, { order_id: order.id });
            toast.success(t(action === 'renew' ? 'ui.orders.renewed' : 'ui.orders.cancelled'));
            setDialog(null);
            await refresh();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className='mshop:flex mshop:flex-wrap mshop:items-center mshop:justify-between mshop:gap-3 mshop:py-3'>
            <div className='mshop:min-w-0'>
                <div className='mshop:flex mshop:items-center mshop:gap-2'>
                    <span className='mshop:truncate mshop:font-medium'>{order.name}</span>
                    <StatusBadge status={order.status} />
                </div>
                <div className='mshop:text-xs mshop:text-muted-foreground'>
                    {order.custom
                        ? t('ui.orders.monthly', { amount: money(order.monthly_cents, shop.currency, locale) })
                        : t('ui.orders.until', { date: shortDate(order.expires_at, locale) })}
                    {order.server && (
                        <>
                            {' · '}
                            <a className='mshop:text-primary mshop:hover:underline' href={`/server/${order.server.identifier}`}>
                                {order.server.name}
                            </a>
                        </>
                    )}
                </div>
            </div>
            {live && (
                <div className='mshop:flex mshop:gap-2'>
                    {!order.custom && (
                        <Button size='small' onClick={() => setDialog(missing > 0 ? 'pay' : 'renew')}>
                            {t('ui.orders.renew', { amount: money(order.price_cents, shop.currency, locale) })}
                        </Button>
                    )}
                    <Button.Text size='small' onClick={() => setDialog('cancel')}>
                        {t('ui.orders.cancel')}
                    </Button.Text>
                </div>
            )}
            <Dialog.Confirm
                open={dialog === 'renew'}
                onClose={() => setDialog(null)}
                title={t('ui.orders.renew_title', { name: order.name })}
                confirm={t('ui.orders.renew_confirm')}
                pending={busy}
                onConfirmed={() => act('renew')}
            >
                {t('ui.orders.renew_body', { amount: money(order.price_cents, shop.currency, locale), days: order.duration_days })}
            </Dialog.Confirm>
            <Dialog.Confirm
                open={dialog === 'cancel'}
                onClose={() => setDialog(null)}
                title={t('ui.orders.cancel_title', { name: order.name })}
                confirm={t('ui.orders.cancel')}
                pending={busy}
                onConfirmed={() => act('cancel')}
            >
                {t('ui.orders.cancel_body')}
            </Dialog.Confirm>
            <PayDialog
                open={dialog === 'pay'}
                onClose={() => setDialog(null)}
                providers={shop.providers}
                title={t('ui.orders.renew_title', { name: order.name })}
                body={t('ui.offers.missing_body', { amount: money(missing, shop.currency, locale) })}
                payload={{ order_id: order.id }}
            />
        </div>
    );
}

// ---- credit ----------------------------------------------------------------------------------------------------------

const PRESETS = [500, 1000, 2000, 5000];

function CreditTab({ shop }: { shop: ShopIndex }) {
    const { t, locale } = useT();
    const [amount, setAmount] = useState('10');
    const [paying, setPaying] = useState(false);
    const cents = parseCents(amount);
    const valid = cents !== null && cents >= shop.min_topup_cents && cents <= shop.max_topup_cents;

    return (
        <div className='mshop:grid mshop:gap-6 mshop:lg:grid-cols-2'>
            <Card title={t('ui.credit.add')} icon={Coins}>
                <div className='mshop:space-y-4'>
                    <div className='mshop:flex mshop:flex-wrap mshop:gap-2'>
                        {PRESETS.filter((preset) => preset >= shop.min_topup_cents && preset <= shop.max_topup_cents).map((preset) => (
                            <Pill key={preset} active={cents === preset} onClick={() => setAmount(String(preset / 100))}>
                                {money(preset, shop.currency, locale)}
                            </Pill>
                        ))}
                    </div>
                    <label className='mshop:block mshop:space-y-1'>
                        <span className='mshop:text-sm mshop:font-medium'>{t('ui.credit.amount', { currency: shop.currency })}</span>
                        <Input inputMode='decimal' value={amount} onChange={(event) => setAmount(event.target.value)} />
                        <span className='mshop:text-xs mshop:text-muted-foreground'>
                            {t('ui.credit.range', { min: money(shop.min_topup_cents, shop.currency, locale), max: money(shop.max_topup_cents, shop.currency, locale) })}
                        </span>
                    </label>
                    <Button disabled={!valid || shop.providers.length === 0} onClick={() => setPaying(true)}>
                        {t('ui.credit.continue')}
                    </Button>
                    {shop.providers.length === 0 && <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.pay.none')}</p>}
                </div>
                <PayDialog
                    open={paying}
                    onClose={() => setPaying(false)}
                    providers={shop.providers}
                    title={t('ui.credit.add')}
                    body={t('ui.credit.pay_body', { amount: valid && cents !== null ? money(cents, shop.currency, locale) : '' })}
                    payload={{ amount_cents: cents ?? 0 }}
                />
            </Card>
            <Card title={t('ui.credit.history')}>
                {shop.transactions.length === 0 ? (
                    <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.credit.no_history')}</p>
                ) : (
                    <div className='mshop:divide-y mshop:divide-border'>
                        {shop.transactions.map((item) => (
                            <div key={item.id} className='mshop:flex mshop:items-center mshop:justify-between mshop:gap-3 mshop:py-2 mshop:text-sm'>
                                <div className='mshop:min-w-0'>
                                    <div className='mshop:truncate'>{item.note || t(`ui.transaction.${item.type}`)}</div>
                                    <div className='mshop:text-xs mshop:text-muted-foreground'>{shortDate(item.at, locale)}</div>
                                </div>
                                <span className={cn('mshop:font-semibold', item.amount_cents >= 0 ? 'mshop:text-success' : 'mshop:text-destructive')}>
                                    {item.amount_cents >= 0 ? '+' : ''}
                                    {money(item.amount_cents, shop.currency, locale)}
                                </span>
                            </div>
                        ))}
                    </div>
                )}
            </Card>
        </div>
    );
}

