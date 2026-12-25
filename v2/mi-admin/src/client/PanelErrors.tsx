import { Alert, Button, Card } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { RotateCw, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { getPanelErrors } from './api';

/**
 * The last errors of the panel, under the overview: the reason behind "An unexpected error was encountered", and a
 * warning when the panel cannot write its log.
 */
export default function PanelErrors() {
    const query = useQuery({ queryKey: ['mi-admin', 'errors'], queryFn: getPanelErrors, staleTime: 30_000 });
    const [all, setAll] = useState(false);
    const data = query.data;
    if (!data) return null;
    const shown = all ? data.entries : data.entries.slice(0, 5);

    return (
        <div className='madm:mt-6'>
            <Card title='Errors of the panel' icon={TriangleAlert}>
                {data.problem && (
                    <div className='madm:mb-4'>
                        <Alert type='danger'>
                            {data.problem} The panel then answers "An unexpected error was encountered". Run as root:{' '}
                            <code data-no-translate>chown -R www-data:www-data /var/www/pterodactyl/storage /var/www/pterodactyl/public/assets/extensions</code> (or update the theme, which does it).
                        </Alert>
                    </div>
                )}
                {data.entries.length === 0 ? (
                    <p className='madm:text-sm madm:text-muted-foreground'>No error in the log of the panel.</p>
                ) : (
                    <ul className='madm:space-y-2'>
                        {shown.map((entry, index) => (
                            <li key={`${entry.time}-${index}`} className='madm:rounded-md madm:bg-muted/40 madm:p-2 madm:text-xs'>
                                <div className='madm:text-muted-foreground' data-no-translate>
                                    {entry.time} · {entry.level}
                                </div>
                                <div className='madm:mt-1 madm:break-words madm:font-mono' data-no-translate>
                                    {entry.message}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <div className='madm:mt-3 madm:flex madm:gap-2'>
                    {data.entries.length > 5 && (
                        <Button.Text size='small' onClick={() => setAll(!all)}>
                            {all ? 'Show less' : `Show all (${data.entries.length})`}
                        </Button.Text>
                    )}
                    <Button.Text size='small' disabled={query.isFetching} onClick={() => void query.refetch()}>
                        <RotateCw className='madm:mr-1 madm:size-3.5' /> Refresh
                    </Button.Text>
                </div>
            </Card>
        </div>
    );
}
