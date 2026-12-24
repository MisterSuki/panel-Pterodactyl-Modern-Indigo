import { Alert, Badge, Button, Card, Input, PageContentBlock, Stat, cn, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Coins, CreditCard, Webhook } from 'lucide-react';
import { useState } from 'react';
import { shopBase } from '../api';
import { money, parseCents, shortDate } from '../format';
import { errorToast, useT } from '../shared';
import { Field, SimpleTable, cell, useLookups } from './common';

interface CreditPage {
    outstanding_cents: number;
    transactions: { id: number; user: string | null; type: string; amount_cents: number; balance_after_cents: number; note: string | null; at: string | null }[];
    page: number;
    per_page: number;
    total: number;
    payments: { id: number; user: string | null; provider: string; status: 'pending' | 'paid' | 'failed'; amount_cents: number; currency: string; at: string | null }[];
}

export default function CreditScreen(_: ScreenComponentProps) {
    const { t, locale } = useT();
    const client = useQueryClient();
    const lookups = useLookups();
    const [page, setPage] = useState(1);
    const query = useQuery({ queryKey: ['mi-shop', 'admin', 'credit', page], queryFn: async (): Promise<CreditPage> => (await http.get(`${shopBase()}/credit`, { params: { page } })).data });
    const [user, setUser] = useState('');
    const [amount, setAmount] = useState('');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const currency = lookups.data?.currency ?? 'EUR';
    const cents = parseCents(amount);

    const adjust = async () => {
        setBusy(true);
        try {
            const { data } = await http.post(`${shopBase()}/credit`, { user, amount_cents: cents, note });
            toast.success(t('ui.credit_admin.adjusted', { user: data.user, balance: money(data.balance_cents, currency, locale) }));
            setAmount('');
            setNote('');
            await client.invalidateQueries({ queryKey: ['mi-shop', 'admin', 'credit'] });
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const data = query.data;
    const pages = data ? Math.max(1, Math.ceil(data.total / data.per_page)) : 1;

    return (
        <PageContentBlock title={t('ui.admin.credit')}>
            <div className='mshop:space-y-6'>
                <div className='mshop:grid mshop:gap-6 mshop:lg:grid-cols-2'>
                    <Card title={t('ui.credit_admin.adjust')} icon={Coins}>
                        <div className='mshop:space-y-3'>
                            {data && <Stat label={t('ui.credit_admin.outstanding')} value={money(data.outstanding_cents, currency, locale)} variant='inline' />}
                            <Field label={t('ui.credit_admin.user')}>
                                <Input value={user} onChange={(event) => setUser(event.target.value)} />
                            </Field>
                            <Field label={t('ui.credit_admin.amount', { currency })} hint={t('ui.credit_admin.amount_hint')}>
                                <Input inputMode='decimal' value={amount} onChange={(event) => setAmount(event.target.value)} />
                            </Field>
                            <Field label={t('ui.credit_admin.note')}>
                                <Input value={note} maxLength={160} onChange={(event) => setNote(event.target.value)} />
                            </Field>
                            <Button isLoading={busy} disabled={!user.trim() || !note.trim() || !cents} onClick={adjust}>
                                {t('ui.admin.confirm')}
                            </Button>
                        </div>
                    </Card>
                    <Card title={t('ui.credit_admin.webhooks')} icon={Webhook}>
                        <div className='mshop:space-y-3 mshop:text-sm'>
                            <p className='mshop:text-muted-foreground'>{t('ui.credit_admin.webhooks_intro')}</p>
                            {lookups.data && (
                                <>
                                    <Field label='Stripe'>
                                        <Input readOnly value={lookups.data.webhooks.stripe} onFocus={(event) => event.currentTarget.select()} />
                                    </Field>
                                    <Field label='SumUp'>
                                        <Input readOnly value={lookups.data.webhooks.sumup} onFocus={(event) => event.currentTarget.select()} />
                                    </Field>
                                </>
                            )}
                            <Alert type='info'>{t('ui.credit_admin.keys_where')}</Alert>
                        </div>
                    </Card>
                </div>
                <Card title={t('ui.credit_admin.payments')} icon={CreditCard} loading={query.isLoading}>
                    {data && data.payments.length === 0 ? (
                        <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.credit.no_history')}</p>
                    ) : (
                        <SimpleTable head={['#', t('ui.admin.client'), t('ui.credit_admin.provider'), t('ui.admin.state'), t('ui.credit_admin.amount_col'), t('ui.credit_admin.date')]}>
                            {data?.payments.map((payment) => (
                                <tr key={payment.id}>
                                    <td className={cell}>{payment.id}</td>
                                    <td className={cell}>{payment.user ?? '—'}</td>
                                    <td className={cell}>{payment.provider}</td>
                                    <td className={cell}>
                                        <Badge size='sm' tone={payment.status === 'paid' ? 'success' : payment.status === 'pending' ? 'info' : 'danger'}>
                                            {t(`ui.payment_status.${payment.status}`)}
                                        </Badge>
                                    </td>
                                    <td className={cell}>{money(payment.amount_cents, payment.currency, locale)}</td>
                                    <td className={cell}>{shortDate(payment.at, locale)}</td>
                                </tr>
                            ))}
                        </SimpleTable>
                    )}
                </Card>
                <Card title={t('ui.credit_admin.transactions')} loading={query.isLoading}>
                    <SimpleTable head={['#', t('ui.admin.client'), t('ui.credit_admin.type'), t('ui.credit_admin.amount_col'), t('ui.credit_admin.after'), t('ui.credit_admin.note'), t('ui.credit_admin.date')]}>
                        {data?.transactions.map((item) => (
                            <tr key={item.id}>
                                <td className={cell}>{item.id}</td>
                                <td className={cell}>{item.user ?? '—'}</td>
                                <td className={cell}>{t(`ui.transaction.${item.type}`)}</td>
                                <td className={cn(cell, item.amount_cents >= 0 ? 'mshop:text-success' : 'mshop:text-destructive')}>{money(item.amount_cents, currency, locale)}</td>
                                <td className={cell}>{money(item.balance_after_cents, currency, locale)}</td>
                                <td className={cell}>{item.note ?? '—'}</td>
                                <td className={cell}>{shortDate(item.at, locale)}</td>
                            </tr>
                        ))}
                    </SimpleTable>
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
            </div>
        </PageContentBlock>
    );
}
