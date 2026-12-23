import { Button, Card, httpErrorToHuman, toast, useCurrentServerUuid } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Database, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import { getDatabases, openLink } from '../api';

/** On the Databases page of a server: each database opens in phpMyAdmin, already signed in, as on 1.x. */
export default function OpenDatabases() {
    const uuid = useCurrentServerUuid() ?? '';
    const query = useQuery({ queryKey: ['mi-pma', 'databases', uuid], queryFn: () => getDatabases(uuid), enabled: Boolean(uuid), retry: false });
    const [busy, setBusy] = useState<number | null>(null);
    const data = query.data;
    if (!data?.enabled || !data.can_open || data.databases.length === 0) return null;

    const open = async (id: number) => {
        // The tab is opened at once, while the click still counts, and sent to the link when it comes back.
        const tab = window.open('about:blank', '_blank');
        setBusy(id);
        try {
            const url = await openLink(uuid, id);
            if (tab) {
                tab.opener = null;
                tab.location.href = url;
            } else {
                window.location.assign(url);
            }
        } catch (error) {
            tab?.close();
            toast.error(httpErrorToHuman(error));
        } finally {
            setBusy(null);
        }
    };

    return (
        // The slot is drawn above the page, outside of its content: page-width (of the panel) puts it in line with it.
        <div className='mpma:page-width mpma:mt-6'>
        <Card title='phpMyAdmin' icon={Database}>
            <div className='mpma:space-y-2'>
                {data.databases.map((database) => (
                    <div key={database.id} className='mpma:flex mpma:items-center mpma:justify-between mpma:gap-3'>
                        <span className='mpma:min-w-0'>
                            <strong className='mpma:block mpma:truncate mpma:text-sm'>{database.name}</strong>
                            <small className='mpma:text-muted-foreground'>{database.host}</small>
                        </span>
                        <Button size='small' isSecondary isLoading={busy === database.id} disabled={busy !== null} onClick={() => void open(database.id)}>
                            <ExternalLink className='mpma:mr-2 mpma:size-4' /> Open in phpMyAdmin
                        </Button>
                    </div>
                ))}
            </div>
        </Card>
        </div>
    );
}
