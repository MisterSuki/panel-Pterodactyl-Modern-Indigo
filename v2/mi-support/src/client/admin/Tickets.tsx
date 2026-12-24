import { Card, Input, PageContentBlock, PanelLink, Select, http, type ScreenComponentProps } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Ticket as TicketIcon } from 'lucide-react';
import { useState } from 'react';
import { PRIORITIES, inAdmin, keys, ticketsBase, type AdminTicket } from '../api';
import { PriorityBadge, StatusBadge, dateTime, useT } from '../shared';

const FILTERS = ['active', 'open', 'answered', 'mine', 'closed', 'all'] as const;

interface Page {
    tickets: AdminTicket[];
    counts: Record<string, number>;
    page: number;
    per_page: number;
    total: number;
}

const cell = 'msup:px-3 msup:py-2 msup:align-middle';

/** Every ticket, those waiting for an answer first, then by priority. */
export default function Tickets(_props: ScreenComponentProps) {
    const { t, locale } = useT();
    const [filter, setFilter] = useState<(typeof FILTERS)[number]>('active');
    const [priority, setPriority] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const query = useQuery({
        queryKey: [...keys.admin, 'tickets', filter, priority, search, page],
        queryFn: async (): Promise<Page> => (await http.get(`${ticketsBase()}/tickets`, { params: { status: filter, priority: priority || undefined, q: search || undefined, page } })).data,
        placeholderData: keepPreviousData,
        refetchInterval: 30_000,
    });
    const data = query.data;
    const pages = data ? Math.max(1, Math.ceil(data.total / data.per_page)) : 1;

    return (
        <PageContentBlock title={t('ui.admin.title')}>
            <Card title={t('ui.admin.title')} icon={TicketIcon} loading={query.isLoading}>
                <div className='msup:mb-4 msup:flex msup:flex-wrap msup:items-center msup:gap-2'>
                    {FILTERS.map((item) => (
                        <button
                            key={item}
                            type='button'
                            onClick={() => {
                                setFilter(item);
                                setPage(1);
                            }}
                            className={
                                'msup:rounded-full msup:border msup:px-3 msup:py-1 msup:text-sm ' +
                                (filter === item ? 'msup:border-primary msup:bg-primary/15 msup:text-foreground' : 'msup:border-border msup:text-muted-foreground')
                            }
                        >
                            {t(`ui.admin.filters.${item}`)}
                            {(item === 'open' || item === 'answered') && data?.counts[item] ? ` (${data.counts[item]})` : ''}
                        </button>
                    ))}
                    <span className='msup:flex-1' />
                    <div className='msup:w-44'>
                        <Select
                            value={priority}
                            onChange={(value) => {
                                setPriority(String(value));
                                setPage(1);
                            }}
                            options={[{ value: '', label: t('ui.admin.any_priority') }, ...PRIORITIES.map((item) => ({ value: item, label: t(`ui.priorities.${item}`) }))]}
                        />
                    </div>
                    <div className='msup:w-64'>
                        <Input
                            value={search}
                            placeholder={t('ui.admin.search')}
                            onChange={(event) => {
                                setSearch(event.target.value);
                                setPage(1);
                            }}
                        />
                    </div>
                </div>
                {data && data.tickets.length === 0 ? (
                    <p className='msup:text-sm msup:text-muted-foreground'>{t('ui.none')}</p>
                ) : (
                    <div className='msup:overflow-x-auto'>
                        <table className='msup:w-full msup:text-left msup:text-sm'>
                            <thead className='msup:text-xs msup:uppercase msup:text-muted-foreground'>
                                <tr>
                                    {['#', t('ui.subject'), t('ui.admin.client'), t('ui.priority'), t('ui.admin.assignee'), ''].map((head, index) => (
                                        <th key={index} className='msup:px-3 msup:py-2 msup:font-medium'>
                                            {head}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className='msup:divide-y msup:divide-border'>
                                {data?.tickets.map((ticket) => (
                                    <tr key={ticket.id}>
                                        <td className={cell}>{ticket.id}</td>
                                        <td className={cell}>
                                            <PanelLink destination={{ extension: 'mi-support', screen: inAdmin() ? 'admin-ticket' : 'staff-ticket', params: { ticket: String(ticket.id) } }} className='msup:font-medium msup:text-foreground'>
                                                {ticket.subject}
                                            </PanelLink>
                                            <span className='msup:block msup:text-xs msup:text-muted-foreground'>
                                                {t(`ui.categories.${ticket.category}`)}
                                                {ticket.server?.name ? ` · ${ticket.server.name}` : ''} · {dateTime(ticket.last_message_at, locale)}
                                            </span>
                                        </td>
                                        <td className={cell}>{ticket.user?.username ?? '?'}</td>
                                        <td className={cell}>
                                            <PriorityBadge priority={ticket.priority} />
                                        </td>
                                        <td className={cell}>{ticket.assignee?.username ?? <span className='msup:text-muted-foreground'>{t('ui.admin.nobody')}</span>}</td>
                                        <td className={cell}>
                                            <StatusBadge status={ticket.status} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {pages > 1 && (
                    <div className='msup:mt-4 msup:flex msup:items-center msup:justify-end msup:gap-3 msup:text-sm'>
                        <button type='button' disabled={page <= 1} onClick={() => setPage(page - 1)} className='msup:disabled:opacity-40'>
                            ‹
                        </button>
                        <span>
                            {page} / {pages}
                        </span>
                        <button type='button' disabled={page >= pages} onClick={() => setPage(page + 1)} className='msup:disabled:opacity-40'>
                            ›
                        </button>
                    </div>
                )}
            </Card>
        </PageContentBlock>
    );
}
