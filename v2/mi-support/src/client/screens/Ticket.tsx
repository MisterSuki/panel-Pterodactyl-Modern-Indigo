import { Alert, Button, Card, PageContentBlock, PanelLink, http, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, FileText, Printer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CLIENT, keys, openTranscript, type Message, type Ticket as TicketData, type TicketStatus } from '../api';
import { Composer, MessageList, PriorityBadge, StatusBadge, errorToast, useConversation, useT } from '../shared';

/** One ticket of the person: the conversation, the answer box, and closing or reopening it. */
export default function Ticket({ data: route }: ScreenComponentProps) {
    const { t } = useT();
    const client = useQueryClient();
    const id = route.params.ticket ?? '';
    const base = `${CLIENT}/tickets/${encodeURIComponent(id)}`;
    const query = useQuery({
        queryKey: [...keys.list, id],
        queryFn: async (): Promise<{ ticket: TicketData; messages: Message[] }> => (await http.get(base)).data,
        refetchOnWindowFocus: false,
    });
    const [status, setStatus] = useState<TicketStatus | null>(null);
    const { messages, append } = useConversation(base, query.data?.messages, setStatus);
    const [busy, setBusy] = useState(false);
    const ticket = query.data?.ticket;

    // Opening the ticket read it: the badge of the menu goes down.
    useEffect(() => {
        if (query.data) {
            void client.invalidateQueries({ queryKey: keys.unread });
        }
    }, [query.data, client]);
    const current = status ?? ticket?.status ?? 'open';

    const toggle = async () => {
        setBusy(true);
        try {
            const { data } = await http.post(`${base}/${current === 'closed' ? 'reopen' : 'close'}`);
            setStatus(data.status);
            void client.invalidateQueries({ queryKey: keys.list, exact: true });
            void client.invalidateQueries({ queryKey: keys.unread });
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const transcript = (format: 'txt' | 'html') => openTranscript(base, format).catch(errorToast);

    return (
        <PageContentBlock title={ticket ? `#${ticket.id} ${ticket.subject}` : t('ui.support')}>
            <div className='msup:mb-4'>
                <PanelLink destination={{ extension: 'mi-support', screen: 'support' }} className='msup:inline-flex msup:items-center msup:gap-1 msup:text-sm msup:text-muted-foreground'>
                    <ArrowLeft className='msup:size-4' />
                    {t('ui.back')}
                </PanelLink>
            </div>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <Card
                loading={query.isLoading}
                title={ticket ? `#${ticket.id} · ${ticket.subject}` : undefined}
                actions={
                    ticket && (
                        <div className='msup:flex msup:flex-wrap msup:items-center msup:gap-2'>
                            <PriorityBadge priority={ticket.priority} />
                            <StatusBadge status={current} />
                        </div>
                    )
                }
            >
                {ticket && (
                    <div className='msup:space-y-6'>
                        <div className='msup:text-xs msup:text-muted-foreground'>
                            {t(`ui.categories.${ticket.category}`)}
                            {ticket.server?.name ? ` · ${ticket.server.name}` : ''}
                        </div>
                        <MessageList messages={messages} staffView={false} />
                        {current === 'closed' ? <Alert type='info'>{t('ui.closed_note')}</Alert> : <Composer base={base} onSent={(message) => append([message])} />}
                        <div className='msup:flex msup:flex-wrap msup:gap-2 msup:border-t msup:border-border msup:pt-4'>
                            <Button.Text size='small' onClick={() => transcript('txt')}>
                                <FileText className='msup:mr-1 msup:size-4' />
                                {t('ui.transcript_txt')}
                            </Button.Text>
                            <Button.Text size='small' onClick={() => transcript('html')}>
                                <Printer className='msup:mr-1 msup:size-4' />
                                {t('ui.transcript_html')}
                            </Button.Text>
                            <span className='msup:flex-1' />
                            {current === 'closed' ? (
                                <Button size='small' isLoading={busy} onClick={toggle}>
                                    {t('ui.reopen')}
                                </Button>
                            ) : (
                                <Button.Danger size='small' isSecondary isLoading={busy} onClick={toggle}>
                                    {t('ui.close')}
                                </Button.Danger>
                            )}
                        </div>
                    </div>
                )}
            </Card>
        </PageContentBlock>
    );
}
