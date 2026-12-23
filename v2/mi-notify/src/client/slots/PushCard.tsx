import { Button, Card, http, toast } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { BellRing } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CLIENT, errorToast, keys } from '../api';
import { currentSubscription, pushSupported, subscribe, unsubscribe } from '../push';

/** On the account page, as on 1.x: the notifications of the panel on this phone or computer. */
export default function PushCard() {
    const supported = pushSupported();
    const query = useQuery({
        queryKey: keys.push,
        queryFn: async (): Promise<{ public_key: string; devices: number }> => (await http.get(`${CLIENT}/push`)).data,
        enabled: supported,
    });
    const [on, setOn] = useState<boolean | null>(null);
    const [busy, setBusy] = useState<'on' | 'off' | 'test' | null>(null);

    useEffect(() => {
        void currentSubscription().then((subscription) => setOn(subscription !== null), () => setOn(false));
    }, []);

    const run = async (action: 'on' | 'off' | 'test') => {
        setBusy(action);
        try {
            if (action === 'on') {
                await subscribe(query.data?.public_key ?? '');
                setOn(true);
                toast.success('The notifications are on for this device.');
            } else if (action === 'off') {
                await unsubscribe();
                setOn(false);
                toast.success('The notifications are off for this device.');
            } else {
                await http.post(`${CLIENT}/push/test`);
                toast.success('A test notification was sent.');
            }
            await query.refetch();
        } catch (error) {
            if (error instanceof Error && error.message === 'denied') {
                toast.error('The browser refused the notifications. Allow them in the settings of the site, then try again.');
            } else {
                errorToast(error);
            }
        } finally {
            setBusy(null);
        }
    };

    return (
        <Card title='Notifications on this device' icon={BellRing} className='mntf:mt-6'>
            <div className='mntf:space-y-3 mntf:text-sm'>
                <p className='mntf:text-muted-foreground'>Be told on this phone or computer when one of your servers crashes, restarts or runs out of space, even when the panel is closed.</p>
                {!supported ? (
                    <p className='mntf:text-amber-300'>This browser cannot get notifications. On an iPhone, add the panel to the home screen first (Share, then Add to Home Screen).</p>
                ) : (
                    <>
                        {query.data && query.data.devices > 0 && <p className='mntf:text-muted-foreground'>{`${query.data.devices} devices get the notifications.`}</p>}
                        <div className='mntf:flex mntf:flex-wrap mntf:gap-2'>
                            {on ? (
                                <Button.Text size='small' isLoading={busy === 'off'} disabled={busy !== null} onClick={() => run('off')}>
                                    Turn off on this device
                                </Button.Text>
                            ) : (
                                <Button size='small' isLoading={busy === 'on'} disabled={busy !== null || !query.data} onClick={() => run('on')}>
                                    Turn on on this device
                                </Button>
                            )}
                            {on && (
                                <Button size='small' isSecondary isLoading={busy === 'test'} disabled={busy !== null} onClick={() => run('test')}>
                                    Send a test
                                </Button>
                            )}
                        </div>
                    </>
                )}
            </div>
        </Card>
    );
}
