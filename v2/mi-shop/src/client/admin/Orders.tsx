import { Button, Dialog, Input, PageContentBlock, Card, Select, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Receipt } from 'lucide-react';
import { useState } from 'react';
import { shopBase, type OrderStatus } from '../api';
import { money, parseCents, shortDate } from '../format';
import { StatusBadge, errorToast, useT } from '../shared';
import { Field, SimpleTable, cell, useLookups } from './common';

interface AdminOrder {
    id: number;
    user: string | null;
    name: string;
    status: OrderStatus;
    custom: boolean;
    price_cents: number;
    monthly_cents: number;
    duration_days: number;
    renewals: number;
    expires_at: string | null;
    created_at: string | null;
    server: { identifier: string; name: string } | null;
}

const STATUSES: (OrderStatus | '')[] = ['', 'active', 'expired', 'provisioning', 'cancelled', 'failed'];

export default function OrdersScreen(_: ScreenComponentProps) {
    const { t, locale } = useT();
    const client = useQueryClient();
    const currency = useLookups().data?.currency ?? 'EUR';
    const [status, setStatus] = useState<OrderStatus | ''>('');
    const [page, setPage] = useState(1);
    const [action, setAction] = useState<{ order: AdminOrder; kind: 'renew' | 'cancel' | 'refund' | 'delete' } | null>(null);
    const [refund, setRefund] = useState('');
    const [busy, setBusy] = useState(false);
    const query = useQuery({
        queryKey: ['mi-shop', 'admin', 'orders', status, page],
        queryFn: async (): Promise<{ orders: AdminOrder[]; page: number; per_page: number; total: number }> =>
            (await http.get(`${shopBase()}/orders`, { params: { status: status || undefined, page } })).data,
    });

    const run = async () => {
        if (!action) return;
        setBusy(true);
        try {
            if (action.kind === 'delete') {
                await http.delete(`${shopBase()}/orders/${action.order.id}`);
            } else {
                await http.post(`${shopBase()}/orders/${action.order.id}`, {
                    action: action.kind,
                    amount_cents: action.kind === 'refund' ? parseCents(refund) : undefined,
                });
            }
            toast.success(t('ui.admin.done'));
            setAction(null);
            await client.invalidateQueries({ queryKey: ['mi-shop', 'admin'] });
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const data = query.data;
    const pages = data ? Math.max(1, Math.ceil(data.total / data.per_page)) : 1;

    return (
        <PageContentBlock title={t('ui.admin.orders')}>
            <Card
                title={t('ui.admin.orders')}
                icon={Receipt}
                loading={query.isLoading}
                actions={
                    <div className='mshop:w-48'>
                        <Select
                            value={status}
                            onChange={(value) => {
                                setStatus(value as OrderStatus | '');
                                setPage(1);
                            }}
                            options={STATUSES.map((item) => ({ value: item, label: item ? t(`ui.status.${item}`) : t('ui.offers.all') }))}
                        />
                    </div>
                }
            >
                {data && data.orders.length === 0 ? (
                    <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.orders.none')}</p>
                ) : (
                    <SimpleTable head={['#', t('ui.admin.client'), t('ui.admin.name'), t('ui.admin.state'), t('ui.admin.price'), t('ui.admin.expires'), '']}>
                        {data?.orders.map((order) => (
                            <tr key={order.id}>
                                <td className={cell}>{order.id}</td>
                                <td className={cell}>{order.user ?? '—'}</td>
                                <td className={cell}>
                                    <div className='mshop:font-medium'>{order.name}</div>
                                    {order.server && (
                                        <a className='mshop:text-xs mshop:text-primary mshop:hover:underline' href={`/server/${order.server.identifier}`}>
                                            {order.server.name}
                                        </a>
                                    )}
                                </td>
                                <td className={cell}>
                                    <StatusBadge status={order.status} />
                                </td>
                                <td className={cell}>
                                    {order.custom
                                        ? t('ui.orders.monthly', { amount: money(order.monthly_cents, currency, locale) })
                                        : money(order.price_cents, currency, locale)}
                                </td>
                                <td className={cell}>{order.custom ? '—' : shortDate(order.expires_at, locale)}</td>
                                <td className={`${cell} mshop:whitespace-nowrap mshop:text-right`}>
                                    <Button.Text size='small' onClick={() => setAction({ order, kind: 'renew' })}>
                                        {t('ui.admin.renew')}
                                    </Button.Text>
                                    {(order.status === 'active' || order.status === 'expired') && (
                                        <Button.Text size='small' onClick={() => setAction({ order, kind: 'cancel' })}>
                                            {t('ui.orders.cancel')}
                                        </Button.Text>
                                    )}
                                    <Button.Text
                                        size='small'
                                        onClick={() => {
                                            setRefund(String(order.price_cents / 100));
                                            setAction({ order, kind: 'refund' });
                                        }}
                                    >
                                        {t('ui.admin.refund')}
                                    </Button.Text>
                                    <Button.Danger size='small' isSecondary onClick={() => setAction({ order, kind: 'delete' })}>
                                        {t('ui.admin.delete')}
                                    </Button.Danger>
                                </td>
                            </tr>
                        ))}
                    </SimpleTable>
                )}
                {pages > 1 && (
                    <div className='mshop:mt-4 mshop:flex mshop:items-center mshop:justify-end mshop:gap-2 mshop:text-sm'>
                        <Button size='small' isSecondary disabled={page <= 1} onClick={() => setPage(page - 1)}>
                            ‹
                        </Button>
                        <span>
                            {page} / {pages}
                        </span>
                        <Button size='small' isSecondary disabled={page >= pages} onClick={() => setPage(page + 1)}>
                            ›
                        </Button>
                    </div>
                )}
            </Card>
            {action && (
                <Dialog.Confirm
                    open
                    onClose={() => setAction(null)}
                    title={t(`ui.admin.order_${action.kind}_title`, { id: action.order.id })}
                    confirm={t('ui.admin.confirm')}
                    pending={busy}
                    onConfirmed={run}
                >
                    <div className='mshop:space-y-3'>
                        <p>{t(`ui.admin.order_${action.kind}_body`, { name: action.order.name, user: action.order.user ?? '—' })}</p>
                        {action.kind === 'refund' && (
                            <Field label={t('ui.admin.refund_amount', { currency })}>
                                <Input inputMode='decimal' value={refund} onChange={(event) => setRefund(event.target.value)} />
                            </Field>
                        )}
                    </div>
                </Dialog.Confirm>
            )}
        </PageContentBlock>
    );
}
