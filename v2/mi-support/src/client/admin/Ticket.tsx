import { Alert, Button, Card, PageContentBlock, PanelLink, Select, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, FileText, Printer } from 'lucide-react';
import { useState } from 'react';
import { PRIORITIES, STATUSES, inAdmin, keys, openTranscript, ticketsBase, type AdminTicket, type Message, type TicketStatus } from '../api';
import { WatchScreen } from './ScreenViewer';
import { Composer, Field, MessageList, StatusBadge, dateTime, errorToast, useConversation, useT } from '../shared';

interface Detail {
    ticket: AdminTicket;
    messages: Message[];
    staff: { id: number; username: string }[];
}

/** A ticket seen by the staff: the conversation with the internal notes, and what can be changed on it. */
export default function AdminTicketScreen({ data: route }: ScreenComponentProps) {
    const { t, locale } = useT();
    const client = useQueryClient();
    const id = route.params.ticket ?? '';
    const base = `${ticketsBase()}/tickets/${encodeURIComponent(id)}`;
    const query = useQuery({
        queryKey: [...keys.admin, 'ticket', id],
        queryFn: async (): Promise<Detail> => (await http.get(base)).data,
        refetchOnWindowFocus: false,
    });
    const [ticket, setTicket] = useState<AdminTicket | null>(null);
    const current = ticket ?? query.data?.ticket;
    const { messages, append } = useConversation(base, query.data?.messages, (status: TicketStatus) => {
        setTicket((value) => {
            const known = value ?? query.data?.ticket;
            return known && known.status !== status ? { ...known, status } : (value ?? null);
        });
    });

    const save = async (changes: Record<string, unknown>) => {
        try {
            const { data } = await http.patch(base, changes);
            setTicket(data);
            toast.success(t('ui.admin.saved'));
            void client.invalidateQueries({ queryKey: [...keys.admin, 'tickets'] });
        } catch (error) {
            errorToast(error);
        }
    };

    const sent = (message: Message) => {
        append([message]);
        if (!message.internal && current) {
            setTicket({ ...current, status: 'answered' });
        }
        void client.invalidateQueries({ queryKey: [...keys.admin, 'tickets'] });
    };

    const transcript = (format: 'txt' | 'html') => openTranscript(base, format).catch(errorToast);

    return (
        <PageContentBlock title={current ? `#${current.id} ${current.subject}` : t('ui.admin.title')}>
            <div className='msup:mb-4'>
                <PanelLink destination={{ extension: 'mi-support', screen: inAdmin() ? 'admin-tickets' : 'staff-tickets' }} className='msup:inline-flex msup:items-center msup:gap-1 msup:text-sm msup:text-muted-foreground'>
                    <ArrowLeft className='msup:size-4' />
                    {t('ui.back')}
                </PanelLink>
            </div>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <div className='msup:grid msup:gap-6 msup:lg:grid-cols-[1fr_18rem]'>
                <Card loading={query.isLoading} title={current ? `#${current.id} · ${current.subject}` : undefined} actions={current && <StatusBadge status={current.status} />}>
                    {current && (
                        <div className='msup:space-y-6'>
                            <MessageList messages={messages} staffView />
                            <Composer base={base} onSent={sent} allowInternal />
                        </div>
                    )}
                </Card>
                {current && query.data && (
                    <Card title={t('ui.admin.details')}>
                        <div className='msup:space-y-4 msup:text-sm'>
                            <div>
                                <div className='msup:text-xs msup:text-muted-foreground'>{t('ui.admin.client')}</div>
                                <div className='msup:font-medium'>{current.user?.username ?? '?'}</div>
                                {current.user && inAdmin() && <WatchScreen user={current.user.id} name={current.user.username} size='xsmall' />}
                                {query.data.ticket.email && <div className='msup:text-xs msup:text-muted-foreground'>{query.data.ticket.email}</div>}
                            </div>
                            <div className='msup:text-xs msup:text-muted-foreground'>
                                {t(`ui.categories.${current.category}`)}
                                {current.server?.name ? ` · ${current.server.name}` : ''}
                                <br />
                                {dateTime(current.created_at, locale)}
                            </div>
                            <Field label={t('ui.priority')}>
                                <Select value={current.priority} onChange={(value) => save({ priority: value })} options={PRIORITIES.map((item) => ({ value: item, label: t(`ui.priorities.${item}`) }))} />
                            </Field>
                            <Field label={t('ui.admin.assignee')}>
                                <Select
                                    value={current.assignee ? String(current.assignee.id) : ''}
                                    onChange={(value) => save({ assigned_to: value === '' ? null : Number(value) })}
                                    options={[{ value: '', label: t('ui.admin.nobody') }, ...query.data.staff.map((user) => ({ value: String(user.id), label: user.username }))]}
                                />
                            </Field>
                            <Field label={t('ui.admin.status')}>
                                <Select value={current.status} onChange={(value) => save({ status: value })} options={STATUSES.map((item) => ({ value: item, label: t(`ui.status.${item}`) }))} />
                            </Field>
                            <div className='msup:flex msup:flex-col msup:items-start msup:gap-1 msup:border-t msup:border-border msup:pt-3'>
                                <Button.Text size='small' onClick={() => transcript('txt')}>
                                    <FileText className='msup:mr-1 msup:size-4' />
                                    {t('ui.transcript_txt')}
                                </Button.Text>
                                <Button.Text size='small' onClick={() => transcript('html')}>
                                    <Printer className='msup:mr-1 msup:size-4' />
                                    {t('ui.transcript_html')}
                                </Button.Text>
                            </div>
                        </div>
                    </Card>
                )}
            </div>
        </PageContentBlock>
    );
}
