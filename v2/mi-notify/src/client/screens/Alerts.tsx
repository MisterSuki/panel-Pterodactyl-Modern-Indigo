import { Alert, Button, Card, Input, ServerContentBlock, Switch, http, toast, useCurrentServerUuid, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { BellRing, Send } from 'lucide-react';
import { useEffect, useState } from 'react';
import { errorToast, keys, serverApi, type AlertKey, type ServerAlerts } from '../api';

const EVENTS: { key: AlertKey; label: string; help: string }[] = [
    { key: 'crash', label: 'Crash', help: 'The server stopped by itself, or crashed and was restarted.' },
    { key: 'start', label: 'Server started', help: 'The server started or restarted.' },
    { key: 'stop', label: 'Server stopped', help: 'The server was stopped or killed.' },
    { key: 'memory', label: 'Memory almost full', help: 'More than 90 % of its memory is used.' },
    { key: 'disk', label: 'Disk almost full', help: 'More than 90 % of its disk space is used.' },
    { key: 'site', label: 'Website', help: 'The website of the server is down, back, or its certificate expires soon.' },
];

/** The alerts of the server, as on 1.x: which ones, and where they go. */
export default function AlertsScreen(_: ScreenComponentProps) {
    const uuid = useCurrentServerUuid() ?? '';
    const client = useQueryClient();
    const query = useQuery({
        queryKey: keys.alerts(uuid),
        queryFn: async (): Promise<ServerAlerts> => (await http.get(`${serverApi(uuid)}/alerts`)).data,
        enabled: Boolean(uuid),
    });
    const [events, setEvents] = useState<Record<AlertKey, boolean> | null>(null);
    const [webhook, setWebhook] = useState('');
    const [busy, setBusy] = useState<'save' | 'test' | 'remove' | null>(null);

    useEffect(() => {
        if (query.data) setEvents(query.data.events);
    }, [query.data]);

    const save = async (removeWebhook = false) => {
        if (!events) return;
        setBusy(removeWebhook ? 'remove' : 'save');
        try {
            const { data } = await http.put(`${serverApi(uuid)}/alerts`, { events, webhook: removeWebhook ? '' : webhook.trim(), keep_webhook: !removeWebhook });
            client.setQueryData(keys.alerts(uuid), data);
            setWebhook('');
            toast.success('The alerts were saved.');
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    const test = async () => {
        setBusy('test');
        try {
            await http.post(`${serverApi(uuid)}/alerts/test`);
            toast.success('A test message was sent to Discord.');
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    const data = query.data;
    const set = (key: AlertKey, value: boolean) => setEvents((current) => (current ? { ...current, [key]: value } : current));

    return (
        <ServerContentBlock title='Alerts'>
            {query.isError ? (
                <Alert type='warning'>You cannot change the alerts of this server.</Alert>
            ) : (
                <div className='mntf:grid mntf:gap-6 mntf:lg:grid-cols-2'>
                    <Card title='What to be told about' icon={BellRing} loading={!events}>
                        {events && (
                            <div className='mntf:space-y-4'>
                                {EVENTS.map((event) => (
                                    <Switch key={event.key} checked={events[event.key]} onChange={(value) => set(event.key, value)} label={event.label} description={event.help} />
                                ))}
                            </div>
                        )}
                    </Card>
                    <Card title='Where to send them' icon={Send} loading={!events}>
                        {events && data && (
                            <div className='mntf:space-y-5'>
                                <Switch checked={events.bell} onChange={(value) => set('bell', value)} label='The bell of the panel' description='For the owner and the users of the server, and on the phones where they turned the notifications on.' />
                                {data.discord && (
                                    <Switch checked={events.dm} onChange={(value) => set('dm', value)} label='Private message on Discord' description='The Discord bot of the panel writes to the owner, when their Discord account is linked.' />
                                )}
                                <div className='mntf:space-y-2'>
                                    <div className='mntf:text-sm mntf:font-medium'>Discord channel</div>
                                    <p className='mntf:text-xs mntf:text-muted-foreground'>
                                        {data.webhook ? 'A webhook is saved. Paste another one to replace it.' : 'Paste the address of a webhook (Discord: settings of the channel, Integrations, Webhooks).'}
                                    </p>
                                    <Input value={webhook} placeholder='https://discord.com/api/webhooks/…' onChange={(event) => setWebhook(event.target.value)} />
                                    {data.webhook && (
                                        <div className='mntf:flex mntf:flex-wrap mntf:gap-2'>
                                            <Button size='small' isSecondary isLoading={busy === 'test'} disabled={busy !== null} onClick={test}>
                                                Send a test
                                            </Button>
                                            <Button.Text size='small' isLoading={busy === 'remove'} disabled={busy !== null} onClick={() => save(true)}>
                                                Remove the webhook
                                            </Button.Text>
                                        </div>
                                    )}
                                </div>
                                <Button isLoading={busy === 'save'} disabled={busy !== null} onClick={() => save()}>
                                    Save
                                </Button>
                            </div>
                        )}
                    </Card>
                </div>
            )}
        </ServerContentBlock>
    );
}
