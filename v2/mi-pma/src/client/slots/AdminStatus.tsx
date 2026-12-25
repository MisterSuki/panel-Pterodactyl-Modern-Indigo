import { Alert, Badge, Card, CopyOnClick } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Database } from 'lucide-react';
import { getStatus } from '../api';

/** On the Database Hosts page: whether phpMyAdmin is linked to the panel, and the command that installs it. */
export default function AdminStatus() {
    const query = useQuery({ queryKey: ['mi-pma', 'status'], queryFn: getStatus, retry: false });
    const status = query.data;
    if (!status) return null;

    return (
        <Card
            title='phpMyAdmin'
            icon={Database}
            className='mpma:mb-6'
            actions={
                status.enabled ? (
                    <Badge tone='success' size='sm' variant='soft'>
                        Installed
                    </Badge>
                ) : (
                    <Badge tone='neutral' size='sm' variant='soft'>
                        Not installed
                    </Badge>
                )
            }
        >
            {status.enabled && status.url ? (
                <div className='mpma:space-y-3'>
                <p className='mpma:text-sm'>
                    <code className='mpma:rounded mpma:bg-muted mpma:px-1.5 mpma:py-0.5 mpma:text-xs' data-no-translate>
                        {status.url}
                    </code>
                    <span className='mpma:ml-2 mpma:text-muted-foreground'>
                        Open a server, then Databases: each database has a phpMyAdmin button that signs you in. Opened directly, this address sends you back to the panel, on purpose: nobody types a password there.
                    </span>
                </p>
                    <p className='mpma:text-sm mpma:text-muted-foreground'>To reinstall or update phpMyAdmin, run this command as root on the machine of the panel:</p>
                    <CopyOnClick text={status.command}>
                        <code className='mpma:block mpma:cursor-pointer mpma:break-all mpma:rounded-md mpma:bg-muted mpma:p-3 mpma:text-xs' data-no-translate>
                            {status.command}
                        </code>
                    </CopyOnClick>
                </div>
            ) : (
                <div className='mpma:space-y-3'>
                    <Alert type='info'>Run this command as root on the machine of the panel to install phpMyAdmin next to it.</Alert>
                    <CopyOnClick text={status.command}>
                        <code className='mpma:block mpma:cursor-pointer mpma:break-all mpma:rounded-md mpma:bg-muted mpma:p-3 mpma:text-xs' data-no-translate>
                            {status.command}
                        </code>
                    </CopyOnClick>
                </div>
            )}
        </Card>
    );
}
