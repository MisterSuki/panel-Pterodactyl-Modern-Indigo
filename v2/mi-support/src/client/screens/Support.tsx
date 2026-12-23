import { Alert, Button, Card, Dialog, Input, PageContentBlock, PanelLink, Select, TextArea, http, toast, usePanelNavigate, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { LifeBuoy, Plus } from 'lucide-react';
import { useState } from 'react';
import { CATEGORIES, CLIENT, getTickets, keys, type Category, type TicketList } from '../api';
import { Field, PriorityBadge, StatusBadge, dateTime, errorToast, useT } from '../shared';

/** The tickets of the person, and the form to open one. */
export default function Support(_props: ScreenComponentProps) {
    const { t, locale } = useT();
    const query = useQuery({ queryKey: keys.list, queryFn: getTickets });
    const [creating, setCreating] = useState(false);

    return (
        <PageContentBlock title={t('ui.support')}>
            <Card
                title={t('ui.support')}
                icon={LifeBuoy}
                loading={query.isLoading}
                actions={
                    <Button size='small' onClick={() => setCreating(true)} disabled={!query.data}>
                        <Plus className='msup:mr-1 msup:size-4' />
                        {t('ui.new')}
                    </Button>
                }
            >
                <p className='msup:mb-4 msup:text-sm msup:text-muted-foreground'>{t('ui.subtitle')}</p>
                {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
                {query.data && query.data.tickets.length === 0 && <p className='msup:text-sm msup:text-muted-foreground'>{t('ui.none')}</p>}
                <div className='msup:divide-y msup:divide-border'>
                    {query.data?.tickets.map((ticket) => (
                        <PanelLink
                            key={ticket.id}
                            destination={{ extension: 'mi-support', screen: 'ticket', params: { ticket: String(ticket.id) } }}
                            className='msup:flex msup:flex-wrap msup:items-center msup:gap-3 msup:py-3 msup:no-underline msup:hover:bg-muted/40'
                        >
                            <span className='msup:w-12 msup:text-xs msup:text-muted-foreground'>#{ticket.id}</span>
                            <span className='msup:min-w-0 msup:flex-1'>
                                <span className='msup:block msup:truncate msup:font-medium msup:text-foreground'>
                                    {ticket.unread && <span className='msup:mr-2 msup:inline-block msup:size-2 msup:rounded-full msup:bg-primary' aria-label={t('ui.unread')} />}
                                    {ticket.subject}
                                </span>
                                <span className='msup:block msup:text-xs msup:text-muted-foreground'>
                                    {t(`ui.categories.${ticket.category}`)}
                                    {ticket.server?.name ? ` · ${ticket.server.name}` : ''} · {t('ui.last', { date: dateTime(ticket.last_message_at, locale) })}
                                </span>
                            </span>
                            <PriorityBadge priority={ticket.priority} />
                            <StatusBadge status={ticket.status} />
                        </PanelLink>
                    ))}
                </div>
            </Card>
            {creating && query.data && <NewTicket list={query.data} onClose={() => setCreating(false)} />}
        </PageContentBlock>
    );
}

function NewTicket({ list, onClose }: { list: TicketList; onClose: () => void }) {
    const { t } = useT();
    const client = useQueryClient();
    const navigate = usePanelNavigate();
    const [subject, setSubject] = useState('');
    const [category, setCategory] = useState<Category>('general');
    const [priority, setPriority] = useState('normal');
    const [server, setServer] = useState('');
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);

    const submit = async () => {
        setBusy(true);
        try {
            const { data } = await http.post(`${CLIENT}/tickets`, {
                subject,
                category,
                priority,
                server_id: server === '' ? null : Number(server),
                message,
            });
            toast.success(t('ui.created'));
            await client.invalidateQueries({ queryKey: keys.list });
            onClose();
            await navigate({ extension: 'mi-support', screen: 'ticket', params: { ticket: String(data.id) } });
        } catch (error) {
            errorToast(error);
            setBusy(false);
        }
    };

    return (
        <Dialog open onClose={onClose} title={t('ui.new')}>
            <div className='msup:space-y-4'>
                <Field label={t('ui.subject')}>
                    <Input value={subject} maxLength={120} onChange={(event) => setSubject(event.target.value)} />
                </Field>
                <div className='msup:grid msup:gap-4 msup:sm:grid-cols-2'>
                    <Field label={t('ui.category')}>
                        <Select value={category} onChange={(value) => setCategory(value as Category)} options={CATEGORIES.map((item) => ({ value: item, label: t(`ui.categories.${item}`) }))} />
                    </Field>
                    <Field label={t('ui.priority')}>
                        <Select value={priority} onChange={(value) => setPriority(String(value))} options={['low', 'normal', 'high'].map((item) => ({ value: item, label: t(`ui.priorities.${item}`) }))} />
                    </Field>
                </div>
                {list.servers.length > 0 && (
                    <Field label={t('ui.server')}>
                        <Select
                            value={server}
                            onChange={(value) => setServer(String(value))}
                            options={[{ value: '', label: t('ui.no_server') }, ...list.servers.map((item) => ({ value: String(item.id), label: item.name }))]}
                        />
                    </Field>
                )}
                <Field label={t('ui.message')}>
                    <TextArea rows={6} value={message} maxLength={list.max_body} onChange={(event) => setMessage(event.target.value)} />
                </Field>
                <div className='msup:flex msup:justify-end'>
                    <Button isLoading={busy} disabled={subject.trim().length < 3 || message.trim() === ''} onClick={submit}>
                        {t('ui.send')}
                    </Button>
                </div>
            </div>
        </Dialog>
    );
}
